<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Alum\Domain\PersonEnrollmentDirectory;
use App\Modules\Alum\Domain\StudentDirectory;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Support\Audit\AuditRecorder;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\Scope;
use App\Support\Authorization\ScopedQuery;
use App\Support\Files\PrivateObjectStore;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * REQ-CALIF/api.md §4, `RN-CALIF-57` (1.17-a, `REQ-CALIF-002`): listado, detalle y descarga de boletines. Fichero
 * sancionado de `AR-10` (recurso `boletin`): todo pasa por `ScopedQuery`, así que listado, detalle y descarga no divergen.
 */
final class ReportCardService
{
    /** Área del almacén privado (`datos.md §1.10`). */
    public const AREA = 'calif-report-cards';

    public function __construct(
        private readonly CalifYears $years,
        private readonly CalifScopeService $scope,
        private readonly GroupEvaluationService $evaluations,
        private readonly StudentDirectory $students,
        private readonly PersonEnrollmentDirectory $personEnrollments,
        private readonly ScopedQuery $scopedQuery,
        private readonly PrivateObjectStore $objects,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * @param  array{group_evaluation: list<string>, student: list<string>, status: list<string>, locale: list<string>, sort: string, per_page: int}  $filters
     * @return LengthAwarePaginator<int, ReportCard>
     */
    public function list(?string $academicYear, array $filters, User $actor, PermissionDecision $decision): LengthAwarePaginator
    {
        $year = $this->years->forListing($academicYear, $actor);
        $query = $this->scopedQuery->constrain(ReportCard::query(), 'boletin', $decision, $actor)
            ->where('academic_year_id', $year->id);

        if ($filters['group_evaluation'] !== []) {
            $query->whereIn('group_evaluation_id', array_values(array_filter(array_map(
                fn (string $p): ?int => $this->evaluations->findForEmission($p)?->id,
                $filters['group_evaluation'],
            ))));
        }

        if ($filters['student'] !== []) {
            $query->whereIn('enrollment_id', $this->enrollmentIdsOfStudents($filters['student']));
        }

        if ($filters['status'] !== []) {
            $query->whereIn('status', $filters['status']);
        }

        if ($filters['locale'] !== []) {
            $query->whereIn('locale', $filters['locale']);
        }

        $column = ltrim($filters['sort'], '-');

        return $query->orderBy($column, str_starts_with($filters['sort'], '-') ? 'desc' : 'asc')
            ->orderBy('id')
            ->paginate($filters['per_page']);
    }

    public function find(string $publicId, User $actor, PermissionDecision $decision): ReportCard
    {
        $card = $this->scopedQuery->constrain(ReportCard::query(), 'boletin', $decision, $actor)
            ->where('public_id', $publicId)
            ->firstOrFail();
        $this->years->forRow((int) $card->academic_year_id, $actor);

        return $card;
    }

    /**
     * `RN-CALIF-57`, `-08`: URL firmada de caducidad corta, con la fila `read` escrita **antes** de devolverla.
     *
     * @return array{url: string, expires_at: string}
     */
    public function download(string $publicId, User $actor, PermissionDecision $decision): array
    {
        $card = $this->find($publicId, $actor, $decision);

        if (! in_array($card->status, ['generado', 'sustituido'], true)) {
            throw CalifErrors::conflict('calif.conflict.report_card_not_ready');
        }

        $expiresAt = now()->addMinutes(max(1, (int) config('calif.report_cards.signed_url_ttl_minutes', 5)));
        $url = $this->objects->temporaryUrl((string) $card->object_key, $expiresAt);
        $staff = $this->isStaffFor($this->evaluations->byId((int) $card->group_evaluation_id), $actor, $decision);

        $this->audit->recordRead('report_card', (int) $card->id, (string) $card->public_id, [
            'purpose' => $staff ? GradeService::PURPOSE_STAFF : GradeService::PURPOSE_FAMILY,
            'entries' => 1,
        ]);

        return ['url' => $url, 'expires_at' => $expiresAt->toIso8601ZuluString()];
    }

    /** ¿Llega el actor a los boletines de esa evaluación como personal (`todos` o `grupo`) y no solo como familia? */
    public function isStaffFor(GroupEvaluation $evaluation, User $actor, PermissionDecision $decision): bool
    {
        return $decision->isUnrestricted() || ($decision->hasScope(Scope::Grupo)
            && in_array((int) $evaluation->group_id, $this->scope->groupIdsOf($actor), true));
    }

    /**
     * Claves de objeto que alguna fila cita, sea cual sea su estado y también las borradas: el barrido no las toca (P4).
     *
     * @return list<string>
     */
    public function referencedObjectKeys(): array
    {
        return ReportCard::query()->withTrashed()->whereNotNull('object_key')->pluck('object_key')->map(fn ($k): string => (string) $k)->all();
    }

    /**
     * @param  list<string>  $publicIds
     * @return list<int>
     */
    private function enrollmentIdsOfStudents(array $publicIds): array
    {
        $personIds = array_values(array_filter(array_map(fn (string $p): ?int => $this->students->personIdOfStudent($p), $publicIds)));

        if ($personIds === []) {
            return [];
        }

        $ids = [];

        foreach ($this->personEnrollments->enrollmentsOfPersons($personIds) as $entries) {
            foreach ($entries as $entry) {
                $ids[] = $entry->enrollmentId;
            }
        }

        return $ids;
    }
}
