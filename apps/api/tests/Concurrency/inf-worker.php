<?php

/**
 * Proceso hijo de `tests/Concurrency/InfConcurrencyTest.php` (REQ-INF, 1.18-a1; CA-INF-009, -017). No es un test: arranca la
 * aplicación en su propio proceso y conexión, ejecuta UNA operación con el mismo servicio que la API e imprime una línea
 * JSON.
 *
 * Uso: php inf-worker.php <tenantId> <actorPublicId> <operación> <argumento…>
 *   mark <academicYearPublicId> <levelPublicId>
 *   delete-level <levelPublicId>
 *   enroll <studentPublicId> <academicYearPublicId> <coursePublicId> <groupPublicId>
 *   cancel-exception <exceptionPublicId>
 *   entry <enrollmentPublicId> <date>
 *   annul <enrollmentPublicId>
 *   delete-log <dailyLogPublicId>
 *   bulk <groupPublicId> <date>
 *   plan <enrollmentPublicId> <date>
 *   plan-evolution <dayPublicId>
 *   plan-days <planPublicId> <date>
 *   report <enrollmentPublicId> <periodPublicId>
 *   submit-report <reportPublicId>
 *   publish-report <reportPublicId>
 *   indicator-text <indicatorPublicId>
 */

use App\Models\User;
use App\Modules\Acad\Application\EducationLevelService;
use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Inf\Application\AdaptationPlanService;
use App\Modules\Inf\Application\DailyLogService;
use App\Modules\Inf\Application\DevelopmentIndicatorService;
use App\Modules\Inf\Application\DevelopmentReportService;
use App\Modules\Inf\Application\InfantCycleLevelService;
use App\Modules\Inf\Application\InfantRatioExceptionService;
use App\Support\Api\ApiException;
use App\Support\Authorization\PermissionResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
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
    fwrite(STDERR, "inf-worker.php aborta: entorno «{$app->environment()}» y base «{$database}», se esperaba «testing» y «plataforma_test».\n");
    exit(2);
}

$result = app(TenantContext::class)->runFor((int) $tenantId, function () use ($actorPublicId, $operation, $args): array {
    $actor = User::query()->where('public_id', $actorPublicId)->firstOrFail();
    Auth::setUser($actor);

    try {
        match ($operation) {
            'mark' => app(InfantCycleLevelService::class)->create(['academic_year' => $args[0], 'education_level' => $args[1], 'age_cutoff_date' => '2026-12-31'], $actor),
            'delete-level' => app(EducationLevelService::class)->delete($args[0], $actor),
            'cancel-exception' => app(InfantRatioExceptionService::class)->cancel($args[0], 'Motivo ficticio', $actor),
            'annul' => app(EnrollmentService::class)->annul($actor, $args[0]),
            'entry' => app(DailyLogService::class)->addEntry(
                ['enrollment' => $args[0], 'date' => $args[1], 'client_ref' => null, 'fields' => ['kind' => 'higiene', 'hygiene_kind' => 'panal', 'occurred_at' => null, 'detail' => null]],
                $actor,
                app(PermissionResolver::class)->decide($actor, 'agenda_infantil.crear'),
            ),
            'delete-log' => app(DailyLogService::class)->delete($args[0], $actor, app(PermissionResolver::class)->decide($actor, 'agenda_infantil.eliminar')),
            'bulk' => app(DailyLogService::class)->bulk(
                ['group' => $args[0], 'date' => $args[1], 'excluded' => [], 'entries' => [['kind' => 'higiene', 'hygiene_kind' => 'panal', 'occurred_at' => null, 'detail' => null]]],
                $actor,
                app(PermissionResolver::class)->decide($actor, 'agenda_infantil.crear'),
            ),
            'plan' => app(AdaptationPlanService::class)->create(
                ['enrollment' => $args[0], 'notes' => null, 'days' => [['date' => $args[1], 'planned_entry' => '09:00', 'planned_exit' => '11:00']]],
                $actor,
                app(PermissionResolver::class)->decide($actor, 'adaptacion_infantil.crear'),
            ),
            'plan-evolution' => app(AdaptationPlanService::class)->recordEvolution($args[0], ['evolution' => 'Ficticia'], $actor, app(PermissionResolver::class)->decide($actor, 'adaptacion_infantil.actualizar')),
            'plan-days' => app(AdaptationPlanService::class)->update(
                $args[0],
                ['days' => [['date' => $args[1], 'planned_entry' => '09:00', 'planned_exit' => '11:00']]],
                $actor,
                app(PermissionResolver::class)->decide($actor, 'adaptacion_infantil.actualizar'),
            ),
            'report' => app(DevelopmentReportService::class)->create(['enrollment' => $args[0], 'kind' => 'periodo', 'period' => $args[1]], $actor, app(PermissionResolver::class)->decide($actor, 'informe_desarrollo.crear')),
            'submit-report' => app(DevelopmentReportService::class)->submit($args[0], $actor, app(PermissionResolver::class)->decide($actor, 'informe_desarrollo.actualizar')),
            'publish-report' => app(DevelopmentReportService::class)->publish($args[0], $actor, app(PermissionResolver::class)->decide($actor, 'informe_desarrollo.publicar')),
            'indicator-text' => app(DevelopmentIndicatorService::class)->update($args[0], ['text' => ['es-ES' => 'Texto ficticio nuevo']], $actor, app(PermissionResolver::class)->decide($actor, 'informe_desarrollo.actualizar')),
            'enroll' => app(EnrollmentService::class)->create($actor, ['student' => $args[0], 'academic_year' => $args[1], 'course' => $args[2], 'group' => $args[3], 'enrolled_on' => '2026-09-10']),
        };

        return ['outcome' => 'ok'];
    } catch (ApiException $e) {
        $first = array_values($e->errors)[0][0]['code'] ?? null;

        return ['outcome' => 'api_error', 'status' => $e->status, 'code' => $first];
    } catch (ModelNotFoundException) {
        return ['outcome' => 'api_error', 'status' => 404, 'code' => null];
    }
});

echo json_encode($result), "\n";
