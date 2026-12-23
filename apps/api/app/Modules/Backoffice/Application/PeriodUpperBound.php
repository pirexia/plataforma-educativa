<?php

namespace App\Modules\Backoffice\Application;

use Illuminate\Support\Carbon;

/**
 * Issue #1010: límite «hasta» de un filtro de fechas. Una fecha sin hora es
 * el día entero (menor estricto que el día siguiente); con hora, inclusivo.
 */
final class PeriodUpperBound
{
    /**
     * @return array{0: '<'|'<=', 1: string}
     */
    public static function for(string $value): array
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1) {
            return ['<', Carbon::parse($value)->addDay()->toDateString()];
        }

        return ['<=', $value];
    }
}
