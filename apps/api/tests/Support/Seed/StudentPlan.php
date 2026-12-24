<?php

namespace Tests\Support\Seed;

/**
 * REQ-SEED bloque `alumnado` (`RN-SEED-29`, `CA-SEED-019`): qué alumno va a qué grupo, quién repite y quién entra o sale a
 * mitad de curso. Función pura de (perfil, número de alumnos, semilla): cada lote y el verificador recalculan el mismo
 * plan. El esquema no modela la repetición: un repetidor es quien tiene un año más que su cohorte.
 */
final class StudentPlan
{
    /** Etapas en las que se puede repetir curso. */
    private const REPEATABLE = ['PRI', 'ESO', 'BAC'];

    private const WITHDRAWAL_REASONS = ['traslado', 'baja_voluntaria', 'otro'];

    /** Meses de las altas y las bajas: `[años después del inicio del curso, mes]`. */
    private const LATE_MONTHS = [[0, 10], [0, 11], [1, 1], [1, 2]];

    private const WITHDRAWAL_MONTHS = [[1, 2], [1, 3], [1, 4]];

    /**
     * Un elemento por alumno, en el orden de los grupos de `AcademicPlan`. `enrolled` es `[desfase de año, 'MM-DD']` de un
     * alta a mitad de curso (`null`: al empezar) y `withdrawn`, `[desfase, 'MM-DD', motivo]` de una baja.
     *
     * @return list<array{level: string, course: string, group: string, repeater: bool, enrolled: ?array{0: int, 1: string}, withdrawn: ?array{0: int, 1: string, 2: string}}>
     */
    public static function students(DemoProfile $profile, int $count, int $seed): array
    {
        $random = SeedRandom::for($seed, $profile->value, 'alumnado.plan', 0);
        $students = [];

        foreach (AcademicPlan::groups($profile, $count) as $group) {
            for ($i = 0; $i < $group['size']; $i++) {
                $students[] = ['level' => $group['level'], 'course' => $group['course'], 'group' => $group['code'], 'repeater' => false, 'enrolled' => null, 'withdrawn' => null];
            }
        }

        foreach (self::REPEATABLE as $level) {
            $candidates = array_keys(array_filter($students, fn (array $s): bool => $s['level'] === $level));

            if ($candidates === []) {
                continue;
            }

            foreach (array_slice($random->shuffleArray($candidates), 0, max(1, intdiv(count($candidates) * 3, 100))) as $index) {
                $students[$index]['repeater'] = true;
            }
        }

        $share = max(1, intdiv($count * 2, 100));
        $date = fn (array $months): array => [
            ($month = $months[$random->getInt(0, count($months) - 1)])[0],
            sprintf('%02d-%02d', $month[1], $random->getInt(3, 27)),
        ];
        $late = array_slice($random->shuffleArray(array_keys($students)), 0, $share);

        foreach ($late as $index) {
            $students[$index]['enrolled'] = $date(self::LATE_MONTHS);
        }

        // Sin bajas en el primer ciclo: el grupo lleno (`CA-SEED-049`) sigue lleno en cualquier fecha.
        $leaving = array_diff(array_keys(array_filter($students, fn (array $s): bool => $s['level'] !== 'INF03')), $late);

        foreach (array_slice($random->shuffleArray(array_values($leaving)), 0, $share) as $position => $index) {
            $students[$index]['withdrawn'] = [...$date(self::WITHDRAWAL_MONTHS), self::WITHDRAWAL_REASONS[$position % count(self::WITHDRAWAL_REASONS)]];
        }

        return $students;
    }
}
