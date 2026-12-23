<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.1 y §1.2, issue #940. Retira el índice `(tenant_id, academic_year_id)` que creó `tenantForeignId()` en
 * `infant_cycle_levels` e `infant_groups`: otro índice no parcial de cada tabla empieza por esas dos columnas y sirve las
 * mismas consultas, incluida la comprobación de la FK hacia `academic_years`.
 *
 * Fase *contract* de un índice: ninguna versión del código lo nombra. `down()` lo recrea. Mismo patrón que
 * `2026_10_20_100100_drop_redundant_year_prefix_indexes` (`CONCURRENTLY`, `lock_timeout` y reintento acotado).
 */
return new class extends Migration
{
    public $withinTransaction = false;

    /** @var list<string> */
    private const TABLES = ['infant_cycle_levels', 'infant_groups'];

    private int $maxAttempts = 5;

    private string $lockTimeout = '3s';

    private int $retryPauseMs = 2000;

    /** SQLSTATE `lock_not_available`: vence `lock_timeout`. */
    private const LOCK_NOT_AVAILABLE = '55P03';

    public function up(): void
    {
        $owner = DB::connection('pgsql_owner');

        foreach (self::TABLES as $table) {
            $index = TenantMigration::indexName($table, 'academic_year_id');

            $this->withLockTimeout($owner, fn () => $owner->statement("DROP INDEX CONCURRENTLY IF EXISTS {$index}"));
        }
    }

    public function down(): void
    {
        $owner = DB::connection('pgsql_owner');

        foreach (self::TABLES as $table) {
            $index = TenantMigration::indexName($table, 'academic_year_id');

            $this->withLockTimeout($owner, function () use ($owner, $table, $index): void {
                // Un índice inválido de un intento interrumpido se descarta antes de recrearlo.
                $valid = $owner->selectOne(
                    'SELECT i.indisvalid FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid WHERE c.relname = ? AND i.indrelid = ?::regclass',
                    [$index, $table],
                );

                if ($valid !== null && ! $valid->indisvalid) {
                    $owner->statement("DROP INDEX CONCURRENTLY IF EXISTS {$index}");
                }

                $owner->statement("CREATE INDEX CONCURRENTLY IF NOT EXISTS {$index} ON {$table} (tenant_id, academic_year_id)");
            });
        }
    }

    private function withLockTimeout(Connection $owner, Closure $statement): void
    {
        $owner->statement("SET lock_timeout = '{$this->lockTimeout}'");

        try {
            for ($attempt = 1; ; $attempt++) {
                try {
                    $statement();

                    return;
                } catch (QueryException $e) {
                    if ($e->getCode() !== self::LOCK_NOT_AVAILABLE || $attempt >= $this->maxAttempts) {
                        throw $e;
                    }

                    usleep($this->retryPauseMs * 1000);
                }
            }
        } finally {
            $owner->statement('RESET lock_timeout');
        }
    }
};
