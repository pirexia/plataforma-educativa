<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/competencias-1.16-c.md §5 (1.16-c1, `REQ-CALIF-001`, `RN-CALIF-72`, `OPEN-CALIF-37`). Descriptor de una competencia; no se evalúa. Migración
 * *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('competency_descriptors', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('competency_id');
            $table->text('code');
            TenantMigration::translatableColumn($table, 'description');
            $table->integer('position');
            $table->text('template_key')->nullable();
            $table->integer('template_version')->nullable();

            $table->foreign(['tenant_id', 'academic_year_id', 'competency_id'], 'competency_descriptors_tenant_year_competency_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('competencies');
            $table->index(['tenant_id', 'academic_year_id', 'competency_id'], 'competency_descriptors_tenant_year_competency_idx');
        });

        DB::connection('pgsql_owner')->statement(<<<'SQL'
            ALTER TABLE competency_descriptors
                ADD CONSTRAINT competency_descriptors_code_length_check
                    CHECK (char_length(code) BETWEEN 1 AND 20),
                ADD CONSTRAINT competency_descriptors_position_check
                    CHECK (position >= 1),
                ADD CONSTRAINT competency_descriptors_template_origin_check
                    CHECK ((template_key IS NULL) = (template_version IS NULL))
            SQL);

        DB::connection('pgsql_owner')->statement(<<<'SQL'
            CREATE UNIQUE INDEX competency_descriptors_tenant_competency_code_unique
                ON competency_descriptors (tenant_id, competency_id, code)
                WHERE deleted_at IS NULL
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS competency_descriptors');
    }
};
