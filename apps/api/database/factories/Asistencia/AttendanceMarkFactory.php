<?php

namespace Database\Factories\Asistencia;

use App\Modules\Asistencia\Domain\Models\AttendanceMark;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * REQ-ACAD/asistencia.md §5.2 (1.13-a2). Por defecto crea un pase (con su matrícula y grupo) y una `falta` de la matrícula
 * de su lista guardada, del mismo curso académico. Datos ficticios (`REQ-SEED-005`).
 *
 * @extends Factory<AttendanceMark>
 */
class AttendanceMarkFactory extends Factory
{
    protected $model = AttendanceMark::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'roll_id' => fn (): int => AttendanceRoll::factory()->create()->id,
            'academic_year_id' => fn (array $attributes): int => (int) AttendanceRoll::query()->findOrFail($attributes['roll_id'])->academic_year_id,
            'enrollment_id' => fn (array $attributes): int => AttendanceRoll::query()->findOrFail($attributes['roll_id'])->roster_enrollment_ids[0],
            'mark_type' => 'falta',
            'justified_at' => null,
            'justified_by' => null,
        ];
    }
}
