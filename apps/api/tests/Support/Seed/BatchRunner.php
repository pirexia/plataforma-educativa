<?php

namespace Tests\Support\Seed;

use App\Support\Audit\AuditActor;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\Seed\Blocks\BlockContext;
use Tests\Support\Seed\Blocks\BlockRegistry;
use Tests\Support\Seed\Blocks\SeedBlock;
use Throwable;

/**
 * REQ-SEED `RN-SEED-06`, `-12`, `-36`: ejecuta un lote. Guardas, contexto del centro y una sola transacción de `pgsql`
 * en la que se confirman a la vez los datos y la anotación de «hecho» en `seed_run_blocks` (query builder sobre la
 * conexión de tenant, con `SELECT … FOR UPDATE` de la fila: un reintento o una entrega doble no repite nada).
 */
final class BatchRunner
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly BlockRegistry $registry,
    ) {}

    /**
     * @throws Throwable el lote queda `fallido` y sin escrituras
     */
    public function run(BlockContext $context, int $batch): void
    {
        try {
            (new SeedGuards)->assertCanRun();

            if ($context->generatorVersion !== GeneratorVersion::CURRENT) {
                throw new SeedRejected(__('seed.error.version', ['run' => $context->generatorVersion, 'current' => GeneratorVersion::CURRENT]));
            }

            $block = $this->registry->get($context->blockCode);

            $this->tenantContext->runFor($context->tenantId, function () use ($block, $context, $batch): void {
                $this->row($context)->increment('attempts', 1, ['updated_at' => now()]);

                AuditActor::actingAs('console', function () use ($block, $context, $batch): void {
                    // Antes de la transacción del lote: lo que vaya a otra conexión queda confirmado antes de anotarlo.
                    $block->prepare($context);
                    $this->discardingQueuedJobs(fn () => $this->commit($block, $context, $batch));
                });

                $block->afterBatch($context);
            });
        } catch (Throwable $exception) {
            $this->markFailed($context, $exception);

            throw $exception;
        }
    }

    /**
     * `RN-SEED-10`, `CA-SEED-014`: lo que los módulos encolen por la conexión por defecto al escribir un lote (p. ej. el
     * aviso a las familias por faltas sin justificar, que sale tras confirmar la transacción) se descarta.
     */
    private function discardingQueuedJobs(Closure $callback): void
    {
        $default = config('queue.default');
        config(['queue.connections.seed_discard' => ['driver' => 'null'], 'queue.default' => 'seed_discard']);

        try {
            $callback();
        } finally {
            config(['queue.default' => $default]);
        }
    }

    /**
     * Sin datos personales en el rastro: de un error de base de datos solo su código (su mensaje lleva valores).
     */
    public static function describe(Throwable $exception): string
    {
        return match (true) {
            $exception instanceof SeedGuardViolation, $exception instanceof SeedRejected, $exception instanceof SeedRunFailed => $exception->getMessage(),
            $exception instanceof QueryException => 'QueryException SQLSTATE '.$exception->getCode(),
            default => class_basename($exception),
        };
    }

    private function commit(SeedBlock $block, BlockContext $context, int $batch): void
    {
        DB::connection('pgsql')->transaction(function () use ($block, $context, $batch): void {
            $row = $this->row($context)->lockForUpdate()->first();

            if ($row === null) {
                throw new RuntimeException('Seed block row not found.');
            }

            /** @var list<int> $done */
            $done = json_decode($row->done_batches, true);

            if ($row->status === 'omitido' || in_array($batch, $done, true)) {
                return;
            }

            $random = SeedRandom::for($context->seed, $context->profileKey, $context->blockCode, $batch);
            $counts = json_decode($row->row_counts, true);

            foreach ($block->generate($context, $batch, $random) as $entity => $count) {
                $counts[$entity] = ($counts[$entity] ?? 0) + $count;
            }

            $done[] = $batch;
            sort($done);
            $completed = count($done) >= $row->batches_total;

            $this->row($context)->update([
                'status' => $completed ? 'completado' : 'en_curso',
                'batches_done' => count($done),
                'done_batches' => json_encode($done),
                'row_counts' => json_encode((object) $counts),
                'block_fingerprint' => $completed ? Fingerprint::of($block->export($context)) : null,
                'last_error' => null,
                'started_at' => $row->started_at ?? now(),
                'finished_at' => $completed ? now() : null,
                'updated_at' => now(),
            ]);
        });
    }

    private function markFailed(BlockContext $context, Throwable $exception): void
    {
        $this->tenantContext->runFor($context->tenantId, function () use ($context, $exception): void {
            $this->row($context)->where('status', '!=', 'completado')->update([
                // La fila la lee el centro: de una guarda, solo su código (el mensaje nombra otros centros).
                'status' => 'fallido', 'last_error' => $exception instanceof SeedGuardViolation ? $exception->guard : self::describe($exception),
                'updated_at' => now(),
            ]);
        });
    }

    private function row(BlockContext $context): Builder
    {
        return DB::connection('pgsql')->table('seed_run_blocks')->where('id', $context->blockRowId);
    }
}
