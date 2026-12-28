<?php

// Rutas del módulo Inf (ADR-056 §3.5, generado por `php artisan make:module`).
// Requerido desde routes/api-v1.php, ya dentro del grupo
// prefix('v1')->middleware(['resolve-tenant', 'resolve-locale', ...]).
//
// Módulo NO esencial: toda ruta lleva la cadena autenticación ->
// module-enabled:inf -> permission:<código> (AR-07a, AR-07b, RMOD-009).
// `RequireAuthenticatedUser` va primero y no se usa el alias `auth`: Laravel lo
// ordena antes de `resolve-tenant` (500 real).

use App\Http\Middleware\RequireAuthenticatedUser;
use App\Modules\Inf\Http\Controllers\InfantAdaptationPlansController;
use App\Modules\Inf\Http\Controllers\InfantCycleAuthorizationsController;
use App\Modules\Inf\Http\Controllers\InfantCycleLevelsController;
use App\Modules\Inf\Http\Controllers\InfantDailyLogsController;
use App\Modules\Inf\Http\Controllers\InfantDevelopmentIndicatorsController;
use App\Modules\Inf\Http\Controllers\InfantDevelopmentReportsController;
use App\Modules\Inf\Http\Controllers\InfantGroupsController;
use App\Modules\Inf\Http\Controllers\InfantRatioExceptionsController;
use App\Modules\Inf\Http\Controllers\InfantRatioRecordsController;
use App\Modules\Inf\Http\Controllers\InfantRatioRulesController;
use App\Modules\Inf\Http\Controllers\InfantRatioStatusController;
use Illuminate\Support\Facades\Route;

