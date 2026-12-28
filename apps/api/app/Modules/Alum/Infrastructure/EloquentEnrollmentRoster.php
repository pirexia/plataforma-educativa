<?php

namespace App\Modules\Alum\Infrastructure;

use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Application\StudentService;
use App\Modules\Alum\Domain\EnrollmentDayEntry;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\Models\Enrollment;
use App\Modules\Alum\Domain\RosterEntry;
use App\Support\Modules\ModuleAvailability;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * §7.2 (1.13-a1), INV-001: `TenantScope` y borrado lógico en matrículas y alumnos (consultas en sus servicios, `AR-10`).
 * Sin ámbito de actor: contrato interno entre módulos, quien lo consume autoriza con su propio permiso.
 */
final class EloquentEnrollmentRoster implements EnrollmentRoster
{
    public function __construct(
        private readonly ModuleAvailability $modules,
        private readonly EnrollmentService $enrollments,
        private readonly StudentService $students,
    ) {}

    public function occupancyOfGroup(int $groupId, CarbonImmutable $today): int
    {
        if (! $this->modules->isEnabled('alum')) {
            return 0;
        }

        $studentIds = array_values($this->enrollments->occupyingGroup($groupId, $today->toDateString())
            ->map(static fn (Enrollment $e): int => (int) $e->student_id)->unique()->all());

        if ($studentIds === []) {
            return 0;
        }

        return count(array_filter($this->students->byIds($studentIds), static fn ($student): bool => ! $student->trashed()));
    }

    public function activeEnrollmentsOfGroup(int $groupId, CarbonImmutable $date): array
    {
        if (! $this->modules->isEnabled('alum')) {
            return [];
        }

        $enrollments = $this->enrollments->activeInGroupOn($groupId, $date->toDateString());

        return $this->entriesOf($enrollments);
    }

    public function occupyingEnrollmentsOfGroup(int $groupId, CarbonImmutable $date, bool $startedOnly = false): array
    {
        if (! $this->modules->isEnabled('alum')) {
            return [];
        }

        return $this->entriesOf($this->enrollments->occupyingGroup($groupId, $date->toDateString(), $startedOnly));
    }

    public function entriesByIds(array $ids): array
    {
        $entries = [];

        foreach ($this->resolve(array_values(array_unique($ids)), null) as $entry) {
            $entries[$entry->enrollmentId] = $entry;
        }

        return $entries;
    }

    public function entriesByPublicIds(array $publicIds): array
    {
        $entries = [];

        foreach ($this->resolve(null, array_values(array_unique($publicIds))) as $entry) {
            $entries[$entry->publicId] = $entry;
        }

        return $entries;
    }

    public function dayEntriesByPublicIds(array $publicIds, CarbonImmutable $date): array
    {
        if (! $this->modules->isEnabled('alum') || $publicIds === []) {
            return [];
        }

        $enrollments = $this->enrollments->aliveByKeys(null, array_values(array_unique($publicIds)));
        $students = $enrollments->isEmpty() ? [] : $this->students->byIds(array_values($enrollments->map(static fn (Enrollment $e): int => (int) $e->student_id)->unique()->all()));
        $day = $date->toDateString();
        $entries = [];

        foreach ($enrollments as $enrollment) {
            $student = $students[(int) $enrollment->student_id] ?? null;

            if ($student === null || $student->trashed()) {
                continue;
            }

            $occupies = $enrollment->enrolled_on->toDateString() <= $day
                && ($enrollment->status === 'activa'
                    || ($enrollment->status === 'baja' && $enrollment->withdrawn_on !== null && $enrollment->withdrawn_on->toDateString() > $day));

            $entries[(string) $enrollment->public_id] = new EnrollmentDayEntry(
                (int) $enrollment->id,
                (string) $enrollment->public_id,
                (int) $enrollment->academic_year_id,
                $enrollment->group_id === null ? null : (int) $enrollment->group_id,
                $occupies,
                (int) $student->person_id,
                (string) $student->public_id,
            );
        }

        return $entries;
    }

    public function lockForShare(array $publicIds): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('lockForShare() necesita una transacción abierta.');
        }

        if ($this->modules->isEnabled('alum') && $publicIds !== []) {
            $this->enrollments->lockAliveForShare($publicIds);
        }
    }

    /**
     * @param  list<int>|null  $ids
     * @param  list<string>|null  $publicIds
     * @return list<RosterEntry>
     */
    private function resolve(?array $ids, ?array $publicIds): array
    {
        if (! $this->modules->isEnabled('alum') || ($ids ?? $publicIds) === []) {
            return [];
        }

        $enrollments = $this->enrollments->aliveByKeys($ids, $publicIds);

        return $this->entriesOf($enrollments);
    }

    /**
     * @param  Collection<int, Enrollment>  $enrollments
     * @return list<RosterEntry> sin las de alumnos borrados
     */
    private function entriesOf(Collection $enrollments): array
    {
        if ($enrollments->isEmpty()) {
            return [];
        }

        $students = $this->students->byIds(array_values($enrollments->map(static fn (Enrollment $e): int => (int) $e->student_id)->unique()->all()));
        $entries = [];

        foreach ($enrollments as $enrollment) {
            $student = $students[(int) $enrollment->student_id] ?? null;

            if ($student !== null && ! $student->trashed()) {
                $entries[] = new RosterEntry((int) $enrollment->id, (string) $enrollment->public_id, (int) $student->person_id);
            }
        }

        return $entries;
    }
}
