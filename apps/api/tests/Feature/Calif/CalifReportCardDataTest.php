<?php

use App\Models\User;
use App\Modules\Acad\Domain\GroupTutorDirectory;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Modules\Calif\Domain\Models\ReportCardRun;
use App\Modules\Core\Domain\CentreIdentityReader;
use App\Modules\Core\Domain\Models\TenantSetting;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Core\Infrastructure\TenantSettingsCache;
use App\Support\Authorization\PermissionResolver;
use App\Support\Authorization\ScopedQuery;
use App\Support\Files\PrivateObjectStore;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CalifTestHelpers as Calif;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-CALIF-002 (1.17-a T1), datos.md §1.9, §1.10, §3, §4, permisos.md §3.1, RN-CALIF-26, -50, -52, -53, -55, -58,
// CA-CALIF-022, -023, -066, ADR-057, ADR-044 §4.2, INV-001, INV-002, INV-003, INV-007, INV-015: esquema, auditoría,
// resolutores de `boletin` y las lecturas que `calif` pide a `Core` y a `acad` (`OPEN-CALIF-32`).

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

function reportCardRun(array $s, string $evaluation = 'A', array $overrides = []): ReportCardRun
{
    return Calif::as($s, fn (): ReportCardRun => ReportCardRun::create($overrides + [
        'academic_year_id' => $s['year']->id,
        'group_evaluation_id' => $s['evaluations'][$evaluation]->id,
        'requested_by' => $s['admin']->id,
    ]));
}

/** @return array<string, mixed> */
function reportCardBody(array $s, ReportCardRun $run, int $enrollment, array $overrides = []): array
{
    return $overrides + [
        'academic_year_id' => $s['year']->id,
        'report_card_run_id' => $run->id,
        'group_evaluation_id' => $run->group_evaluation_id,
        'enrollment_id' => $enrollment,
        'locale' => 'es-ES',
        'status' => 'pendiente',
    ];
}

/** @return array<string, mixed> columnas de un boletín generado */
function reportCardGenerated(string $suffix = '1'): array
{
    return [
        'status' => 'generado',
        'object_key' => "tenants/prueba/calif-report-cards/clave-secreta-{$suffix}.pdf",
        'sha256' => str_repeat('a', 64),
        'size_bytes' => 1024,
        'page_count' => 1,
        'generated_at' => now(),
    ];
}

function reportCard(array $s, ReportCardRun $run, int $enrollment, array $overrides = []): ReportCard
{
    return Calif::as($s, fn (): ReportCard => ReportCard::create(reportCardBody($s, $run, $enrollment, $overrides)));
}

/** SQLSTATE de la escritura, en un punto de guardado propio; `null` si entra. */
function reportCardSqlState(array $s, Closure $write): ?string
{
    try {
        Calif::as($s, fn () => DB::transaction($write));
    } catch (QueryException $e) {
        return $e->getCode();
    }

    return null;
}

/** @return list<string> */
function reportCardsVisible(array $s, User $user, string $model): array
{
    return Calif::visible($s, $user, $model, 'boletin.leer');
}

test('datos.md §1.9 §1.10 RN-CALIF-50 RN-CALIF-55 RN-CALIF-58: una emisión sin terminar y un boletín vigente por clave; huella, estado e idioma acotados', function (): void {
    $s = Calif::world('calif-rc-schema');
    [$e0, $e1] = $s['enrollments'];
    $run = reportCardRun($s);
    $second = fn (): Closure => fn () => ReportCardRun::create(['academic_year_id' => $s['year']->id, 'group_evaluation_id' => $s['evaluations']['A']->id, 'requested_by' => $s['admin']->id]);
    $card = fn (array $overrides, ?int $enrollment = null): Closure => fn () => ReportCard::create(reportCardBody($s, $run, $enrollment ?? $e1, $overrides));

    expect(reportCardSqlState($s, $second()))->toBe('23505')
        ->and(reportCardSqlState($s, fn () => DB::table('report_card_runs')->where('id', $run->id)->update(['status' => 'terminada'])))->toBe('23514')
        ->and(reportCardSqlState($s, $card(['locale' => 'it'])))->toBe('23514')
        ->and(reportCardSqlState($s, $card(['status' => 'borrador'])))->toBe('23514')
        ->and(reportCardSqlState($s, $card(['status' => 'generado'])))->toBe('23514')
        ->and(reportCardSqlState($s, $card(['sha256' => str_repeat('A', 64)] + reportCardGenerated())))->toBe('23514')
        ->and(reportCardSqlState($s, $card(['sha256' => 'abc'] + reportCardGenerated())))->toBe('23514')
        ->and(reportCardSqlState($s, $card(reportCardGenerated(), $e0)))->toBeNull()
        ->and(reportCardSqlState($s, $card(reportCardGenerated('2'), $e0)))->toBe('23505')
        ->and(reportCardSqlState($s, $card(['status' => 'sustituido'] + reportCardGenerated('3'), $e0)))->toBeNull();

    Calif::as($s, fn () => $run->fill(['status' => 'completada'])->save());

    expect(reportCardSqlState($s, $second()))->toBeNull();
});

