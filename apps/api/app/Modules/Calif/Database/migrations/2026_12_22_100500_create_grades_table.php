<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/datos.md §1.4, §3 (1.16-a, `REQ-CALIF-001`, `RN-CALIF-30` a `-32`). Calificación de una matrícula en una
 * asignatura dentro de una evaluación de grupo. `numeric(5,2)` y no céntimos: no es un importe. Sin columnas de
 * «aprobado» ni de estado (`RN-CALIF-36`). Migración *expand*: tabla nueva y vacía; sin particionado (`§3.1`).
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('grades', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('group_evaluation_id');
            $table->foreignId('enrollment_id');
            $table->foreignId('subject_id');
            $table->foreignId('grading_scale_id');
            $table->decimal('numeric_value', 5, 2)->nullable();
            $table->foreignId('scale_value_id')->nullable();
            $table->text('comment')->nullable();

            // Todos los padres son del mismo curso académico que la nota.
            foreach ([
                'group_evaluation' => 'group_evaluations',
                'enrollment' => 'enrollments',
                'subject' => 'subjects',
                'grading_scale' => 'grading_scales',
            ] as $parent => $parentTable) {
                $table->foreign(['tenant_id', 'academic_year_id', "{$parent}_id"], "grades_tenant_year_{$parent}_foreign")
                    ->references(['tenant_id', 'academic_year_id', 'id'])
                    ->on($parentTable);
                $table->index(['tenant_id', 'academic_year_id', "{$parent}_id"], "grades_tenant_year_{$parent}_idx");
            }

            // El valor cualitativo es de la escala de la nota (`MATCH SIMPLE`: sin valor no se comprueba).
            $table->foreign(['tenant_id', 'academic_year_id', 'grading_scale_id', 'scale_value_id'], 'grades_tenant_year_scale_value_foreign')
                ->references(['tenant_id', 'academic_year_id', 'grading_scale_id', 'id'])
                ->on('grading_scale_values');
            $table->index(['tenant_id', 'academic_year_id', 'grading_scale_id', 'scale_value_id'], 'grades_tenant_year_scale_value_idx');

            // Historial, resolutor `unidad_familiar` y veto de anulación de matrícula.
            $table->index(['tenant_id', 'enrollment_id'], 'grades_tenant_enrollment_idx');
            // Resolutor `clase`, veto de asignatura y recuento de pendientes del cierre.
            $table->index(['tenant_id', 'group_evaluation_id', 'subject_id'], 'grades_tenant_evaluation_subject_idx');
            // Veto de escala en uso.
            $table->index(['tenant_id', 'grading_scale_id'], 'grades_tenant_scale_idx');
        });

        $owner = DB::connection('pgsql_owner');

        $owner->statement(<<<'SQL'
            ALTER TABLE grades
                ADD CONSTRAINT grades_single_value_check
                    CHECK (numeric_value IS NULL OR scale_value_id IS NULL),
                ADD CONSTRAINT grades_comment_length_check
                    CHECK (comment IS NULL OR char_length(comment) BETWEEN 1 AND 2000),
                ADD CONSTRAINT grades_not_empty_check
                    CHECK (numeric_value IS NOT NULL OR scale_value_id IS NOT NULL OR comment IS NOT NULL)
            SQL);

        // `RN-CALIF-30`: una viva por (evaluación de grupo, matrícula, asignatura).
        $owner->statement(<<<'SQL'
            CREATE UNIQUE INDEX grades_tenant_evaluation_enrollment_subject_unique
                ON grades (tenant_id, group_evaluation_id, enrollment_id, subject_id)
                WHERE deleted_at IS NULL
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS grades');
    }
};
