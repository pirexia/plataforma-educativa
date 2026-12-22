<?php

use App\Modules\Acad\Domain\AcademicPeriodDirectory;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadPeriodHelpers as Periods;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;

// REQ-CALIF-001 (1.16-a T1), REQ-CALIF/funcional.md §7.3, REQ-ACAD/funcional.md §7.2, RN-CALIF-04, RN-ACAD-87, INV-001,
// INV-007, INV-015: `AcademicPeriodDirectory`, `GradingScaleDirectory` y la ampliación de `SubjectDirectory`.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Ejecuta `$fn` en el contexto del centro, sin memoria de una lectura anterior. */
function califDirectoryRead(object $tenant, Closure $fn): mixed
{
    app()->forgetScopedInstances();

    return app(TenantContext::class)->runFor($tenant->id, $fn);
}

test('§7.2 INV-001: AcademicPeriodDirectory da el resumen por public_id e id, los vivos de la etapa por starts_on y el que contiene una fecha; ni borrados ni de otro centro', function (): void {
    [$tenant, , $year] = Periods::setup('dir-periods');
    [$other] = Periods::setup('dir-periods-other');
    $level = Periods::level($tenant, $year);
    $second = Periods::period($tenant, $year, $level, '2027-01-08', '2027-03-25');
    $first = Periods::period($tenant, $year, $level, '2026-09-08', '2026-12-22');
    $deleted = Periods::period($tenant, $year, $level, '2027-04-05', '2027-06-20', deleted: true);
    $directory = fn (): AcademicPeriodDirectory => app(AcademicPeriodDirectory::class);

    $summary = califDirectoryRead($tenant, fn () => $directory()->findByPublicId($first->public_id));

    expect($summary->id)->toBe((int) $first->id)
        ->and($summary->academicYearId)->toBe((int) $year->id)
        ->and($summary->educationLevelId)->toBe((int) $level->id)
        ->and($summary->periodType)->toBe('trimestre')
        ->and($summary->startsOn->toDateString())->toBe('2026-09-08')
        ->and($summary->endsOn->toDateString())->toBe('2026-12-22')
        ->and(califDirectoryRead($tenant, fn () => $directory()->findById((int) $first->id))->publicId)->toBe($first->public_id)
        ->and(array_map(fn ($p): int => $p->id, califDirectoryRead($tenant, fn () => $directory()->liveOfLevel((int) $level->id))))
        ->toBe([(int) $first->id, (int) $second->id]);

    $containing = fn (string $date): ?int => califDirectoryRead($tenant, fn () => $directory()->containing((int) $level->id, CarbonImmutable::parse($date)))?->id;

    expect($containing('2026-09-08'))->toBe((int) $first->id)
        ->and($containing('2026-12-22'))->toBe((int) $first->id)
        ->and($containing('2027-01-08'))->toBe((int) $second->id)
        ->and($containing('2026-12-23'))->toBeNull()
        ->and($containing('2027-04-10'))->toBeNull()
        ->and(califDirectoryRead($tenant, fn () => $directory()->findById((int) $deleted->id)))->toBeNull()
        ->and(califDirectoryRead($tenant, fn () => $directory()->findByPublicId($deleted->public_id)))->toBeNull()
        ->and(califDirectoryRead($other, fn () => $directory()->findById((int) $first->id)))->toBeNull()
        ->and(califDirectoryRead($other, fn () => $directory()->findByPublicId($first->public_id)))->toBeNull()
        ->and(califDirectoryRead($other, fn () => $directory()->liveOfLevel((int) $level->id)))->toBe([]);
});

