<?php

namespace Tests\Support\Seed\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Tests\Support\Seed\EnvironmentGuard;
use Tests\Support\Seed\SeedGuardViolation;
use Tests\Support\Seed\SeedRunStore;

/**
 * REQ-SEED `api.md §3`, `RN-SEED-37`, `CA-SEED-037`: progreso por ejecución, centro y bloque. Solo lectura; guarda de
 * entorno. La forma de `--json` es contrato para guiones (`api.md §6`): solo cambia de forma aditiva.
 */
final class DemoStatusCommand extends Command
{
    protected $signature = 'demo:status {run?} {--json}';

    public function __construct()
    {
        parent::__construct();

        $this->setDescription(__('seed.command.status'));
    }

    public function handle(SeedRunStore $store): int
    {
        try {
            (new EnvironmentGuard)->assert();
        } catch (SeedGuardViolation $violation) {
            $this->error($violation->getMessage());

            return self::INVALID;
        }

        $publicId = $this->argument('run');
        $run = $publicId === null ? $store->table('seed_runs')->orderByDesc('id')->first() : $store->find($publicId);

        if ($run === null) {
            $this->error($publicId === null ? __('seed.error.no_runs') : __('seed.error.unknown_run', ['run' => $publicId]));

            return self::INVALID;
        }

        $status = $this->status($store, $run);

        if ($this->option('json')) {
            $this->line(json_encode($status, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->line(__('seed.output.run', ['run' => $run->public_id]));
        $this->line(__('seed.output.status', ['status' => $run->status]));

        if ($run->error_summary !== null) {
            $this->line(__('seed.output.failed', ['error' => $run->error_summary]));
        }

        $rows = [];

        foreach ($status['tenants'] as $tenant) {
            foreach ($tenant['blocks'] as $block) {
                $rows[] = [
                    $tenant['slug'], $block['code'], $block['status'], "{$block['batches_done']}/{$block['batches_total']}",
                    json_encode((object) $block['row_counts']), $block['duration_seconds'], $block['last_error'],
                ];
            }
        }

        $this->table(array_map(
            fn (string $column): string => __("seed.column.{$column}"),
            ['tenant', 'block', 'status', 'batches', 'counts', 'duration', 'error'],
        ), $rows);

        return self::SUCCESS;
    }

    /**
     * @return array{run: array<string, mixed>, tenants: list<array<string, mixed>>}
     */
    private function status(SeedRunStore $store, object $run): array
    {
        $tenants = [];

        foreach ($store->table('seed_run_tenants')->where('seed_run_id', $run->id)->orderBy('id')->get() as $tenant) {
            $blocks = [];

            foreach ($store->table('seed_run_blocks')->where('seed_run_tenant_id', $tenant->id)->orderBy('id')->get() as $block) {
                $blocks[] = [
                    'code' => $block->block_code,
                    'status' => $block->status,
                    'batches_done' => $block->batches_done,
                    'batches_total' => $block->batches_total,
                    'row_counts' => json_decode($block->row_counts, true),
                    'duration_seconds' => $block->started_at === null ? null
                        : (int) Carbon::parse($block->started_at)->diffInSeconds($block->finished_at === null ? now() : Carbon::parse($block->finished_at), true),
                    'last_error' => $block->last_error,
                ];
            }

            $tenants[] = [
                'slug' => $tenant->tenant_slug, 'profile' => $tenant->profile_key, 'students' => $tenant->student_count,
                'status' => $tenant->status, 'blocks' => $blocks,
            ];
        }

        return [
            'run' => array_intersect_key((array) $run, array_flip([
                'public_id', 'status', 'seed', 'volume', 'reference_academic_year', 'generator_version', 'environment',
                'fingerprint', 'verifier_passed', 'error_summary', 'started_at', 'finished_at',
            ])),
            'tenants' => $tenants,
        ];
    }
}
