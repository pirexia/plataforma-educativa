<?php

namespace Tests\Support\Seed;

use Random\Randomizer;

/**
 * REQ-SEED `RN-SEED-25`: catálogos propios, portados de `seed/catalogos.py`. No dependen de ninguna biblioteca.
 */
final class SeedCatalog
{
    private const GIVEN_NAMES = [
        'Adrián', 'Alba', 'Alicia', 'Álvaro', 'Ana', 'Andrés', 'Beatriz', 'Bruno', 'Carla', 'Carlos', 'Carmen', 'Clara',
        'Daniel', 'Diego', 'Elena', 'Emma', 'Hugo', 'Inés', 'Irene', 'Javier', 'Julia', 'Laura', 'Lucas', 'Lucía',
        'Manuel', 'Marcos', 'Marta', 'Martín', 'Miguel', 'Nuria', 'Pablo', 'Paula', 'Raquel', 'Sara', 'Sergio', 'Sofía',
    ];

    private const FAMILY_NAMES = [
        'Álvarez', 'Arias', 'Blanco', 'Bravo', 'Cabrera', 'Calvo', 'Campos', 'Cano', 'Carrasco', 'Castillo', 'Castro',
        'Crespo', 'Delgado', 'Díaz', 'Domínguez', 'Durán', 'Esteban', 'Fernández', 'Ferrer', 'Flores', 'Gallego',
        'García', 'Gil', 'Gómez', 'González', 'Guerrero', 'Herrera', 'Ibáñez', 'Iglesias', 'Jiménez', 'León', 'Lorenzo',
    ];

    /**
     * @return array{0: string, 1: string} nombre y primer apellido
     */
    public static function personName(Randomizer $random): array
    {
        return [
            self::GIVEN_NAMES[$random->getInt(0, count(self::GIVEN_NAMES) - 1)],
            self::FAMILY_NAMES[$random->getInt(0, count(self::FAMILY_NAMES) - 1)],
        ];
    }
}
