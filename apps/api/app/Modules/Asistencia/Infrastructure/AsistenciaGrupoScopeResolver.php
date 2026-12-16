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
 * REQ-ACAD/asistencia.md §3.3, §7.2 (1.13-a2, `RN-ACAD-180`, `ADR-044 §3.4`, `ADR-063 §5.2`): `grupo` sobre el recurso
 * `asistencia`. Pases cuyo grupo está en `TeachingMembership::groupIdsFor(u, curso del pase)`; una marca hereda el alcance
 * de su pase. Un pase **diario** se alcanza por `grupo` (y por `todos`), no por `clase`.
 *
 * Falla en cerrado (patrón `AlumnoGrupoScopeResolver`): un modelo inesperado o un usuario sin asignación ⇒ ninguna fila.
 * No consulta los modelos (`AR-10`): delega en `AttendanceScopeService`, de forma perezosa (el resolutor se registra en el
 * arranque y no debe construir servicios entonces, `CA-PERM-030`). Lo registra `AsistenciaServiceProvider::boot()`.
 * Una alerta (`1.13-b`, `RN-ACAD-192`) se alcanza por el `group_id` que guarda (el de la matrícula al crearse), con `grupo` y
 * con `todos`.
 */
final class AsistenciaGrupoScopeResolver implements ScopeResolver
{
    public function scope(): Scope
    {
        return Scope::Grupo;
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

        if (! $model instanceof AttendanceRoll && ! $model instanceof AttendanceMark && ! $model instanceof AttendanceAlert) {
            return $query->whereRaw('1 = 0');
        }

        $service = app(AttendanceScopeService::class);
        $groupIds = $service->groupIdsOf($subject);

        if ($groupIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $model instanceof AttendanceMark
            ? $query->whereIn($model->qualifyColumn('roll_id'), $service->rollIdsInGroups($groupIds))
            : $query->whereIn($model->qualifyColumn('group_id'), $groupIds);
    }
}
