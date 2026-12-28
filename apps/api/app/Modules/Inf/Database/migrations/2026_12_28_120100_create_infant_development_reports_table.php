<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.8, funcional.md §13.4.2 puntos 3, 7 y 12 (1.18-c, `REQ-INF-002`): informe de desarrollo y sus
 * versiones. Las FK a matrícula, grupo, período, escala y versión rectificada incluyen el curso. Migración *expand*.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('infant_development_reports', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years', withIndex: false);
            $table->foreignId('enrollment_id');
            $table->foreignId('group_id');
            $table->foreignId('student_person_id');
            $table->foreignId('academic_period_id')->nullable();
            $table->text('kind');
            $table->foreignId('grading_scale_id');
            $table->integer('version');
            $table->foreignId('supersedes_id')->nullable();
            $table->text('status');
            $table->text('global_comment')->nullable();
            $table->text('return_reason')->nullable();
            $table->foreignId('authored_by')->nullable();
            $table->foreignId('submitted_by')->nullable();
            $table->foreignId('validated_by')->nullable();
            $table->foreignId('published_by')->nullable();
            // #1149: usuarios que han escrito el contenido de la versión (o de la que copia): ninguno la valida.
            $table->jsonb('content_editor_ids')->default('[]');
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('validated_at')->nullable();
            $table->timestampTz('published_at')->nullable();

            $table->foreign(['tenant_id', 'academic_year_id', 'enrollment_id'], 'infant_development_reports_tenant_year_enrollment_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('enrollments');
            $table->foreign(['tenant_id', 'academic_year_id', 'group_id'], 'infant_development_reports_tenant_year_group_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('groups');
            $table->foreign(['tenant_id', 'academic_year_id', 'academic_period_id'], 'infant_development_reports_tenant_year_period_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('academic_periods');
            $table->foreign(['tenant_id', 'academic_year_id', 'grading_scale_id'], 'infant_development_reports_tenant_year_scale_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('grading_scales');
            $table->foreign(['tenant_id', 'student_person_id'], 'infant_development_reports_tenant_student_person_foreign')
                ->references(['tenant_id', 'id'])
                ->on('people');
            $table->foreign(['tenant_id', 'authored_by'], 'infant_development_reports_tenant_authored_by_foreign')
                ->references(['tenant_id', 'id'])
                ->on('users');
            $table->foreign(['tenant_id', 'submitted_by'], 'infant_development_reports_tenant_submitted_by_foreign')
                ->references(['tenant_id', 'id'])
                ->on('users');
            $table->foreign(['tenant_id', 'validated_by'], 'infant_development_reports_tenant_validated_by_foreign')
                ->references(['tenant_id', 'id'])
                ->on('users');
            $table->foreign(['tenant_id', 'published_by'], 'infant_development_reports_tenant_published_by_foreign')
                ->references(['tenant_id', 'id'])
                ->on('users');

            // Destino de las FK de valoraciones, observaciones y rectificación, con el curso.
            $table->unique(['tenant_id', 'academic_year_id', 'id'], 'infant_development_reports_tenant_year_id_unique');
            // Informes del grupo en un período y bandeja de validación.
            $table->index(['tenant_id', 'group_id', 'academic_period_id', 'status'], 'infant_development_reports_tenant_group_idx');
            // Lectura de la familia e histórico del alumno.
            $table->index(['tenant_id', 'student_person_id'], 'infant_development_reports_tenant_student_person_idx');
            // Vetos de período y de escala, que consultan el centro entero.
            $table->index(['tenant_id', 'academic_period_id'], 'infant_development_reports_tenant_period_idx');
            $table->index(['tenant_id', 'grading_scale_id'], 'infant_development_reports_tenant_scale_idx');
        });

        // La FK a sí misma exige que el único de destino ya exista.
        DB::connection('pgsql_owner')->statement(
            'ALTER TABLE infant_development_reports ADD CONSTRAINT infant_development_reports_tenant_year_supersedes_foreign '
            .'FOREIGN KEY (tenant_id, academic_year_id, supersedes_id) REFERENCES infant_development_reports (tenant_id, academic_year_id, id)'
        );

        foreach ([
            'kind' => "kind IN ('periodo', 'final_ciclo')",
            'period' => "(kind = 'final_ciclo') = (academic_period_id IS NULL)",
            'version' => 'version >= 1',
            'status' => "status IN ('borrador', 'pendiente_validacion', 'validado', 'publicado', 'sustituido')",
            'submitted' => "status = 'borrador' OR (submitted_at IS NOT NULL AND submitted_by IS NOT NULL)",
            'validated' => "status NOT IN ('validado', 'publicado', 'sustituido') OR (validated_at IS NOT NULL AND validated_by IS NOT NULL)",
            'published' => "status NOT IN ('publicado', 'sustituido') OR (published_at IS NOT NULL AND published_by IS NOT NULL)",
            'global_comment_length' => 'char_length(global_comment) <= 4000',
            'return_reason_length' => 'char_length(return_reason) <= 1000',
            'content_editors' => "jsonb_typeof(content_editor_ids) = 'array'",
        ] as $name => $check) {
            DB::connection('pgsql_owner')->statement("ALTER TABLE infant_development_reports ADD CONSTRAINT infant_development_reports_{$name}_check CHECK ({$check})");
        }

        // §13.4.2 punto 3: únicos solo entre filas vivas; el período es nulo en `final_ciclo`.
        DB::connection('pgsql_owner')->statement(
            'CREATE UNIQUE INDEX infant_development_reports_tenant_version_unique ON infant_development_reports '
            .'(tenant_id, enrollment_id, academic_period_id, kind, version) NULLS NOT DISTINCT WHERE deleted_at IS NULL'
        );
        DB::connection('pgsql_owner')->statement(
            'CREATE UNIQUE INDEX infant_development_reports_tenant_published_unique ON infant_development_reports '
            ."(tenant_id, enrollment_id, academic_period_id, kind) NULLS NOT DISTINCT WHERE status = 'publicado' AND deleted_at IS NULL"
        );
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS infant_development_reports');
    }
};
