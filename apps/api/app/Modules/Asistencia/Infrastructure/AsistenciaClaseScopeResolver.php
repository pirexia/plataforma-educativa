<?php

namespace App\Modules\Asistencia\Infrastructure;

use App\Models\User;
use App\Modules\Asistencia\Application\AttendanceScopeService;
use App\Modules\Asistencia\Domain\Models\AttendanceAlert;
use App\Modules\Asistencia\Domain\Models\AttendanceMark;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use App\Support\Authorization\Contracts\ScopeResolver;
use App\Support\Authorization\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * REQ-ACAD/asistencia.md §3.3, §7.2 (1.13-a2, `RN-ACAD-180`, `ADR-044 §3.4`, `ADR-063 §5.2`): `clase` sobre el recurso
 * `asistencia`. Pases **de sesión** cuyo par (grupo, asignatura) está en `TeachingMembership::classPairsFor(u, curso del
 * pase)`. Un pase diario no tiene asignatura: **no se alcanza por `clase`**, solo por `grupo` o `todos`. Una marca hereda
 * el alcance de su pase. Sin contención entre `grupo` y `clase` (`ADR-063 §5.3`): varios ámbitos se unen con `OR` en
 * `ScopedQuery`.
 *
 * Falla en cerrado: un modelo inesperado o un usuario sin asignación ⇒ ninguna fila. No consulta los modelos (`AR-10`):
 * delega en `AttendanceScopeService`, de forma perezosa (`CA-PERM-030`). Lo registra `AsistenciaServiceProvider::boot()`.
 */
final class AsistenciaClaseScopeResolver implements ScopeResolver
{
    public function scope(): Scope
    {
        return Scope::Clase;
    }

    public function resource(): string
    {
        return 'asistencia';
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public function constrain(Builder $query, User $subject): Builder
    {
        $model = $query->getModel();

        // `RN-ACAD-192`: una alerta no se alcanza por `clase` (herramienta de tutoría), explícito y no «modelo inesperado».
        if ($model instanceof AttendanceAlert) {
            return $query->whereRaw('1 = 0');
        }

        if (! $model instanceof AttendanceRoll && ! $model instanceof AttendanceMark) {
            return $query->whereRaw('1 = 0');
        }

        $service = app(AttendanceScopeService::class);
        $pairs = $service->classPairsOf($subject);

        if ($pairs === []) {
            return $query->whereRaw('1 = 0');
        }

        if ($model instanceof AttendanceMark) {
            return $query->whereIn($model->qualifyColumn('roll_id'), $service->rollIdsInClasses($pairs));
        }

        return $service->constrainToClasses($query, $pairs);
    }
}
