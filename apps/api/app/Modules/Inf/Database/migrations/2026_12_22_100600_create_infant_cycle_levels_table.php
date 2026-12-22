<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.1 (1.18-a1, `REQ-INF-001`, `OPEN-INF-05`): marca del primer ciclo (0-3) sobre una etapa de `acad`.
 * Migración *expand*: tabla nueva y vacía. Que la etapa sea `infantil` y privada lo valida el servicio (`RN-INF-01`).
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('infant_cycle_levels', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years', null, false);
            $table->foreignId('education_level_id');
            $table->date('age_cutoff_date');

            $table->foreign(['tenant_id', 'academic_year_id', 'education_level_id'], 'infant_cycle_levels_tenant_year_level_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('education_levels');

            $table->index(['tenant_id', 'academic_year_id', 'education_level_id'], 'infant_cycle_levels_tenant_year_level_idx');
        });

        DB::connection('pgsql_owner')->statement(
            'CREATE UNIQUE INDEX infant_cycle_levels_tenant_level_unique ON infant_cycle_levels (tenant_id, education_level_id) WHERE deleted_at IS NULL'
        );
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS infant_cycle_levels');
    }
};
