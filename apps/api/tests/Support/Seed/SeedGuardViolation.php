<?php

namespace Tests\Support\Seed;

use RuntimeException;

/**
 * REQ-SEED §4.1: una guarda del generador o de la purga ha fallado. El mensaje ya viene traducido (`lang/*\/seed.php`,
 * `INV-009`) y dice qué guarda falló.
 */
final class SeedGuardViolation extends RuntimeException
{
    /** @param string $guard código de la guarda, sin datos de ningún centro */
    public function __construct(string $message, public readonly string $guard)
    {
        parent::__construct($message);
    }
}
