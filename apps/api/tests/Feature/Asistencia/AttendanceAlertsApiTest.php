<?php

use App\Modules\Asistencia\Domain\Events\UnjustifiedAbsenceThresholdReached;
use App\Modules\Asistencia\Domain\Models\AttendanceAlert;
use App\Modules\Asistencia\Domain\Models\AttendanceSetting;
use App\Modules\Asistencia\Infrastructure\Listeners\NotifyGuardiansOfUnjustifiedAbsences;
use App\Modules\Core\Application\NotificationTextComposer;
use App\Modules\Core\Domain\Models\Notification as AppNotification;
use App\Modules\Core\Domain\Models\NotificationDelivery;
use App\Modules\Core\Domain\NotificationTypeCatalog;
use App\Modules\Core\Domain\Notifier;
use App\Modules\FamUnit\Domain\Models\GuardianStudentLink;
use Illuminate\Events\CallQueuedListener;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\AsistenciaTestHelpers as Att;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-ACAD-003 (1.13-b T2), asistencia.md §3.6 §6.1 §8.3 §8.4, RN-ACAD-186, RN-ACAD-190 a -193, RN-ACAD-183, CA-ACAD-184, CA-ACAD-185,
// CA-ACAD-187, CA-ACAD-188, CA-ACAD-189, INV-001, INV-002, INV-003, INV-010, INV-012, INV-015: endpoints 11 a 14 (ajustes del
// centro, bandeja de alertas y su atención) y el umbral evaluado en la transacción del pase.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/**
 * Centro de prueba con la tutora T de 2A (`grupo`: pases, justificación y alertas), jefatura `todos` (leer, aprobar y ajustes),
 * dirección sin ajustes de escritura y un tutor legal con vínculo activo con el alumno 0.
 *
 * @return array<string, mixed>
 */
function alertWorld(string $slug): array
{
    $s = Att::world($slug);
    $perms = ['asistencia.leer', 'asistencia.crear', 'asistencia.actualizar', 'asistencia.eliminar', 'asistencia.aprobar'];
    $s['users']['t'] = Api::userWithScopes($s['tenant'], $s['admin'], 'tutora', array_fill_keys($perms, 'grupo'));
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$s['users']['t']->public_id]])->assertOk();
    $s['users']['todos'] = Api::userWith($s['tenant'], $s['admin'], 'jefatura', ['asistencia.leer', 'asistencia.actualizar', 'asistencia.aprobar', 'asistencia.crear', 'configuracion_asistencia.leer', 'configuracion_asistencia.actualizar']);
    $s['users']['lector'] = Api::userWith($s['tenant'], $s['admin'], 'lector', ['configuracion_asistencia.leer']);

    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U1');
    Fam::addStudent($s['tenant'], $s['admin'], $unit, Alum::person($s['tenant'], $s['students'][0]['person']['public_id']))->assertCreated();
    $s['users']['tutor0'] = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutor0', ['asistencia.leer' => 'unidad_familiar', 'familia.leer' => 'unidad_familiar', 'vinculo_tutor.leer' => 'unidad_familiar']);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $s['users']['tutor0'], $unit)->assertCreated()->json('public_id');
    Fam::link($s['tenant'], $s['admin'], $guardian, Alum::person($s['tenant'], $s['students'][0]['person']['public_id']))->assertCreated();

    return $s;
}

function alertThreshold(array $s, mixed $value)
{
    return Att::send($s, $s['users']['todos'], 'PUT', '/attendance-settings', ['unjustified_absence_threshold' => $value]);
}

/** Pase diario de 2A (por la tutora) en `$date` con las marcas por posición de matrícula. */
function alertRoll(array $s, string $date, array $marks)
{
    return Att::send($s, $s['users']['t'], 'POST', '/attendance-rolls', Att::body($s, $date, $marks));
}

