<?php

namespace Database\Factories\Asistencia;

use App\Models\User;
use App\Modules\Alum\Domain\Models\Enrollment;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * REQ-ACAD/asistencia.md §5.1 (1.13-a2). Fuera del espacio `App`, como las demás factorías, para que `REQ-SEED` pueda
 * usarla sin violar AR-01/AR-02. Por defecto crea una matrícula con grupo (y con ella curso académico, etapa y curso de
 * etapa) y un pase **diario** de ese grupo con la lista de esa matrícula; para colgarlo de una estructura existente se
 * pasan `academic_year_id`, `group_id` y `roster_enrollment_ids` (con `roster_size` coherente). Datos ficticios
 * (`REQ-SEED-005`).
 *
 * @extends Factory<AttendanceRoll>
 */
class AttendanceRollFactory extends Factory
{
    protected $model = AttendanceRoll::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            '_enrollment' => fn (): int => Enrollment::factory()->inGroup()->create()->id,
            'academic_year_id' => fn (array $attributes): int => (int) Enrollment::query()->findOrFail($attributes['_enrollment'])->academic_year_id,
            'group_id' => fn (array $attributes): int => (int) Enrollment::query()->findOrFail($attributes['_enrollment'])->group_id,
            'roll_date' => '2027-10-04',
            'timetable_session_id' => null,
            'subject_id' => null,
            'version' => 1,
            'taken_by' => User::factory(),
            'recorded_at' => null,
            'roster_enrollment_ids' => fn (array $attributes): array => [(int) $attributes['_enrollment']],
            'roster_size' => fn (array $attributes): int => count($attributes['roster_enrollment_ids']),
        ];
    }

    /** @param  array<string, mixed>  $attributes */
    public function newModel(array $attributes = []): AttendanceRoll
    {
        // `_enrollment` solo sirve para derivar curso, grupo y lista; no es una columna.
        unset($attributes['_enrollment']);

        return parent::newModel($attributes);
    }
}
