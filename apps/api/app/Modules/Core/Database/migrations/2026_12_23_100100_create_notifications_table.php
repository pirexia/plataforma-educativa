<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CORE-007 (1.19a-1), REQ-COM datos.md §1.1, §3, §4: avisos en la
 * aplicación. Tabla nueva (CHECK sin NOT VALID). Sin particionar: no depende
 * del curso y se purga por lotes (OPEN-079-09) hasta medir volumen real.
 * Sin `academic_year_id`.
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantMigration::tenantTable('notifications', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            // El índice de la campana, declarado abajo, empieza por (tenant_id, recipient_user_id) y cubre la FK.
            TenantMigration::tenantForeignId($table, 'recipient_user_id', 'users', withIndex: false);
            $table->text('type_code');
            $table->text('category');
            $table->text('priority');
            $table->jsonb('params')->default('{}');
            $table->text('link')->nullable();
            $table->text('origin_key')->nullable();
            $table->text('idempotency_key')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
        });

        $owner = DB::connection('pgsql_owner');

        foreach (['created_at', 'updated_at'] as $column) {
            $owner->statement("ALTER TABLE notifications ALTER COLUMN {$column} SET NOT NULL");
        }

        $checks = [
            'notifications_type_code_check' => "type_code ~ '^[a-z_]+\\.[a-z_]+$'",
            'notifications_category_check' => "category IN ('seguridad_cuenta', 'urgente', 'obligacion_contractual_legal', "
                ."'servicio_educativo', 'administracion_plataforma', 'informativa_comercial')",
            'notifications_priority_check' => "priority IN ('urgente', 'normal', 'masiva')",
            'notifications_params_check' => "jsonb_typeof(params) = 'object'",
            'notifications_link_check' => "link IS NULL OR (link LIKE '/%' AND link NOT LIKE '//%')",
            'notifications_idempotency_key_check' => 'idempotency_key IS NULL OR char_length(idempotency_key) BETWEEN 1 AND 128',
        ];

        foreach ($checks as $name => $expression) {
            $owner->statement("ALTER TABLE notifications ADD CONSTRAINT {$name} CHECK ({$expression})");
        }

        $owner->statement(
            'CREATE INDEX notifications_tenant_recipient_created_idx ON notifications (tenant_id, recipient_user_id, created_at DESC, id DESC)'
        );
        $owner->statement(
            'CREATE INDEX notifications_tenant_recipient_unread_idx ON notifications (tenant_id, recipient_user_id) WHERE read_at IS NULL'
        );
        $owner->statement('CREATE INDEX notifications_tenant_origin_key_idx ON notifications (tenant_id, origin_key) WHERE origin_key IS NOT NULL');
        $owner->statement('CREATE INDEX notifications_tenant_created_idx ON notifications (tenant_id, created_at, id)');
        $owner->statement(
            'CREATE UNIQUE INDEX notifications_tenant_recipient_type_idempotency_unique '
            .'ON notifications (tenant_id, recipient_user_id, type_code, idempotency_key) WHERE deleted_at IS NULL'
        );

        // Mucha rotación (lecturas marcadas y purga): autovacuum antes que el valor por defecto.
        $owner->statement('ALTER TABLE notifications SET (autovacuum_vacuum_scale_factor = 0.05)');
    }

    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS notifications');
    }
};
