<?php

namespace App\Modules\Inf\Application;

use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\GroupSummary;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Curso\Domain\AcademicYearSummary;
use App\Modules\Inf\Domain\Models\InfantCycleLevel;
use App\Modules\Inf\Domain\Models\InfantGroup;
use App\Modules\Inf\Domain\Models\InfantRatioRule;
use Carbon\CarbonImmutable;

/**
 * REQ-INF/api.md §1.4, funcional.md §5.1 (`RN-INF-05`, `-08`; `OPEN-INF-29` = A), 1.18-a1: estado de ratio en directo. Un
 * elemento por grupo vivo de las etapas marcadas, tenga o no tramo. `active_enrollments` es el de la fecha pedida;
 * `total_active_enrollments` (todas las del curso, lo que cuenta el veto) decide `state`. Las matrículas se cuentan por la
 * interfaz de `alum`. El aforo (con excepciones, 1.18-a2) sale de `InfantRatioCapacity`.
 */
final class InfantRatioStatus
{
    public function __construct(
        private readonly GroupDirectory $groups,
        private readonly EnrollmentRoster $roster,
        private readonly TenantSettingsReader $settings,
        private readonly InfantRatioCapacity $ratio,
        private readonly InfantCycleAuthorizationService $authorizations,
    ) {}

    /** La fecha pedida (hoy en la zona del centro si no viene); no puede ser futura. */
    public function date(?string $date): CarbonImmutable
    {
        $timezone = $this->settings->timezone();
        $today = CarbonImmutable::now($timezone)->startOfDay();

        if ($date === null) {
            return $today;
        }

        $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $date, $timezone);

        if ($parsed === null || $parsed->greaterThan($today)) {
            throw InfErrors::invalid('date', 'inf.validation.date_in_future');
        }

        return $parsed;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function forYear(AcademicYearSummary $year, CarbonImmutable $date): array
    {
        $groups = [];

        foreach (InfantCycleLevel::query()->where('academic_year_id', $year->id)->orderBy('education_level_id')->get() as $level) {
            array_push($groups, ...$this->groups->liveOfEducationLevel((int) $level->education_level_id));
        }

        $bands = InfantGroup::query()->where('academic_year_id', $year->id)->pluck('age_band', 'group_id')->all();
        $maximums = InfantRatioRule::query()->where('academic_year_id', $year->id)->pluck('max_students_per_group', 'age_band')->all();

        // Las excepciones y la autorización son siempre el estado actual: la fecha pedida no les afecta (§13.2.2, punto 8).
        $authorization = $this->authorizations->aggregateState()?->value;

        return array_map(fn (GroupSummary $group): array => $this->row($group, $bands[$group->id] ?? null, $maximums, $date, $authorization), $groups);
    }

    /**
     * @param  array<string, int>  $maximums
     * @return array<string, mixed>
     */
    private function row(GroupSummary $group, ?string $band, array $maximums, CarbonImmutable $date, ?string $authorization): array
    {
        $max = $band !== null && isset($maximums[$band]) ? (int) $maximums[$band] : null;
        $today = $this->ratio->today();
        $total = $this->ratio->occupancy($group->id, $today);
        $openExceptions = $this->ratio->openGrants($group->id)->count();
        $capacity = $max === null ? null : $max + $openExceptions + $this->ratio->consumedPlaces($group->id, $today);

        return [
            'group' => ['public_id' => $group->publicId, 'code' => $group->code, 'name' => $group->name],
            'age_band' => $band,
            'active_enrollments' => count($this->roster->activeEnrollmentsOfGroup($group->id, $date)),
            'total_active_enrollments' => $total,
            'max_students_per_group' => $max,
            'open_exceptions' => $openExceptions,
            'capacity' => $capacity,
            'state' => match (true) {
                $capacity === null => 'sin_control',
                $total < $capacity => 'con_plazas',
                $total === $capacity => 'completo',
                default => 'excedido',
            },
            'authorization_state' => $authorization,
        ];
    }
}
