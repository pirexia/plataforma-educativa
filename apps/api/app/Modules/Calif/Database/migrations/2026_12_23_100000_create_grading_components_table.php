<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/datos.md §1.5, §3 (1.16-b, `REQ-CALIF-001`, `RN-CALIF-40`, `-41`, funcional.md §14.2 P1). Elemento ponderado de
 * una clase (evaluación de grupo, asignatura). La suma 100 de pesos es validación de servicio, no del motor. Guarda la
 * escala con la que se creó el conjunto. Migración *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('grading_components', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('group_evaluation_id');
            $table->foreignId('subject_id');
            $table->text('name');
            $table->smallInteger('weight');
            $table->integer('position');
            $table->foreignId('grading_scale_id');

            foreach ([
                'group_evaluation' => 'group_evaluations',
                'subject' => 'subjects',
                'grading_scale' => 'grading_scales',
            ] as $parent => $parentTable) {
                $table->foreign(['tenant_id', 'academic_year_id', "{$parent}_id"], "grading_components_tenant_year_{$parent}_foreign")
                    ->references(['tenant_id', 'academic_year_id', 'id'])
                    ->on($parentTable);
                $table->index(['tenant_id', 'academic_year_id', "{$parent}_id"], "grading_components_tenant_year_{$parent}_idx");
            }

            // Destino de la FK de `component_grades`.
            $table->unique(['tenant_id', 'academic_year_id', 'id'], 'grading_components_tenant_year_id_unique');

            // Elementos de una clase; vetos de escala y de asignatura.
            $table->index(['tenant_id', 'group_evaluation_id', 'subject_id'], 'grading_components_tenant_evaluation_subject_idx');
            $table->index(['tenant_id', 'grading_scale_id'], 'grading_components_tenant_scale_idx');
            $table->index(['tenant_id', 'subject_id'], 'grading_components_tenant_subject_idx');
        });

        DB::connection('pgsql_owner')->statement(<<<'SQL'
            ALTER TABLE grading_components
                ADD CONSTRAINT grading_components_name_length_check
                    CHECK (char_length(name) BETWEEN 1 AND 120),
                ADD CONSTRAINT grading_components_weight_check
                    CHECK (weight BETWEEN 1 AND 100),
                ADD CONSTRAINT grading_components_position_check
                    CHECK (position >= 1)
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS grading_components');
    }
};