/** @return list<int> `absence_count` de las alertas de la matrícula `$position`, en orden */
function alertCounts(array $s, int $position): array
{
    return Att::inTenant($s, fn () => AttendanceAlert::query()->where('enrollment_id', $s['enrollments'][$position])->orderBy('absence_count')->pluck('absence_count')->map(fn ($c) => (int) $c)->all());
}

test('CA-ACAD-184 RN-ACAD-190 RN-ACAD-191: con umbral 3, la tercera falta sin justificar crea una alerta en la transacción del pase; la 4 y la 5, ninguna; la 6, otra; un retraso no cuenta', function (): void {
    $s = alertWorld('alr-184');
    alertThreshold($s, 3)->assertOk();

    alertRoll($s, '2026-11-02', [0 => 'falta'])->assertCreated();
    alertRoll($s, '2026-11-03', [0 => 'falta'])->assertCreated();
    // Un retraso no cuenta: sigue en dos faltas.
    alertRoll($s, '2026-11-04', [0 => 'retraso'])->assertCreated();
    expect(alertCounts($s, 0))->toBe([]);

    alertRoll($s, '2026-11-05', [0 => 'falta'])->assertCreated();
    expect(alertCounts($s, 0))->toBe([3]);

    alertRoll($s, '2026-11-06', [0 => 'falta'])->assertCreated();
    alertRoll($s, '2026-11-09', [0 => 'falta'])->assertCreated();
    expect(alertCounts($s, 0))->toBe([3]);

    alertRoll($s, '2026-11-10', [0 => 'falta'])->assertCreated();
    $alert = Att::inTenant($s, fn () => AttendanceAlert::query()->where('absence_count', 6)->first());

    expect(alertCounts($s, 0))->toBe([3, 6])
        ->and((int) $alert->threshold)->toBe(3)
        ->and($alert->status)->toBe('abierta')
        // La alerta es del grupo de la matrícula al crearse (para el ámbito `grupo`).
        ->and((int) $alert->group_id)->toBe($s['ids']['groupA'])
        ->and(Att::auditCount($s, 'attendance_alert', 'created'))->toBe(2)
        // Nadie más tiene alertas.
        ->and(alertCounts($s, 1))->toBe([]);
});

test('CA-ACAD-184 RN-ACAD-186 RN-ACAD-190: justificar una falta y volver a tener tres no duplica la alerta; con umbral nulo no hay alertas; cambiar el umbral no crea ni borra', function (): void {
    $s = alertWorld('alr-184b');
    alertThreshold($s, 3)->assertOk();
    foreach (['2026-11-02', '2026-11-03', '2026-11-04'] as $day) {
        alertRoll($s, $day, [1 => 'falta'])->assertCreated();
    }

    expect(alertCounts($s, 1))->toBe([3]);

    // Justificar una (quedan dos sin justificar) y volver a tres: la alerta de 3 ya existe y no se duplica (`RN-ACAD-190`).
    Att::send($s, $s['users']['t'], 'POST', '/attendance-justifications', ['enrollment' => Att::publicOf($s, 'enrollments', $s['enrollments'][1]), 'from' => '2026-11-02', 'to' => '2026-11-02'])->assertOk();
    expect(alertCounts($s, 1))->toBe([3]);
    alertRoll($s, '2026-11-05', [1 => 'falta'])->assertCreated();
    expect(alertCounts($s, 1))->toBe([3]);

    // Cambiar el umbral no recalcula (RN-ACAD-193): ni crea ni borra por sí solo.
    alertThreshold($s, 2)->assertOk();
    expect(alertCounts($s, 1))->toBe([3]);
    // Umbral nulo: ninguna alerta nueva.
    alertThreshold($s, null)->assertOk();
    alertRoll($s, '2026-11-06', [1 => 'falta'])->assertCreated();
    alertRoll($s, '2026-11-09', [1 => 'falta'])->assertCreated();
    expect(alertCounts($s, 1))->toBe([3]);
});

