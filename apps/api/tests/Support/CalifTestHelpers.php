<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Calif\Domain\Models\Competency;
use App\Modules\Calif\Domain\Models\CompetencyCatalog;
use App\Modules\Calif\Domain\Models\CompetencyDescriptor;
use App\Modules\Calif\Domain\Models\ComponentGrade;
use App\Modules\Calif\Domain\Models\EvaluationPeriod;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GradingComponent;
use App\Modules\Calif\Domain\Models\GradingScaleAssignment;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Support\Authorization\PermissionResolver;
use App\Support\Authorization\ScopedQuery;
use Closure;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadApiHelpers as Api;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumEnrollmentHelpers as En;

/**
 * REQ-CALIF-001 (1.16-a T2): centro de prueba de `calif` (datos ficticios, `REQ-SEED-005`): grupos 2A (`group`) y 2B
 * (`groupB`), asignaturas MAT y LEN en 2A y MAT en 2B, tres matrículas (alumnos 0 y 1 en 2A, el 2 en 2B), docentes P (MAT
 * en 2A), Q (LEN en 2A) y R (MAT en 2B), una escala numérica asignada a la etapa, un período de evaluación `final` y una
 * evaluación de grupo por grupo. Las filas de `calif` se crean por el modelo: los servicios son de T3.
 */