test('CA-CALIF-022 RN-CALIF-01 ADR-057: en un curso cerrado el motor rechaza altas, cambios y borrados de emisiones y boletines', function (): void {
    $s = Calif::world('calif-rc-closed');
    $run = reportCardRun($s);
    reportCard($s, $run, $s['enrollments'][0]);
    En::closeYear($s, $s['year']);

    foreach (['report_card_runs', 'report_cards'] as $table) {
        expect(reportCardSqlState($s, fn () => DB::table($table)->update(['updated_at' => now()])))->toBe('YC001', $table)
            ->and(reportCardSqlState($s, fn () => DB::table($table)->delete()))->toBe('YC001', $table);
    }

    expect(reportCardSqlState($s, fn () => ReportCard::create(reportCardBody($s, $run, $s['enrollments'][1]))))->toBe('YC001');
});

test('datos.md §4 INV-003 ADR-035: emisión y boletín se auditan; la clave del objeto no entra en el rastro ni sale al serializar', function (): void {
    $s = Calif::world('calif-rc-audit');
    $card = reportCard($s, reportCardRun($s), $s['enrollments'][0]);
    Calif::as($s, fn () => $card->fill(reportCardGenerated())->save());

    $all = json_encode([Alum::audit($s['tenant'], 'report_card', 'created'), Alum::audit($s['tenant'], 'report_card', 'updated')]);

    expect(Alum::audit($s['tenant'], 'report_card_run', 'created'))->toHaveCount(1)
        ->and(Alum::audit($s['tenant'], 'report_card', 'updated'))->toHaveCount(1)
        ->and($all)->toContain('generado')->not->toContain('clave-secreta')
        ->and($card->toArray())->not->toHaveKey('object_key');
});

test('CA-CALIF-023 RN-CALIF-05 ADR-044 §4.2: grupo alcanza emisiones y boletines de sus grupos; sin asignación ni faceta, nada', function (): void {
    $s = Calif::world('calif-rc-scope');
    $runA = reportCardRun($s, 'A');
    $runB = reportCardRun($s, 'B');
    $cardA = reportCard($s, $runA, $s['enrollments'][0]);
    reportCard($s, $runB, $s['enrollments'][2]);
    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutora', ['boletin.leer' => 'grupo']);
    $family = Alum::userWithScopes($s['tenant'], $s['admin'], 'sinfaceta', ['boletin.leer' => 'unidad_familiar']);

    expect(reportCardsVisible($s, $tutor, ReportCard::class))->toBe([]);

    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => [$tutor->public_id]])->assertOk();

    expect(reportCardsVisible($s, $tutor, ReportCard::class))->toBe([$cardA->public_id])
        ->and(reportCardsVisible($s, $tutor, ReportCardRun::class))->toBe([$runA->public_id])
        ->and(reportCardsVisible($s, $family, ReportCard::class))->toBe([])
        ->and(reportCardsVisible($s, $s['admin'], ReportCard::class))->toHaveCount(2);
});

