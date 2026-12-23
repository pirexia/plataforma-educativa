<?php

namespace Tests\Support\Seed;

use Random\Randomizer;

/**
 * REQ-SEED §4.3, `OPEN-SEED-03` = A: pasaporte ficticio con prefijo reconocible para casi todas las personas y `dni`/`nie`
 * con la letra de control deliberadamente incorrecta para un grupo pequeño y fijo (se escriben por debajo de la
 * validación de `Core`, así que esas personas no se pueden editar sin corregir el documento). La comprobación de la letra
 * es propia: `core.documents.validate_check_digit` puede estar apagada en desarrollo.
 */
final class SyntheticDocuments
{
    public const PASSPORT_PREFIX = 'DEMO';

    private const LETTERS = 'TRWAGMYFPDXBNJZSQVHLCKE';

    public static function passport(string $series, int $number): string
    {
        return self::PASSPORT_PREFIX.$series.sprintf('%05d', $number);
    }

    public static function invalidDni(Randomizer $random): string
    {
        $digits = sprintf('%08d', $random->getInt(1, 99_999_999));

        return $digits.self::wrongLetter((int) $digits);
    }

    public static function invalidNie(Randomizer $random): string
    {
        $digits = sprintf('%07d', $random->getInt(1, 9_999_999));

        // Prefijo X: equivale a 0 en el cálculo de la letra.
        return 'X'.$digits.self::wrongLetter((int) $digits);
    }

    public static function hasValidCheckLetter(string $number): bool
    {
        if (preg_match('/^([XYZ]?)([0-9]{7,8})([A-Z])$/', strtoupper($number), $parts) !== 1) {
            return false;
        }

        $prefix = ['' => '', 'X' => '0', 'Y' => '1', 'Z' => '2'][$parts[1]];

        return self::LETTERS[(int) ($prefix.$parts[2]) % 23] === $parts[3];
    }

    private static function wrongLetter(int $number): string
    {
        return self::LETTERS[($number % 23 + 1) % 23];
    }
}