Route::middleware([RequireAuthenticatedUser::class, 'module-enabled:inf'])->group(function (): void {
    // REQ-INF/api.md §1 (1.18-a1). Sin `Idempotency-Key`: idempotencia natural (unicidad) en todas.
    Route::get('/infant-cycle-levels', [InfantCycleLevelsController::class, 'index'])->middleware('permission:ciclo_infantil.leer')->name('inf.cycle-levels.index');
    Route::post('/infant-cycle-levels', [InfantCycleLevelsController::class, 'store'])->middleware('permission:ciclo_infantil.actualizar')->name('inf.cycle-levels.store');
    Route::get('/infant-cycle-levels/{publicId}', [InfantCycleLevelsController::class, 'show'])->middleware('permission:ciclo_infantil.leer')->name('inf.cycle-levels.show');
    Route::patch('/infant-cycle-levels/{publicId}', [InfantCycleLevelsController::class, 'update'])->middleware('permission:ciclo_infantil.actualizar')->name('inf.cycle-levels.update');
    Route::delete('/infant-cycle-levels/{publicId}', [InfantCycleLevelsController::class, 'destroy'])->middleware('permission:ciclo_infantil.actualizar')->name('inf.cycle-levels.destroy');
    Route::get('/infant-groups', [InfantGroupsController::class, 'index'])->middleware('permission:ciclo_infantil.leer')->name('inf.groups.index');
    Route::post('/infant-groups', [InfantGroupsController::class, 'store'])->middleware('permission:ciclo_infantil.actualizar')->name('inf.groups.store');
    Route::patch('/infant-groups/{publicId}', [InfantGroupsController::class, 'update'])->middleware('permission:ciclo_infantil.actualizar')->name('inf.groups.update');
    Route::delete('/infant-groups/{publicId}', [InfantGroupsController::class, 'destroy'])->middleware('permission:ciclo_infantil.actualizar')->name('inf.groups.destroy');
    Route::get('/infant-ratio-rules', [InfantRatioRulesController::class, 'index'])->middleware('permission:ciclo_infantil.leer')->name('inf.ratio-rules.index');
    Route::post('/infant-ratio-rules', [InfantRatioRulesController::class, 'store'])->middleware('permission:ciclo_infantil.actualizar')->name('inf.ratio-rules.store');
    Route::patch('/infant-ratio-rules/{publicId}', [InfantRatioRulesController::class, 'update'])->middleware('permission:ciclo_infantil.actualizar')->name('inf.ratio-rules.update');
    Route::delete('/infant-ratio-rules/{publicId}', [InfantRatioRulesController::class, 'destroy'])->middleware('permission:ciclo_infantil.actualizar')->name('inf.ratio-rules.destroy');
    Route::get('/infant-ratio-status', InfantRatioStatusController::class)->middleware('permission:ciclo_infantil.leer')->name('inf.ratio-status.show');

    // REQ-INF/api.md §1.5 (1.18-a2): excepciones de ratio, solo anexar. La concesión crea una plaza sin unicidad natural y
    // exige `Idempotency-Key` (tras `permission:`); la anulación no.
    Route::get('/infant-ratio-exceptions', [InfantRatioExceptionsController::class, 'index'])->middleware('permission:ciclo_infantil.leer')->name('inf.ratio-exceptions.index');
    Route::post('/infant-ratio-exceptions', [InfantRatioExceptionsController::class, 'store'])->middleware(['permission:ciclo_infantil.aprobar', 'idempotent:inf.ratio-exceptions.store'])->name('inf.ratio-exceptions.store');
    Route::get('/infant-ratio-exceptions/{publicId}', [InfantRatioExceptionsController::class, 'show'])->middleware('permission:ciclo_infantil.leer')->name('inf.ratio-exceptions.show');
    Route::post('/infant-ratio-exceptions/{publicId}/cancellation', [InfantRatioExceptionsController::class, 'cancel'])->middleware('permission:ciclo_infantil.aprobar')->name('inf.ratio-exceptions.cancel');

    // REQ-INF/api.md §1.6 (1.18-a2): registro diario de ratio; lo escribe solo la tarea diaria.
    Route::get('/infant-ratio-records', [InfantRatioRecordsController::class, 'index'])->middleware('permission:ciclo_infantil.leer')->name('inf.ratio-records.index');

    // REQ-INF/api.md §1.7 (1.18-a2): autorización administrativa. Sin curso académico.
    Route::get('/infant-cycle-authorizations', [InfantCycleAuthorizationsController::class, 'index'])->middleware('permission:ciclo_infantil.leer')->name('inf.cycle-authorizations.index');
    Route::post('/infant-cycle-authorizations', [InfantCycleAuthorizationsController::class, 'store'])->middleware('permission:ciclo_infantil.actualizar')->name('inf.cycle-authorizations.store');
    Route::get('/infant-cycle-authorizations/{publicId}', [InfantCycleAuthorizationsController::class, 'show'])->middleware('permission:ciclo_infantil.leer')->name('inf.cycle-authorizations.show');
    Route::patch('/infant-cycle-authorizations/{publicId}', [InfantCycleAuthorizationsController::class, 'update'])->middleware('permission:ciclo_infantil.actualizar')->name('inf.cycle-authorizations.update');
    Route::delete('/infant-cycle-authorizations/{publicId}', [InfantCycleAuthorizationsController::class, 'destroy'])->middleware('permission:ciclo_infantil.actualizar')->name('inf.cycle-authorizations.destroy');

    // REQ-INF/api.md §2 (1.18-b): parte diario; el detalle y el histórico los lee también la familia (ámbito `unidad_familiar`).
    // El masivo exige `Idempotency-Key` (tras `permission:`, que deja la decisión que usa el reproductor).
    Route::get('/infant-daily-logs/day', [InfantDailyLogsController::class, 'day'])->middleware('permission:agenda_infantil.leer')->name('inf.daily-logs.day');
    Route::get('/infant-daily-logs', [InfantDailyLogsController::class, 'index'])->middleware('permission:agenda_infantil.leer')->name('inf.daily-logs.index');
    Route::get('/infant-daily-logs/{publicId}', [InfantDailyLogsController::class, 'show'])->middleware('permission:agenda_infantil.leer')->name('inf.daily-logs.show');
    Route::post('/infant-daily-logs', [InfantDailyLogsController::class, 'store'])->middleware('permission:agenda_infantil.crear')->name('inf.daily-logs.store');
    Route::post('/infant-daily-logs/bulk-entries', [InfantDailyLogsController::class, 'bulk'])->middleware(['permission:agenda_infantil.crear', 'idempotent:inf.daily-logs.bulk'])->name('inf.daily-logs.bulk');
    Route::post('/infant-daily-logs/group-publication', [InfantDailyLogsController::class, 'publishGroup'])->middleware('permission:agenda_infantil.publicar')->name('inf.daily-logs.group-publication');
    Route::patch('/infant-daily-logs/{publicId}', [InfantDailyLogsController::class, 'update'])->middleware('permission:agenda_infantil.actualizar')->name('inf.daily-logs.update');
    Route::delete('/infant-daily-logs/{publicId}', [InfantDailyLogsController::class, 'destroy'])->middleware('permission:agenda_infantil.eliminar')->name('inf.daily-logs.destroy');
    Route::post('/infant-daily-logs/{publicId}/publication', [InfantDailyLogsController::class, 'publish'])->middleware('permission:agenda_infantil.publicar')->name('inf.daily-logs.publish');
    Route::post('/infant-daily-log-entries', [InfantDailyLogsController::class, 'storeEntry'])->middleware('permission:agenda_infantil.crear')->name('inf.daily-log-entries.store');
    Route::patch('/infant-daily-log-entries/{publicId}', [InfantDailyLogsController::class, 'updateEntry'])->middleware('permission:agenda_infantil.actualizar')->name('inf.daily-log-entries.update');
    Route::delete('/infant-daily-log-entries/{publicId}', [InfantDailyLogsController::class, 'destroyEntry'])->middleware('permission:agenda_infantil.actualizar')->name('inf.daily-log-entries.destroy');

    // REQ-INF/api.md §3 (1.18-c): indicadores e informes de desarrollo; el listado y el detalle los lee también la familia.
    Route::get('/infant-development-indicators', [InfantDevelopmentIndicatorsController::class, 'index'])->middleware('permission:informe_desarrollo.leer')->name('inf.development-indicators.index');
    Route::post('/infant-development-indicators', [InfantDevelopmentIndicatorsController::class, 'store'])->middleware('permission:informe_desarrollo.actualizar')->name('inf.development-indicators.store');
    Route::patch('/infant-development-indicators/{publicId}', [InfantDevelopmentIndicatorsController::class, 'update'])->middleware('permission:informe_desarrollo.actualizar')->name('inf.development-indicators.update');
    Route::delete('/infant-development-indicators/{publicId}', [InfantDevelopmentIndicatorsController::class, 'destroy'])->middleware('permission:informe_desarrollo.eliminar')->name('inf.development-indicators.destroy');
    Route::get('/infant-development-reports', [InfantDevelopmentReportsController::class, 'index'])->middleware('permission:informe_desarrollo.leer')->name('inf.development-reports.index');
    Route::post('/infant-development-reports', [InfantDevelopmentReportsController::class, 'store'])->middleware('permission:informe_desarrollo.crear')->name('inf.development-reports.store');
    Route::get('/infant-development-reports/{publicId}', [InfantDevelopmentReportsController::class, 'show'])->middleware('permission:informe_desarrollo.leer')->name('inf.development-reports.show');
    Route::patch('/infant-development-reports/{publicId}', [InfantDevelopmentReportsController::class, 'update'])->middleware('permission:informe_desarrollo.actualizar')->name('inf.development-reports.update');
    Route::delete('/infant-development-reports/{publicId}', [InfantDevelopmentReportsController::class, 'destroy'])->middleware('permission:informe_desarrollo.eliminar')->name('inf.development-reports.destroy');
    Route::post('/infant-development-reports/{publicId}/submission', [InfantDevelopmentReportsController::class, 'submit'])->middleware('permission:informe_desarrollo.actualizar')->name('inf.development-reports.submit');
    Route::post('/infant-development-reports/{publicId}/validation', [InfantDevelopmentReportsController::class, 'validation'])->middleware('permission:informe_desarrollo.aprobar')->name('inf.development-reports.validate');
    Route::post('/infant-development-reports/{publicId}/return', [InfantDevelopmentReportsController::class, 'giveBack'])->middleware('permission:informe_desarrollo.aprobar')->name('inf.development-reports.return');
    Route::post('/infant-development-reports/{publicId}/publication', [InfantDevelopmentReportsController::class, 'publish'])->middleware('permission:informe_desarrollo.publicar')->name('inf.development-reports.publish');
    Route::post('/infant-development-reports/{publicId}/rectification', [InfantDevelopmentReportsController::class, 'rectify'])->middleware('permission:informe_desarrollo.crear')->name('inf.development-reports.rectify');

    // REQ-INF/api.md §4 (1.18-d): plan de adaptación; el listado y el detalle los lee también la familia.
    Route::get('/infant-adaptation-plans', [InfantAdaptationPlansController::class, 'index'])->middleware('permission:adaptacion_infantil.leer')->name('inf.adaptation-plans.index');
    Route::post('/infant-adaptation-plans', [InfantAdaptationPlansController::class, 'store'])->middleware('permission:adaptacion_infantil.crear')->name('inf.adaptation-plans.store');
    Route::get('/infant-adaptation-plans/{publicId}', [InfantAdaptationPlansController::class, 'show'])->middleware('permission:adaptacion_infantil.leer')->name('inf.adaptation-plans.show');
    Route::patch('/infant-adaptation-plans/{publicId}', [InfantAdaptationPlansController::class, 'update'])->middleware('permission:adaptacion_infantil.actualizar')->name('inf.adaptation-plans.update');
    Route::delete('/infant-adaptation-plans/{publicId}', [InfantAdaptationPlansController::class, 'destroy'])->middleware('permission:adaptacion_infantil.eliminar')->name('inf.adaptation-plans.destroy');
    Route::post('/infant-adaptation-plans/{publicId}/publication', [InfantAdaptationPlansController::class, 'publish'])->middleware('permission:adaptacion_infantil.publicar')->name('inf.adaptation-plans.publish');
    Route::patch('/infant-adaptation-plan-days/{publicId}', [InfantAdaptationPlansController::class, 'updateDay'])->middleware('permission:adaptacion_infantil.actualizar')->name('inf.adaptation-plan-days.update');
});
