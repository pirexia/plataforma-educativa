<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CORE-007 (1.19a-2), REQ-COM datos.md §1.3, RN-COM-17: valores por defecto
 * del centro por categoría y canal. Sin fila = valor por defecto del producto.
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantMigration::tenantTable('notification_tenant_defaults', function (Blueprint $table): void {
            $table->text('category');
            $table->text('channel');
            $table->boolean('enabled');
        });

        $owner = DB::connection('pgsql_owner');

        foreach (['created_at', 'updated_at'] as $column) {
            $owner->statement("ALTER TABLE notification_tenant_defaults ALTER COLUMN {$column} SET NOT NULL");
        }

        $checks = [
            'notification_tenant_defaults_category_check' => "category IN ('seguridad_cuenta', 'urgente', 'obligacion_contractual_legal', "
                ."'servicio_educativo', 'administracion_plataforma', 'informativa_comercial')",
            'notification_tenant_defaults_channel_check' => "channel IN ('email', 'push', 'sms')",
            'notification_tenant_defaults_mandatory_check' => "enabled OR category NOT IN ('seguridad_cuenta', 'urgente', 'obligacion_contractual_legal')",
        ];

        foreach ($checks as $name => $expression) {
            $owner->statement("ALTER TABLE notification_tenant_defaults ADD CONSTRAINT {$name} CHECK ({$expression})");
        }

        $owner->statement(
            'CREATE UNIQUE INDEX notification_tenant_defaults_tenant_category_channel_unique '
            .'ON notification_tenant_defaults (tenant_id, category, channel) WHERE deleted_at IS NULL'
        );
    }

    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS notification_tenant_defaults');
    }
};
