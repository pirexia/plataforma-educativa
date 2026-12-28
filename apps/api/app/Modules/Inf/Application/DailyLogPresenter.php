<?php

namespace App\Modules\Inf\Application;

use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Alum\Domain\EnrollmentDayEntry;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Modules\Inf\Domain\Models\DailyLog;
use App\Modules\Inf\Domain\Models\DailyLogEntry;
use Carbon\CarbonImmutable;

/**
 * REQ-INF/api.md §2 (1.18-b, `REQ-INF-003`): forma del parte y de sus anotaciones (personal y familia). Solo `public_id`;
 * nombres por `PersonDirectory`. No autoriza ni audita: lo hace quien llama.
 */
final class DailyLogPresenter
{
    public function __construct(
        private readonly EnrollmentRoster $roster,
        private readonly PersonDirectory $people,
        private readonly GroupDirectory $groups,
        private readonly AcademicYearDirectory $years,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function log(DailyLog $log): array
    {
        $alumn = $this->roster->entriesByIds([(int) $log->enrollment_id])[(int) $log->enrollment_id] ?? null;
        $date = $log->log_date->format('Y-m-d');
        $student = $alumn === null ? null
            : ($this->roster->dayEntriesByPublicIds([$alumn->publicId], CarbonImmutable::createFromFormat('!Y-m-d', $date))[$alumn->publicId] ?? null);
        $name = $student === null ? '' : ($this->people->refsByIds([$student->studentPersonId])[$student->studentPersonId]->displayName ?? '');

        return $this->logWith($log, $student, $name);
    }

    /**
     * Varios partes (detalle e histórico) con sus alumnos en un solo lote. Los que no estén en `$staffIds` se presentan como
     * a la familia (sin `client_ref`, api.md §2).
     *
     * @param  list<DailyLog>  $logs
     * @param  list<int>  $staffIds
     * @return list<array<string, mixed>>
     */
    public function many(array $logs, array $staffIds): array
    {
        if ($logs === []) {
            return [];
        }

        $enrollments = $this->roster->entriesByIds(array_values(array_unique(array_map(static fn (DailyLog $l): int => (int) $l->enrollment_id, $logs))));
        $publicIds = array_values(array_map(static fn ($e): string => $e->publicId, $enrollments));
        // Persona y ficha no dependen de la fecha: vale cualquiera del lote.
        $students = [];

        foreach ($publicIds === [] ? [] : $this->roster->dayEntriesByPublicIds($publicIds, CarbonImmutable::createFromFormat('!Y-m-d', $logs[0]->log_date->format('Y-m-d'))) as $student) {
            $students[$student->enrollmentId] = $student;
        }

        $names = $this->people->refsByIds(array_values(array_map(static fn (EnrollmentDayEntry $s): int => $s->studentPersonId, $students)));

        return array_map(function (DailyLog $log) use ($students, $names, $staffIds): array {
            $student = $students[(int) $log->enrollment_id] ?? null;

            return $this->logWith($log, $student, $student === null ? '' : ($names[$student->studentPersonId]->displayName ?? ''), ! in_array((int) $log->id, $staffIds, true));
        }, $logs);
    }

    /**
     * Como `log()` con la matrícula y el nombre ya resueltos (lista del día, sin una consulta por fila).
     *
     * @return array<string, mixed>
     */
    public function logWith(DailyLog $log, ?EnrollmentDayEntry $student, string $name, bool $family = false): array
    {
        $group = $this->groups->findById((int) $log->group_id);

        return [
            'public_id' => $log->public_id,
            'academic_year' => $this->years->findById((int) $log->academic_year_id)?->publicId,
            'log_date' => $log->log_date->format('Y-m-d'),
            'group' => $group === null ? null : ['public_id' => $group->publicId, 'name' => $group->name],
            'enrollment' => $student === null ? null : ['public_id' => $student->publicId],
            'student' => $student === null ? null : ['public_id' => $student->studentPublicId, 'display_name' => $name],
            'mood' => $log->mood,
            'day_notes' => $log->day_notes,
            'status' => $log->status,
            'published_at' => $log->published_at,
            'entries' => $log->entries
                ->sortBy(static fn (DailyLogEntry $e): array => [$e->occurred_at === null ? 1 : 0, (string) $e->occurred_at, (int) $e->id])
                ->map(fn (DailyLogEntry $e): array => $this->entry($e, $family))->values()->all(),
            'created_at' => $log->created_at,
            'updated_at' => $log->updated_at,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function entry(DailyLogEntry $entry, bool $family = false): array
    {
        $data = [
            'public_id' => $entry->public_id,
            'kind' => $entry->kind,
            'occurred_at' => $entry->occurred_at === null ? null : substr((string) $entry->occurred_at, 0, 5),
            'meal_service' => $entry->meal_service,
            'meal_amount' => $entry->meal_amount,
            'sleep_minutes' => $entry->sleep_minutes,
            'sleep_quality' => $entry->sleep_quality,
            'hygiene_kind' => $entry->hygiene_kind,
            'supply_item' => $entry->supply_item,
            'detail' => $entry->detail,
            'client_ref' => $entry->client_ref,
            'created_at' => $entry->created_at,
            'updated_at' => $entry->updated_at,
        ];

        // La familia no recibe `client_ref` ni autoría (minimización, api.md §2).
        if ($family) {
            unset($data['client_ref']);
        }

        return $data;
    }
}
