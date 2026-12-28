<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.7, `RN-INF-22` (1.18-b, `REQ-INF-003`): anotaciones del parte. Cada tipo exige sus campos y deja nulos
 * los de los demás (`CHECK`). `client_ref` es único en el centro, **también frente a las borradas** (§13.3.2 punto 8).
 * Migración *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('infant_daily_log_entries', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('daily_log_id');
            $table->text('kind');
            $table->time('occurred_at')->nullable();
            $table->text('meal_service')->nullable();
            $table->text('meal_amount')->nullable();
            $table->integer('sleep_minutes')->nullable();
            $table->text('sleep_quality')->nullable();
            $table->text('hygiene_kind')->nullable();
            $table->text('supply_item')->nullable();
            $table->text('detail')->nullable();
            $table->text('client_ref')->nullable();

            $table->foreign(['tenant_id', 'academic_year_id', 'daily_log_id'], 'infant_daily_log_entries_tenant_year_log_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('infant_daily_logs');

            $table->index(['tenant_id', 'daily_log_id'], 'infant_daily_log_entries_tenant_log_idx');
        });

        foreach ([
            'kind' => "kind IN ('comida', 'descanso', 'higiene', 'hito', 'reposicion')",
            'meal_service' => "meal_service IN ('desayuno', 'media_manana', 'comida', 'merienda')",
            'meal_amount' => "meal_amount IN ('nada', 'poco', 'mitad', 'casi_todo', 'todo')",
            'sleep_minutes' => 'sleep_minutes BETWEEN 0 AND 1440',
            'sleep_quality' => "sleep_quality IN ('bueno', 'regular', 'malo')",
            'hygiene_kind' => "hygiene_kind IN ('panal', 'deposicion', 'control_esfinteres')",
            'supply_item' => "supply_item IN ('panales', 'ropa_cambio', 'otro')",
            'detail_length' => 'char_length(detail) <= 500',
            // Campos de otro tipo, nulos; obligatorios del propio, presentes.
            'meal_fields' => "CASE WHEN kind = 'comida' THEN meal_service IS NOT NULL AND meal_amount IS NOT NULL ELSE meal_service IS NULL AND meal_amount IS NULL END",
            'sleep_fields' => "CASE WHEN kind = 'descanso' THEN sleep_minutes IS NOT NULL AND sleep_quality IS NOT NULL ELSE sleep_minutes IS NULL AND sleep_quality IS NULL END",
            'hygiene_fields' => "(kind = 'higiene') = (hygiene_kind IS NOT NULL)",
            'supply_fields' => "(kind = 'reposicion') = (supply_item IS NOT NULL)",
            'milestone_detail' => "kind <> 'hito' OR (detail IS NOT NULL AND btrim(detail) <> '')",
        ] as $name => $check) {
            DB::connection('pgsql_owner')->statement("ALTER TABLE infant_daily_log_entries ADD CONSTRAINT infant_daily_log_entries_{$name}_check CHECK ({$check})");
        }

        DB::connection('pgsql_owner')->statement(
            'CREATE UNIQUE INDEX infant_daily_log_entries_tenant_client_ref_unique ON infant_daily_log_entries (tenant_id, client_ref) WHERE client_ref IS NOT NULL'
        );
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS infant_daily_log_entries');
    }
};