test('CA-ACAD-184 RN-ACAD-190 RN-ACAD-191: la corrección de un pase que añade una falta (nueva o por cambio de tipo) también evalúa el umbral; quitarla no borra la alerta', function (): void {
    $s = alertWorld('alr-184c');
    alertThreshold($s, 2)->assertOk();
    alertRoll($s, '2026-11-02', [0 => 'falta'])->assertCreated();
    $second = alertRoll($s, '2026-11-03', [0 => 'retraso'])->assertCreated();
    expect(alertCounts($s, 0))->toBe([]);

    // Retraso → falta: segunda falta, alerta de 2.
    $enrollment = Att::publicOf($s, 'enrollments', $s['enrollments'][0]);
    Att::send($s, $s['users']['t'], 'PUT', "/attendance-rolls/{$second->json('public_id')}", ['version' => 1, 'marks' => [['enrollment' => $enrollment, 'type' => 'falta']]])->assertOk();
    expect(alertCounts($s, 0))->toBe([2]);

    // Bajar el recuento (quitar la marca) no borra la alerta; volver a alcanzar el recuento ya alertado, no la duplica.
    Att::send($s, $s['users']['t'], 'PUT', "/attendance-rolls/{$second->json('public_id')}", ['version' => 2, 'marks' => []])->assertOk();
    Att::send($s, $s['users']['t'], 'PUT', "/attendance-rolls/{$second->json('public_id')}", ['version' => 3, 'marks' => [['enrollment' => $enrollment, 'type' => 'falta']]])->assertOk();
    expect(alertCounts($s, 0))->toBe([2]);
});

test('CA-ACAD-184 RN-ACAD-191 INV-012: si el pase falla no queda alerta ni marca; y con alerta solo se encola el aviso a las familias; nada se envía en la petición', function (): void {
    $s = alertWorld('alr-184d');
    alertThreshold($s, 1)->assertOk();
    Queue::fake();
    Mail::fake();

    // El pase falla (matrícula de 2B): nada queda, tampoco alerta.
    $bad = Att::body($s, '2026-11-02', [0 => 'falta', 2 => 'falta']);
    Att::send($s, $s['users']['t'], 'POST', '/attendance-rolls', $bad)->assertStatus(422);
    expect(alertCounts($s, 0))->toBe([]);

    Queue::assertNothingPushed();

    alertRoll($s, '2026-11-02', [0 => 'falta'])->assertCreated();
    expect(alertCounts($s, 0))->toBe([1]);

    Queue::assertPushedOn('notify', CallQueuedListener::class, static fn (CallQueuedListener $job): bool => $job->class === NotifyGuardiansOfUnjustifiedAbsences::class);
    Queue::assertCount(1);
    Mail::assertNothingSent();

    // CA-ACAD-188: `AttendancePresence` sigue sin construirse.
    expect(class_exists('App\Modules\Asistencia\Domain\AttendancePresence'))->toBeFalse()
        ->and(interface_exists('App\Modules\Asistencia\Domain\AttendancePresence'))->toBeFalse();
});

