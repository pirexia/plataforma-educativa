<?php

namespace App\Modules\Inf\Infrastructure\Jobs;

use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Curso\Domain\AcademicYearContext;
use App\Modules\Inf\Application\InfantRatioCapacity;
use App\Modules\Inf\Domain\Models\InfantGroup;
use App\Modules\Inf\Domain\Models\InfantRatioRecord;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * REQ-INF/funcional.md §13.2.2 punto 7, datos.md §1.5, operacion.md §4 y §5 (1.18-a2, `REQ-INF-001`, `RN-INF-09`,
 * `OPEN-INF-34`, `CA-INF-012`, `-103`): registro diario de ratio de un centro. Una fila por grupo con tramo del curso activo;
 * cuenta los alumnos con matrícula iniciada que ocupan plaza en `$date` (bajas a futuro incluidas).
 *
 * Idempotente: se inserta por instancia (así se audita, `INV-003`) y el duplicado se absorbe fila a fila con un punto de
 * guardado. La fecha, calculada en la zona del centro, viaja en el trabajo: un reintento al día siguiente no la cambia.
 */
class RecordDailyRatios implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $tenantId,
        public readonly string $date,
    ) {}

    public function handle(TenantContext $tenantContext, AcademicYearContext $years, InfantRatioCapacity $capacity, EnrollmentRoster $roster): void
    {
        $tenantContext->runFor($this->tenantId, function () use ($years, $capacity, $roster): void {
            $year = $years->active();
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $this->date);
            $recorded = 0;
            $exceeded = 0;

            $bands = $year === null || $date === null ? [] : InfantGroup::query()
                ->where('academic_year_id', $year->id)->orderBy('group_id')->pluck('age_band', 'group_id')->all();

            foreach ($bands as $groupId => $band) {
                $record = $this->record($capacity, $roster, $year->id, (int) $groupId, (string) $band, $date);

                if ($record !== null) {
                    $recorded++;
                    $exceeded += $record->exceeded ? 1 : 0;
                }
            }

            Log::info('inf.ratio_records.daily', [
                'tenant_id' => $this->tenantId,
                'record_date' => $this->date,
                'groups_recorded' => $recorded,
                'groups_exceeded' => $exceeded,
            ]);
        });
    }

    /** La fila creada, o `null` si ya había una de ese grupo y fecha. */
    private function record(InfantRatioCapacity $capacity, EnrollmentRoster $roster, int $yearId, int $groupId, string $band, CarbonImmutable $date): ?InfantRatioRecord
    {
        return DB::transaction(function () use ($capacity, $roster, $yearId, $groupId, $band, $date): ?InfantRatioRecord {
            // El mismo bloqueo por grupo que el veto y el consumo: las cifras de la fila, que no se corrige, son coherentes.
            $capacity->lockGroup($groupId);

            $students = count(array_unique(array_map(
                static fn (RosterEntry $entry): int => $entry->studentPersonId,
                $roster->occupyingEnrollmentsOfGroup($groupId, $date, startedOnly: true),
            )));
            $maximum = $capacity->maximumOf($yearId, $groupId);
            $places = $capacity->consumedPlaces($groupId, $date, startedOnly: true);

            try {
                return DB::transaction(fn (): InfantRatioRecord => InfantRatioRecord::create([
                    'academic_year_id' => $yearId,
                    'group_id' => $groupId,
                    'record_date' => $date->toDateString(),
                    'age_band' => $band,
                    'active_enrollments' => $students,
                    'max_allowed' => $maximum,
                    'exception_places' => $places,
                    'exceeded' => $maximum !== null && $students > $maximum + $places,
                ]));
            } catch (UniqueConstraintViolationException) {
                return null;
            }
        });
    }
}
