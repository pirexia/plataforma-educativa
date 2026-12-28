<?php

namespace App\Modules\Calif\Application;

use App\Http\Middleware\ResolveApiLocale;
use App\Models\User;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Auth\Domain\LoginMethod;
use App\Modules\Auth\Domain\SessionLoginMethod;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Modules\Calif\Domain\Models\ReportCardValidation;
use App\Modules\Curso\Domain\AcademicYearReadOnlyException;
use App\Modules\Curso\Domain\AcademicYearSharedLock;
use App\Support\Api\ApiException;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\ScopedQuery;
use App\Support\Http\RequestId;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * REQ-CALIF/boletines-1.17-b.md §4 (P3, P5 a P7), §5 y §6 (1.17-b1, `REQ-CALIF-002`, `RN-CALIF-59`): validación N1 de
 * boletines, de uno o en lote. Fichero sancionado de `AR-10` (recurso `boletin`).
 *
 * Bloqueos, en este orden (el de publicar y generar): curso (`FOR SHARE`) → evaluación de grupo (`FOR SHARE`) →
 * boletines (`FOR UPDATE`, por id). Una reemisión simultánea no puede dejar validado un boletín ya sustituido.
 */
final class ReportCardValidationService
{
    /** Versión vigente del texto de la acción (§6). */
    public const STATEMENT_VERSION = '1';

    public const MAX_BATCH = 100;

    private const LEVEL = 'N1';

    private const MAX_USER_AGENT_LENGTH = 512;

