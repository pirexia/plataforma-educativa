<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CORE-007 (1.19a-2), REQ-COM datos.md §1.3, RN-COM-17: preferencias de aviso
 * del usuario por categoría y canal. Sin fila = valor por defecto. Tabla nueva
 * (CHECK sin NOT VALID). Sin `public_id`: no se expone por fila.
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantMigration::tenantTable('notification_preferences', function (Blueprint $table): void {
            TenantMigration::tenantForeignId($table, 'user_id', 'users');
            $table->text('category');
            $table->text('channel');
            $table->boolean('enabled');
        });

        $owner = DB::connection('pgsql_owner');

        foreach (['created_at', 'updated_at'] as $column) {
            $owner->statement("ALTER TABLE notification_preferences ALTER COLUMN {$column} SET NOT NULL");
        }

        $checks = [
            'notification_preferences_category_check' => "category IN ('seguridad_cuenta', 'urgente', 'obligacion_contractual_legal', "
                ."'servicio_educativo', 'administracion_plataforma', 'informativa_comercial')",
            'notification_preferences_channel_check' => "channel IN ('email', 'push', 'sms')",
            // RN-COM-06, RN-COM-17: estas categorías no se pueden desactivar.
            'notification_preferences_mandatory_check' => "enabled OR category NOT IN ('seguridad_cuenta', 'urgente', 'obligacion_contractual_legal')",
        ];

        foreach ($checks as $name => $expression) {
            $owner->statement("ALTER TABLE notification_preferences ADD CONSTRAINT {$name} CHECK ({$expression})");
        }

        $owner->statement(
            'CREATE UNIQUE INDEX notification_preferences_tenant_user_category_channel_unique '
            .'ON notification_preferences (tenant_id, user_id, category, channel) WHERE deleted_at IS NULL'
        );
    }

    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS notification_preferences');
    }
};
