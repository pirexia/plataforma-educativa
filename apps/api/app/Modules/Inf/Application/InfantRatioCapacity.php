<?php

namespace App\Modules\Inf\Application;

use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Inf\Domain\Models\InfantGroup;
use App\Modules\Inf\Domain\Models\InfantRatioException;
use App\Modules\Inf\Domain\Models\InfantRatioRule;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/funcional.md §13.2.2 punto 3 (1.18-a2, `RN-INF-06`, `-07`, `OPEN-INF-32` = A): **único** cálculo del aforo de un
 * grupo infantil, que usan el veto, la contribución posterior a guardar, el estado de ratio y el registro diario.
 *
 * Aforo = máximo de la regla + concesiones vigentes + consumidas por matrículas que ocupan plaza en el grupo. Una matrícula
 * suma como mucho una plaza, aunque haya consumido más de una concesión (salió del grupo y volvió).
 *
 * Quien decida con estos números toma antes el bloqueo del grupo (`lockGroup()`) y lee **primero la ocupación** y después las
 * excepciones: una baja concurrente (que no toma el bloqueo) solo puede entonces hacer el resultado más estricto.
 */
final class InfantRatioCapacity
{
    public function __construct(
        private readonly EnrollmentRoster $roster,
        private readonly TenantSettingsReader $settings,
        private readonly TenantContext $tenant,
    ) {}

    /** Serializa por grupo (`OPEN-INF-06` = A): se libera al terminar la transacción; reentrante. */
    public function lockGroup(int $groupId): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["inf-ratio:{$this->tenant->tenantId()}:{$groupId}"]);
    }

    /** Hoy, fecha civil del centro. */
    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->settings->timezone())->startOfDay();
    }

    /** Máximo vigente del grupo; `null` si no tiene tramo o el tramo no tiene regla (`RN-INF-05`: sin control). */
    public function maximumOf(int $academicYearId, int $groupId): ?int
    {
        $band = InfantGroup::query()->where('academic_year_id', $academicYearId)->where('group_id', $groupId)->value('age_band');

        if ($band === null) {
            return null;
        }

        $max = InfantRatioRule::query()->where('academic_year_id', $academicYearId)->where('age_band', $band)->value('max_students_per_group');

        return $max === null ? null : (int) $max;
    }

    /** Alumnos que ocupan plaza en el grupo en `$date`. */
    public function occupancy(int $groupId, CarbonImmutable $date): int
    {
        return $this->roster->occupancyOfGroup($groupId, $date);
    }

    /**
     * Concesiones del grupo sin consumo ni anulación, la más antigua primero.
     *
     * @return Builder<InfantRatioException>
     */
    public function openGrants(int $groupId): Builder
    {
        return InfantRatioException::query()
            ->where('group_id', $groupId)
            ->where('kind', InfantRatioException::KIND_GRANT)
            ->whereNotIn('id', InfantRatioException::query()->where('group_id', $groupId)->whereNotNull('grant_id')->select('grant_id'))
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /** Aforo: máximo de la regla + concesiones vigentes + consumidas por matrículas que ocupan plaza en `$date`. */
    public function capacity(int $maximum, int $openExceptions, int $groupId, CarbonImmutable $date): int
    {
        return $maximum + $openExceptions + $this->consumedPlaces($groupId, $date);
    }

    /**
     * Plazas de excepción consumidas por matrículas que ocupan plaza en el grupo en `$date`. Con `$startedOnly`, solo las ya
     * iniciadas en la fecha: la misma vara con la que el registro diario cuenta a los alumnos (#985).
     */
    public function consumedPlaces(int $groupId, CarbonImmutable $date, ?int $excludingEnrollmentId = null, bool $startedOnly = false): int
    {
        $consumers = InfantRatioException::query()
            ->where('group_id', $groupId)
            ->where('kind', InfantRatioException::KIND_CONSUMPTION)
            ->pluck('enrollment_id')
            ->map(static fn ($id): int => (int) $id)
            ->unique()
            ->reject(static fn (int $id): bool => $id === $excludingEnrollmentId)
            ->all();

        if ($consumers === []) {
            return 0;
        }

        $occupying = array_map(static fn ($entry): int => $entry->enrollmentId, $this->roster->occupyingEnrollmentsOfGroup($groupId, $date, $startedOnly));

        return count(array_intersect($consumers, $occupying));
    }
}
