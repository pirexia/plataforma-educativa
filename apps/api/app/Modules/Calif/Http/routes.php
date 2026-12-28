<?php

// Rutas del módulo Calif (ADR-056 §3.5, generado por `php artisan make:module`).
// Requerido desde routes/api-v1.php, ya dentro del grupo
// prefix('v1')->middleware(['resolve-tenant', 'resolve-locale', ...]).
//
// Módulo NO esencial: toda ruta lleva la cadena autenticación ->
// module-enabled:calif -> permission:<código> (AR-07a, AR-07b, RMOD-009).
// `RequireAuthenticatedUser` va primero y no se usa el alias `auth`: Laravel lo
// ordena antes de `resolve-tenant` (500 real).

use App\Http\Middleware\RequireAuthenticatedUser;
use App\Modules\Calif\Http\Controllers\AcademicRecordController;
use App\Modules\Calif\Http\Controllers\CompetenciesController;
use App\Modules\Calif\Http\Controllers\CompetencyCatalogsController;
use App\Modules\Calif\Http\Controllers\CompetencyResultsController;
use App\Modules\Calif\Http\Controllers\CompetencyTemplatesController;
use App\Modules\Calif\Http\Controllers\ComponentsController;
use App\Modules\Calif\Http\Controllers\EvaluationPeriodsController;
use App\Modules\Calif\Http\Controllers\GradesController;
use App\Modules\Calif\Http\Controllers\GradingScaleAssignmentsController;
use App\Modules\Calif\Http\Controllers\GroupEvaluationsController;
use App\Modules\Calif\Http\Controllers\ReportCardRunsController;
use App\Modules\Calif\Http\Controllers\ReportCardsController;
use App\Modules\Calif\Http\Controllers\ReportCardSettingsController;
use App\Modules\Calif\Http\Controllers\ReportCardValidationsController;
use Illuminate\Support\Facades\Route;