test('§7.2 RN-ACAD-87 INV-001: GradingScaleDirectory da tipo, rango, umbral y valores; en la mixta «aprobado» se deriva del umbral; la operación pura responde por tipo', function (): void {
    [$tenant, $admin, $year] = Scales::setup('dir-scales');
    [$other] = Scales::setup('dir-scales-other');
    $mixed = Scales::create($tenant, $admin, Scales::mixed($year->public_id));
    $qualitative = Scales::create($tenant, $admin, Scales::qualitative($year->public_id));
    $numeric = Scales::create($tenant, $admin, Scales::numeric($year->public_id));
    $find = fn (object $t, string $publicId) => califDirectoryRead($t, fn () => app(GradingScaleDirectory::class)->findByPublicId($publicId));

    $m = $find($tenant, $mixed['public_id']);

    expect($m->scaleType)->toBe('mixta')
        ->and($m->academicYearId)->toBe((int) $year->id)
        ->and([$m->minValue, $m->maxValue, $m->decimals, $m->passingMinValue])->toBe(['0.00', '10.00', 1, '5.00'])
        ->and(array_map(fn ($v): array => [$v->code, $v->isPassing, $v->rangeMin, $v->rangeMax], $m->values))
        ->toBe([['IN', false, '0.00', '4.90'], ['SU', true, '5.00', '6.90'], ['NT', true, '7.00', '8.90'], ['SB', true, '9.00', '10.00']])
        ->and($m->isPassing('5'))->toBeTrue()
        ->and($m->isPassing('4.9'))->toBeFalse()
        ->and($m->isPassing(null, $m->values[1]->id))->toBeNull();

    $q = $find($tenant, $qualitative['public_id']);

    expect($q->scaleType)->toBe('cualitativa')
        ->and([$q->minValue, $q->decimals, $q->passingMinValue])->toBe([null, null, null])
        ->and($q->isPassing(null, $q->values[0]->id))->toBeFalse()
        ->and($q->isPassing(null, $q->values[1]->id))->toBeTrue()
        // Un valor de otra escala no es evaluable en esta.
        ->and($q->isPassing(null, $m->values[0]->id))->toBeNull()
        ->and($q->isPassing('7'))->toBeNull();

    $n = $find($tenant, $numeric['public_id']);

    expect($n->values)->toBe([])
        ->and($n->isPassing('4.99'))->toBeFalse()
        ->and($n->isPassing('5.00'))->toBeTrue()
        ->and($n->isPassing('no'))->toBeNull()
        ->and(califDirectoryRead($tenant, fn () => app(GradingScaleDirectory::class)->findById($n->id))->publicId)->toBe($numeric['public_id'])
        ->and($find($other, $numeric['public_id']))->toBeNull()
        ->and(califDirectoryRead($other, fn () => app(GradingScaleDirectory::class)->findById($n->id)))->toBeNull();

    Scales::delete($tenant, $admin, $numeric['public_id'])->assertNoContent();

    expect($find($tenant, $numeric['public_id']))->toBeNull();
});

test('REQ-CALIF/funcional.md §7.3 INV-001: el resumen de asignatura lleva curso de etapa y etapa, y subjectsOfGroup da solo las que cursa el grupo, vivas y del centro', function (): void {
    [$tenant, $admin, $year] = Api::setup('dir-subjects');
    [$other] = Api::setup('dir-subjects-other');
    $tree = Api::tree($tenant, $admin, $year);
    $len = Tt::send($tenant, $admin, 'POST', '/subjects', ['course' => $tree['course'], 'code' => 'LEN', 'name_translations' => ['es-ES' => 'Lengua']])->assertCreated()->json('public_id');
    Tt::send($tenant, $admin, 'PUT', "/groups/{$tree['group']}/subjects", ['subjects' => [$tree['subject'], $len]])->assertOk();

    $course = Api::row($tenant, 'courses', $tree['course']);
    $groupId = (int) Api::row($tenant, 'groups', $tree['group'])->id;
    $subjects = fn (object $t): array => califDirectoryRead($t, fn () => app(SubjectDirectory::class)->subjectsOfGroup($groupId));

    expect(array_map(fn ($s): string => $s->publicId, $subjects($tenant)))->toBe([$tree['subject'], $len])
        ->and($subjects($tenant)[0]->courseId)->toBe((int) $course->id)
        ->and($subjects($tenant)[0]->educationLevelId)->toBe((int) $course->education_level_id)
        ->and($subjects($other))->toBe([]);

    Tt::send($tenant, $admin, 'PUT', "/groups/{$tree['group']}/subjects", ['subjects' => [$len]])->assertOk();

    expect(array_map(fn ($s): string => $s->publicId, $subjects($tenant)))->toBe([$len]);
});
