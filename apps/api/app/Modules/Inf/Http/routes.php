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
use App\Modules\Inf\Http\Controllers\InfantCycleAuthorizationsController;
use App\Modules\Inf\Http\Controllers\InfantCycleLevelsController;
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
});
