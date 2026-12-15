<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Asistencia\Domain\Models\AttendanceAlert;
use App\Modules\Asistencia\Domain\Models\AttendanceMark;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use App\Support\Authorization\PermissionResolver;
use App\Support\Authorization\ScopedQuery;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumEnrollmentHelpers as En;

/**
 * REQ-ACAD-003 (1.13-a2), asistencia.md §13 («centro de prueba»): ayudantes de los tests de `asistencia`. Métodos estáticos
 * de una clase para no repetir nombres entre ficheros de test (CA-060-08). Datos ficticios (`REQ-SEED-005`).
 *
 * Centro de prueba: curso `activo` (2026-09-01 a 2027-06-30) con los grupos 2A (`group`) y 2B (`groupB`), asignaturas MAT y
 * LEN en 2A y MAT en 2B, tres matrículas (los alumnos 0 y 1 en 2A, el 2 en 2B), la docente P (MAT en 2A),
 * el docente Q (LEN en 2A) y el docente R (MAT en 2B), con una sesión cada uno (P y R los lunes, Q los martes).
 */
final class AsistenciaTestHelpers
{
    /**
     * @return array<string, mixed>
     */
    public static function world(string $slug): array
    {
        $s = En::scenario($slug);
        // Sin usuario autenticado: `contractModule` escribe por la conexión de plataforma, que no ve al administrador aún sin confirmar.
        resetSessionState();
        contractModule($s['tenant'], 'asistencia');

        $post = function (string $path, array $body) use ($s): string {
            return Tt::send($s['tenant'], $s['admin'], 'POST', $path, $body)->assertCreated()->json('public_id');
        };

        $len = $post('/subjects', ['course' => $s['api']['course'], 'code' => 'LEN', 'name_translations' => ['es-ES' => 'Lengua']]);
        Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/subjects", ['subjects' => [$s['api']['subject'], $len]])->assertOk();
        Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['groupB']}/subjects", ['subjects' => [$s['api']['subject']]])->assertOk();

        $frame = Tt::postFrame($s['tenant'], $s['admin'], Tt::frameBody($s['api']['level']))->assertCreated()->json();
        $slots = array_column($frame['slots'], 'public_id');

        $users = [];

        foreach (['p', 'q', 'r'] as $local) {
            $users[$local] = Api::userWithScopes($s['tenant'], $s['admin'], $local, ['asistencia.leer' => 'clase', 'asistencia.crear' => 'clase', 'asistencia.actualizar' => 'clase']);
        }

        $assignment = fn (User $u, string $group, string $subject): string => Tt::postAssignment($s['tenant'], $s['admin'], $u, $group, $subject)->assertCreated()->json('public_id');
        $aP = $assignment($users['p'], $s['api']['group'], $s['api']['subject']);
        $aQ = $assignment($users['q'], $s['api']['group'], $len);
        $aR = $assignment($users['r'], $s['groupB'], $s['api']['subject']);

        $session = fn (string $slot, string $assign): int => (int) Api::row($s['tenant'], 'timetable_sessions', Tt::postSession($s['tenant'], $s['admin'], $slot, $assign)->assertCreated()->json('public_id'))->id;

        $enrollments = [];

        foreach ([0, 1] as $i) {
            $enrollments[] = (int) self::as($s, fn () => app(EnrollmentService::class)->create($s['admin'], En::body($s, $i)))->id;
        }

        $enrollments[] = (int) self::as($s, fn () => app(EnrollmentService::class)->create($s['admin'], En::body($s, 2, ['group' => $s['groupB']])))->id;

        $s += [
            'users' => $users,
            'ids' => [
                'groupA' => (int) Api::row($s['tenant'], 'groups', $s['api']['group'])->id,
                'groupB' => (int) Api::row($s['tenant'], 'groups', $s['groupB'])->id,
                'mat' => (int) Api::row($s['tenant'], 'subjects', $s['api']['subject'])->id,
                'len' => (int) Api::row($s['tenant'], 'subjects', $len)->id,
                // Lunes: P (MAT en 2A) y R (MAT en 2B); martes: Q (LEN en 2A).
                'sessionP' => $session($slots[0], $aP),
                'sessionQ' => $session($slots[1], $aQ),
                'sessionR' => $session($slots[0], $aR),
            ],
            'enrollments' => $enrollments,
        ];

