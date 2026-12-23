<?php

namespace Tests\Support\Seed;

/**
 * REQ-SEED `RN-SEED-23`: huella de una exportación canónica. Las claves de los mapas se ordenan; las listas conservan el
 * orden con el que las entrega la consulta, que debe ser explícito.
 */
final class Fingerprint
{
    /**
     * @param  array<mixed>  $export
     */
    public static function of(array $export): string
    {
        return hash('sha256', json_encode(self::canonical($export), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param  array<mixed>  $value
     * @return array<mixed>
     */
    private static function canonical(array $value): array
    {
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn (mixed $item): mixed => is_array($item) ? self::canonical($item) : $item, $value);
    }
}
