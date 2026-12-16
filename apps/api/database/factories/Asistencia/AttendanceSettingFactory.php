<?php

namespace Database\Factories\Asistencia;

use App\Modules\Asistencia\Domain\Models\AttendanceSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * REQ-ACAD/asistencia.md §5.3 (1.13-b T1). Ajustes del centro en curso con un umbral de 3 faltas. Datos ficticios
 * (`REQ-SEED-005`).
 *
 * @extends Factory<AttendanceSetting>
 */
class AttendanceSettingFactory extends Factory
{
    protected $model = AttendanceSetting::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'unjustified_absence_threshold' => 3,
        ];
    }
}
