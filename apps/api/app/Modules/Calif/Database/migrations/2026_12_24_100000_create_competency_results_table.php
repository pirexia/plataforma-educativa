<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/competencias-1.16-c.md §5 (1.16-c2, `REQ-CALIF-001`, `RN-CALIF-90`). Valoración de una competencia de una
 * matrícula en una evaluación de grupo. Sin fila = sin evaluar. Migración *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('competency_results', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('group_evaluation_id');
            $table->foreignId('enrollment_id');
            $table->foreignId('competency_id');
            $table->foreignId('grading_scale_id');
            $table->foreignId('scale_value_id');

            // Todos los padres son del mismo curso académico que la valoración.
            foreach ([
                'group_evaluation' => 'group_evaluations',
                'enrollment' => 'enrollments',
                'competency' => 'competencies',
                'grading_scale' => 'grading_scales',
            ] as $parent => $parentTable) {
                $table->foreign(['tenant_id', 'academic_year_id', "{$parent}_id"], "competency_results_tenant_year_{$parent}_foreign")
                    ->references(['tenant_id', 'academic_year_id', 'id'])
                    ->on($parentTable);
                $table->index(['tenant_id', 'academic_year_id', "{$parent}_id"], "competency_results_tenant_year_{$parent}_idx");
            }

            // El valor es de la escala de la valoración.
            $table->foreign(['tenant_id', 'academic_year_id', 'grading_scale_id', 'scale_value_id'], 'competency_results_tenant_year_scale_value_foreign')
                ->references(['tenant_id', 'academic_year_id', 'grading_scale_id', 'id'])
                ->on('grading_scale_values');
            $table->index(['tenant_id', 'academic_year_id', 'grading_scale_id', 'scale_value_id'], 'competency_results_tenant_year_scale_value_idx');

            $table->index(['tenant_id', 'enrollment_id'], 'competency_results_tenant_enrollment_idx');
            $table->index(['tenant_id', 'competency_id'], 'competency_results_tenant_competency_idx');
            $table->index(['tenant_id', 'grading_scale_id'], 'competency_results_tenant_scale_idx');
        });

        // `RN-CALIF-90`: una viva por (evaluación de grupo, matrícula, competencia).
        DB::connection('pgsql_owner')->statement(<<<'SQL'
            CREATE UNIQUE INDEX competency_results_tenant_evaluation_enrollment_competency_uniq
                ON competency_results (tenant_id, group_evaluation_id, enrollment_id, competency_id)
                WHERE deleted_at IS NULL
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS competency_results');
    }
};