test('RN-CALIF-26 RN-CALIF-57 REQ-FAM-UNIT-002: la familia alcanza solo boletines generados y publicados de su alumno, nunca las emisiones', function (): void {
    $s = Calif::world('calif-rc-uf');
    $run = reportCardRun($s);
    $mine = reportCard($s, $run, $s['enrollments'][0], reportCardGenerated('1'));
    reportCard($s, $run, $s['enrollments'][0], ['locale' => 'en']);
    reportCard($s, $run, $s['enrollments'][0], ['locale' => 'fr', 'status' => 'sustituido'] + reportCardGenerated('2'));
    $other = reportCard($s, $run, $s['enrollments'][1], reportCardGenerated('3'));

    $unit = Fam::unitId($s['tenant'], $s['admin'], 'U1');
    $person = Alum::person($s['tenant'], $s['students'][0]['person']['public_id']);
    Fam::addStudent($s['tenant'], $s['admin'], $unit, $person)->assertCreated();
    $tutor = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutor0', ['boletin.leer' => 'unidad_familiar', 'familia.leer' => 'unidad_familiar', 'vinculo_tutor.leer' => 'unidad_familiar']);
    $guardian = Fam::guardian($s['tenant'], $s['admin'], $tutor, $unit)->assertCreated()->json('public_id');
    $link = Fam::link($s['tenant'], $s['admin'], $guardian, $person)->assertCreated()->json('public_id');
    $close = fn (bool $published): bool => Calif::as($s, fn (): bool => $s['evaluations']['A']->fill([
        'status' => 'cerrada', 'closed_at' => now()->subMinute(), 'closed_by' => $s['admin']->id,
        'published_at' => $published ? now() : null, 'published_by' => $published ? $s['admin']->id : null,
    ])->save());

    $close(false);
    expect(reportCardsVisible($s, $tutor, ReportCard::class))->toBe([]);

    $close(true);
    $satisfies = fn (ReportCard $card): bool => Calif::as($s, fn (): bool => app(ScopedQuery::class)->satisfies($card, 'boletin', app(PermissionResolver::class)->decide($tutor, 'boletin.leer'), $tutor), $tutor);

    expect(reportCardsVisible($s, $tutor, ReportCard::class))->toBe([$mine->public_id])
        ->and($satisfies($mine))->toBeTrue()
        ->and($satisfies($other))->toBeFalse()
        ->and(reportCardsVisible($s, $tutor, ReportCardRun::class))->toBe([]);

    Tt::send($s['tenant'], $s['admin'], 'POST', "/guardian-links/{$link}/revocation", ['reason' => 'resolucion_judicial'])->assertSuccessful();

    expect(reportCardsVisible($s, $tutor, ReportCard::class))->toBe([]);
});

test('CA-CALIF-023 INV-001: las tablas del boletín de un centro no se ven, cuentan ni modifican desde otro, ni admiten padres ajenos', function (): void {
    $a = Calif::world('calif-rc-iso-a');
    $b = Calif::world('calif-rc-iso-b');
    $runA = reportCardRun($a);
    $cardA = reportCard($a, $runA, $a['enrollments'][0]);
    $runB = reportCardRun($b);
    reportCard($b, $runB, $b['enrollments'][0]);

    expect(reportCardsVisible($a, $a['admin'], ReportCard::class))->toBe([$cardA->public_id])
        ->and(reportCardSqlState($a, fn () => ReportCard::create(reportCardBody($a, $runA, $b['enrollments'][0]))))->toBe('23503')
        ->and(reportCardSqlState($a, fn () => ReportCard::create(reportCardBody($a, $runB, $a['enrollments'][0]))))->toBe('23503');

    foreach (['report_card_runs', 'report_cards'] as $table) {
        expect(Calif::as($a, fn (): int => DB::table($table)->count()))->toBe(1, $table)
            ->and(Calif::as($a, fn (): int => DB::table($table)->where('tenant_id', $b['tenant']->id)->update(['updated_at' => now()])))->toBe(0, $table);
    }
});