Route::middleware([RequireAuthenticatedUser::class, 'module-enabled:calif'])->group(function (): void {
    // api.md §2 (1.16-a T3a). Sin `Idempotency-Key`: idempotencia natural (unicidad) en todas.
    Route::get('/evaluation-periods', [EvaluationPeriodsController::class, 'index'])->middleware('permission:configuracion_evaluacion.leer')->name('calif.evaluation-periods.index');
    Route::post('/evaluation-periods', [EvaluationPeriodsController::class, 'store'])->middleware('permission:configuracion_evaluacion.crear')->name('calif.evaluation-periods.store');
    Route::get('/evaluation-periods/{publicId}', [EvaluationPeriodsController::class, 'show'])->middleware('permission:configuracion_evaluacion.leer')->name('calif.evaluation-periods.show');
    Route::patch('/evaluation-periods/{publicId}', [EvaluationPeriodsController::class, 'update'])->middleware('permission:configuracion_evaluacion.actualizar')->name('calif.evaluation-periods.update');
    Route::delete('/evaluation-periods/{publicId}', [EvaluationPeriodsController::class, 'destroy'])->middleware('permission:configuracion_evaluacion.eliminar')->name('calif.evaluation-periods.destroy');
    Route::get('/grading-scale-assignments', [GradingScaleAssignmentsController::class, 'index'])->middleware('permission:configuracion_evaluacion.leer')->name('calif.grading-scale-assignments.index');
    Route::post('/grading-scale-assignments', [GradingScaleAssignmentsController::class, 'store'])->middleware('permission:configuracion_evaluacion.crear')->name('calif.grading-scale-assignments.store');
    Route::patch('/grading-scale-assignments/{publicId}', [GradingScaleAssignmentsController::class, 'update'])->middleware('permission:configuracion_evaluacion.actualizar')->name('calif.grading-scale-assignments.update');
    Route::delete('/grading-scale-assignments/{publicId}', [GradingScaleAssignmentsController::class, 'destroy'])->middleware('permission:configuracion_evaluacion.eliminar')->name('calif.grading-scale-assignments.destroy');
    Route::post('/evaluation-periods/{publicId}/group-evaluations', [GroupEvaluationsController::class, 'open'])->middleware('permission:evaluacion.crear')->name('calif.group-evaluations.open');
    Route::get('/group-evaluations', [GroupEvaluationsController::class, 'index'])->middleware('permission:evaluacion.leer')->name('calif.group-evaluations.index');
    Route::get('/group-evaluations/{publicId}', [GroupEvaluationsController::class, 'show'])->middleware('permission:evaluacion.leer')->name('calif.group-evaluations.show');
    Route::get('/group-evaluations/{publicId}/grades', [GradesController::class, 'grid'])->middleware('permission:calificacion.leer')->name('calif.grades.grid');
    Route::put('/group-evaluations/{publicId}/subjects/{subjectPublicId}/grades', [GradesController::class, 'update'])->middleware('permission:calificacion.actualizar')->name('calif.grades.update');
    Route::get('/grades/{publicId}', [GradesController::class, 'show'])->middleware('permission:calificacion.leer')->name('calif.grades.show');
    // api.md §3 (1.16-b T1): elementos ponderados. Sin `Idempotency-Key`: el `PUT` de conjunto es idempotente.
    Route::get('/group-evaluations/{publicId}/subjects/{subjectPublicId}/components', [ComponentsController::class, 'show'])->middleware('permission:calificacion.leer')->name('calif.components.show');
    Route::put('/group-evaluations/{publicId}/subjects/{subjectPublicId}/components', [ComponentsController::class, 'update'])->middleware('permission:calificacion.actualizar')->name('calif.components.update');
    Route::put('/group-evaluations/{publicId}/subjects/{subjectPublicId}/component-grades', [ComponentsController::class, 'updateGrades'])->middleware('permission:calificacion.actualizar')->name('calif.component-grades.update');
    // api.md §3 (1.16-b T2): transiciones de la evaluación de grupo. Sin `Idempotency-Key`: el reintento es `409` o inocuo.
    Route::post('/group-evaluations/{publicId}/closure', [GroupEvaluationsController::class, 'close'])->middleware('permission:evaluacion.aprobar')->name('calif.group-evaluations.close');
    Route::post('/group-evaluations/{publicId}/reopening', [GroupEvaluationsController::class, 'reopen'])->middleware('permission:evaluacion.aprobar')->name('calif.group-evaluations.reopen');
    Route::post('/group-evaluations/{publicId}/publication', [GroupEvaluationsController::class, 'publish'])->middleware('permission:evaluacion.publicar')->name('calif.group-evaluations.publish');
    Route::post('/evaluation-periods/{publicId}/publication', [GroupEvaluationsController::class, 'publishPeriod'])->middleware('permission:evaluacion.publicar')->name('calif.evaluation-periods.publish');
    Route::get('/group-evaluations/{publicId}/transitions', [GroupEvaluationsController::class, 'transitions'])->middleware('permission:evaluacion.leer')->name('calif.group-evaluations.transitions');
    // api.md §3 (1.16-b T3): historial académico; `publicId` es el de la ficha del alumno (`OPEN-CALIF-31`).
    Route::get('/students/{publicId}/academic-record', [AcademicRecordController::class, 'show'])->middleware('permission:calificacion.leer')->name('calif.academic-record.show');
    // api.md §4 (1.17-a): ajustes del boletín. Sin `Idempotency-Key`: el `PATCH` por fusión es idempotente.
    Route::get('/report-card-settings', [ReportCardSettingsController::class, 'show'])->middleware('permission:configuracion_evaluacion.leer')->name('calif.report-card-settings.show');
    Route::patch('/report-card-settings', [ReportCardSettingsController::class, 'update'])->middleware('permission:configuracion_evaluacion.actualizar')->name('calif.report-card-settings.update');
    // api.md §4 (1.17-a): emisiones y boletines. Sin `Idempotency-Key` en el `POST`: una emisión sin terminar da `409`.
    Route::post('/report-card-runs', [ReportCardRunsController::class, 'store'])->middleware('permission:boletin.crear')->name('calif.report-card-runs.store');
    Route::get('/report-card-runs', [ReportCardRunsController::class, 'index'])->middleware('permission:boletin.leer')->name('calif.report-card-runs.index');
    Route::get('/report-card-runs/{publicId}', [ReportCardRunsController::class, 'show'])->middleware('permission:boletin.leer')->name('calif.report-card-runs.show');
    Route::get('/report-cards', [ReportCardsController::class, 'index'])->middleware('permission:boletin.leer')->name('calif.report-cards.index');
    Route::get('/report-cards/{publicId}', [ReportCardsController::class, 'show'])->middleware('permission:boletin.leer')->name('calif.report-cards.show');
    Route::get('/report-cards/{publicId}/download', [ReportCardsController::class, 'download'])->middleware('permission:boletin.leer')->name('calif.report-cards.download');
    // boletines-1.17-b.md §6 (1.17-b1): validación. Sin `Idempotency-Key`: una por boletín y usuario.
    Route::post('/report-cards/{publicId}/validation', [ReportCardValidationsController::class, 'store'])->middleware('permission:boletin.firmar')->name('calif.report-card-validations.store');
    Route::post('/group-evaluations/{publicId}/report-card-validations', [ReportCardValidationsController::class, 'storeBatch'])->middleware('permission:boletin.firmar')->name('calif.report-card-validations.batch');
    // competencias-1.16-c.md §7 (1.16-c1): catálogo de competencias y plantillas. El catálogo usa
    // `configuracion_evaluacion` (§8). Sin `Idempotency-Key`: idempotencia natural.
    Route::get('/competency-templates', [CompetencyTemplatesController::class, 'index'])->middleware('permission:configuracion_evaluacion.leer')->name('calif.competency-templates.index');
    Route::get('/competency-catalogs', [CompetencyCatalogsController::class, 'index'])->middleware('permission:configuracion_evaluacion.leer')->name('calif.competency-catalogs.index');
    Route::post('/competency-catalogs', [CompetencyCatalogsController::class, 'store'])->middleware('permission:configuracion_evaluacion.crear')->name('calif.competency-catalogs.store');
    Route::get('/competency-catalogs/{publicId}', [CompetencyCatalogsController::class, 'show'])->middleware('permission:configuracion_evaluacion.leer')->name('calif.competency-catalogs.show');
    Route::patch('/competency-catalogs/{publicId}', [CompetencyCatalogsController::class, 'update'])->middleware('permission:configuracion_evaluacion.actualizar')->name('calif.competency-catalogs.update');
    Route::delete('/competency-catalogs/{publicId}', [CompetencyCatalogsController::class, 'destroy'])->middleware('permission:configuracion_evaluacion.eliminar')->name('calif.competency-catalogs.destroy');
    Route::post('/competency-catalogs/{publicId}/template-import', [CompetencyCatalogsController::class, 'import'])->middleware('permission:configuracion_evaluacion.crear')->name('calif.competency-catalogs.template-import');
    Route::post('/competency-catalogs/{publicId}/competencies', [CompetencyCatalogsController::class, 'storeCompetency'])->middleware('permission:configuracion_evaluacion.crear')->name('calif.competencies.store');
    Route::patch('/competencies/{publicId}', [CompetenciesController::class, 'update'])->middleware('permission:configuracion_evaluacion.actualizar')->name('calif.competencies.update');
    Route::delete('/competencies/{publicId}', [CompetenciesController::class, 'destroy'])->middleware('permission:configuracion_evaluacion.eliminar')->name('calif.competencies.destroy');
    Route::put('/competencies/{publicId}/descriptors', [CompetenciesController::class, 'descriptors'])->middleware('permission:configuracion_evaluacion.actualizar')->name('calif.competency-descriptors.update');
    // competencias-1.16-c.md §7 (1.16-c2): valoraciones por competencia. Sin `Idempotency-Key`: el `PUT` es idempotente.
    Route::get('/group-evaluations/{publicId}/competency-results', [CompetencyResultsController::class, 'grid'])->middleware('permission:evaluacion_competencias.leer')->name('calif.competency-results.grid');
    Route::put('/group-evaluations/{publicId}/competency-results', [CompetencyResultsController::class, 'update'])->middleware('permission:evaluacion_competencias.actualizar')->name('calif.competency-results.update');
});
