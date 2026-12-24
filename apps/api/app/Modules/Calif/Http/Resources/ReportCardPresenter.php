<?php

namespace App\Modules\Calif\Http\Resources;

use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Calif\Application\GroupEvaluationService;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Modules\Calif\Domain\Models\ReportCardRun;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Curso\Domain\AcademicYearDirectory;

/**
 * REQ-CALIF/api.md §4 (1.17-a): representación de emisiones y boletines, ya autorizados. Solo `public_id` (`ADR-029`);
 * **nunca** `object_key`, huella, `batch_id` ni quién la pidió. Resuelve los identificadores por lote.
 */
final class ReportCardPresenter
{
    public function __construct(
        private readonly GroupEvaluationService $evaluations,
        private readonly EnrollmentRoster $roster,
        private readonly PersonDirectory $people,
        private readonly AcademicYearDirectory $academicYears,
    ) {}

    /**
     * @param  list<ReportCardRun>  $runs
     * @return list<array<string, mixed>>
     */
    public function runs(array $runs): array
    {
        $evaluations = $this->evaluations->publicIdsById(array_map(static fn (ReportCardRun $r): int => (int) $r->group_evaluation_id, $runs));
        $years = $this->academicYears->findManyById(array_values(array_unique(array_map(static fn (ReportCardRun $r): int => (int) $r->academic_year_id, $runs))));

        return array_map(static fn (ReportCardRun $r): array => [
            'public_id' => (string) $r->public_id,
            'group_evaluation' => $evaluations[(int) $r->group_evaluation_id] ?? null,
            'academic_year' => ($years[(int) $r->academic_year_id] ?? null)?->publicId,
            'status' => $r->status,
            'total' => $r->total ?? 0,
            'generated' => $r->generated ?? 0,
            'failed' => $r->failed ?? 0,
            'created_at' => $r->created_at,
            'finished_at' => $r->finished_at,
        ], $runs);
    }

    /**
     * @param  list<ReportCard>  $cards
     * @return list<array<string, mixed>>
     */
    public function cards(array $cards): array
    {
        $evaluations = $this->evaluations->publicIdsById(array_map(static fn (ReportCard $c): int => (int) $c->group_evaluation_id, $cards));
        $years = $this->academicYears->findManyById(array_values(array_unique(array_map(static fn (ReportCard $c): int => (int) $c->academic_year_id, $cards))));
        $entries = $this->roster->entriesByIds(array_values(array_unique(array_map(static fn (ReportCard $c): int => (int) $c->enrollment_id, $cards))));
        $names = $this->people->refsByIds(array_values(array_map(static fn ($e): int => $e->studentPersonId, $entries)));

        return array_map(static function (ReportCard $c) use ($evaluations, $years, $entries, $names): array {
            $entry = $entries[(int) $c->enrollment_id] ?? null;

            return [
                'public_id' => (string) $c->public_id,
                'group_evaluation' => $evaluations[(int) $c->group_evaluation_id] ?? null,
                'academic_year' => ($years[(int) $c->academic_year_id] ?? null)?->publicId,
                'enrollment' => $entry?->publicId,
                'student_name' => $entry === null ? null : ($names[$entry->studentPersonId]->displayName ?? ''),
                'locale' => $c->locale,
                'status' => $c->status,
                'failure_code' => $c->failure_code,
                'page_count' => $c->page_count,
                'size_bytes' => $c->size_bytes,
                'generated_at' => $c->generated_at,
            ];
        }, $cards);
    }
}
