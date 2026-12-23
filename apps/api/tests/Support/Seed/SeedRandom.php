<?php

namespace Tests\Support\Seed;

use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * REQ-SEED `RN-SEED-21`/`-22`, `CA-SEED-026`/`-028`: una subsemilla por (perfil, bloque, lote), derivada de la semilla
 * de la ejecución. Ningún generador se comparte entre lotes, así que el orden de ejecución no cambia el resultado.
 * Motor fijo (Xoshiro256**) sembrado con SHA-256: estable entre procesos y versiones de PHP.
 */
final class SeedRandom
{
    public static function for(int $seed, string $profile, string $block, int $batch): Randomizer
    {
        return new Randomizer(new Xoshiro256StarStar(hash('sha256', "{$seed}|{$profile}|{$block}|{$batch}", true)));
    }
}