test('CA-ACAD-185 RN-ACAD-192: la tutora ve la alerta de su grupo y la atiende (quién y cuándo); atender otra vez no cambia nada; no se reabre', function (): void {
    $s = alertWorld('alr-185');
    alertThreshold($s, 1)->assertOk();
    alertRoll($s, '2026-11-02', [0 => 'falta'])->assertCreated();
    $year = $s['year']->public_id;

    $list = Att::send($s, $s['users']['t'], 'GET', "/attendance-alerts?academic_year={$year}")->assertOk();
    $alert = $list->json('data.0');

    expect($list->json('data'))->toHaveCount(1)
        ->and($alert)->toMatchArray(['absence_count' => 1, 'threshold' => 1, 'status' => 'abierta', 'attended_by' => null, 'attended_at' => null, 'name' => 'Alumno Uno'])
        ->and($alert['enrollment'])->toBe(Att::publicOf($s, 'enrollments', $s['enrollments'][0]))
        ->and($alert['group']['name'])->not->toBe('')
        ->and($list->json('meta.total'))->toBe(1);

    $done = Att::send($s, $s['users']['t'], 'PATCH', "/attendance-alerts/{$alert['public_id']}", ['status' => 'atendida'])->assertOk();
    expect($done->json('status'))->toBe('atendida')
        ->and($done->json('attended_by.public_id'))->toBe($s['users']['t']->public_id)
        ->and($done->json('attended_at'))->not->toBeNull()
        ->and(Att::auditCount($s, 'attendance_alert', 'updated'))->toBe(1);

    $again = Att::send($s, $s['users']['t'], 'PATCH', "/attendance-alerts/{$alert['public_id']}", ['status' => 'atendida'])->assertOk();
    expect($again->json('attended_at'))->toBe($done->json('attended_at'))
        ->and(Att::auditCount($s, 'attendance_alert', 'updated'))->toBe(1);

    // Filtros: `status` y `group`.
    $open = Att::send($s, $s['users']['t'], 'GET', "/attendance-alerts?academic_year={$year}&status=abierta")->assertOk();
    $closed = Att::send($s, $s['users']['t'], 'GET', "/attendance-alerts?academic_year={$year}&status=atendida&group=".Att::publicOf($s, 'groups', $s['ids']['groupA']))->assertOk();
    expect($open->json('data'))->toBe([])->and($closed->json('data'))->toHaveCount(1);
    Att::send($s, $s['users']['t'], 'GET', "/attendance-alerts?academic_year={$year}&status=otra")->assertStatus(422);
    expect(Att::send($s, $s['users']['t'], 'GET', "/attendance-alerts?academic_year={$year}&group=01ARZ3NDEKTSV4RRFFQ69G5FAV")->json('data'))->toBe([]);

    // Solo `atendida` es un valor válido: no se reabre.
    Att::send($s, $s['users']['t'], 'PATCH', "/attendance-alerts/{$alert['public_id']}", ['status' => 'abierta'])->assertStatus(422);
    Att::send($s, $s['users']['t'], 'PATCH', "/attendance-alerts/{$alert['public_id']}", [])->assertStatus(422);
    Att::send($s, $s['users']['t'], 'GET', '/attendance-alerts')->assertStatus(422);
});

test('CA-ACAD-185 RN-ACAD-192 RN-ACAD-183: P (clase) y el tutor legal no ven alertas (listado vacío, PATCH 404); una alerta de 2B es 404 para la tutora de 2A; jefatura (todos) ve todas', function (): void {
    $s = alertWorld('alr-185b');
    $s['users']['pa'] = Api::userWithScopes($s['tenant'], $s['admin'], 'pa', ['asistencia.leer' => 'clase', 'asistencia.actualizar' => 'clase']);
    $alertA = Att::alert($s, $s['enrollments'][0], 'groupA');
    $alertB = Att::alert($s, $s['enrollments'][2], 'groupB');
    $year = $s['year']->public_id;
    $patch = fn (string $who, string $id) => Att::send($s, $s['users'][$who], 'PATCH', "/attendance-alerts/{$id}", ['status' => 'atendida']);

    expect(Att::send($s, $s['users']['p'], 'GET', "/attendance-alerts?academic_year={$year}")->assertOk()->json('data'))->toBe([])
        ->and(Att::send($s, $s['users']['tutor0'], 'GET', "/attendance-alerts?academic_year={$year}")->assertOk()->json('data'))->toBe([])
        ->and(array_column(Att::send($s, $s['users']['t'], 'GET', "/attendance-alerts?academic_year={$year}")->json('data'), 'public_id'))->toBe([$alertA->public_id])
        ->and(array_column(Att::send($s, $s['users']['todos'], 'GET', "/attendance-alerts?academic_year={$year}")->json('data'), 'public_id'))->toEqualCanonicalizing([$alertA->public_id, $alertB->public_id]);

    // Ni siquiera con `actualizar`: P (clase) no alcanza alertas; el tutor legal no tiene el permiso (403).
    $patch('pa', $alertA->public_id)->assertNotFound();
    $patch('tutor0', $alertA->public_id)->assertForbidden();
    // La tutora de 2A y la alerta de 2B: el mismo 404 que con una alerta inexistente.
    $shape = fn ($r): array => [$r->status(), $r->json('type'), $r->json('title'), $r->json('detail')];
    expect($shape($patch('t', $alertB->public_id)))->toEqual($shape($patch('t', '01ARZ3NDEKTSV4RRFFQ69G5FAV')));
    $patch('t', $alertB->public_id)->assertNotFound();
    expect(Att::inTenant($s, fn () => AttendanceAlert::query()->where('status', 'atendida')->count()))->toBe(0);
});

