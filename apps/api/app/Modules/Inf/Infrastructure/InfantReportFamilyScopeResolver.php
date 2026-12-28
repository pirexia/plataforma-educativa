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
 * REQ-INF/permisos.md §3.1 (1.18-c, `ADR-044 §3.4`, `ADR-063 §5.2`): `unidad_familiar` sobre `informe_desarrollo`: informes **publicados** vigentes (`RN-INF-48`, nunca `sustituido`)
 * de los alumnos con vínculo activo, sin categoría; valoraciones y observaciones, por su informe.
 * Falla en cerrado y resuelve sus servicios de forma perezosa (`CA-PERM-030`).
 */
final class InfantReportFamilyScopeResolver implements ScopeResolver
{
    public function scope(): Scope
    {
        return Scope::UnidadFamiliar;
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

        $personIds = app(DevelopmentReportScopeService::class)->familyStudentPersonIdsOf($subject);

        if ($personIds === []) {
            return $query->whereRaw('1 = 0');
        }

        return $model instanceof DevelopmentReport
            ? $query->whereIn($model->qualifyColumn('student_person_id'), $personIds)
                ->where($model->qualifyColumn('status'), DevelopmentReport::STATUS_PUBLISHED)
            : $query->whereIn($model->qualifyColumn('report_id'), app(DevelopmentReportReader::class)->publishedIdsOfStudents($personIds));
    }
}
