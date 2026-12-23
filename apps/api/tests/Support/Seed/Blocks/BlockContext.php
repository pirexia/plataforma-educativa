<?php

namespace Tests\Support\Seed\Blocks;

use Tests\Support\Seed\DemoProfile;

/**
 * Carga útil de un lote: solo valores simples (skill de colas). El centro y la semilla viajan aquí; el trabajador no
 * tiene ninguna petición de la que sacarlos.
 */
final readonly class BlockContext
{
    public function __construct(
        public int $runId,
        public int $blockRowId,
        public string $blockCode,
        public int $tenantId,
        public string $profileKey,
        public int $seed,
        public string $volume,
        public string $referenceYear,
        public int $studentCount,
        public string $generatorVersion,
        /** Hash (nunca la contraseña) de las cuentas que cree esta invocación; `null` si no crea ninguna. */
        public ?string $passwordHash = null,
        /** Generación de la ejecución al encolar: un `--resume` o `--run` posterior la cambia. */
        public int $generation = 0,
    ) {}

    public static function fromRows(object $run, object $tenant, string $blockCode, int $blockRowId, ?string $passwordHash = null): self
    {
        return new self(
            runId: (int) $run->id,
            blockRowId: $blockRowId,
            blockCode: $blockCode,
            tenantId: (int) $tenant->affected_tenant_id,
            profileKey: $tenant->profile_key,
            seed: (int) $run->seed,
            volume: $run->volume,
            referenceYear: $run->reference_academic_year,
            studentCount: (int) $tenant->student_count,
            generatorVersion: $run->generator_version,
            passwordHash: $passwordHash,
            generation: (int) $run->generation,
        );
    }

    public function profile(): DemoProfile
    {
        return DemoProfile::from($this->profileKey);
    }
}
