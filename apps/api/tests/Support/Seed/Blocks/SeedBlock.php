<?php

namespace Tests\Support\Seed\Blocks;

use Random\Randomizer;

/**
 * REQ-SEED `funcional.md §6.2`: contrato de bloque. `generate()` y `export()` se ejecutan dentro del contexto del
 * centro (`TenantContext::runFor`), con la transacción del lote abierta en `pgsql` y el actor de auditoría `console`.
 * Un bloque no lee datos de otro centro ni escribe fuera del suyo, escribe los datos de negocio por la conexión de
 * tenant (`RN-SEED-12`) y no envía ni encola comunicaciones (`RN-SEED-10`). Todo azar sale del `Randomizer` recibido
 * (`RN-SEED-21`/`-22`). `verify()` es la parte del bloque en el verificador (`funcional.md §6.2`): lo que garantiza, además
 * de la convención común de `ConventionVerifier`.
 */
interface SeedBlock
{
    public function code(): string;

    /** Módulo del que depende; `null` o esencial: nunca se omite. */
    public function moduleCode(): ?string;

    /**
     * @return list<string>
     */
    public function previousBlocks(): array;

    /** Se ejecuta en el propio comando, antes de encolar (solo `centros`, `funcional.md §3.1` paso 5). */
    public function runsInline(): bool;

    /**
     * Escrituras de plataforma del bloque (suscripciones), fuera de la transacción del lote para que queden confirmadas
     * antes de anotarlo. Idempotente: se repite si el lote falla después.
     */
    public function prepare(BlockContext $context): void;

    public function batches(BlockContext $context): int;

    /**
     * @return array<string, int> recuento de filas generadas por entidad
     */
    public function generate(BlockContext $context, int $batch, Randomizer $random): array;

    /** Tras confirmar el lote: invalidación de cachés. */
    public function afterBatch(BlockContext $context): void;

    /**
     * Exportación canónica de lo generado, para la huella (`RN-SEED-23`): sin identificadores internos, `public_id`,
     * marcas de tiempo ni secretos, y ordenada.
     *
     * @return array<string, mixed>
     */
    public function export(BlockContext $context): array;

    /**
     * Se ejecuta dentro del contexto del centro, al completarse la ejecución.
     *
     * @return list<string> códigos de incumplimiento, sin datos personales; vacía: todo bien
     */
    public function verify(BlockContext $context): array;
}
