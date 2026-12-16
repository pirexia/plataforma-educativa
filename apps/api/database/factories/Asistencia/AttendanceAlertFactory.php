<?php

namespace Database\Factories\Asistencia;

use App\Modules\Alum\Domain\Models\Enrollment;
use App\Modules\Asistencia\Domain\Models\AttendanceAlert;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * REQ-ACAD/asistencia.md §5.3 (1.13-b T1). Por defecto crea una matrícula con grupo (y con ella curso académico) y una
 * alerta `abierta` de 3 faltas con umbral 3, del mismo curso y grupo. Para colgarla de una matrícula existente se pasan
 * `enrollment_id`, `academic_year_id` y `group_id`. Datos ficticios (`REQ-SEED-005`).
 *
 * @extends Factory<AttendanceAlert>
 */
class AttendanceAlertFactory extends Factory
{
    protected $model = AttendanceAlert::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'enrollment_id' => fn (): int => Enrollment::factory()->inGroup()->create()->id,
            'academic_year_id' => fn (array $attributes): int => (int) Enrollment::query()->findOrFail($attributes['enrollment_id'])->academic_year_id,
            'group_id' => fn (array $attributes): int => (int) Enrollment::query()->findOrFail($attributes['enrollment_id'])->group_id,
            'absence_count' => 3,
            'threshold' => 3,
            'status' => 'abierta',
            'attended_by' => null,
            'attended_at' => null,
        ];
    }
}
