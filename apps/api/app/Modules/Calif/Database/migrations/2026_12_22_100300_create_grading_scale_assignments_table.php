<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/datos.md §1.2, §3 (1.16-a, `REQ-CALIF-001`, `RN-CALIF-15`). Escala de una etapa (por defecto, `subject_id`
 * nulo) o de una asignatura. Migración *expand*: tabla nueva y vacía. Que la asignatura sea de la etapa lo valida el
 * servicio.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('grading_scale_assignments', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('education_level_id');
            $table->foreignId('subject_id')->nullable();
            $table->foreignId('grading_scale_id');

            // Etapa, asignatura y escala son del mismo curso académico (`CA-CALIF-007`).
            $table->foreign(['tenant_id', 'academic_year_id', 'education_level_id'], 'grading_scale_assignments_tenant_year_level_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('education_levels');
            $table->foreign(['tenant_id', 'academic_year_id', 'subject_id'], 'grading_scale_assignments_tenant_year_subject_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('subjects');
            $table->foreign(['tenant_id', 'academic_year_id', 'grading_scale_id'], 'grading_scale_assignments_tenant_year_scale_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('grading_scales');

            $table->index(['tenant_id', 'academic_year_id', 'education_level_id'], 'grading_scale_assignments_tenant_year_level_idx');
            $table->index(['tenant_id', 'academic_year_id', 'subject_id'], 'grading_scale_assignments_tenant_year_subject_idx');
            $table->index(['tenant_id', 'academic_year_id', 'grading_scale_id'], 'grading_scale_assignments_tenant_year_scale_idx');
            // Veto de escala en uso (`RN-CALIF-17`).
            $table->index(['tenant_id', 'grading_scale_id'], 'grading_scale_assignments_tenant_scale_idx');
        });

        // `RN-CALIF-15`: una viva por (etapa, asignatura); la asignatura nula cuenta como valor.
        DB::connection('pgsql_owner')->statement(<<<'SQL'
            CREATE UNIQUE INDEX grading_scale_assignments_tenant_level_subject_unique
                ON grading_scale_assignments (tenant_id, education_level_id, subject_id) NULLS NOT DISTINCT
                WHERE deleted_at IS NULL
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS grading_scale_assignments');
    }
};
