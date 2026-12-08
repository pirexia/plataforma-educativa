<?php

namespace App\Modules\FamUnit\Application;

use App\Models\User;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\FamUnit\Domain\Models\AutonomousExitAgeRule;
use App\Modules\FamUnit\Domain\Models\AutonomousExitAuthorization;
use App\Modules\FamUnit\Domain\Models\TermsVersion;
use App\Modules\FamUnit\Domain\StudentStageReader;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * REQ-PRL/funcional.md «Paso 1.14c», `RN-PRL-21` a `-23` y `-25` (`REQ-FAM-UNIT-005`): alta, consulta y retirada de las
 * autorizaciones de salida autónoma. Validación de negocio en servidor (`INV-010`); la auditoría la hace el ciclo de vida del
 * modelo (`INV-003`, `Selective`). Escrituras por instancia (AR-15).
 *
 * Alta, por orden: el alumno es alumno (a), el tutor que autoriza tiene vínculo `activo` con representación legal verificada
 * (c), el alumno tiene etapa hoy (d), que no es `infantil` (e) y tiene regla de edad (f), hay versión publicada del texto y la
 * indicada lo es, y no hay otra viva. La edad no se exige al crear (`RN-PRL-25`). Nada se escribe si falla algo.
 */
final class AutonomousExitAuthorizationService
{
    private const LIVE_UNIQUE_INDEX = 'autonomous_exit_authorizations_live_unique';

