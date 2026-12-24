<?php

use App\Models\User;
use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Application\StudentService;
use App\Support\Api\ApiException;
use App\Support\Audit\AuditActor;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Support\Seed\AcademicCatalog;
use Tests\Support\Seed\DemoProfile;
use Tests\Support\Seed\StudentPlan;
use Tests\Support\Seed\SyntheticDocuments;

require_once __DIR__.'/../../Support/SeedTestHelpers.php';

/*
 * REQ-SEED 1.15b-b T2: bloques `inf` y `alumnado`. La generación completa es cara: un solo test la hace una vez.
 */

beforeEach(function (): void {
    DB::connection('pgsql')->rollBack(0);
    seedReset(0);
});

afterEach(function (): void {
    app(TenantContext::class)->leave();
    seedReset(0);
});

test('CA-SEED-010 RN-SEED-22 RN-SEED-29: el plan de alumnado es determinista y tiene repetidores, altas y bajas en todo el rango', function (): void {
    foreach (DemoProfile::cases() as $profile) {
        foreach ([300, 757, 1200] as $count) {
            $plan = StudentPlan::students($profile, $count, 5);
            $levels = array_keys(AcademicCatalog::levels($profile));
            $repeating = array_values(array_unique(array_column(array_filter($plan, fn (array $s): bool => $s['repeater']), 'level')));

            expect($plan)->toHaveCount($count)->and($plan)->toBe(StudentPlan::students($profile, $count, 5))
                ->and($repeating)->toEqualCanonicalizing(array_values(array_intersect($levels, ['PRI', 'ESO', 'BAC'])))
                ->and(array_filter($plan, fn (array $s): bool => $s['enrolled'] !== null))->not->toBe([])
                ->and(array_filter($plan, fn (array $s): bool => $s['withdrawn'] !== null))->not->toBe([])
                // Sin bajas en el primer ciclo, ni alta y baja en el mismo alumno.
                ->and(array_filter($plan, fn (array $s): bool => $s['withdrawn'] !== null && ($s['level'] === 'INF03' || $s['enrolled'] !== null)))->toBe([]);
        }
    }
});

/** Hasta `alumnado`: `familias` tiene su propio fichero y alargaría esta generación. */
const SEED_STUDENT_BLOCKS = 'centros,curso,personal,estructura,inf,alumnado';