final class CalifTestHelpers
{
    /**
     * @return array<string, mixed>
     */
    public static function world(string $slug): array
    {
        $s = En::scenario($slug);
        resetSessionState();
        contractModule($s['tenant'], 'calif');

        $post = function (string $path, array $body) use ($s): string {
            return Tt::send($s['tenant'], $s['admin'], 'POST', $path, $body)->assertCreated()->json('public_id');
        };

        $len = $post('/subjects', ['course' => $s['api']['course'], 'code' => 'LEN', 'name_translations' => ['es-ES' => 'Lengua']]);
        Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['api']['group']}/subjects", ['subjects' => [$s['api']['subject'], $len]])->assertOk();
        Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['groupB']}/subjects", ['subjects' => [$s['api']['subject']]])->assertOk();
        $scale = $post('/grading-scales', Scales::numeric($s['year']->public_id));

        $users = [];

        foreach (['p', 'q', 'r'] as $local) {
            $users[$local] = Api::userWithScopes($s['tenant'], $s['admin'], $local, ['calificacion.leer' => 'clase', 'calificacion.actualizar' => 'clase']);
        }

        Tt::postAssignment($s['tenant'], $s['admin'], $users['p'], $s['api']['group'], $s['api']['subject'])->assertCreated();
        Tt::postAssignment($s['tenant'], $s['admin'], $users['q'], $s['api']['group'], $len)->assertCreated();
        Tt::postAssignment($s['tenant'], $s['admin'], $users['r'], $s['groupB'], $s['api']['subject'])->assertCreated();

        $enrollments = [];

        foreach ([0 => [], 1 => [], 2 => ['group' => $s['groupB']]] as $student => $overrides) {
            $enrollments[] = (int) self::as($s, fn () => app(EnrollmentService::class)->create($s['admin'], En::body($s, $student, $overrides)))->id;
        }

        $id = fn (string $table, string $publicId): int => (int) Api::row($s['tenant'], $table, $publicId)->id;

        $s += [
            'users' => $users,
            'enrollments' => $enrollments,
            'len' => $len,
            'scale' => $scale,
            'ids' => [
                'level' => $id('education_levels', $s['api']['level']),
                'groupA' => $id('groups', $s['api']['group']),
                'groupB' => $id('groups', $s['groupB']),
                'mat' => $id('subjects', $s['api']['subject']),
                'len' => $id('subjects', $len),
                'scale' => $id('grading_scales', $scale),
            ],
        ];

        [$s['assignment'], $s['period'], $s['evaluations']] = self::as($s, function () use ($s): array {
            $year = $s['year']->id;
            $assignment = GradingScaleAssignment::create(['academic_year_id' => $year, 'education_level_id' => $s['ids']['level'], 'subject_id' => null, 'grading_scale_id' => $s['ids']['scale']]);
            $period = self::period($s, ['kind' => 'final']);
            $evaluations = [];

            foreach (['A' => 'groupA', 'B' => 'groupB'] as $key => $group) {
                $evaluations[$key] = GroupEvaluation::create(['academic_year_id' => $year, 'evaluation_period_id' => $period->id, 'group_id' => $s['ids'][$group]]);
            }

            return [$assignment, $period, $evaluations];
        });

        return $s;
    }

    /** @param  array<string, mixed>  $overrides */
    public static function period(array $s, array $overrides = []): EvaluationPeriod
    {
        return EvaluationPeriod::create($overrides + [
            'academic_year_id' => $s['year']->id,
            'education_level_id' => $s['ids']['level'],
            'kind' => 'final',
            'academic_period_id' => null,
            'name_translations' => ['es-ES' => 'Evaluación final'],
            'position' => 1,
        ]);
    }

    /** Ejecuta `$fn` como el administrador del centro (o `$actor`), con el centro en curso. */
    public static function as(array $s, Closure $fn, ?User $actor = null): mixed
    {
        return En::as($s['tenant'], $actor ?? $s['admin'], $fn);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function gradeBody(array $s, string $evaluation, int $enrollment, string $subject, array $overrides = []): array
    {
        return $overrides + [
            'academic_year_id' => $s['year']->id,
            'group_evaluation_id' => $s['evaluations'][$evaluation]->id,
            'enrollment_id' => $enrollment,
            'subject_id' => $s['ids'][$subject],
            'grading_scale_id' => $s['ids']['scale'],
            'numeric_value' => '7.50',
        ];
    }

    /** @param  array<string, mixed>  $overrides */
    public static function grade(array $s, string $evaluation, int $enrollment, string $subject, array $overrides = []): Grade
    {
        return self::as($s, fn (): Grade => Grade::create(self::gradeBody($s, $evaluation, $enrollment, $subject, $overrides)));
    }

    /** Un elemento de peso 100 en la clase y, con `$enrollment`, su nota. */
    public static function component(array $s, string $evaluation, string $subject, ?int $enrollment = null): GradingComponent
    {
        return self::as($s, function () use ($s, $evaluation, $subject, $enrollment): GradingComponent {
            $component = GradingComponent::create([
                'academic_year_id' => $s['year']->id,
                'group_evaluation_id' => $s['evaluations'][$evaluation]->id,
                'subject_id' => $s['ids'][$subject],
                'name' => 'Examen de prueba',
                'weight' => 100,
                'position' => 1,
                'grading_scale_id' => $s['ids']['scale'],
            ]);

            if ($enrollment !== null) {
                ComponentGrade::create(['academic_year_id' => $s['year']->id, 'grading_component_id' => $component->id, 'enrollment_id' => $enrollment, 'numeric_value' => '6.00']);
            }

            return $component;
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function transitionBody(array $s, string $kind, array $overrides = []): array
    {
        return $overrides + [
            'academic_year_id' => $s['year']->id,
            'group_evaluation_id' => $s['evaluations']['A']->id,
            'kind' => $kind,
            'occurred_at' => now(),
            'actor_id' => $s['admin']->id,
        ];
    }

    /**
     * Las cuatro notas de prueba: MAT y LEN del alumno 0 y MAT del 1 (2A), y MAT del 2 (2B).
     *
     * @return array<string, Grade>
     */
    public static function grades(array $s): array
    {
        [$e0, $e1, $e2] = $s['enrollments'];

        return [
            'e0mat' => self::grade($s, 'A', $e0, 'mat'),
            'e0len' => self::grade($s, 'A', $e0, 'len'),
            'e1mat' => self::grade($s, 'A', $e1, 'mat'),
            'e2mat' => self::grade($s, 'B', $e2, 'mat'),
        ];
    }

    /**
     * `public_id` de las filas de `$model` que `$user` alcanza con el permiso, por el camino que seguirá el servicio
     * (`PermissionResolver::decide` y `ScopedQuery`).
     *
     * @param  class-string  $model
     * @return list<string>
     */
    public static function visible(array $s, User $user, string $model, string $permission = 'calificacion.leer'): array
    {
        [$resource] = explode('.', $permission);

        return self::as($s, fn (): array => app(ScopedQuery::class)
            ->constrain($model::query(), $resource, app(PermissionResolver::class)->decide($user, $permission), $user)
            ->orderBy('id')->pluck('public_id')->all(), $user);
    }

    /**
     * REQ-CALIF-001 (1.16-a T3a): centro para los endpoints de configuración: etapa, curso, grupos A y B de 1ESO y A2 de
     * 2ESO (la misma etapa), una escala numérica y dos períodos lectivos trimestrales. Sin filas de `calif`.
     *
     * @return array<string, mixed>
     */
    public static function config(string $slug): array
    {
        $s = En::scenario($slug);
        resetSessionState();
        contractModule($s['tenant'], 'calif');

        $post = function (string $path, array $body) use ($s): string {
            return Tt::send($s['tenant'], $s['admin'], 'POST', $path, $body)->assertCreated()->json('public_id');
        };

        $period = fn (string $name, string $from, string $to): string => $post('/academic-periods', [
            'education_level' => $s['api']['level'], 'period_type' => 'trimestre', 'name_translations' => ['es-ES' => $name], 'starts_on' => $from, 'ends_on' => $to,
        ]);

        $s['scale'] = $post('/grading-scales', Scales::numeric($s['year']->public_id));
        $s['t1'] = $period('Primer trimestre', '2026-09-08', '2026-12-18');
        $s['t2'] = $period('Segundo trimestre', '2027-01-11', '2027-03-26');

        return $s;
    }

    /** Petición a la API del centro como el administrador (o `$user`). */
    public static function send(array $s, string $method, string $path, array $body = [], ?User $user = null): TestResponse
    {
        return Tt::send($s['tenant'], $user ?? $s['admin'], $method, $path, $body);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function periodBody(array $s, array $overrides = []): array
    {
        return $overrides + ['education_level' => $s['api']['level'], 'kind' => 'final', 'name_translations' => ['es-ES' => 'Final']];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function assignmentBody(array $s, array $overrides = []): array
    {
        return $overrides + ['education_level' => $s['api']['level'], 'grading_scale' => $s['scale']];
    }

    /**
     * REQ-CALIF-001 (1.16-c1): un catálogo de competencias con una competencia y un descriptor. El centro es el de `world()`.
     *
     * @return array{catalog: CompetencyCatalog, competency: Competency, descriptor: CompetencyDescriptor}
     */
    public static function competencies(array $s, ?int $scaleId = null): array
    {
        return self::as($s, function () use ($s, $scaleId): array {
            $year = $s['year']->id;
            $catalog = CompetencyCatalog::create(['academic_year_id' => $year, 'education_level_id' => $s['ids']['level'], 'grading_scale_id' => $scaleId]);
            $competency = Competency::create(['academic_year_id' => $year, 'competency_catalog_id' => $catalog->id, 'code' => 'CCL', 'name_translations' => ['es-ES' => 'Competencia de prueba'], 'position' => 1]);
            $descriptor = CompetencyDescriptor::create(['academic_year_id' => $year, 'competency_id' => $competency->id, 'code' => 'CCL1', 'description_translations' => ['es-ES' => 'Descriptor de prueba'], 'position' => 1]);

            return compact('catalog', 'competency', 'descriptor');
        });
    }
}
