<?php

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/datos.md §1.2, §1.4 (1.16-a, `REQ-CALIF-001`), fase *expand*. Crea `UNIQUE (tenant_id, academic_year_id, id)`
 * en `subjects` y en `grading_scales`: destino de las FK compuestas de `grading_scale_assignments` y `grades`, que impiden
 * que el curso académico de la nota diverja del de la asignatura o la escala. Y
 * `UNIQUE (tenant_id, academic_year_id, grading_scale_id, id)` en `grading_scale_values`, destino de la FK de
 * `grades.scale_value_id`: el valor de una nota es de la escala de la nota. Aditivo y compatible con la versión
 * anterior, que no lo usa.
 *
 * `$withinTransaction = false`: el índice se crea con `CONCURRENTLY` y se promueve a restricción con
 * `ADD CONSTRAINT … UNIQUE USING INDEX`. Idempotente y con `lock_timeout` reintentado, igual que
 * `2026_11_11_100100_add_enrollments_tenant_year_id_unique`.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    /** tabla => [nombre, columnas] */
    private const UNIQUES = [
        'subjects' => ['subjects_tenant_year_id_unique', 'tenant_id, academic_year_id, id'],
        'grading_scales' => ['grading_scales_tenant_year_id_unique', 'tenant_id, academic_year_id, id'],
        'grading_scale_values' => ['grading_scale_values_tenant_year_scale_id_unique', 'tenant_id, academic_year_id, grading_scale_id, id'],
    ];

    private int $maxAttempts = 5;

    private string $lockTimeout = '3s';

    private int $retryPauseMs = 2000;

    /** SQLSTATE `lock_not_available`: vence `lock_timeout`. */
    private const LOCK_NOT_AVAILABLE = '55P03';

    public function up(): void
    {
        $owner = DB::connection('pgsql_owner');

        foreach (self::UNIQUES as $table => [$name, $columns]) {
            if ($this->constraintExists($owner, $table, $name)) {
                continue;
            }

            // Fase 1: el índice. Uno válido de un intento anterior se reutiliza; uno inválido se descarta.
            $this->withLockTimeout($owner, function () use ($owner, $table, $name, $columns): void {
                $state = $owner->selectOne(
                    'SELECT i.indisvalid FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid WHERE c.relname = ? AND i.indrelid = ?::regclass',
                    [$name, $table],
                );

                if ($state !== null && $state->indisvalid) {
                    return;
                }

                $owner->statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
                $owner->statement("CREATE UNIQUE INDEX CONCURRENTLY {$name} ON {$table} ({$columns})");
            });

            // Fase 2: promoverlo a restricción (bloqueo breve); su reintento no toca el índice.
            $this->withLockTimeout($owner, function () use ($owner, $table, $name): void {
                $owner->statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} UNIQUE USING INDEX {$name}");
            });
        }
    }

    /** Por nombre y por tabla: un homónimo en otra tabla no cuenta como ya aplicado. */
    private function constraintExists(Connection $owner, string $table, string $name): bool
    {
        return $owner->selectOne(
            'SELECT 1 AS ok FROM pg_constraint WHERE conname = ? AND conrelid = ?::regclass',
            [$name, $table],
        ) !== null;
    }

    /** Ejecuta el paso con `lock_timeout`, repetido hasta `$maxAttempts` veces si vence; `lock_timeout` se restablece siempre. */
    private function withLockTimeout(Connection $owner, Closure $step): void
    {
        for ($attempt = 1; ; $attempt++) {
            $owner->statement("SET lock_timeout = '{$this->lockTimeout}'");

            try {
                $step();

                return;
            } catch (QueryException $e) {
                if ($attempt >= $this->maxAttempts || ($e->errorInfo[0] ?? null) !== self::LOCK_NOT_AVAILABLE) {
                    throw $e;
                }

                usleep($this->retryPauseMs * 1000);
            } finally {
                $owner->statement('RESET lock_timeout');
            }
        }
    }

    public function down(): void
    {
        // Aditiva; la versión anterior convive con ella. Falla si las tablas de `calif` ya dependen de ella.
        foreach (self::UNIQUES as $table => [$name]) {
            DB::connection('pgsql_owner')->statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
        }
    }
};
