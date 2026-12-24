<?php

namespace App\Modules\Inf\Infrastructure;

use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Alum\Domain\EnrollmentVeto;
use App\Modules\Alum\Domain\EnrollmentVetoCase;
use App\Modules\Alum\Domain\EnrollmentVetoContext;
use App\Modules\Alum\Domain\EnrollmentVetoFailure;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Modules\Inf\Application\InfantRatioCapacity;
use LogicException;

/**
 * REQ-INF/funcional.md §5.1 (`RN-INF-05`, `-06`), §7.5, §13.1.2 (1.18-a1, `REQ-INF-001`, `OPEN-INF-06` A): veto de ratio en
 * el registro único de `alum`, una instancia para el alta (`Creation`) y otra para la asignación y el cambio de grupo
 * (`GroupChange`). Sin grupo de destino, sin tramo o sin regla no hay control. El aforo (máximo más excepciones, 1.18-a2) sale
 * de `InfantRatioCapacity`.
 *
 * Serialización por grupo: `pg_advisory_xact_lock` dentro de la transacción de `alum`, último bloqueo antes de contar; el
 * recuento va en una sentencia posterior (ve lo que confirmó quien lo retenía). Cuenta las plazas ocupadas
 * (`EnrollmentRoster::occupancyOfGroup()`): también las de `enrolled_on` futuro (`CA-INF-016`) y las bajas fechadas a futuro
 * (`CA-INF-018`). El error no lleva datos de alumnos.
 */
final class InfantRatioEnrollmentVeto implements EnrollmentVeto
{
    public function __construct(private readonly EnrollmentVetoCase $case) {}

    public function moduleCode(): string
    {
        return 'inf';
    }

    public function appliesTo(): EnrollmentVetoCase
    {
        return $this->case;
    }

    public function check(EnrollmentVetoContext $context): ?EnrollmentVetoFailure
    {
        $groupId = $context->toGroupId;

        if ($groupId === null || $groupId === $context->fromGroupId) {
            return null;
        }

        $ratio = app(InfantRatioCapacity::class);
        $max = $ratio->maximumOf($context->academicYearId, $groupId);

        if ($max === null) {
            return null;
        }

        $year = app(AcademicYearDirectory::class)->findById($context->academicYearId);
        $group = app(GroupDirectory::class)->findById($groupId);

        // El llamador ya comprobó y bloqueó curso y grupo: si faltan, se falla en cerrado (no se admite el alta sin control).
        if ($year === null || $group === null) {
            throw new LogicException("Ratio de infantil: curso {$context->academicYearId} o grupo {$groupId} no encontrado.");
        }

        $ratio->lockGroup($groupId);

        $today = $ratio->today();
        $occupancy = $ratio->occupancy($groupId, $today);
        $capacity = $ratio->capacity($max, $ratio->openGrants($groupId)->count(), $groupId, $today);

        if ($occupancy < $capacity) {
            return null;
        }

        return new EnrollmentVetoFailure('infant_ratio', $occupancy, 'inf.conflict.ratio_exceeded', [
            'group' => $group->publicId,
            'group_name' => $group->name,
            'capacity' => $capacity,
            'occupancy' => $occupancy,
        ]);
    }
}
