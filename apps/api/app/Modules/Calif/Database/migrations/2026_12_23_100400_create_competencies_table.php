<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/competencias-1.16-c.md §5 (1.16-c1, `REQ-CALIF-001`, `RN-CALIF-72`). Competencia de un catálogo. Migración
 * *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('competencies', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('competency_catalog_id');
            $table->text('code');
            TenantMigration::translatableColumn($table, 'name');
            $table->integer('position');
            $table->text('template_key')->nullable();
            $table->integer('template_version')->nullable();

            $table->foreign(['tenant_id', 'academic_year_id', 'competency_catalog_id'], 'competencies_tenant_year_catalog_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('competency_catalogs');
            $table->index(['tenant_id', 'academic_year_id', 'competency_catalog_id'], 'competencies_tenant_year_catalog_idx');

            // Destino de la FK de `competency_descriptors` y, en `-c2`, de `competency_results`.
            $table->unique(['tenant_id', 'academic_year_id', 'id'], 'competencies_tenant_year_id_unique');
        });

        DB::connection('pgsql_owner')->statement(<<<'SQL'
            ALTER TABLE competencies
                ADD CONSTRAINT competencies_code_length_check
                    CHECK (char_length(code) BETWEEN 1 AND 20),
                ADD CONSTRAINT competencies_position_check
                    CHECK (position >= 1),
                ADD CONSTRAINT competencies_template_origin_check
                    CHECK ((template_key IS NULL) = (template_version IS NULL))
            SQL);

        DB::connection('pgsql_owner')->statement(<<<'SQL'
            CREATE UNIQUE INDEX competencies_tenant_catalog_code_unique
                ON competencies (tenant_id, competency_catalog_id, code)
                WHERE deleted_at IS NULL
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS competencies');
    }
};