test('CA-CALIF-066 RN-CALIF-52: localesByPersonIds lee en una consulta el idioma de las personas vivas del centro y omite las ajenas y las borradas', function (): void {
    $s = Calif::world('calif-rc-locales');
    $other = Calif::world('calif-rc-locales-b');
    $id = fn (array $world, int $student): int => Alum::person($world['tenant'], $world['students'][$student]['person']['public_id'])->id;
    [$french, $german, $removed] = [$id($s, 0), $id($s, 1), $id($s, 2)];
    $foreign = $id($other, 0);

    Calif::as($s, function () use ($french, $german, $removed): void {
        DB::table('people')->where('id', $french)->update(['locale' => 'fr']);
        DB::table('people')->where('id', $german)->update(['locale' => 'de']);
        DB::table('people')->where('id', $removed)->update(['deleted_at' => now()]);
    });

    $queries = [];
    $locales = Calif::as($s, function () use ($french, $german, $removed, $foreign, &$queries): array {
        $directory = app(PersonDirectory::class);
        DB::enableQueryLog();
        DB::flushQueryLog();
        $result = $directory->localesByPersonIds([$french, $german, $removed, $foreign, $french]);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        return $result;
    });

    expect($locales)->toEqual([$french => 'fr', $german => 'de'])
        ->and($queries)->toHaveCount(1)
        ->and(Calif::as($s, fn (): array => app(PersonDirectory::class)->localesByPersonIds([])))->toBe([]);
});

test('OPEN-CALIF-32 RN-CALIF-53 INV-001: nombre del centro (razón social o nombre) y logotipo del centro en curso, y solo del suyo', function (): void {
    Storage::fake(config('filesystems.default'));
    $a = Calif::world('calif-rc-brand-a');
    $b = Calif::world('calif-rc-brand-b');
    $reader = fn (array $s, Closure $read): mixed => Calif::as($s, fn () => $read(app(CentreIdentityReader::class)));
    $settings = fn (array $s, array $values) => Calif::as($s, function () use ($values): void {
        $row = TenantSetting::query()->first() ?? new TenantSetting;
        $row->forceFill($values)->save();
        app(TenantSettingsCache::class)->forget();
    });

    expect($reader($a, fn ($r) => $r->name()))->toBe($a['tenant']->name)
        ->and($reader($a, fn ($r) => $r->logo()))->toBeNull();

    $key = Calif::as($a, fn (): string => app(PrivateObjectStore::class)->put('branding/logo', '<svg xmlns="http://www.w3.org/2000/svg"/>', 'svg'));
    $settings($a, ['legal_name' => 'Colegio Ficticio de Pruebas', 'logo_object_key' => $key]);

    expect($reader($a, fn ($r) => $r->name()))->toBe('Colegio Ficticio de Pruebas')
        ->and($reader($a, fn ($r) => $r->logo()?->mimeType))->toBe('image/svg+xml')
        ->and($reader($a, fn ($r) => $r->logo()?->contents))->toContain('<svg')
        ->and($reader($b, fn ($r) => $r->name()))->toBe($b['tenant']->name)
        ->and($reader($b, fn ($r) => $r->logo()))->toBeNull();
});

test('OPEN-CALIF-32 RN-CALIF-53 INV-001: tutores vivos de un grupo, sin los retirados ni los de otro centro', function (): void {
    $s = Calif::world('calif-rc-tutors');
    $other = Calif::world('calif-rc-tutors-b');
    $one = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutor1', ['boletin.leer' => 'grupo']);
    $two = Alum::userWithScopes($s['tenant'], $s['admin'], 'tutor2', ['boletin.leer' => 'grupo']);
    $put = fn (array $tutors) => Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/tutors", ['tutors' => $tutors])->assertOk();
    $read = fn (array $world, int $group): array => Calif::as($world, fn (): array => app(GroupTutorDirectory::class)->tutorUserIdsOf($group));

    $put([$one->public_id, $two->public_id]);
    expect($read($s, $s['ids']['groupA']))->toEqualCanonicalizing([$one->id, $two->id])
        ->and($read($s, $s['ids']['groupB']))->toBe([])
        ->and($read($other, $s['ids']['groupA']))->toBe([]);

    $put([$two->public_id]);
    expect($read($s, $s['ids']['groupA']))->toBe([$two->id]);
});