        return $s;
    }

    /** Ejecuta `$fn` como el administrador del centro (o `$actor`), con el centro en curso y el estado por petición reiniciado. */
    public static function as(array $s, Closure $fn, ?User $actor = null): mixed
    {
        return En::as($s['tenant'], $actor ?? $s['admin'], $fn);
    }

    /**
     * Pase creado por el modelo (sin servicio ni validaciones): diario si `$sessionKey` es `null`; de sesión con la clave de
     * `ids` (`sessionP`, `sessionQ`, `sessionR`) y la asignatura que le corresponde.
     *
     * @param  list<int>  $roster
     * @param  array<string, mixed>  $overrides
     */
    public static function roll(array $s, string $groupKey, ?string $sessionKey, string $date, array $roster, array $overrides = []): AttendanceRoll
    {
        $subjects = ['sessionP' => 'mat', 'sessionQ' => 'len', 'sessionR' => 'mat'];

        return self::as($s, fn (): AttendanceRoll => AttendanceRoll::create($overrides + [
            'academic_year_id' => $s['year']->id,
            'group_id' => $s['ids'][$groupKey],
            'roll_date' => $date,
            'timetable_session_id' => $sessionKey === null ? null : $s['ids'][$sessionKey],
            'subject_id' => $sessionKey === null ? null : $s['ids'][$subjects[$sessionKey]],
            'taken_by' => $s['admin']->id,
            'roster_enrollment_ids' => $roster,
            'roster_size' => count($roster),
        ]));
    }

    public static function mark(array $s, AttendanceRoll $roll, int $enrollment, string $type = 'falta'): AttendanceMark
    {
        return self::as($s, fn (): AttendanceMark => AttendanceMark::create([
            'academic_year_id' => $roll->academic_year_id,
            'roll_id' => $roll->id,
            'enrollment_id' => $enrollment,
            'mark_type' => $type,
        ]));
    }

    /**
     * `public_id` de los pases que el sujeto alcanza con el permiso, con el mismo camino que seguirá el servicio de pases
     * (`PermissionResolver::decide` y `ScopedQuery`).
     *
     * @return list<string>
     */
    public static function visibleRolls(array $s, User $user, string $permission = 'asistencia.leer'): array
    {
        return self::as($s, fn (): array => app(ScopedQuery::class)
            ->constrain(AttendanceRoll::query(), 'asistencia', app(PermissionResolver::class)->decide($user, $permission), $user)
            ->orderBy('id')->pluck('public_id')->all(), $user);
    }

    /**
     * @return list<string> `public_id` de las marcas que el sujeto alcanza
     */
    public static function visibleMarks(array $s, User $user, string $permission = 'asistencia.leer'): array
    {
        return self::as($s, fn (): array => app(ScopedQuery::class)
            ->constrain(AttendanceMark::query(), 'asistencia', app(PermissionResolver::class)->decide($user, $permission), $user)
            ->orderBy('id')->pluck('public_id')->all(), $user);
    }

    /**
     * Alerta creada por el modelo (sin servicio de umbral, que es de T2) para una posición de matrícula, con el grupo que se indica.
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function alert(array $s, int $enrollment, string $groupKey, array $overrides = []): AttendanceAlert
    {
        return self::as($s, fn (): AttendanceAlert => AttendanceAlert::create($overrides + [
            'academic_year_id' => $s['year']->id,
            'enrollment_id' => $enrollment,
            'group_id' => $s['ids'][$groupKey],
            'absence_count' => 3,
            'threshold' => 3,
            'status' => 'abierta',
        ]));
    }

    /**
     * @return list<string> `public_id` de las alertas que el sujeto alcanza
     */
    public static function visibleAlerts(array $s, User $user, string $permission = 'asistencia.leer'): array
    {
        return self::as($s, fn (): array => app(ScopedQuery::class)
            ->constrain(AttendanceAlert::query(), 'asistencia', app(PermissionResolver::class)->decide($user, $permission), $user)
            ->orderBy('id')->pluck('public_id')->all(), $user);
    }

    /** `ScopedQuery::satisfies` sobre un pase, el camino de la comprobación de alta de `RN-ACAD-181`. */
    public static function satisfies(array $s, User $user, AttendanceRoll $roll, string $permission): bool
    {
        return self::as($s, fn (): bool => app(ScopedQuery::class)->satisfies($roll, 'asistencia', app(PermissionResolver::class)->decide($user, $permission), $user), $user);
    }

    /** Ejecuta con el centro en curso y sin actor de petición (consultas internas). */
    public static function inTenant(array $s, Closure $fn): mixed
    {
        return app(TenantContext::class)->runFor($s['tenant']->id, $fn);
    }

    /** `public_id` de una fila de `$table` por id interno, en el centro de prueba. */
    public static function publicOf(array $s, string $table, int $id): string
    {
        return (string) self::inTenant($s, fn () => DB::table($table)->where('id', $id)->value('public_id'));
    }

    /**
     * Petición JSON como `$user`; los `POST` llevan una `Idempotency-Key` nueva salvo que se pase una (o `false` para ninguna).
     *
     * @param  array<string, mixed>  $body
     */
    public static function send(array $s, ?User $user, string $method, string $path, array $body = [], string|false|null $key = null): TestResponse
    {
        resetSessionState();
        $headers = [];

        if ($method === 'POST' && $key !== false) {
            $headers['Idempotency-Key'] = $key ?? (string) Str::ulid();
        }

        $request = $user === null ? test() : test()->actingAs($user);

        return $request->json($method, coreApiUrl($s['tenant']->slug, $path), $body, $headers);
    }

    /**
     * Cuerpo de un alta de pase de 2A (diario) con las marcas dadas por posición de matrícula (`0` y `1` son de 2A).
     *
     * @param  array<int, string>  $marks  posición de matrícula => tipo
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function body(array $s, string $date, array $marks = [], ?string $sessionKey = null, array $overrides = [], string $groupKey = 'groupA'): array
    {
        return $overrides + [
            'group' => self::publicOf($s, 'groups', $s['ids'][$groupKey]),
            'date' => $date,
            'timetable_session' => $sessionKey === null ? null : self::publicOf($s, 'timetable_sessions', $s['ids'][$sessionKey]),
            'marks' => array_map(fn (int $pos, string $type): array => ['enrollment' => self::publicOf($s, 'enrollments', $s['enrollments'][$pos]), 'type' => $type], array_keys($marks), array_values($marks)),
        ];
    }

    /** Entradas de auditoría del centro por alias y evento (opcional). */
    public static function auditCount(array $s, string $alias, ?string $event = null): int
    {
        return AlumTestHelpers::auditCount($s['tenant'], $alias, $event);
    }
}
