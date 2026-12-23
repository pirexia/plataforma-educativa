<?php

namespace Tests\Support\Seed;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Tests\Support\Seed\Blocks\BlockContext;
use Throwable;

/**
 * REQ-SEED `RN-SEED-35`, `INV-012`: un lote en la cola `default` de la conexión `database`, la que consume `worker`
 * (`retry_after` 180 s > `timeout`; los lotes duran segundos). No va a `long`: `worker-long` no recibe a propósito las
 * credenciales de plataforma. Es idempotente (`RN-SEED-36`), así que admite reintentos. Una guarda o una versión que no
 * coincide no se reintenta: `fail()` corta además la cadena del centro. Cifrado: la carga lleva el hash de la contraseña.
 */
final class SeedBatchJob implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    public int $backoff = 30;

    public function __construct(public readonly BlockContext $context, public readonly int $batch)
    {
        $this->onConnection('database');
        $this->onQueue('default');
    }

    public function handle(BatchRunner $runner, SeedRunStore $store): void
    {
        try {
            // Una ejecución abandonada, ya cerrada o reanudada después de encolar este trabajo no vuelve a escribir.
            if (! $store->isActive($this->context->runId) || ! $store->isGeneration($this->context->runId, $this->context->generation)) {
                return;
            }

            $store->markRunning($this->context->runId);
            $runner->run($this->context, $this->batch);
            $store->finalize($this->context->runId);
        } catch (SeedGuardViolation|SeedRejected $exception) {
            $this->fail($exception);
        } catch (Throwable $exception) {
            // Sin `previous`: el mensaje de un error de base de datos lleva sus valores, incluido el hash de la
            // contraseña, y acabaría en los logs y en `failed_jobs`.
            throw new SeedRunFailed(BatchRunner::describe($exception));
        }
    }

    public function failed(Throwable $exception): void
    {
        $store = app(SeedRunStore::class);

        if ($store->isGeneration($this->context->runId, $this->context->generation)) {
            $store->markFailed($this->context->runId, $this->context->tenantId, BatchRunner::describe($exception));
        }
    }
}
