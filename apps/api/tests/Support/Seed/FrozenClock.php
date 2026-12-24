<?php

namespace Tests\Support\Seed;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Carbon;

/**
 * REQ-SEED `RN-SEED-22`, `-23`: reloj del servidor fijado en un instante del curso de referencia mientras un bloque usa
 * servicios que dependen de «ahora» (matrícula activa hoy, instante de un movimiento), para que el resultado no dependa de
 * la fecha de ejecución. Las marcas de tiempo escritas dentro, incluidas las de auditoría, llevan ese instante. Restaura el
 * reloj anterior (el de un test viajado, si lo hubiera) aunque falle.
 */
final class FrozenClock
{
    public static function at(CarbonImmutable $moment, Closure $work): mixed
    {
        $previous = Carbon::getTestNow();
        Carbon::setTestNow($moment);

        try {
            return $work();
        } finally {
            Carbon::setTestNow($previous);
        }
    }
}
