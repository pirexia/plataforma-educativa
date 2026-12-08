<?php

namespace App\Modules\FamUnit\Application;

use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\FamUnit\Domain\AutonomousExitGrant;
use App\Modules\FamUnit\Domain\StudentStageReader;
use App\Support\Modules\ModuleAvailability;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * REQ-PRL/funcional.md «Paso 1.14c», `RN-PRL-24` y `RN-PRL-28` (`REQ-FAM-UNIT-005`, `ADR-032`): si un alumno **puede salir solo
 * ahora**. Se evalúa en origen en cada consulta, sin caché ni memoización, con la fecha civil del centro. Verdadero solo si:
 * (a) es alumno; (b) tiene una autorización viva, no retirada y dentro de vigencia; (c) el tutor que la dio conserva ese vínculo
 * vivo, `activo` y con representación legal verificada; (d) tiene etapa hoy; (e) no es `infantil`; (f) hay regla de edad para su
 * etapa; (g) su fecha de nacimiento está informada y los años cumplidos alcanzan la regla. Dato desconocido, módulo no
 * contratado o error ⇒ `null` (fallo en cerrado); salvo el error de base de datos de la versión con bloqueo, que se propaga.
 *
 * El SQL lleva `tenant_id` explícito además de la RLS (`INV-001`).
 */
final class AutonomousExitEligibility
{
    /** La etapa que no admite salida autónoma (`OPEN-PRL-06` A). */
    public const FIRST_CYCLE_STAGE = 'infantil';

    public function __construct(
        private readonly StudentStageReader $stages,
        private readonly PersonDirectory $people,
        private readonly PickupListService $list,
        private readonly ModuleAvailability $modules,
        private readonly TenantContext $tenant,
    ) {}

    public function grant(int $studentPersonId): ?AutonomousExitGrant
    {
        try {
            $stage = $this->stageToday($studentPersonId);

            return $stage === null ? null : $this->evaluate($studentPersonId, $stage);
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * `grant()` bloqueando antes, con `FOR SHARE` y por id ascendente, la autorización, el vínculo del tutor que autorizó y la
     * regla de la etapa, en ese orden. Los bloqueos van en sentencias aparte y antes de decidir: en `READ COMMITTED` la
     * composición ve lo confirmado mientras se esperaba. La etapa (matrícula) y la fecha de nacimiento no se bloquean
     * (`RN-PRL-29`). El llamador garantiza la transacción abierta.
     */
    public function grantLocked(int $studentPersonId): ?AutonomousExitGrant
    {
        try {
            $stage = $this->stageToday($studentPersonId);

            if ($stage === null) {
                return null;
            }

            $this->lockRows($studentPersonId, $stage);

            return $this->evaluate($studentPersonId, $stage);
        } catch (QueryException $e) {
            // `RN-PRL-16`: el llamador reintenta ante interbloqueo y responde «ocupado» si vence la espera; además, la
            // transacción queda abortada. No se escribe nada, así que sigue fallando en cerrado.
            throw $e;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** La etapa de hoy del alumno si cumple (a), (d) y (e) y `fam_unit` está contratado. */
    private function stageToday(int $studentPersonId): ?string
    {
        if (! $this->modules->isEnabled('fam_unit') || $this->stages->studentsAmong([$studentPersonId]) === []) {
            return null;
        }

        $stage = $this->stages->stagesOn([$studentPersonId], CarbonImmutable::parse($this->list->today()))[$studentPersonId] ?? null;

        return $stage === self::FIRST_CYCLE_STAGE ? null : $stage;
    }

    /** (b), (c) y (f) en una sentencia, y (g). */
    private function evaluate(int $studentPersonId, string $stage): ?AutonomousExitGrant
    {
        $today = $this->list->today();

        $row = DB::selectOne(<<<'SQL'
            SELECT a.id, r.min_age_years
            FROM autonomous_exit_authorizations a
            JOIN guardian_student_links l ON l.tenant_id = a.tenant_id AND l.id = a.guardian_student_link_id
              AND l.student_person_id = a.student_person_id AND l.deleted_at IS NULL AND l.status = 'activo'
              AND l.is_legal_guardian AND l.legal_guardian_verified_at IS NOT NULL
            JOIN guardians g ON g.tenant_id = l.tenant_id AND g.id = l.guardian_id AND g.deleted_at IS NULL
            JOIN autonomous_exit_age_rules r ON r.tenant_id = a.tenant_id AND r.stage = ? AND r.deleted_at IS NULL
            WHERE a.tenant_id = ? AND a.student_person_id = ? AND a.withdrawn_at IS NULL AND a.deleted_at IS NULL
              AND a.valid_from <= CAST(? AS date) AND (a.valid_until IS NULL OR a.valid_until >= CAST(? AS date))
            SQL, [$stage, $this->tenant->tenantId(), $studentPersonId, $today, $today]);

        if ($row === null) {
            return null;
        }

        $birthDate = ($this->people->birthDatesByIds([$studentPersonId])[$studentPersonId] ?? null)?->birthDate;

        if ($birthDate === null || self::completedYears($birthDate, $today) < (int) $row->min_age_years) {
            return null;
        }

        return new AutonomousExitGrant((int) $row->id);
    }

    /** Años cumplidos en `$day` (`OPEN-PRL-10` A). Ambas fechas `AAAA-MM-DD`; un 29 de febrero cumple el 1 de marzo. */
    private static function completedYears(string $birthDate, string $day): int
    {
        $years = (int) substr($day, 0, 4) - (int) substr($birthDate, 0, 4);

        return strcmp(substr($day, 5), substr($birthDate, 5)) < 0 ? $years - 1 : $years;
    }

    private function lockRows(int $studentPersonId, string $stage): void
    {
        $tenantId = $this->tenant->tenantId();

        DB::select('SELECT a.id FROM autonomous_exit_authorizations a WHERE a.tenant_id = ? AND a.student_person_id = ? AND a.withdrawn_at IS NULL AND a.deleted_at IS NULL ORDER BY a.id FOR SHARE', [$tenantId, $studentPersonId]);

        DB::select(<<<'SQL'
            SELECT l.id FROM guardian_student_links l
            WHERE l.tenant_id = ? AND l.deleted_at IS NULL
              AND l.id IN (SELECT a.guardian_student_link_id FROM autonomous_exit_authorizations a WHERE a.tenant_id = ? AND a.student_person_id = ? AND a.withdrawn_at IS NULL AND a.deleted_at IS NULL)
            ORDER BY l.id FOR SHARE
            SQL, [$tenantId, $tenantId, $studentPersonId]);

        DB::select('SELECT r.id FROM autonomous_exit_age_rules r WHERE r.tenant_id = ? AND r.stage = ? AND r.deleted_at IS NULL ORDER BY r.id FOR SHARE', [$tenantId, $stage]);
    }
}
