<?php

namespace App\Modules\Inf\Application;

use App\Modules\Inf\Domain\Models\DevelopmentReport;
use Illuminate\Database\Eloquent\Builder;

/**
 * REQ-INF/permisos.md §3.1 (1.18-c, `REQ-INF-002`): fichero sancionado de `AR-10` para `informe_desarrollo`. Vetos,
 * resolutores y unicidad: **sin ámbito de actor** (cuentan el centro entero) y solo informes vivos. Las consultas acotadas
 * por ámbito (`ScopedQuery`) están en `DevelopmentReportService`.
 */
final class DevelopmentReportReader
{
    /** Informes vivos de un grupo (veto de borrado del grupo y `RN-INF-12`). */
    public function liveCountOfGroup(int $groupId): int
    {
        return DevelopmentReport::query()->where('group_id', $groupId)->count();
    }

    public function liveCountOfEnrollment(int $academicYearId, int $enrollmentId): int
    {
        return DevelopmentReport::query()->where('academic_year_id', $academicYearId)->where('enrollment_id', $enrollmentId)->count();
    }

    public function liveCountOfPeriod(int $periodId): int
    {
        return DevelopmentReport::query()->where('academic_period_id', $periodId)->count();
    }

    public function liveCountOfScale(int $scaleId): int
    {
        return DevelopmentReport::query()->where('grading_scale_id', $scaleId)->count();
    }

    /** ¿Tiene ya la matrícula un informe vivo de ese período y clase, en cualquier versión? */
    public function exists(int $enrollmentId, ?int $periodId, string $kind): bool
    {
        return DevelopmentReport::query()->where('enrollment_id', $enrollmentId)->where('academic_period_id', $periodId)->where('kind', $kind)->exists();
    }

    /**
     * ¿Alguno de esos informes vivos está fuera de `borrador`? (`409 indicator_in_use` al cambiar el texto)
     *
     * @param  list<int>  $reportIds
     */
    public function anyBeyondDraft(array $reportIds): bool
    {
        return $reportIds !== [] && DevelopmentReport::query()->whereIn('id', $reportIds)->where('status', '!=', DevelopmentReport::STATUS_DRAFT)->exists();
    }

    /** Última versión viva de la matrícula, el período y la clase de ese informe. */
    public function lastVersion(DevelopmentReport $report): int
    {
        return (int) DevelopmentReport::query()->where('enrollment_id', $report->enrollment_id)
            ->where('academic_period_id', $report->academic_period_id)->where('kind', $report->kind)->max('version');
    }

    /** Identificador público y versión de la versión rectificada, también si el actor no la alcanza. */
    public function versionLink(int $reportId): ?DevelopmentReport
    {
        return DevelopmentReport::query()->whereKey($reportId)->first(['id', 'public_id', 'version']);
    }

    /** @return list<int> cursos académicos con algún informe vivo del centro en curso */
    public function academicYearIds(): array
    {
        return array_values(array_map('intval', DevelopmentReport::query()->distinct()->pluck('academic_year_id')->all()));
    }

    /**
     * Subconsulta (`SELECT id`) de los informes de esos grupos: valoraciones y observaciones heredan su alcance.
     *
     * @param  list<int>  $groupIds
     * @return Builder<DevelopmentReport>
     */
    public function idsInGroups(array $groupIds): Builder
    {
        return DevelopmentReport::query()->whereIn('group_id', $groupIds)->select('id');
    }

    /**
     * Subconsulta (`SELECT id`) de los informes **publicados vigentes** de esas personas (`RN-INF-48`).
     *
     * @param  list<int>  $personIds
     * @return Builder<DevelopmentReport>
     */
    public function publishedIdsOfStudents(array $personIds): Builder
    {
        return DevelopmentReport::query()->whereIn('student_person_id', $personIds)->where('status', DevelopmentReport::STATUS_PUBLISHED)->select('id');
    }
}
