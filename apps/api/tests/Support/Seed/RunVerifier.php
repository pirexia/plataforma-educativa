<?php

namespace Tests\Support\Seed;

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;
use Tests\Support\Seed\Blocks\BlockContext;
use Tests\Support\Seed\Blocks\BlockRegistry;

/**
 * REQ-SEED `funcional.md §3.1` paso 8: la convención común y la parte de cada bloque completado, centro por centro.
 */
final class RunVerifier
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly ConventionVerifier $convention,
        private readonly BlockRegistry $registry,
    ) {}

    /**
     * @param  Collection<int, object>  $tenants  filas de `seed_run_tenants`
     * @param  Collection<int|string, Collection<int, object>>  $blocks  filas de `seed_run_blocks` por centro
     * @return list<string>
     */
    public function violations(object $run, Collection $tenants, Collection $blocks): array
    {
        $violations = [];

        foreach ($tenants as $tenant) {
            $completed = $blocks->get($tenant->id, collect())->where('status', 'completado')->keyBy('block_code');

            $found = $this->tenantContext->runFor((int) $tenant->affected_tenant_id, function () use ($run, $tenant, $completed): array {
                $found = $this->convention->violations((int) $tenant->affected_tenant_id, DemoProfile::from($tenant->profile_key));

                foreach ($this->registry->ordered($completed->keys()->all()) as $block) {
                    $row = $completed[$block->code()];
                    array_push($found, ...$block->verify(BlockContext::fromRows($run, $tenant, $block->code(), (int) $row->id)));
                }

                return $found;
            });

            foreach ($found as $code) {
                $violations[] = "{$tenant->tenant_slug}: {$code}";
            }
        }

        return $violations;
    }
}
