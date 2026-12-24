<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Issues #230 y #231 (revisión de `1.6d`, `db-reviewer`), aditiva. `GET /metrics/platform` filtra
 * `tenant_lifecycle_events` por `occurred_at` sin centro, y la salud y los trabajos fallidos de un centro filtran
 * `failed_jobs` por el `tenant_id` del `payload` (`QueuePayload::JSONB`, issue #1085) ordenando por fecha: ningún índice servía a ninguno.
 *
 * `$withinTransaction = false` por `CONCURRENTLY` (no bloquea escrituras). Idempotente: un índice válido se conserva y
 * uno inválido de un intento cortado se rehace. Con `lock_timeout` reintentado, como los demás índices concurrentes.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    /** @var array<string, array{0: string, 1: string}> índice => [tabla, columnas] */
    private const INDEXES = [
        'tenant_lifecycle_events_occurred_at_idx' => ['tenant_lifecycle_events', '(occurred_at)'],
        'failed_jobs_tenant_failed_at_idx' => ['failed_jobs', "((replace(payload, '\\u0000', '\\ufffd')::jsonb ->> 'tenant_id'), failed_at DESC, id DESC)"],
    ];

    private const MAX_ATTEMPTS = 5;

    public function up(): void
    {
        $owner = DB::connection('pgsql_owner');

        foreach (self::INDEXES as $name => [$table, $columns]) {
            for ($attempt = 1; ; $attempt++) {
                $state = $owner->selectOne(
                    'SELECT i.indisvalid FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid WHERE c.relname = ? AND i.indrelid = ?::regclass',
                    [$name, $table],
                );

                if ($state !== null && $state->indisvalid) {
                    break;
                }

                $owner->statement("SET lock_timeout = '3s'");

                try {
                    $owner->statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
                    $owner->statement("CREATE INDEX CONCURRENTLY {$name} ON {$table} {$columns}");

                    break;
                } catch (QueryException $e) {
                    // `55P03`: venció `lock_timeout`.
                    if ($attempt >= self::MAX_ATTEMPTS || ($e->errorInfo[0] ?? null) !== '55P03') {
                        throw $e;
                    }

                    sleep(2);
                } finally {
                    $owner->statement('RESET lock_timeout');
                }
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            DB::connection('pgsql_owner')->statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
        }
    }
};