test('RN-ACAD-160 CA-ACAD-185 CA-ACAD-189: con el curso cerrado, la bandeja es 404 sin curso_historico.leer y atender es 409 con él', function (): void {
    $s = alertWorld('alr-closed');
    $alert = Att::alert($s, $s['enrollments'][0], 'groupA');
    $s['users']['hist'] = Api::userWith($s['tenant'], $s['admin'], 'historico', ['asistencia.leer', 'asistencia.actualizar', 'curso_historico.leer']);
    En::closeYear($s, $s['year']);
    $year = $s['year']->public_id;

    Att::send($s, $s['users']['todos'], 'GET', "/attendance-alerts?academic_year={$year}")->assertNotFound();
    Att::send($s, $s['users']['todos'], 'PATCH', "/attendance-alerts/{$alert->public_id}", ['status' => 'atendida'])->assertNotFound();
    expect(Att::send($s, $s['users']['hist'], 'GET', "/attendance-alerts?academic_year={$year}")->assertOk()->json('data'))->toHaveCount(1);
    $closed = Att::send($s, $s['users']['hist'], 'PATCH', "/attendance-alerts/{$alert->public_id}", ['status' => 'atendida'])->assertStatus(409);
    expect($closed->json('type'))->toBe('urn:pge:error:academic-year-closed');
});

test('CA-ACAD-187 RN-ACAD-190 INV-010 INV-003: el umbral se fija con 1 a 999 o null; 0, 1000, texto, decimal o booleano son 422 threshold_invalid; el cambio se audita', function (): void {
    $s = alertWorld('alr-187');

    // Sin fila: umbral nulo.
    expect(Att::send($s, $s['users']['todos'], 'GET', '/attendance-settings')->assertOk()->json())->toBe(['unjustified_absence_threshold' => null, 'updated_at' => null]);

    $r = alertThreshold($s, 5)->assertOk();
    expect($r->json('unjustified_absence_threshold'))->toBe(5)
        ->and($r->json('updated_at'))->not->toBeNull()
        ->and(Att::auditCount($s, 'attendance_setting', 'created'))->toBe(1)
        ->and(Att::send($s, $s['users']['todos'], 'GET', '/attendance-settings')->json('unjustified_absence_threshold'))->toBe(5);

    foreach ([0, 1000, -1, 'x', '5', 5.5, true, []] as $invalid) {
        $bad = alertThreshold($s, $invalid)->assertStatus(422);
        expect($bad->json('errors.unjustified_absence_threshold.0.code'))->toBe('asistencia.validation.threshold_invalid', json_encode($invalid));
    }

    expect(Att::send($s, $s['users']['todos'], 'GET', '/attendance-settings')->json('unjustified_absence_threshold'))->toBe(5);

    // Sin la clave: 422 de campo obligatorio; mismo valor otra vez: sin entrada nueva; null desactiva; 1 y 999 se admiten.
    Att::send($s, $s['users']['todos'], 'PUT', '/attendance-settings', [])->assertStatus(422)->assertJsonPath('errors.unjustified_absence_threshold.0.code', 'asistencia.validation.required');
    alertThreshold($s, 5)->assertOk();
    expect(Att::auditCount($s, 'attendance_setting', 'updated'))->toBe(0);
    alertThreshold($s, 1)->assertOk();
    alertThreshold($s, 999)->assertOk();
    expect(alertThreshold($s, null)->assertOk()->json('unjustified_absence_threshold'))->toBeNull()
        ->and(Att::auditCount($s, 'attendance_setting', 'updated'))->toBe(3)
        ->and(Att::inTenant($s, fn () => AttendanceSetting::query()->count()))->toBe(1);
});

