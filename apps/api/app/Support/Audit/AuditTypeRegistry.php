<?php

namespace App\Support\Audit;

/**
 * Issues #490 y #318 (REQ-CORE-005, `INV-007`): cada módulo declara al arrancar los alias de `auditable_type` que son suyos
 * (los de su morph map, todos `Auditable`), y el catálogo de filtros de la auditoría (`Core`) los agrega sin conocerlos.
 */
final class AuditTypeRegistry
{
    /** @var array<string, list<string>> módulo → alias */
    private array $aliases = [];

    /**
     * @param  list<string>  $aliases
     */
    public function register(string $module, array $aliases): void
    {
        $this->aliases[$module] = array_values(array_unique([...$this->aliases[$module] ?? [], ...$aliases]));
    }

    /**
     * @return array<string, list<string>> ordenado por código de módulo
     */
    public function all(): array
    {
        $aliases = $this->aliases;
        ksort($aliases);

        return $aliases;
    }
}
