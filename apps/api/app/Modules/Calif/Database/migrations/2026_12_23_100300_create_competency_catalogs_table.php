<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/competencias-1.16-c.md §5 (1.16-c1, `REQ-CALIF-001`, `RN-CALIF-70`, `-71`). Catálogo de competencias de una
 * etapa (la etapa ya es de un curso académico), uno vivo por etapa. Sin escala se edita, pero no se evalúa. Migración
 * *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('competency_catalogs', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('education_level_id');
            $table->foreignId('grading_scale_id')->nullable();

            foreach (['education_level' => 'education_levels', 'grading_scale' => 'grading_scales'] as $parent => $parentTable) {
                $table->foreign(['tenant_id', 'academic_year_id', "{$parent}_id"], "competency_catalogs_tenant_year_{$parent}_foreign")
                    ->references(['tenant_id', 'academic_year_id', 'id'])
                    ->on($parentTable);
                $table->index(['tenant_id', 'academic_year_id', "{$parent}_id"], "competency_catalogs_tenant_year_{$parent}_idx");
            }

            // Destino de la FK de `competencies`.
            $table->unique(['tenant_id', 'academic_year_id', 'id'], 'competency_catalogs_tenant_year_id_unique');

            // Veto de escala en uso.
            $table->index(['tenant_id', 'grading_scale_id'], 'competency_catalogs_tenant_scale_idx');
        });

        DB::connection('pgsql_owner')->statement(<<<'SQL'
            CREATE UNIQUE INDEX competency_catalogs_tenant_level_unique
                ON competency_catalogs (tenant_id, education_level_id)
                WHERE deleted_at IS NULL
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS competency_catalogs');
    }
};
