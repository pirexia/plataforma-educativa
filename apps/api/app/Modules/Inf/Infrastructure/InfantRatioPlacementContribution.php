<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Alum\Domain\EnrollmentPlacement;
use App\Modules\Alum\Domain\EnrollmentPlacementContribution;
use App\Modules\Inf\Application\InfantRatioCapacity;
use App\Modules\Inf\Domain\Models\InfantRatioException;

/**
 * REQ-INF/funcional.md §13.2.2 punto 2 (1.18-a2, `REQ-INF-001`, `OPEN-INF-31` = A): consumo de la excepción. La matrícula ya
 * está guardada: si la ocupación supera `max + consumidas por otras matrículas`, se anexa un `consumo` de la concesión abierta
 * más antigua. No rechaza: eso es del veto. Sin control de ratio no consume.
 */
final class InfantRatioPlacementContribution implements EnrollmentPlacementContribution
{
    public function moduleCode(): string
    {
        return 'inf';
    }

    public function afterPlacement(EnrollmentPlacement $placement): void
    {
        $capacity = app(InfantRatioCapacity::class);
        $max = $capacity->maximumOf($placement->academicYearId, $placement->toGroupId);

        if ($max === null) {
            return;
        }

        $capacity->lockGroup($placement->toGroupId);
        $today = $capacity->today();
        $occupancy = $capacity->occupancy($placement->toGroupId, $today);

        if ($occupancy <= $max + $capacity->consumedPlaces($placement->toGroupId, $today, $placement->enrollmentId)) {
            return;
        }

        $grant = $capacity->openGrants($placement->toGroupId)->first();

        if ($grant === null) {
            return;
        }

        InfantRatioException::create([
            'academic_year_id' => $grant->academic_year_id,
            'group_id' => $placement->toGroupId,
            'kind' => InfantRatioException::KIND_CONSUMPTION,
            'grant_id' => $grant->id,
            'enrollment_id' => $placement->enrollmentId,
        ]);
    }
}
