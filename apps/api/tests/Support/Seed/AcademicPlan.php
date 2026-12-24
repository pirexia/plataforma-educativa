<?php

namespace Tests\Support\Seed;

use RuntimeException;

/**
 * REQ-SEED bloques `estructura` y `alumnado`: reparto determinista del alumnado en grupos y plan de docencia. Funciones
 * puras: el bloque `estructura` las usa para repartir su trabajo en lotes (cada lote recalcula el mismo plan) y el de
 * `alumnado` para saber cuántos alumnos van en cada grupo.
 */
final class AcademicPlan
{
    private const MAX_WEEKLY_SESSIONS = 20;

    /**
     * Techo de carga media: con materias de hasta 7 sesiones semanales, ningún docente supera las 30 franjas.
     */
    private const AVERAGE_LOAD = 22;

    /**
     * Reparto uniforme de `$students` entre los cursos del centro y, dentro de cada curso, entre las líneas que hacen falta
     * para no pasar del máximo ficticio por grupo. La suma de `size` es `$students`. En el primer ciclo de Infantil la
     * primera línea de cada curso va llena y el resto se reparte entre las demás (`CA-SEED-049`: hay un grupo lleno).
     *
     * @return list<array{level: string, course: string, letter: string, code: string, size: int}>
     */
    public static function groups(DemoProfile $profile, int $students): array
    {
        $courses = [];

        foreach (array_keys(AcademicCatalog::levels($profile)) as $level) {
            foreach (AcademicCatalog::courses($level) as $course) {
                $courses[] = [$level, $course];
            }
        }

        $groups = [];

        foreach (self::split($students, count($courses)) as $index => $inCourse) {
            [$level, $course] = $courses[$index];

            $lines = (int) ceil($inCourse / $course['max']);
            $sizes = $level === 'INF03' && $lines > 1
                ? [$course['max'], ...self::split($inCourse - $course['max'], $lines - 1)]
                : self::split($inCourse, $lines);

            foreach ($sizes as $line => $size) {
                $letter = chr(ord('A') + $line);
                $groups[] = ['level' => $level, 'course' => $course['code'], 'letter' => $letter, 'code' => $course['code'].$letter, 'size' => $size];
            }
        }

        return $groups;
    }

    /**
     * Quién da cada materia a cada grupo, quién es su tutor y en qué franjas. Sin choques por construcción: la carga de cada
     * docente y la de cada grupo no pasan del número de franjas, y el grafo grupo-docente es bipartito, así que se colorean
     * sus aristas con las franjas (König).
     *
     * @param  int  $teachers  número de docentes; se identifican por su posición (0..n-1)
     * @return list<array{group: array{level: string, course: string, letter: string, code: string, size: int}, tutor: int, subjects: array<string, array{teacher: int, slots: list<int>}>}>
     */
    public static function teaching(DemoProfile $profile, int $students, int $teachers, int $seed): array
    {
        $random = SeedRandom::for($seed, $profile->value, 'estructura.plan', 0);
        $groups = self::groups($profile, $students);
        $weekly = min(self::MAX_WEEKLY_SESSIONS, intdiv(self::AVERAGE_LOAD * $teachers, count($groups)));
        $chunks = [];

        foreach ($groups as $g => $group) {
            $subjects = array_keys(AcademicCatalog::subjects($group['level']));

            foreach (self::split($weekly, count($subjects)) as $s => $count) {
                $chunks[] = [$g, $subjects[$s], $count];
            }
        }

        // Primero los bloques grandes, al docente menos cargado; el orden de docentes sale de la semilla.
        usort($chunks, fn (array $a, array $b): int => [$b[2], $a[0]] <=> [$a[2], $b[0]]);
        $order = $random->shuffleArray(range(0, $teachers - 1));
        $load = array_fill_keys($order, 0);
        $plan = array_map(fn (array $group): array => ['group' => $group, 'tutor' => -1, 'subjects' => []], $groups);
        $edges = [];

        foreach ($chunks as [$g, $subject, $count]) {
            $teacher = array_search(min($load), $load, true);
            $load[$teacher] += $count;
            $plan[$g]['subjects'][$subject] = ['teacher' => $teacher, 'slots' => []];

            for ($i = 0; $i < $count; $i++) {
                $edges[] = [$g, $teacher, $subject];
            }
        }

        foreach (self::colour($edges, count(AcademicCatalog::SLOTS) * AcademicCatalog::WEEKDAYS) as $index => $slot) {
            [$g, , $subject] = $edges[$index];
            $plan[$g]['subjects'][$subject]['slots'][] = $slot;
        }

        // Tutor: entre los docentes del grupo, el que menos tutorías lleva.
        $tutorships = array_fill(0, $teachers, 0);

        foreach ($plan as $g => $entry) {
            $candidates = array_column($entry['subjects'], 'teacher');
            usort($candidates, fn (int $a, int $b): int => [$tutorships[$a], $a] <=> [$tutorships[$b], $b]);
            $plan[$g]['tutor'] = $candidates[0];
            $tutorships[$candidates[0]]++;
        }

        return $plan;
    }

    /**
     * @return list<int> `$total` en `$parts` partes que difieren como mucho en uno
     */
    public static function split(int $total, int $parts): array
    {
        return array_map(fn (int $i): int => intdiv($total, $parts) + ($i < $total % $parts ? 1 : 0), range(0, $parts - 1));
    }

    /**
     * Coloreado de aristas de un multigrafo bipartito (grupo, docente) con cadenas alternas.
     *
     * @param  list<array{0: int, 1: int, 2: string}>  $edges
     * @return array<int, int> color por arista
     */
    private static function colour(array $edges, int $colours): array
    {
        /** @var array<string, array<int, int>> $at vértice => color => arista */
        $at = [];
        $colour = [];
        $free = function (string $vertex) use (&$at, $colours): int {
            for ($c = 0; $c < $colours; $c++) {
                if (! isset($at[$vertex][$c])) {
                    return $c;
                }
            }

            throw new RuntimeException('Seed timetable: not enough slots.');
        };

        foreach ($edges as $edge => [$g, $teacher]) {
            $group = "g{$g}";
            $staff = "t{$teacher}";
            $a = null;

            for ($c = 0; $c < $colours; $c++) {
                if (! isset($at[$group][$c]) && ! isset($at[$staff][$c])) {
                    $a = $c;
                    break;
                }
            }

            if ($a === null) {
                // `$a` libre en el grupo y `$b` en el docente: se intercambian a lo largo de la cadena que sale del docente.
                $a = $free($group);
                $b = $free($staff);
                $path = [];

                for ($vertex = $staff, $c = $a; isset($at[$vertex][$c]); $c = $c === $a ? $b : $a) {
                    $next = $at[$vertex][$c];
                    $path[] = $next;
                    [$pg, $pt] = $edges[$next];
                    $vertex = $vertex === "g{$pg}" ? "t{$pt}" : "g{$pg}";
                }

                foreach ($path as $step) {
                    unset($at['g'.$edges[$step][0]][$colour[$step]], $at['t'.$edges[$step][1]][$colour[$step]]);
                }

                foreach ($path as $step) {
                    $colour[$step] = $colour[$step] === $a ? $b : $a;
                    $at['g'.$edges[$step][0]][$colour[$step]] = $step;
                    $at['t'.$edges[$step][1]][$colour[$step]] = $step;
                }
            }

            $colour[$edge] = $a;
            $at[$group][$a] = $edge;
            $at[$staff][$a] = $edge;
        }

        ksort($colour);

        return $colour;
    }
}
