<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GradingScaleSummary;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Calif\Domain\Models\GradingScaleAssignment;
use App\Modules\Curso\Domain\AcademicYearSharedLock;
use App\Support\Api\ApiException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/funcional.md §4.1, §5.2 (`RN-CALIF-15`, `-16`), 1.16-a: escala por defecto de una etapa o propia de una
 * asignatura.
 *
 * Bloqueos: curso (`FOR SHARE`) → etapa (`FOR SHARE`, en el alta) → asignatura (`FOR SHARE`, en el alta) → asignación (`FOR UPDATE`, en cambio y borrado) → escala (`FOR SHARE`), que cierra la
 * carrera con su borrado o su edición en `acad` (`FOR UPDATE` antes de los vetos, `RN-CALIF-17`).
 */
final class GradingScaleAssignmentService
{
    public function __construct(
        private readonly CalifYears $years,
        private readonly EducationLevelDirectory $levels,
        private readonly SubjectDirectory $subjects,
        private readonly GradingScaleDirectory $scales,
        private readonly AcademicYearSharedLock $sharedLock,
        private readonly AssignmentGradeUsage $usage,
    ) {}

    /**
     * @param  array{education_level: string, subject: ?string, grading_scale: string}  $input
     */
    public function create(array $input, User $actor): GradingScaleAssignment
    {
        try {
            return DB::transaction(function () use ($input, $actor): GradingScaleAssignment {
                $notFound = fn (string $field): ApiException => CalifErrors::invalid($field, 'calif.validation.parent_not_found');

                $level = $this->levels->findByPublicId($input['education_level']);

                if ($level === null || ! $this->years->isReadable($level->academicYearId, $actor)) {
                    throw $notFound('education_level');
                }

                $this->sharedLock->lockForShareById($level->academicYearId) ?? throw $notFound('education_level');
                // La etapa antes que cualquier otra fila de `acad` (su orden): sin esto, interbloqueo con su borrado.
                $this->levels->lockAliveForShare($level->id) ?? throw $notFound('education_level');

                $subjectId = null;

                if ($input['subject'] !== null) {
                    $subject = $this->subjects->findByPublicId($input['subject']) ?? throw $notFound('subject');

                    if ($subject->educationLevelId !== $level->id) {
                        $own = $this->levels->findManyById([$subject->educationLevelId])[$subject->educationLevelId] ?? null;

                        if ($own === null || ! $this->years->isReadable($own->academicYearId, $actor)) {
                            throw $notFound('subject');
                        }

                        throw CalifErrors::invalid('subject', 'calif.validation.subject_not_in_level');
                    }

                    // Issue #977: que no se borre mientras se crea la asignación.
                    $this->subjects->lockAliveForShare($subject->id) ?? throw $notFound('subject');
                    $subjectId = $subject->id;
                }

                $scale = $this->lockedScale($input['grading_scale'], $level->academicYearId);

                if (GradingScaleAssignment::query()->where('education_level_id', $level->id)->where('subject_id', $subjectId)->exists()) {
                    throw CalifErrors::invalid('subject', 'calif.validation.assignment_exists');
                }

                return GradingScaleAssignment::create([
                    'academic_year_id' => $level->academicYearId,
                    'education_level_id' => $level->id,
                    'subject_id' => $subjectId,
                    'grading_scale_id' => $scale->id,
                ]);
            });
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23505') {
                throw CalifErrors::invalid('subject', 'calif.validation.assignment_exists');
            }

            throw $e;
        }
    }

    public function update(string $publicId, ?string $scalePublicId, User $actor): GradingScaleAssignment
    {
        $found = $this->find($publicId, $actor);

        return DB::transaction(function () use ($found, $scalePublicId): GradingScaleAssignment {
            $this->sharedLock->lockForShareById((int) $found->academic_year_id) ?? throw ApiException::notFound();
            $assignment = GradingScaleAssignment::query()->whereKey($found->getKey())->lockForUpdate()->firstOrFail();

            if ($scalePublicId === null) {
                return $assignment;
            }

            $scale = $this->lockedScale($scalePublicId, (int) $assignment->academic_year_id);

            if ($scale->id === $assignment->grading_scale_id) {
                return $assignment;
            }

            if ($this->usage->isUsed($assignment)) {
                throw CalifErrors::conflict('calif.conflict.scale_in_use');
            }

            $assignment->fill(['grading_scale_id' => $scale->id])->save();

            return $assignment;
        });
    }

    public function delete(string $publicId, User $actor): void
    {
        $found = $this->find($publicId, $actor);

        DB::transaction(function () use ($found): void {
            $assignment = GradingScaleAssignment::query()->whereKey($found->getKey())->lockForUpdate()->firstOrFail();

            if ($this->usage->isUsed($assignment)) {
                throw CalifErrors::conflict('calif.conflict.scale_in_use');
            }

            $assignment->delete();
        });
    }

    private function find(string $publicId, User $actor): GradingScaleAssignment
    {
        $assignment = GradingScaleAssignment::query()->where('public_id', $publicId)->firstOrFail();
        $this->years->forRow((int) $assignment->academic_year_id, $actor);

        return $assignment;
    }

    /** La escala viva del mismo curso académico, bloqueada `FOR SHARE`; si no, `422 parent_not_found` (`CA-CALIF-007`). */
    private function lockedScale(string $publicId, int $academicYearId): GradingScaleSummary
    {
        $found = $this->scales->findByPublicId($publicId);
        $scale = $found !== null && $found->academicYearId === $academicYearId ? $this->scales->lockAliveForShare($found->id) : null;

        return $scale ?? throw CalifErrors::invalid('grading_scale', 'calif.validation.parent_not_found');
    }
}