    public function __construct(
        private readonly PersonDirectory $people,
        private readonly GuardianService $guardians,
        private readonly GuardianLinkService $links,
        private readonly TermsVersionService $terms,
        private readonly StudentStageReader $stages,
        private readonly PickupListService $list,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * @param  array{student_person: string, authorized_by: string, terms_version: string, channel: string, valid_from: ?string, valid_until: ?string}  $input
     */
    public function create(array $input, User $actor): AutonomousExitAuthorization
    {
        $today = $this->list->today();
        $validFrom = $input['valid_from'] ?? $today;

        if ($validFrom < $today) {
            throw FamUnitErrors::invalid('valid_from', 'fam_unit.autonomous_exit.valid_from_in_past');
        }

        if ($input['valid_until'] !== null && $input['valid_until'] < $validFrom) {
            throw FamUnitErrors::invalid('valid_until', 'fam_unit.validation.date_range_invalid');
        }

        $student = $this->people->findByPublicId($input['student_person'])
            ?? throw FamUnitErrors::invalid('student_person', 'fam_unit.validation.student_not_found');

        try {
            return DB::transaction(function () use ($input, $actor, $student, $today, $validFrom): AutonomousExitAuthorization {
                if ($this->stages->studentsAmong([$student->id]) === []) {
                    throw $this->notEligible('not_student');
                }

                $linkId = $this->eligibleLinkId($input['authorized_by'], $student->id);
                $this->assertStageAdmitsExit($student->id, $today);
                $version = $this->publishedText($input['terms_version']);

                if (AutonomousExitAuthorization::query()->where('student_person_id', $student->id)->whereNull('withdrawn_at')->exists()) {
                    throw FamUnitErrors::conflict('student_person', 'fam_unit.autonomous_exit.already_active');
                }

                $authorization = new AutonomousExitAuthorization;
                $authorization->student_person_id = $student->id;
                $authorization->guardian_student_link_id = $linkId;
                $authorization->terms_version_id = (int) $version->id;
                $authorization->channel = $input['channel'];
                $authorization->valid_from = Carbon::parse($validFrom);
                $authorization->valid_until = $input['valid_until'] === null ? null : Carbon::parse($input['valid_until']);
                $authorization->recorded_by = $actor->id;
                $authorization->save();

                return $authorization->load('termsVersion');
            });
        } catch (QueryException $e) {
            // Dos altas simultáneas: las cierra el índice único parcial (`RN-PRL-22`), nunca un 500.
            if (($e->errorInfo[0] ?? null) === '23505' && str_contains($e->getMessage(), self::LIVE_UNIQUE_INDEX)) {
                throw FamUnitErrors::conflict('student_person', 'fam_unit.autonomous_exit.already_active');
            }

            throw $e;
        }
    }

    /** `RN-PRL-23`: retirada inmediata e irreversible; no borra la fila. La segunda es `409`. */
    public function withdraw(string $publicId, User $actor, ?string $notes): AutonomousExitAuthorization
    {
        return DB::transaction(function () use ($publicId, $actor, $notes): AutonomousExitAuthorization {
            $authorization = AutonomousExitAuthorization::query()->where('public_id', $publicId)->lockForUpdate()->firstOrFail();

            if ($authorization->withdrawn_at !== null) {
                throw FamUnitErrors::conflict('status', 'fam_unit.autonomous_exit.invalid_transition');
            }

            $authorization->withdrawn_at = now();
            $authorization->withdrawn_by = $actor->id;
            $authorization->withdrawal_notes = $notes;
            $authorization->save();

            return $authorization->load('termsVersion');
        });
    }

    /** `404` si no existe o es de otro centro. */
    public function find(string $publicId): AutonomousExitAuthorization
    {
        return AutonomousExitAuthorization::query()->with('termsVersion')->where('public_id', $publicId)->firstOrFail();
    }

    /**
     * @param  list<int>|null  $studentPersonIds  `null`: sin filtro; `[]`: nada coincide
     * @param  list<string>  $statuses  `vigente`, `retirada`; `[]`: sin filtro
     * @return Builder<AutonomousExitAuthorization>
     */
    public function listing(?array $studentPersonIds, array $statuses): Builder
    {
        $query = AutonomousExitAuthorization::query()->with('termsVersion');

        if ($studentPersonIds !== null) {
            $query->whereIn('student_person_id', $studentPersonIds);
        }

        $statuses = array_values(array_unique($statuses));

        if (count($statuses) === 1) {
            $statuses[0] === 'retirada' ? $query->whereNotNull('withdrawn_at') : $query->whereNull('withdrawn_at');
        }

        return $query;
    }

    /**
     * El tutor que dio cada autorización, por el vínculo guardado: también si el vínculo o la faceta están de baja (es
     * evidencia). Una consulta.
     *
     * @param  list<int>  $linkIds
     * @return array<int, array{guardian: string, person_id: int}> por id de vínculo
     */
    public function authorizersOf(array $linkIds): array
    {
        if ($linkIds === []) {
            return [];
        }

        $rows = DB::select(<<<'SQL'
            SELECT l.id, g.public_id, g.person_id FROM guardian_student_links l
            JOIN guardians g ON g.tenant_id = l.tenant_id AND g.id = l.guardian_id
            WHERE l.tenant_id = ? AND l.id = ANY(?::bigint[])
            SQL, [$this->tenant->tenantId(), '{'.implode(',', array_map('intval', $linkIds)).'}']);

        $result = [];

        foreach ($rows as $row) {
            $result[(int) $row->id] = ['guardian' => (string) $row->public_id, 'person_id' => (int) $row->person_id];
        }

        return $result;
    }

    /**
     * `RN-PRL-21`: el vínculo del tutor con ese alumno, vivo, `activo` y con representación legal verificada. Sin vínculo,
     * revocado, sin representación o tutor desconocido: el mismo error (no revela una resolución judicial).
     */
    private function eligibleLinkId(string $guardianPublicId, int $studentPersonId): int
    {
        $guardian = $this->guardians->findOrNull($guardianPublicId);
        $link = $guardian === null ? null : $this->links->liveLink((int) $guardian->id, $studentPersonId);

        if ($link === null
            || $link->status !== 'activo'
            || ! (bool) $link->is_legal_guardian
            || $link->legal_guardian_verified_at === null) {
            throw FamUnitErrors::invalid('authorized_by', 'fam_unit.autonomous_exit.guardian_not_eligible');
        }

        return (int) $link->id;
    }

    private function assertStageAdmitsExit(int $studentPersonId, string $today): void
    {
        $stage = $this->stages->stagesOn([$studentPersonId], CarbonImmutable::parse($today))[$studentPersonId] ?? null;

        $reason = match (true) {
            $stage === null => 'no_stage',
            $stage === AutonomousExitEligibility::FIRST_CYCLE_STAGE => 'first_cycle',
            ! AutonomousExitAgeRule::query()->where('stage', $stage)->exists() => 'no_rule',
            default => null,
        };

        if ($reason !== null) {
            throw $this->notEligible($reason);
        }
    }

    private function notEligible(string $reason): \Throwable
    {
        return FamUnitErrors::invalid('student_person', 'fam_unit.autonomous_exit.student_not_eligible', ['reason' => $reason]);
    }

    /** `OPEN-PRL-08` A: la versión indicada es la **publicada** del texto `autorizacion_salida_autonoma`. */
    private function publishedText(string $publicId): TermsVersion
    {
        $published = $this->terms->published(TermsVersion::KIND_AUTONOMOUS_EXIT);

        if ($published === null || $published->public_id !== $publicId) {
            throw FamUnitErrors::invalid('terms_version', 'fam_unit.autonomous_exit.text_not_published');
        }

        return $published;
    }
}
