<?php

namespace App\Modules\Calif\Infrastructure;

use App\Models\User;
use App\Modules\Calif\Application\CalifScopeService;
use App\Modules\Calif\Domain\Models\Grade;
use App\Support\Authorization\Contracts\ScopeResolver;
use App\Support\Authorization\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * REQ-CALIF/permisos.md §3.1 (1.16-a, `RN-CALIF-26`, `-35`, `REQ-FAM-UNIT-002`): `unidad_familiar` sobre `calificacion`.
 * Matrículas de los alumnos alcanzados por un vínculo **activo** y **además** evaluación de grupo `cerrada` y publicada:
 * la publicación se evalúa aquí dentro para que listado, detalle e historial no puedan divergir. Lo no publicado es como
 * si no existiera.
 *
 * Falla en cerrado: cualquier otro modelo (elementos y notas de elemento de `1.16-b` incluidos) ⇒ ninguna fila. No
 * consulta los modelos (`AR-10`).
 */
final class CalifUnidadFamiliarScopeResolver implements ScopeResolver
{
    /** @param  class-string<Model>  $modelClass  filas con `enrollment_id` y `group_evaluation_id` (`1.16-c2`: valoraciones) */
    public function __construct(
        private readonly string $resourceName = 'calificacion',
        private readonly string $modelClass = Grade::class,
    ) {}

    public function scope(): Scope
    {
        return Scope::UnidadFamiliar;
    }

    public function resource(): string
    {
        return $this->resourceName;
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

        if ($model::class !== $this->modelClass) {
            return $query->whereRaw('1 = 0');
        }

        $service = app(CalifScopeService::class);
        $enrollmentIds = $service->familyEnrollmentIdsOf($subject);

        return $enrollmentIds === []
            ? $query->whereRaw('1 = 0')
            : $query->whereIn($model->qualifyColumn('enrollment_id'), $enrollmentIds)
                ->whereIn($model->qualifyColumn('group_evaluation_id'), $service->publishedEvaluationIds());
    }
}
