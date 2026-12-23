<?php

namespace App\Modules\Inf\Application;

use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Curso\Domain\AcademicYearSummary;
use App\Modules\Inf\Domain\Models\InfantRatioRecord;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * REQ-INF/api.md §1.6 (1.18-a2, `REQ-INF-001`, `RN-INF-09`): consulta del registro diario de ratio. Solo lectura: las filas
 * las escribe la tarea diaria.
 */
final class InfantRatioRecordService
{
    public function __construct(private readonly GroupDirectory $groups) {}

    /**
     * Filas del curso por `record_date` (desempate por `id`). Un `group` que no es de ese curso da lista vacía.
     *
     * @param  array{group: ?string, from: ?string, to: ?string, exceeded: ?bool}  $filters
     * @return LengthAwarePaginator<int, InfantRatioRecord>
     */
    public function page(AcademicYearSummary $year, array $filters, bool $descending, int $page, int $perPage): LengthAwarePaginator
    {
        $query = InfantRatioRecord::query()->where('academic_year_id', $year->id);

        if ($filters['group'] !== null) {
            $group = $this->groups->findByPublicId($filters['group']);
            $query->where('group_id', $group !== null && $group->academicYearId === $year->id ? $group->id : 0);
        }

        if ($filters['from'] !== null) {
            $query->where('record_date', '>=', $filters['from']);
        }

        if ($filters['to'] !== null) {
            $query->where('record_date', '<=', $filters['to']);
        }

        if ($filters['exceeded'] !== null) {
            $query->where('exceeded', $filters['exceeded']);
        }

        $direction = $descending ? 'desc' : 'asc';

        return $query->orderBy('record_date', $direction)->orderBy('id', $direction)->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * Pone en cada fila el atributo efímero `view` con el que la presenta su recurso, con una consulta para todos los grupos.
     *
     * @param  list<InfantRatioRecord>  $records
     */
    public function attachViews(array $records): void
    {
        $groups = $this->groups->findManyById(array_values(array_unique(array_map(static fn (InfantRatioRecord $r): int => (int) $r->group_id, $records))));

        foreach ($records as $record) {
            $group = $groups[(int) $record->group_id] ?? null;

            $record->setAttribute('view', [
                'group' => $group === null ? null : ['public_id' => $group->publicId, 'code' => $group->code, 'name' => $group->name],
                'record_date' => $record->record_date->toDateString(),
                'age_band' => $record->age_band,
                'active_enrollments' => $record->active_enrollments,
                'max_allowed' => $record->max_allowed,
                'exception_places' => $record->exception_places,
                'exceeded' => $record->exceeded,
            ]);
        }
    }
}