test('CA-SEED-011 CA-SEED-012 CA-SEED-014 CA-SEED-019 CA-SEED-049 INV-001 INV-003: la generación completa deja el alumnado matriculado y el ratio 0-3 cumplido', function (): void {
    Mail::fake();
    $started = microtime(true);
    [$code, $output] = seedCommand(['--seed' => '4242', '--academic-year' => '2025', '--volume' => 'reduced', '--blocks' => SEED_STUDENT_BLOCKS, '--sync' => true]);
    fwrite(STDERR, sprintf("\n[seed] generación completa de los tres centros: %.1f s\n", microtime(true) - $started));

    // El verificador (`CA-SEED-012`) corre dentro del comando: código 0 significa que no hay incumplimientos.
    expect($output)->not->toContain('alumnado.')->not->toContain('inf.')->and($code)->toBe(0);
    Mail::assertNothingSent();
    Mail::assertNothingQueued();
    expect(DB::table('jobs')->count())->toBe(0);

    $platform = DB::connection('pgsql_platform');
    $totals = [];

    foreach ($platform->table('tenants')->get() as $tenant) {
        $of = fn (string $table) => $platform->table($table)->where("{$table}.tenant_id", $tenant->id);
        $students = (int) $platform->table('seed_run_tenants')->where('affected_tenant_id', $tenant->id)->value('student_count');
        $enrollments = $of('enrollments')->whereNull('enrollments.deleted_at');
        $totals[] = (clone $enrollments)->distinct()->count('student_id');

        expect((clone $enrollments)->distinct()->count('student_id'))->toBe($students)
            ->and((clone $enrollments)->where('status', 'baja')->count())->toBeGreaterThan(0)
            ->and((clone $enrollments)->where('enrolled_on', '>', '2025-09-01')->count())->toBeGreaterThan(0)
            // `CA-SEED-034`: cada matrícula deja su `created` con actor de consola.
            ->and($of('audit_logs')->where('auditable_type', 'alum_enrollment')->where('event', 'created')->where('actor_type', 'console')->count())->toBe($students);

        // `CA-SEED-019`: repetidores, uno por etapa con repetición como mínimo, un año por encima de su cohorte.
        $rows = $of('enrollments')->join('students as s', 's.id', '=', 'enrollments.student_id')->join('people as p', 'p.id', '=', 's.person_id')
            ->join('courses as c', 'c.id', '=', 'enrollments.course_id')->get(['c.code', 'p.birth_date', 'p.document_type', 'p.document_number', 'p.contact_phone']);
        $older = [];

        foreach ($rows as $row) {
            $extra = 2025 - (int) substr($row->birth_date, 0, 4) - AcademicCatalog::age($row->code);
            expect($extra)->toBeIn([0, 1])->and($row->document_type)->toBe('pasaporte')
                ->and($row->document_number)->toStartWith(SyntheticDocuments::PASSPORT_PREFIX)->and($row->contact_phone)->toBeNull();

            if ($extra === 1) {
                $older[$row->code[0]] = true;
            }
        }

        $expected = ['demo-concertado' => ['E', 'P'], 'demo-publico' => ['P'], 'demo-privado' => ['B', 'E', 'P']];
        expect(collect($older)->keys()->sort()->values()->all())->toBe($expected[$tenant->slug]);

        $omitted = $platform->table('seed_run_blocks')->where('tenant_id', $tenant->id)->where('block_code', 'inf')->value('status');
        expect($omitted)->toBe($tenant->slug === 'demo-concertado' ? 'completado' : 'omitido')
            ->and($of('infant_ratio_rules')->count())->toBe($tenant->slug === 'demo-concertado' ? 3 : 0);
    }

    expect(array_unique($totals))->toHaveCount(3)->and(min($totals))->toBeGreaterThanOrEqual(300)->and(max($totals))->toBeLessThanOrEqual(450);

    // `CA-SEED-049`: ningún grupo 0-3 supera su regla, hay uno lleno y uno más recibe el `409` de `inf`.
    $tenant = Tenant::findBySlug('demo-concertado');

    app(TenantContext::class)->runFor($tenant->id, function () use ($tenant, $platform): void {
        $groups = DB::table('infant_groups as i')
            ->join('infant_ratio_rules as r', fn ($join) => $join->on('r.age_band', '=', 'i.age_band')->on('r.tenant_id', '=', 'i.tenant_id'))
            ->join('groups as g', 'g.id', '=', 'i.group_id')
            ->join('courses as c', 'c.id', '=', 'g.course_id')
            ->join('academic_years as y', 'y.id', '=', 'i.academic_year_id')
            ->where('i.tenant_id', $tenant->id)->orderBy('g.code')
            ->get(['i.group_id', 'r.max_students_per_group as max', 'r.legal_reference', 'g.public_id as group', 'c.public_id as course', 'y.public_id as year']);
        $occupancy = fn (object $g): int => DB::table('enrollments')->where('tenant_id', $tenant->id)->where('group_id', $g->group_id)->where('status', 'activa')->count();
        $full = $groups->first(fn (object $g): bool => $occupancy($g) === (int) $g->max);

        expect($groups)->not->toBeEmpty()->and($full)->not->toBeNull()
            ->and($groups->every(fn (object $g): bool => $occupancy($g) <= (int) $g->max))->toBeTrue()
            ->and($groups->first()->legal_reference)->toContain('FICTICIA');

        expect($platform->table('infant_ratio_rules')->where('tenant_id', $tenant->id)->orderBy('age_band')->pluck('max_students_per_group', 'age_band')->all())
            ->toBe(['0-1' => 8, '1-2' => 12, '2-3' => 16]);

        $actor = User::query()->where('email', DemoProfile::Concertado->adminEmail())->firstOrFail();

        AuditActor::actingAs('console', function () use ($actor, $full): void {
            $student = app(StudentService::class)->create([
                'given_name' => 'Ana', 'family_name_1' => 'Arias', 'family_name_2' => null, 'birth_date' => '2025-03-01',
                'document_type' => 'pasaporte', 'document_number' => SyntheticDocuments::passport('Z', 1), 'locale' => null,
            ], null);

            try {
                app(EnrollmentService::class)->create($actor, [
                    'student' => $student->public_id, 'academic_year' => $full->year, 'course' => $full->course,
                    'group' => $full->group, 'enrolled_on' => '2025-09-01',
                ]);
                $this->fail('El veto de ratio no actuó.');
            } catch (ApiException $exception) {
                expect($exception->status)->toBe(409)->and(json_encode($exception->errors))->toContain('inf.conflict.ratio_exceeded');
            }
        });
    });

    // `RN-SEED-23`: la misma semilla vuelve a dar las mismas huellas de los bloques nuevos.
    $fingerprints = fn (): array => $platform->table('seed_run_blocks as b')->join('tenants as t', 't.id', '=', 'b.tenant_id')
        ->where('t.slug', 'demo-concertado')->whereIn('b.block_code', ['inf', 'alumnado'])->orderBy('b.block_code')->pluck('b.block_fingerprint')->all();
    $first = $fingerprints();
    seedReset(0);

    expect(seedCommand(['--seed' => '4242', '--academic-year' => '2025', '--profiles' => 'demo-concertado', '--blocks' => SEED_STUDENT_BLOCKS, '--sync' => true])[0])->toBe(0)
        ->and($fingerprints())->toBe($first)->and($first)->toHaveCount(2);
});
