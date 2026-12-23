<?php

namespace App\Modules\Calif\Infrastructure;

use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Curso\Domain\AcademicYearClosureCheck;
use App\Modules\Curso\Domain\AcademicYearClosureFailure;
use App\Modules\Curso\Domain\AcademicYearSummary;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-28`, §14.2 P11 (1.16-b, `REQ-CALIF-001`, `RN-CURSO-30`): no se cierra un curso con
 * evaluaciones de grupo abiertas o cerradas sin publicar. Fichero sancionado de `AR-10` (recurso `evaluacion`): cuenta el
 * centro entero de ese curso, sin ámbito de actor ni bloqueos, y no devuelve filas. La contratación del módulo la
 * comprueba el registro de `curso` (`RN-CURSO-60`).
 */
final class UnpublishedEvaluationsClosureCheck implements AcademicYearClosureCheck
{
    private const CODE = 'calif.conflict.unpublished_evaluations';

    public function moduleCode(): string
    {
        return 'calif';
    }

    public function check(AcademicYearSummary $year): ?AcademicYearClosureFailure
    {
        $open = GroupEvaluation::query()->where('academic_year_id', $year->id)->where('status', 'abierta')->count();
        $unpublished = GroupEvaluation::query()->where('academic_year_id', $year->id)->where('status', 'cerrada')->whereNull('published_at')->count();

        if ($open === 0 && $unpublished === 0) {
            return null;
        }

        $params = ['open' => $open, 'unpublished' => $unpublished];

        return new AcademicYearClosureFailure(self::CODE, __(self::CODE, $params), $params);
    }
}
