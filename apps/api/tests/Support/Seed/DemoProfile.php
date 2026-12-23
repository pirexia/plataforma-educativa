<?php

namespace Tests\Support\Seed;

/**
 * REQ-SEED `RN-SEED-26`/`-27`/`-28`, `OPEN-SEED-19`: los tres perfiles, definidos en código. El valor es a la vez la
 * clave del perfil y el slug del centro. El orden de los casos es fijo: el número de alumnos depende de él.
 */
enum DemoProfile: string
{
    case Concertado = 'demo-concertado';
    case Publico = 'demo-publico';
    case Privado = 'demo-privado';

    /** Módulos no esenciales del catálogo (`OPEN-SEED-08`); los esenciales no necesitan suscripción. */
    private const MODULES = ['acad', 'alum', 'asistencia', 'calif', 'fam_unit', 'inf', 'prl'];

    public const VOLUMES = ['reduced' => [300, 450], 'full' => [300, 1200]];

    public function centerName(): string
    {
        return match ($this) {
            self::Concertado => 'Colegio Demo Uno',
            self::Publico => 'CEIP Demo Dos',
            self::Privado => 'Colegio Demo Tres',
        };
    }

    /**
     * @return list<string>
     */
    public function modules(): array
    {
        return array_values(array_diff(self::MODULES, match ($this) {
            self::Concertado => [],
            self::Publico => ['prl', 'inf'],
            self::Privado => ['inf'],
        }));
    }

    public function primaryColor(): string
    {
        return match ($this) {
            self::Concertado => '#1F4E79',
            self::Publico => '#2E6B30',
            self::Privado => '#7A1F4E',
        };
    }

    public function adminEmail(): string
    {
        return "admin.{$this->value}@example.com";
    }

    /**
     * Alumnos por centro: enteros distintos en los tres (`CA-SEED-011`), calculados siempre para los tres perfiles en
     * orden fijo, así que no dependen de qué perfiles se pidan. Si coinciden, se deriva el siguiente valor
     * (`funcional.md §5`).
     *
     * @return array<string, int>
     */
    public static function studentCounts(int $seed, string $volume): array
    {
        [$min, $max] = self::VOLUMES[$volume];
        $counts = [];

        foreach (self::cases() as $profile) {
            $random = SeedRandom::for($seed, $profile->value, 'students', 0);

            do {
                $count = $random->getInt($min, $max);
            } while (in_array($count, $counts, true));

            $counts[$profile->value] = $count;
        }

        return $counts;
    }
}