    public function __construct(
        private readonly CalifYears $years,
        private readonly GroupEvaluationService $evaluations,
        private readonly TeachingMembership $membership,
        private readonly SessionLoginMethod $loginMethod,
        private readonly AcademicYearSharedLock $sharedLock,
        private readonly ScopedQuery $scopedQuery,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * `POST /report-cards/{public_id}/validation`.
     *
     * @param  array{ip: string|null, user_agent: string|null}  $client
     * @return array{validation: ReportCardValidation, card: ReportCard, created: bool}
     */
    public function validate(string $publicId, User $actor, PermissionDecision $decision, array $client): array
    {
        $card = $this->scopedQuery->constrain(ReportCard::query(), 'boletin', $decision, $actor)
            ->where('public_id', $publicId)
            ->firstOrFail();
        $this->years->forRow((int) $card->academic_year_id, $actor);
        $evaluation = $this->evaluations->byId((int) $card->group_evaluation_id);
        $tutored = $this->assertMayValidate($evaluation, $actor, $decision);

        [$result] = $this->sign($evaluation, [(int) $card->id], $tutored, $actor, $client);

        return $result;
    }

    /**
     * `POST /group-evaluations/{public_id}/report-card-validations`: todo o nada (P7).
     *
     * @param  list<string>  $publicIds  boletines de la evaluación de la ruta, sin repetidos
     * @param  array{ip: string|null, user_agent: string|null}  $client
     * @return array{validated: int, already_validated: int}
     */
    public function validateBatch(string $evaluationPublicId, array $publicIds, User $actor, PermissionDecision $decision, array $client): array
    {
        $evaluation = $this->evaluations->findForEmission($evaluationPublicId) ?? throw ApiException::notFound();
        $this->years->forRow((int) $evaluation->academic_year_id, $actor);
        $tutored = $this->assertMayValidate($evaluation, $actor, $decision);

        $ids = $this->scopedQuery->constrain(ReportCard::query(), 'boletin', $decision, $actor)
            ->where('group_evaluation_id', $evaluation->id)
            ->whereIn('public_id', $publicIds)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        // Uno ajeno, de otra evaluación o inexistente: no se dice cuál y no se valida ninguno.
        if (count($ids) !== count($publicIds)) {
            throw ApiException::notFound();
        }

        $results = $this->sign($evaluation, array_values($ids), $tutored, $actor, $client);
        $validated = count(array_filter($results, static fn (array $r): bool => $r['created']));

        return ['validated' => $validated, 'already_validated' => count($results) - $validated];
    }

    /**
     * P4: boletines vigentes de la evaluación que exigen validación y no la tienen. Se llama con la evaluación bloqueada,
     * al publicar.
     */
    public function pendingCount(GroupEvaluation $evaluation): int
    {
        if ($evaluation->status !== 'cerrada' || $evaluation->closed_at === null) {
            return 0;
        }

        return ReportCard::query()
            ->where('group_evaluation_id', $evaluation->id)
            ->where('status', 'generado')
            ->where('generated_at', '>=', $evaluation->closed_at)
            ->where('validation_required', true)
            ->whereDoesntHave('validations')
            ->count();
    }

    /**
     * P9: la primera validación de cada boletín ya autorizado (basta una, P5).
     *
     * @param  list<int>  $cardIds
     * @return array<int, ReportCardValidation> por id interno de boletín
     */
    public function firstByCardIds(array $cardIds): array
    {
        $first = [];

        foreach (ReportCardValidation::query()->whereIn('report_card_id', $cardIds)->orderBy('occurred_at')->orderBy('id')->get() as $validation) {
            $first[(int) $validation->report_card_id] ??= $validation;
        }

        return $first;
    }

    /**
     * P5: con solo `grupo`, exclusivamente los grupos que tutoriza (no los que solo imparte); fuera de ellos, `404`.
     *
     * @return bool si el actor tutoriza el grupo (decide en calidad de qué actúa)
     */
    private function assertMayValidate(GroupEvaluation $evaluation, User $actor, PermissionDecision $decision): bool
    {
        $tutored = in_array(
            (int) $evaluation->group_id,
            $this->membership->tutoredGroupIdsFor((int) $actor->id, (int) $evaluation->academic_year_id),
            true,
        );

        if (! $decision->isUnrestricted() && ! $tutored) {
            throw ApiException::notFound();
        }

        return $tutored;
    }

    /**
     * @param  list<int>  $cardIds  ya autorizados y de `$evaluation`
     * @param  array{ip: string|null, user_agent: string|null}  $client
     * @return list<array{validation: ReportCardValidation, card: ReportCard, created: bool}>
     */
    private function sign(GroupEvaluation $evaluation, array $cardIds, bool $tutored, User $actor, array $client): array
    {
        // Sesión anterior a que se guardara la vía de acceso: no se registra un método inventado.
        $method = $this->loginMethod->current() ?? throw CalifErrors::conflict('calif.conflict.reauthentication_required');

        return DB::transaction(function () use ($evaluation, $cardIds, $tutored, $actor, $client, $method): array {
            $year = $this->sharedLock->lockForShareById((int) $evaluation->academic_year_id) ?? throw ApiException::notFound();

            if ($year->isReadOnly()) {
                throw new AcademicYearReadOnlyException($year);
            }

            $locked = $this->evaluations->lockForGrading((int) $evaluation->id);
            $cards = ReportCard::query()->whereKey($cardIds)->orderBy('id')->lockForUpdate()->get();
            $results = [];

            foreach ($cards as $card) {
                $existing = ReportCardValidation::query()->where('report_card_id', $card->id)->where('user_id', $actor->id)->first();

                if ($existing !== null) {
                    $results[] = ['validation' => $existing, 'card' => $card, 'created' => false];

                    continue;
                }

                if (! $card->validation_required || ! $this->isCurrent($card, $locked)) {
                    throw CalifErrors::conflict('calif.conflict.report_card_not_validatable');
                }

                $results[] = ['validation' => $this->record($card, $tutored, $actor, $client, $method), 'card' => $card, 'created' => true];
            }

            return $results;
        });
    }

    /** P3: `generado` después del último cierre de una evaluación `cerrada`. */
    public function isCurrent(ReportCard $card, GroupEvaluation $evaluation): bool
    {
        return $card->status === 'generado'
            && $evaluation->status === 'cerrada'
            && $card->generated_at !== null
            && $evaluation->closed_at !== null
            && $card->generated_at->greaterThanOrEqualTo($evaluation->closed_at);
    }

    /** @param  array{ip: string|null, user_agent: string|null}  $client */
    private function record(ReportCard $card, bool $tutored, User $actor, array $client, LoginMethod $method): ReportCardValidation
    {
        $occurredAt = now()->utc()->startOfSecond();
        $evidence = [
            'public_id' => (string) Str::ulid(),
            'academic_year_id' => (int) $card->academic_year_id,
            'report_card_id' => (int) $card->id,
            'user_id' => (int) $actor->id,
            'person_id' => (int) $actor->person_id,
            'acting_as' => $tutored ? 'tutor_grupo' : 'administracion',
            'sha256' => (string) $card->sha256,
            'level' => self::LEVEL,
            'statement_version' => self::STATEMENT_VERSION,
            // El idioma en que se mostró el texto: el de la petición, con el código del centro.
            'locale' => (string) (array_search(app()->getLocale(), ResolveApiLocale::TO_LARAVEL_LOCALE, true) ?: 'es-ES'),
            'identification_method' => $method->value,
            'reauthenticated' => false,
            'ip_address' => $client['ip'],
            'user_agent' => $client['user_agent'] === null ? null : mb_substr(mb_scrub($client['user_agent']), 0, self::MAX_USER_AGENT_LENGTH),
            'request_id' => app(RequestId::class)->current(),
            'occurred_at' => $occurredAt,
        ];

        return ReportCardValidation::create($evidence + ['evidence_sha256' => $this->digest($evidence)]);
    }

    /**
     * `ADR-082 §4.4`: resumen de la propia evidencia, recalculable desde la fila: centro y columnas en este orden, en
     * JSON, con el instante en UTC y al segundo.
     *
     * @param  array<string, mixed>  $evidence
     */
    private function digest(array $evidence): string
    {
        $evidence['occurred_at'] = $evidence['occurred_at']->toIso8601ZuluString();

        return hash('sha256', json_encode(['tenant_id' => $this->tenant->tenantId()] + $evidence, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }
}
