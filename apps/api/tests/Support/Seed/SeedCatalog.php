<?php

namespace Tests\Support\Seed;

use Random\Randomizer;

/**
 * REQ-SEED `RN-SEED-25`: catálogos propios, portados de `seed/catalogos.py`. No dependen de ninguna biblioteca.
 */
final class SeedCatalog
{
    public const GIVEN_NAMES = [
        'Adriana', 'Adrián', 'Alba', 'Alejandra', 'Alicia', 'Álvaro', 'Ana', 'Andrea', 'Andrés', 'Antonio', 'Beatriz',
        'Blanca', 'Bruno', 'Carla', 'Carlos', 'Carlota', 'Carmen', 'Celia', 'Clara', 'Claudia', 'Cristina', 'César',
        'Daniel', 'Daniela', 'David', 'Diego', 'Eduardo', 'Elena', 'Elsa', 'Emma', 'Enrique', 'Eva', 'Fernando',
        'Francisco', 'Gabriel', 'Gema', 'Gonzalo', 'Guillermo', 'Hugo', 'Héctor', 'Ignacio', 'Inés', 'Irene', 'Isabel',
        'Iván', 'Jaime', 'Javier', 'Jorge', 'José', 'Juan', 'Julia', 'Laura', 'Leire', 'Leo', 'Lucas', 'Lucía', 'Luis',
        'Luna', 'Manuel', 'Manuela', 'Marcos', 'Marina', 'Mario', 'Marta', 'Martina', 'Martín', 'Mateo', 'Miguel',
        'Mónica', 'Natalia', 'Nicolás', 'Noa', 'Nuria', 'Olivia', 'Óscar', 'Pablo', 'Paula', 'Pedro', 'Pilar',
        'Rafael', 'Raquel', 'Raúl', 'Rocío', 'Rodrigo', 'Rosa', 'Rubén', 'Samuel', 'Sandra', 'Santiago', 'Sara',
        'Sergio', 'Silvia', 'Sofía', 'Teresa', 'Tomás', 'Valeria', 'Vega', 'Víctor',
    ];

    public const FAMILY_NAMES = [
        'Álvarez', 'Arias', 'Blanco', 'Bravo', 'Cabrera', 'Calvo', 'Campos', 'Cano', 'Carrasco', 'Castillo', 'Castro',
        'Crespo', 'Delgado', 'Díaz', 'Domínguez', 'Durán', 'Esteban', 'Fernández', 'Ferrer', 'Flores', 'Gallego',
        'García', 'Gil', 'Giménez', 'Gómez', 'González', 'Guerrero', 'Gutiérrez', 'Hernández', 'Herrera', 'Ibáñez',
        'Iglesias', 'Jiménez', 'León', 'Lorenzo', 'Lozano', 'Lucas', 'Marín', 'Márquez', 'Martín', 'Martínez',
        'Medina', 'Méndez', 'Molina', 'Montero', 'Morales', 'Moreno', 'Muñoz', 'Navarro', 'Nieto', 'Núñez', 'Ortega',
        'Ortiz', 'Parra', 'Pascual', 'Pastor', 'Peña', 'Pérez', 'Prieto', 'Ramírez', 'Ramos', 'Reyes', 'Rey',
        'Rodríguez', 'Rojas', 'Román', 'Romero', 'Rubio', 'Ruiz', 'Sáez', 'Sánchez', 'Santana', 'Santos', 'Serrano',
        'Soler', 'Soto', 'Suárez', 'Torres', 'Vargas', 'Vázquez', 'Vega', 'Velasco', 'Vicente', 'Vidal',
    ];

    /** Idiomas preferidos, con peso: la mayoría en castellano. */
    private const LOCALES = ['es-ES', 'es-ES', 'es-ES', 'es-ES', 'es-ES', 'es-ES', 'en', 'de', 'fr'];

    /**
     * @return array{0: string, 1: string} nombre y primer apellido
     */
    public static function personName(Randomizer $random): array
    {
        return [self::pick($random, self::GIVEN_NAMES), self::familyName($random)];
    }

    public static function familyName(Randomizer $random): string
    {
        return self::pick($random, self::FAMILY_NAMES);
    }

    public static function locale(Randomizer $random): string
    {
        return self::pick($random, self::LOCALES);
    }

    /**
     * @param  list<string>  $values
     */
    private static function pick(Randomizer $random, array $values): string
    {
        return $values[$random->getInt(0, count($values) - 1)];
    }
}
