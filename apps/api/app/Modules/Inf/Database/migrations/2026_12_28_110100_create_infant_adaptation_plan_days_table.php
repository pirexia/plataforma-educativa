<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.9, `RN-INF-60`, `-62` (1.18-d, `REQ-INF-004`): días del plan de adaptación y su evolución. Migración
 * *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('infant_adaptation_plan_days', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('plan_id');
            $table->date('plan_date');
            $table->time('planned_entry');
            $table->time('planned_exit');
            $table->text('evolution')->nullable();
            $table->timestampTz('evolution_recorded_at')->nullable();
            $table->foreignId('evolution_recorded_by')->nullable();

            $table->foreign(['tenant_id', 'academic_year_id', 'plan_id'], 'infant_adaptation_plan_days_tenant_year_plan_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('infant_adaptation_plans');
            $table->foreign(['tenant_id', 'evolution_recorded_by'], 'infant_adaptation_plan_days_tenant_recorded_by_foreign')
                ->references(['tenant_id', 'id'])
                ->on('users');

            $table->index(['tenant_id', 'plan_id'], 'infant_adaptation_plan_days_tenant_plan_idx');
        });

        foreach ([
            'times' => 'planned_exit > planned_entry',
            'evolution_length' => 'char_length(evolution) <= 2000',
            // Con evolución, su fecha y su autor; sin ella, ninguno.
            'evolution_fields' => '(evolution IS NULL) = (evolution_recorded_at IS NULL) AND (evolution IS NULL) = (evolution_recorded_by IS NULL)',
        ] as $name => $check) {
            DB::connection('pgsql_owner')->statement("ALTER TABLE infant_adaptation_plan_days ADD CONSTRAINT infant_adaptation_plan_days_{$name}_check CHECK ({$check})");
        }

        DB::connection('pgsql_owner')->statement(
            'CREATE UNIQUE INDEX infant_adaptation_plan_days_tenant_plan_date_unique ON infant_adaptation_plan_days (tenant_id, plan_id, plan_date) WHERE deleted_at IS NULL'
        );
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS infant_adaptation_plan_days');
    }
};
