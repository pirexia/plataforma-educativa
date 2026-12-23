<?php

namespace Tests\Support\Seed;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Tests\Support\Seed\Blocks\BlockContext;
use Throwable;

/**
 * REQ-SEED `RN-SEED-35`, `INV-012`: un lote en la cola `long` (`database_long`, `retry_after` 900 s > `timeout`).
 * Es idempotente (`RN-SEED-36`), así que admite reintentos. Una guarda o una versión que no coincide no se reintenta:
 * `fail()` corta además la cadena del centro.
 */
final class SeedBatchJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 600;

    public int $backoff = 30;

    public function __construct(public readonly BlockContext $context, public readonly int $batch)
    {
        $this->onConnection('database_long');
        $this->onQueue('long');
    }

    public function handle(BatchRunner $runner, SeedRunStore $store): void
    {
        try {
            // Una ejecución abandonada o ya cerrada no vuelve a escribir.
            if (! $store->isActive($this->context->runId)) {
                return;
            }

            $store->markRunning($this->context->runId);
            $runner->run($this->context, $this->batch);
            $store->finalize($this->context->runId);
        } catch (SeedGuardViolation|SeedRejected $exception) {
            $this->fail($exception);
        }
    }

    public function failed(Throwable $exception): void
    {
        app(SeedRunStore::class)->markFailed($this->context->runId, $this->context->tenantId, BatchRunner::describe($exception));
    }
}
