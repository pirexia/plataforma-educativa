<?php

namespace App\Modules\Calif\Infrastructure;

use App\Models\User;
use App\Modules\Calif\Application\CalifScopeService;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Support\Authorization\Contracts\ScopeResolver;
use App\Support\Authorization\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * REQ-CALIF/permisos.md §3.1 (1.17-a, `RN-CALIF-26`, `-57`, `REQ-FAM-UNIT-002`): `unidad_familiar` sobre `boletin`.
 * Boletines `generado` de matrículas de los alumnos alcanzados por un vínculo **activo** y de evaluaciones de grupo
 * `cerrada` y publicadas, emitidos después de su último cierre (`OPEN-CALIF-34` = A): se evalúa aquí dentro para que
 * listado, detalle y descarga no puedan divergir. Desde `1.17-b1` (P1, `RN-CALIF-59`), el que exige validación y aún no la
 * tiene tampoco se ve.
 *
 * Falla en cerrado: cualquier otro modelo (las emisiones incluidas) ⇒ ninguna fila. No consulta los modelos (`AR-10`).
 */
final class CalifBoletinUnidadFamiliarScopeResolver implements ScopeResolver
{
    public function scope(): Scope
    {
        return Scope::UnidadFamiliar;
    }

    public function resource(): string
    {
        return 'boletin';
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

        if (! $model instanceof ReportCard) {
            return $query->whereRaw('1 = 0');
        }

        $service = app(CalifScopeService::class);
        $enrollmentIds = $service->familyEnrollmentIdsOf($subject);

        return $enrollmentIds === []
            ? $query->whereRaw('1 = 0')
            : $query->where($model->qualifyColumn('status'), 'generado')
                ->whereIn($model->qualifyColumn('enrollment_id'), $enrollmentIds)
                ->where(static fn (Builder $q) => $q->where($model->qualifyColumn('validation_required'), false)->orWhereHas('validations'))
                ->whereExists($service->currentPublishedEvaluationFor($model->qualifyColumn('group_evaluation_id'), $model->qualifyColumn('generated_at')));
    }
}
