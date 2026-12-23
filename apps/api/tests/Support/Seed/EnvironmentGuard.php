<?php

namespace Tests\Support\Seed;

/**
 * REQ-SEED `RN-SEED-01`, `CA-SEED-001`/`-002`: el generador y la purga solo se ejecutan en un entorno de una lista
 * CERRADA. Es lista de permitidos: `production`, un valor desconocido o vacío se rechazan igual. `staging` no está
 * (`OPEN-SEED-05` = A). `RN-SEED-02`: no hay parámetro, variable ni opción que la relaje.
 *
 * Exige DOS fuentes en la lista: `app()->environment()` y `config('app.env')`. La primera la sustituye la opción global
 * `--env=` de Artisan; la segunda sale de `APP_ENV` (o de la caché de configuración), así que `--env=local` sobre un
 * despliegue con `APP_ENV=production` se rechaza igual.
 */
final class EnvironmentGuard
{
    private const ALLOWED = ['local', 'testing'];

    /** @throws SeedGuardViolation */
    public function assert(): void
    {
        foreach ([(string) app()->environment(), (string) config('app.env')] as $environment) {
            if (! in_array($environment, self::ALLOWED, true)) {
                throw new SeedGuardViolation(__('seed.guard.environment', [
                    'environment' => $environment,
                    'allowed' => implode(', ', self::ALLOWED),
                ]), 'seed.guard.environment');
            }
        }
    }
}