test('CA-ACAD-187 INV-002: leer los ajustes exige configuracion_asistencia.leer y escribirlos .actualizar (un lector no escribe); un tutor legal no entra', function (): void {
    $s = alertWorld('alr-187p');

    Att::send($s, $s['users']['lector'], 'GET', '/attendance-settings')->assertOk();
    Att::send($s, $s['users']['lector'], 'PUT', '/attendance-settings', ['unjustified_absence_threshold' => 3])->assertForbidden();
    Att::send($s, $s['users']['tutor0'], 'GET', '/attendance-settings')->assertForbidden();
    Att::send($s, $s['users']['t'], 'PUT', '/attendance-settings', ['unjustified_absence_threshold' => 3])->assertForbidden();
    Att::send($s, null, 'GET', '/attendance-settings')->assertUnauthorized();
    expect(Att::inTenant($s, fn () => AttendanceSetting::query()->count()))->toBe(0);
});

test('CA-ACAD-189 INV-001: con dos centros ajustes y alertas no se cruzan y una alerta ajena es 404', function (): void {
    $a = alertWorld('alr-iso-a');
    $b = alertWorld('alr-iso-b');
    alertThreshold($a, 7)->assertOk();
    $alertA = Att::alert($a, $a['enrollments'][0], 'groupA');
    Att::alert($b, $b['enrollments'][0], 'groupA');

    expect(Att::send($b, $b['users']['todos'], 'GET', '/attendance-settings')->json('unjustified_absence_threshold'))->toBeNull();
    Att::send($b, $b['users']['todos'], 'PATCH', "/attendance-alerts/{$alertA->public_id}", ['status' => 'atendida'])->assertNotFound();
    $own = Att::send($b, $b['users']['todos'], 'GET', "/attendance-alerts?academic_year={$b['year']->public_id}")->assertOk();
    expect($own->json('data'))->toHaveCount(1)
        ->and(array_column($own->json('data'), 'public_id'))->not->toContain($alertA->public_id);
    // Un curso del otro centro en el filtro: 404.
    Att::send($b, $b['users']['todos'], 'GET', "/attendance-alerts?academic_year={$a['year']->public_id}")->assertNotFound();
});

// ---------------------------------------------------------------- aviso a las familias (REQ-ACAD-003 punto 3, §8.4)

/** Marca (o no) como tutor legal el vínculo del tutor del alumno 0. */
function alertLegalGuardian(array $s, bool $legal): void
{
    Att::inTenant($s, fn () => GuardianStudentLink::query()->get()->each(fn (GuardianStudentLink $link) => $link->forceFill(['is_legal_guardian' => $legal])->save()));
}

/** @return list<AppNotification> */
function alertNotifications(array $s): array
{
    return Att::inTenant($s, fn () => AppNotification::query()->where('type_code', 'asistencia.faltas_sin_justificar')->orderBy('id')->get()->all());
}

