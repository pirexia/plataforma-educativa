<?php

// Rutas del módulo Asistencia (ADR-056 §3.5, generado por `php artisan make:module`).
// Requerido desde routes/api-v1.php, ya dentro del grupo
// prefix('v1')->middleware(['resolve-tenant', 'resolve-locale', ...]).
//
// Módulo NO esencial: toda ruta lleva la cadena autenticación ->
// module-enabled:asistencia -> permission:<código> (AR-07a, AR-07b, RMOD-009).
// `RequireAuthenticatedUser` va primero y no se usa el alias `auth`: Laravel lo
// ordena antes de `resolve-tenant` (500 real).

use App\Http\Middleware\RequireAuthenticatedUser;
use App\Modules\Asistencia\Http\Controllers\AttendanceRollsController;
use Illuminate\Support\Facades\Route;

Route::middleware([RequireAuthenticatedUser::class, 'module-enabled:asistencia'])->group(function (): void {
    // asistencia.md §6.1 (1.13-a2 T2): pases de lista. El alta lleva `Idempotency-Key` obligatoria (`RN-ACAD-169`): va tras
    // `permission:`. La hoja del día se declara antes que las rutas con `{publicId}`.
    Route::get('/attendance/day-sheet', [AttendanceRollsController::class, 'daySheet'])->middleware('permission:asistencia.leer')->name('asistencia.day-sheet');
    Route::get('/attendance-rolls', [AttendanceRollsController::class, 'index'])->middleware('permission:asistencia.leer')->name('asistencia.rolls.index');
    Route::post('/attendance-rolls', [AttendanceRollsController::class, 'store'])->middleware(['permission:asistencia.crear', 'idempotent:asistencia.rolls.store'])->name('asistencia.rolls.store');
    Route::get('/attendance-rolls/{publicId}', [AttendanceRollsController::class, 'show'])->middleware('permission:asistencia.leer')->name('asistencia.rolls.show');
    Route::put('/attendance-rolls/{publicId}', [AttendanceRollsController::class, 'update'])->middleware('permission:asistencia.actualizar')->name('asistencia.rolls.update');
    Route::delete('/attendance-rolls/{publicId}', [AttendanceRollsController::class, 'destroy'])->middleware('permission:asistencia.eliminar')->name('asistencia.rolls.destroy');
});
