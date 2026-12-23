<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CORE-007 (1.19a-1), REQ-COM datos.md §1.2, §3: traza de entregas, una por
 * (aviso, canal) (RN-COM-11). Nunca la dirección completa (ADR-079 §4.9.3).
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantMigration::tenantTable('notification_deliveries', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'notification_id', 'notifications');
            $table->text('channel');
            $table->text('status');
            $table->text('skip_reason')->nullable();
            $table->text('failure_reason')->nullable();
            $table->integer('attempts')->default(0);
            $table->text('destination_hint')->nullable();
            $table->text('opaque_ref');
            $table->text('provider_message_id')->nullable();
            $table->boolean('simulated')->default(false);
            $table->timestampTz('queued_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
        });

        $owner = DB::connection('pgsql_owner');

        foreach (['created_at', 'updated_at'] as $column) {
            $owner->statement("ALTER TABLE notification_deliveries ALTER COLUMN {$column} SET NOT NULL");
        }

        $checks = [
            'notification_deliveries_channel_check' => "channel IN ('email', 'push', 'sms')",
            'notification_deliveries_status_check' => "status IN ('pendiente', 'enviado', 'entregado', 'rebotado', 'queja', 'fallido', 'omitido')",
            'notification_deliveries_skip_reason_check' => "skip_reason IS NULL OR skip_reason IN ('preferencia', 'categoria_no_permitida', "
                ."'sin_direccion', 'no_entregable', 'sin_suscripcion', 'usuario_inactivo', 'limite', 'centro_inactivo')",
            // Motivo de omisión si y solo si la entrega está omitida.
            'notification_deliveries_skipped_check' => "(status = 'omitido') = (skip_reason IS NOT NULL)",
            'notification_deliveries_attempts_check' => 'attempts >= 0',
            'notification_deliveries_destination_hint_check' => 'destination_hint IS NULL OR char_length(destination_hint) <= 64',
        ];

        foreach ($checks as $name => $expression) {
            $owner->statement("ALTER TABLE notification_deliveries ADD CONSTRAINT {$name} CHECK ({$expression})");
        }

        $owner->statement(
            'CREATE UNIQUE INDEX notification_deliveries_tenant_notification_channel_unique '
            .'ON notification_deliveries (tenant_id, notification_id, channel) WHERE deleted_at IS NULL'
        );
        $owner->statement(
            'CREATE INDEX notification_deliveries_tenant_status_created_idx ON notification_deliveries (tenant_id, status, created_at)'
        );
        $owner->statement(
            'CREATE UNIQUE INDEX notification_deliveries_tenant_opaque_ref_unique '
            .'ON notification_deliveries (tenant_id, opaque_ref) WHERE deleted_at IS NULL'
        );

        $owner->statement('ALTER TABLE notification_deliveries SET (autovacuum_vacuum_scale_factor = 0.05)');
    }

    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS notification_deliveries');
    }
};
