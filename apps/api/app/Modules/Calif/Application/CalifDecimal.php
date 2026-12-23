<?php

namespace App\Modules\Calif\Application;

/**
 * REQ-CALIF/funcional.md `RN-CALIF-06`, `-31` (1.16-a): decimales de una calificación como **enteros escalados ×100**,
 * nunca `float` (`numeric(5,2)`; `calif` no importa la aplicación de `acad`, `INV-007`). Entrada cadena o número JSON.
 */
final class CalifDecimal
{
    private const MAX_DECIMALS = 2;

    /**
     * @return array{hundredths: int, decimals: int}|null `decimals`: cifras decimales significativas de la entrada (puede
     *                                                    superar 2: el llamador decide); `null` si no es un decimal con punto de hasta tres cifras enteras
     */
    public static function read(mixed $value): ?array
    {
        $text = match (true) {
            is_int($value) => (string) $value,
            is_float($value) && is_finite($value) => (string) $value,
            is_string($value) => $value,
            default => null,
        };

        if ($text === null || preg_match('/^(-?)(\d{1,3})(?:\.(\d{1,12}))?$/D', $text, $m) !== 1) {
            return null;
        }

        $fraction = rtrim($m[3] ?? '', '0');
        $hundredths = ((int) $m[2]) * 100 + (int) str_pad(substr($fraction, 0, self::MAX_DECIMALS), self::MAX_DECIMALS, '0');

        return ['hundredths' => $m[1] === '-' ? -$hundredths : $hundredths, 'decimals' => strlen($fraction)];
    }

    /** Valor de una columna `numeric(5,2)` o de un campo de escala a centésimas. */
    public static function hundredths(?string $stored): ?int
    {
        return $stored === null ? null : (self::read($stored)['hundredths'] ?? null);
    }

    /** Exactamente `$decimals` cifras decimales y punto (`"5.00"`, `"5.0"`, `"5"`). */
    public static function format(int $hundredths, int $decimals): string
    {
        $abs = abs($hundredths);
        $text = ($hundredths < 0 ? '-' : '').intdiv($abs, 100);

        return $decimals === 0 ? $text : $text.'.'.substr(str_pad((string) ($abs % 100), 2, '0', STR_PAD_LEFT), 0, $decimals);
    }

    /**
     * `RN-CALIF-43`, funcional.md §14.2 P5: media Σ(nota × peso) / 100 redondeada a `$decimals` cifras, mitad hacia arriba,
     * en enteros. Devuelve centésimas.
     *
     * @param  list<array{hundredths: int, weight: int}>  $terms
     */
    public static function weightedMean(array $terms, int $decimals): int
    {
        $sum = 0;

        foreach ($terms as $term) {
            $sum += $term['hundredths'] * $term['weight'];
        }

        // La media exacta en centésimas es `$sum / 100`; la unidad de redondeo, `10^(2 - decimales)` centésimas.
        $unit = 10 ** (self::MAX_DECIMALS - min(max($decimals, 0), self::MAX_DECIMALS));
        $divisor = 100 * $unit;
        $numerator = 2 * $sum + $divisor;
        $quotient = intdiv($numerator, 2 * $divisor);

        // `intdiv` trunca hacia cero: con numerador negativo hay que bajar al entero inferior.
        if ($numerator < 0 && $numerator % (2 * $divisor) !== 0) {
            $quotient--;
        }

        return $quotient * $unit;
    }
}
