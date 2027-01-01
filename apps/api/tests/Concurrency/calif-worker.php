<?php

/**
 * Proceso hijo de `tests/Concurrency/CalifConcurrencyTest.php` (REQ-CALIF, 1.16-a y 1.16-b; CA-CALIF-003, -036). No es un test: arranca
 * la aplicación en su propio proceso y conexión, ejecuta UNA operación con el mismo servicio que la API e imprime una
 * línea JSON.
 *
 * Uso: php calif-worker.php <tenantId> <actorPublicId> <operación> <argumento…>
 *   create-period <levelPublicId> <academicPeriodPublicId>
 *   delete-academic-period <academicPeriodPublicId>
 *   create-catalog <levelPublicId>
 *   put-grades <groupEvaluationPublicId> <subjectPublicId> <value> <enrollmentPublicId…>
 *   put-component-grades <groupEvaluationPublicId> <subjectPublicId> <componentPublicId> <value> <enrollmentPublicId>
 *   close <groupEvaluationPublicId>   (con `confirm_missing`)
 *   put-competencies <groupEvaluationPublicId> <enrollmentPublicId> <competencyPublicId> <scaleValuePublicId>
 *   annul-enrollment <enrollmentPublicId>
 *   remove-subjects <groupPublicId>
 *   validate-card <reportCardPublicId>   (sesión abierta con contraseña)
 *   generate-card <reportCardId>   (trabajo de generación, con el PDF falso)
 */

use App\Models\User;
use App\Modules\Acad\Application\AcademicPeriodService;
use App\Modules\Acad\Application\GroupSubjectsService;
use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Auth\Domain\LoginMethod;
use App\Modules\Auth\Domain\SessionLoginMethod;
use App\Modules\Calif\Application\CompetencyCatalogService;
use App\Modules\Calif\Application\CompetencyResultService;
use App\Modules\Calif\Application\ComponentService;
use App\Modules\Calif\Application\EvaluationPeriodService;
use App\Modules\Calif\Application\GradeService;
use App\Modules\Calif\Application\GroupEvaluationTransitionService;
use App\Modules\Calif\Application\ReportCardGenerator;
use App\Modules\Calif\Application\ReportCardValidationService;
use App\Support\Api\ApiException;
use App\Support\Authorization\PermissionResolver;
use App\Support\Pdf\FakePdfRenderer;
use App\Support\Pdf\PdfRenderer;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

[, $tenantId, $actorPublicId, $operation] = $argv;
$args = array_slice($argv, 4);

foreach ($_ENV as $key => $value) {
    $_SERVER[$key] = $value;
}

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Escribe de verdad: solo contra la base de test.
$database = DB::connection()->selectOne('select current_database() as name')->name;

if (! $app->environment('testing') || $database !== 'plataforma_test') {
    fwrite(STDERR, "calif-worker.php aborta: entorno «{$app->environment()}» y base «{$database}», se esperaba «testing» y «plataforma_test».\n");
    exit(2);
}

$result = app(TenantContext::class)->runFor((int) $tenantId, function () use ($actorPublicId, $operation, $args): array {
    $actor = User::query()->where('public_id', $actorPublicId)->firstOrFail();
    Auth::setUser($actor);

    try {
        match ($operation) {
            'create-period' => app(EvaluationPeriodService::class)->create([
                'education_level' => $args[0],
                'kind' => 'parcial',
                'academic_period' => $args[1],
                'name_translations' => ['es-ES' => 'Primera'],
                'position' => null,
            ], $actor),
            'create-catalog' => app(CompetencyCatalogService::class)->create(['education_level' => $args[0], 'grading_scale' => null], $actor),
            'delete-academic-period' => app(AcademicPeriodService::class)->delete($args[0], $actor),
            'validate-card' => (static function () use ($args, $actor): void {
                // Sin petición no hay sesión: la vía de acceso se fija aquí.
                app()->instance(SessionLoginMethod::class, new class implements SessionLoginMethod
                {
                    public function current(): ?LoginMethod
                    {
                        return LoginMethod::Local;
                    }
                });
                $decision = app(PermissionResolver::class)->decide($actor, 'boletin.firmar');
                app(ReportCardValidationService::class)->validate($args[0], $actor, $decision, ['ip' => null, 'user_agent' => null]);
            })(),
            'generate-card' => (static function () use ($args): void {
                app()->instance(PdfRenderer::class, new FakePdfRenderer);
                app(ReportCardGenerator::class)->generate((int) $args[0]);
            })(),
            'annul-enrollment' => app(EnrollmentService::class)->annul($actor, $args[0]),
            'remove-subjects' => app(GroupSubjectsService::class)->replace($args[0], [], $actor),
            'put-competencies' => (static function () use ($args, $actor): void {
                $decision = app(PermissionResolver::class)->decide($actor, 'evaluacion_competencias.actualizar');
                $service = app(CompetencyResultService::class);
                $service->write($service->writable($args[0], $actor, $decision), [['enrollment' => $args[1], 'competency' => $args[2], 'scale_value' => $args[3]]], $actor, $decision);
            })(),
            'put-grades' => (static function () use ($args, $actor): void {
                $decision = app(PermissionResolver::class)->decide($actor, 'calificacion.actualizar');
                $service = app(GradeService::class);
                $service->write(
                    $service->writableClass($args[0], $args[1], $actor, $decision),
                    array_map(static fn (string $id): array => ['enrollment' => $id, 'value' => $args[2]], array_slice($args, 3)),
                    $actor,
                    $decision,
                );
            })(),
            'put-component-grades' => (static function () use ($args, $actor): void {
                $decision = app(PermissionResolver::class)->decide($actor, 'calificacion.actualizar');
                app(ComponentService::class)->writeGrades(
                    app(GradeService::class)->writableClass($args[0], $args[1], $actor, $decision),
                    [['component' => $args[2], 'enrollment' => $args[4], 'value' => $args[3]]],
                    $actor,
                    $decision,
                );
            })(),
            'close' => (static function () use ($args, $actor): void {
                $service = app(GroupEvaluationTransitionService::class);
                $decision = app(PermissionResolver::class)->decide($actor, 'evaluacion.aprobar');
                $service->close($service->actionable($args[0], $actor, $decision), true, $actor);
            })(),
        };

        return ['outcome' => 'ok'];
    } catch (ApiException $e) {
        $first = array_values($e->errors)[0][0]['code'] ?? null;

        return ['outcome' => 'api_error', 'status' => $e->status, 'code' => $first];
    }
});

echo json_encode($result), "\n";
