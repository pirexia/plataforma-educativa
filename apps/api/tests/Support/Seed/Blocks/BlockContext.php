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
    ) {}

    public function profile(): DemoProfile
    {
        return DemoProfile::from($this->profileKey);
    }
}
