<?php

namespace Tests\Support\Seed\Blocks;

use App\Modules\Core\Domain\ModuleCatalog;
use LogicException;
use Tests\Support\Seed\DemoProfile;

/**
 * REQ-SEED §6: bloques disponibles, en orden de dependencias.
 */
final class BlockRegistry
{
    /** @var array<string, SeedBlock> */
    private array $blocks = [];

    /**
     * @param  list<SeedBlock>  $blocks
     */
    public function __construct(private readonly ModuleCatalog $catalog, array $blocks)
    {
        $pending = $blocks;

        while ($pending !== []) {
            $ready = array_filter($pending, fn (SeedBlock $block): bool => array_diff($block->previousBlocks(), array_keys($this->blocks)) === []);

            if ($ready === []) {
                throw new LogicException('Seed block dependencies cannot be satisfied.');
            }

            foreach ($ready as $key => $block) {
                $this->blocks[$block->code()] = $block;
                unset($pending[$key]);
            }
        }
    }

    /**
     * @return list<string>
     */
    public function codes(): array
    {
        return array_keys($this->blocks);
    }

    public function get(string $code): SeedBlock
    {
        return $this->blocks[$code] ?? throw new LogicException("Unknown seed block: {$code}.");
    }

    /**
     * Los bloques pedidos, en orden de dependencias.
     *
     * @param  list<string>  $codes
     * @return list<SeedBlock>
     */
    public function ordered(array $codes): array
    {
        return array_values(array_intersect_key($this->blocks, array_flip($codes)));
    }

    /** `funcional.md §5`: módulo no contratado en el centro ⇒ bloque `omitido`. */
    public function isOmitted(SeedBlock $block, DemoProfile $profile): bool
    {
        $module = $block->moduleCode();

        return $module !== null
            && $this->catalog->find($module)?->essential !== true
            && ! in_array($module, $profile->modules(), true);
    }
}