test('REQ-ACAD-003 §8.4 RN-COM-08 CA-ACAD-188: al crearse la alerta se avisa al tutor legal, con solo el nombre de pila, sin nombre en el asunto y con una entrega de correo; una vez por alerta', function (): void {
    $s = alertWorld('alr-188');
    alertLegalGuardian($s, true);
    alertThreshold($s, 2)->assertOk();

    alertRoll($s, '2026-11-02', [0 => 'falta'])->assertCreated();
    expect(alertNotifications($s))->toBe([]);

    alertRoll($s, '2026-11-03', [0 => 'falta'])->assertCreated();
    $notices = alertNotifications($s);
    $alert = Att::inTenant($s, fn () => AttendanceAlert::query()->firstOrFail());

    expect($notices)->toHaveCount(1)
        ->and((int) $notices[0]->recipient_user_id)->toBe((int) $s['users']['tutor0']->id)
        ->and((array) $notices[0]->params)->toEqual(['alumno' => 'Alumno', 'faltas' => 2])
        ->and($notices[0]->origin_key)->toBe($alert->public_id)
        ->and($notices[0]->link)->toBeNull()
        ->and(Att::inTenant($s, fn () => NotificationDelivery::query()->where('notification_id', $notices[0]->id)->count()))->toBe(1);

    $composer = app(NotificationTextComposer::class);
    $type = app(NotificationTypeCatalog::class)->get('asistencia.faltas_sin_justificar');

    foreach (['es-ES', 'en', 'de', 'fr'] as $locale) {
        expect($composer->subject($type, (array) $notices[0]->params, $locale))->not->toContain('Alumno')->not->toContain('asistencia.')
            ->and($composer->body($type, (array) $notices[0]->params, $locale))->toContain('Alumno')->toContain('2');
    }

    // Repetir el evento (reintento del trabajo) no duplica el aviso (`RN-COM-11`).
    Att::inTenant($s, fn () => UnjustifiedAbsenceThresholdReached::dispatch($alert->public_id, (int) $alert->enrollment_id, (int) $alert->group_id, (int) $alert->academic_year_id, 2));
    expect(alertNotifications($s))->toHaveCount(1);
});

test('REQ-ACAD-003 §8.4 RN-FAM-UNIT-35: un tutor sin representación legal o con el vínculo revocado no recibe aviso', function (): void {
    $s = alertWorld('alr-188b');
    alertThreshold($s, 1)->assertOk();

    alertLegalGuardian($s, false);
    alertRoll($s, '2026-11-02', [0 => 'falta'])->assertCreated();

    alertLegalGuardian($s, true);
    Att::inTenant($s, fn () => GuardianStudentLink::query()->get()->each(fn (GuardianStudentLink $link) => $link->forceFill(['status' => 'revocado', 'revoked_at' => now(), 'revocation_reason' => 'resolucion_judicial'])->save()));
    alertRoll($s, '2026-11-03', [0 => 'falta'])->assertCreated();

    expect(alertCounts($s, 0))->toBe([1, 2])
        ->and(alertNotifications($s))->toBe([]);
});

test('#1040 INV-008: si falla la emisión, la excepción del trabajo no arrastra el nombre del menor', function (): void {
    $s = alertWorld('alr-1040');
    alertLegalGuardian($s, true);
    alertThreshold($s, 1)->assertOk();
    Queue::fake();
    alertRoll($s, '2026-11-02', [0 => 'falta'])->assertCreated();
    $alert = Att::inTenant($s, fn () => AttendanceAlert::query()->firstOrFail());

    $notifier = Mockery::mock(Notifier::class);
    $notifier->shouldReceive('notify')->andThrow(new RuntimeException('insert into notifications (Alumno)'));
    app()->instance(Notifier::class, $notifier);
    $event = new UnjustifiedAbsenceThresholdReached($alert->public_id, (int) $alert->enrollment_id, (int) $alert->group_id, (int) $alert->academic_year_id, 1);

    $error = Att::inTenant($s, function () use ($event): ?Throwable {
        try {
            app(NotifyGuardiansOfUnjustifiedAbsences::class)->handle($event);
        } catch (Throwable $e) {
            return $e;
        }

        return null;
    });

    expect($error?->getMessage())->toContain($alert->public_id)->not->toContain('Alumno')
        ->and($error?->getPrevious())->toBeNull();
});
