<?php

namespace App\Modules\Inf\Infrastructure;

use App\Models\User;
use App\Modules\Inf\Application\DevelopmentReportReader;
use App\Modules\Inf\Application\DevelopmentReportScopeService;
use App\Modules\Inf\Domain\Models\DevelopmentReport;
use App\Modules\Inf\Domain\Models\DevelopmentReportAreaNote;
use App\Modules\Inf\Domain\Models\DevelopmentReportRating;
use App\Support\Authorization\Contracts\ScopeResolver;
use App\Support\Authorization\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * REQ-INF/permisos.md §3.1 (1.18-c, `ADR-044 §3.4`, `ADR-063 §5.2`): `grupo` sobre `informe_desarrollo`: informes cuyo grupo (el de su creación, §13.4.2 punto 11) está en
 * `TeachingMembership::groupIdsFor`; valoraciones y observaciones, por su informe.
 * Falla en cerrado y resuelve sus servicios de forma perezosa (`CA-PERM-030`).
 */
final class InfantReportGroupScopeResolver implements ScopeResolver
{
    public function scope(): Scope
    {
        return Scope::Grupo;
    }

    public function resource(): string
    {
        return 'informe_desarrollo';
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

        if (! $model instanceof DevelopmentReport && ! $model instanceof DevelopmentReportRating && ! $model instanceof DevelopmentReportAreaNote) {
            return $query->whereRaw('1 = 0');
        }

        $groupIds = app(DevelopmentReportScopeService::class)->groupIdsOf($subject);

        if ($groupIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $model instanceof DevelopmentReport
            ? $query->whereIn($model->qualifyColumn('group_id'), $groupIds)
            : $query->whereIn($model->qualifyColumn('report_id'), app(DevelopmentReportReader::class)->idsInGroups($groupIds));
    }
}
