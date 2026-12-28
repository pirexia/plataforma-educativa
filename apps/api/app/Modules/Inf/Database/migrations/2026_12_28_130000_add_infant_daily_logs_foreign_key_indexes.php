<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.7 (#1123, `REQ-INF-003`), fase *expand*: índices del lado hijo de las FK de `infant_daily_logs` a
 * `users` (`published_by`) y a `enrollments` (curso y matrícula). Aditivos; la versión anterior no los nota.
 *
 * `$withinTransaction = false` por `CONCURRENTLY` (no bloquea escrituras). Idempotente: un índice válido se conserva y
 * uno inválido de un intento anterior se rehace.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    /** nombre => columnas */
    private const INDEXES = [
        'infant_daily_logs_tenant_published_by_idx' => 'tenant_id, published_by',
        'infant_daily_logs_tenant_year_enrollment_idx' => 'tenant_id, academic_year_id, enrollment_id',
    ];

    public function up(): void
    {
        $owner = DB::connection('pgsql_owner');

        foreach (self::INDEXES as $name => $columns) {
            $state = $owner->selectOne(
                'SELECT i.indisvalid FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid WHERE c.relname = ? AND i.indrelid = ?::regclass',
                [$name, 'infant_daily_logs'],
            );

            if ($state !== null && $state->indisvalid) {
                continue;
            }

            $owner->statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
            $owner->statement("CREATE INDEX CONCURRENTLY {$name} ON infant_daily_logs ({$columns})");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            DB::connection('pgsql_owner')->statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
        }
    }
};
