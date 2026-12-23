<?php

namespace Tests\Support\Seed;

/**
 * REQ-SEED `RN-SEED-01` a `-07`: las guardas, en su orden. Se evalúan en el comando antes de leer parámetros que
 * escriban o de ejecutar órdenes con efectos (`RN-SEED-07`) y al comienzo de cada lote en cola (`RN-SEED-06`).
 *
 * El entorno va primero: en un entorno no permitido ni siquiera se consulta la base. Sin parámetros a propósito
 * (`RN-SEED-02`, `CA-SEED-003`): no hay forma de saltarlas.
 */
final class SeedGuards
{
    /** @throws SeedGuardViolation */
    public function assertCanRun(): void
    {
        (new EnvironmentGuard)->assert();
        (new SyntheticDataGuard)->assert();
    }
}
