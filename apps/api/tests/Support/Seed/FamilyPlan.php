<?php

namespace Tests\Support\Seed;

/**
 * REQ-SEED bloque `familias` (`RN-SEED-29`, `CA-SEED-012`): qué alumnos forman cada unidad, sus tutores, la restricción
 * judicial, las decisiones de imagen y los autorizados de recogida. Función pura de (perfil, número de alumnos, semilla):
 * cada lote y el verificador recalculan el mismo plan. Los alumnos se identifican por su posición en `StudentPlan`.
 *
 * El esquema no modela la custodia compartida: una unidad `compartida` tiene los mismos dos tutores legales que una
 * `biparental` y solo se distingue en el plan.
 */
final class FamilyPlan
{
    public const LEVELS = ['web', 'redes_sociales'];

    /** Estados de partida: los tres primeros alumnos de las tres primeras unidades los cubren en los dos niveles. */
    private const OUTCOMES = ['autorizo', 'no_autorizo', 'pendiente'];

    /** Una de cada cuántas unidades tiene tutores con cuenta activa y rol `tutor_legal`. */
    private const ACTIVE_EVERY = 4;

    /** Una de cada cuántas unidades tiene un autorizado de recogida. */
    private const PICKUP_EVERY = 10;

    /**
     * `guardians[].number` numera a los tutores del centro (correo y documento); `consents[alumno][nivel]` es el estado que
     * se busca; `revoked` es la posición del tutor con el acceso revocado.
     *
     * @return list<array{kind: string, students: list<int>, guardians: list<array{number: int, relationship: string, active: bool}>, revoked: ?int, pickup: bool, consents: array<int, array<string, string>>}>
     */
    public static function units(DemoProfile $profile, int $count, int $seed): array
    {
        $random = SeedRandom::for($seed, $profile->value, 'familias.plan', 0);
        $students = $random->shuffleArray(range(0, $count - 1));

        // Hermanos: un grupo de tres y el resto de parejas, hasta cerca del 16 % del alumnado.
        $groups = [array_splice($students, 0, 3)];

        for ($i = 0, $pairs = max(1, intdiv($count * 7, 100)); $i < $pairs; $i++) {
            $groups[] = array_splice($students, 0, 2);
        }

        foreach ($students as $student) {
            $groups[] = [$student];
        }

        // Las restricciones judiciales: unidades biparentales de un solo alumno, al menos una por centro.
        $single = array_keys(array_filter($groups, fn (array $g): bool => count($g) === 1));
        $restricted = array_slice($random->shuffleArray($single), 0, max(1, intdiv($count, 300)));
        $units = [];
        $number = 0;

        foreach ($groups as $index => $group) {
            $roll = $random->getInt(1, 100);
            $kind = match (true) {
                in_array($index, $restricted, true) => 'biparental',
                // Las tres formas están siempre.
                $index < 3 => ['biparental', 'monoparental', 'compartida'][$index],
                $roll <= 65 => 'biparental',
                $roll <= 85 => 'monoparental',
                default => 'compartida',
            };
            $revoked = in_array($index, $restricted, true) ? 1 : null;
            $relationships = $kind === 'monoparental' ? [$random->getInt(1, 100) <= 80 ? 'madre' : 'padre'] : ['madre', 'padre'];
            $guardians = [];

            foreach ($relationships as $relationship) {
                $guardians[] = ['number' => ++$number, 'relationship' => $relationship, 'active' => $revoked !== null || $index % self::ACTIVE_EVERY === 0];
            }

            $consents = [];

            foreach ($group as $student) {
                foreach (self::LEVELS as $position => $level) {
                    $draw = $random->getInt(1, 100);
                    $consents[$student][$level] = match (true) {
                        $index < 3 && $student === $group[0] => self::OUTCOMES[($index + $position) % 3],
                        $draw <= 60 => 'autorizo',
                        $draw <= 75 => 'no_autorizo',
                        default => 'pendiente',
                    };
                }
            }

            $units[] = [
                'kind' => $kind, 'students' => $group, 'guardians' => $guardians, 'revoked' => $revoked,
                'pickup' => $revoked === null && $index % self::PICKUP_EVERY === 1, 'consents' => $consents,
            ];
        }

        return $units;
    }
}
