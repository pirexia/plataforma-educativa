<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CORE-007 (1.19a-2), REQ-COM api.md `GET /notification-deliveries` (filtros
 * `status`, `from`, `to`): índice de la traza. `CONCURRENTLY`, fuera de transacción:
 * la tabla ya puede tener filas. El `DROP` previo retira un índice inválido que
 * hubiera dejado una creación fallida.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    public function up(): void
    {
        $owner = DB::connection('pgsql_owner');

        $owner->statement('DROP INDEX CONCURRENTLY IF EXISTS notification_deliveries_tenant_status_created_idx');
        $owner->statement(
            'CREATE INDEX CONCURRENTLY notification_deliveries_tenant_status_created_idx '
            .'ON notification_deliveries (tenant_id, status, created_at)'
        );
    }

    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP INDEX CONCURRENTLY IF EXISTS notification_deliveries_tenant_status_created_idx');
    }
};
