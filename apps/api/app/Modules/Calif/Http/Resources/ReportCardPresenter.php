<?php

namespace App\Modules\Calif\Http\Resources;

use App\Models\User;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Calif\Application\GroupEvaluationService;
use App\Modules\Calif\Application\ReportCardService;
use App\Modules\Calif\Application\ReportCardValidationService;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Modules\Calif\Domain\Models\ReportCardRun;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Core\Domain\UserDirectory;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Support\Authorization\PermissionDecision;

/**
 * REQ-CALIF/api.md §4 (1.17-a): representación de emisiones y boletines, ya autorizados. Solo `public_id` (`ADR-029`);
 * **nunca** `object_key`, huella, `batch_id` ni quién la pidió. Resuelve los identificadores por lote.
 */
final class ReportCardPresenter
{
    use ResolvesCalif;

    public function __construct(
        private readonly GroupEvaluationService $evaluations,
        private readonly EnrollmentRoster $roster,
        private readonly PersonDirectory $people,
        private readonly AcademicYearDirectory $academicYears,
        private readonly ReportCardService $reportCards,
        private readonly ReportCardValidationService $validations,
        private readonly GroupDirectory $groups,
        private readonly UserDirectory $users,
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
     * P9: al personal que llega a la evaluación del boletín se le añaden grupo, período, vigencia y validación. A la
     * familia, nada.
     *
     * @param  list<ReportCard>  $cards  ya autorizados con `$decision`
     * @return list<array<string, mixed>>
     */
    public function cards(array $cards, User $actor, PermissionDecision $decision): array
    {
        $evaluations = $this->evaluations->findManyById(array_values(array_unique(array_map(static fn (ReportCard $c): int => (int) $c->group_evaluation_id, $cards))));
        $years = $this->academicYears->findManyById(array_values(array_unique(array_map(static fn (ReportCard $c): int => (int) $c->academic_year_id, $cards))));
        $entries = $this->roster->entriesByIds(array_values(array_unique(array_map(static fn (ReportCard $c): int => (int) $c->enrollment_id, $cards))));
        $names = $this->people->refsByIds(array_values(array_map(static fn ($e): int => $e->studentPersonId, $entries)));
        $staff = $this->staffFields($cards, $evaluations, $actor, $decision);

        return array_map(static function (ReportCard $c) use ($evaluations, $years, $entries, $names, $staff): array {
            $entry = $entries[(int) $c->enrollment_id] ?? null;
            $evaluation = $evaluations[(int) $c->group_evaluation_id] ?? null;

            return [
                'public_id' => (string) $c->public_id,
                'group_evaluation' => $evaluation?->public_id,
                'academic_year' => ($years[(int) $c->academic_year_id] ?? null)?->publicId,
                'enrollment' => $entry?->publicId,
                'student_name' => $entry === null ? null : ($names[$entry->studentPersonId]->displayName ?? ''),
                'locale' => $c->locale,
                'status' => $c->status,
                'failure_code' => $c->failure_code,
                'page_count' => $c->page_count,
                'size_bytes' => $c->size_bytes,
                'generated_at' => $c->generated_at,
            ] + ($staff[(int) $c->id] ?? []);
        }, $cards);
    }

    /**
     * @param  list<ReportCard>  $cards
     * @param  array<int, GroupEvaluation>  $evaluations
     * @return array<int, array<string, mixed>> por id interno de boletín; sin entrada para quien lo ve como familia
     */
    private function staffFields(array $cards, array $evaluations, User $actor, PermissionDecision $decision): array
    {
        $reached = array_filter($evaluations, fn (GroupEvaluation $e): bool => $this->reportCards->isStaffFor($e, $actor, $decision));
        $own = array_values(array_filter($cards, static fn (ReportCard $c): bool => isset($reached[(int) $c->group_evaluation_id])));

        if ($own === []) {
            return [];
        }

        $groups = $this->groups->findManyById(array_values(array_unique(array_map(static fn (GroupEvaluation $e): int => (int) $e->group_id, $reached))));
        $periods = $this->evaluations->periodsById(array_values(array_unique(array_map(static fn (GroupEvaluation $e): int => (int) $e->evaluation_period_id, $reached))));
        $validations = $this->validations->firstByCardIds(array_map(static fn (ReportCard $c): int => (int) $c->id, $own));
        $validators = $validations === [] ? [] : $this->users->displayNamesByIds(array_values(array_unique(array_map(static fn ($v): int => (int) $v->user_id, $validations))));
        $fields = [];

        foreach ($own as $card) {
            $evaluation = $reached[(int) $card->group_evaluation_id];
            $validation = $validations[(int) $card->id] ?? null;
            $period = $periods[(int) $evaluation->evaluation_period_id] ?? null;
            $fields[(int) $card->id] = [
                'group_name' => ($groups[(int) $evaluation->group_id] ?? null)?->name,
                'evaluation_period_name' => $period === null ? null : $this->resolvedName($period['name_translations']),
                'current' => $this->validations->isCurrent($card, $evaluation),
                'validation_required' => (bool) $card->validation_required,
                'validated_at' => $validation?->occurred_at,
                'validated_by_name' => $validation === null ? null : ($validators[(int) $validation->user_id] ?? ''),
            ];
        }

        return $fields;
    }
}
