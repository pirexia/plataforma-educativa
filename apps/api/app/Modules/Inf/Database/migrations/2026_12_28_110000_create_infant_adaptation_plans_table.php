<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.9, funcional.md §13.5.2 punto 11 (1.18-d, `REQ-INF-004`): plan de adaptación de un alumno de primer
 * ciclo. Las FK a grupo y matrícula incluyen el curso. Migración *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('infant_adaptation_plans', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            // Sin índice propio: el único `(tenant_id, academic_year_id, id)` de abajo empieza por esas columnas (#1133).
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years', withIndex: false);
            $table->foreignId('enrollment_id');
            $table->foreignId('group_id');
            $table->foreignId('student_person_id');
            $table->text('status');
            $table->timestampTz('published_at')->nullable();
            $table->foreignId('published_by')->nullable();
            $table->text('notes')->nullable();

            $table->foreign(['tenant_id', 'academic_year_id', 'enrollment_id'], 'infant_adaptation_plans_tenant_year_enrollment_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('enrollments');
            $table->foreign(['tenant_id', 'academic_year_id', 'group_id'], 'infant_adaptation_plans_tenant_year_group_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('groups');
            $table->foreign(['tenant_id', 'student_person_id'], 'infant_adaptation_plans_tenant_student_person_foreign')
                ->references(['tenant_id', 'id'])
                ->on('people');
            $table->foreign(['tenant_id', 'published_by'], 'infant_adaptation_plans_tenant_published_by_foreign')
                ->references(['tenant_id', 'id'])
                ->on('users');

            // Destino de la FK de los días, con el curso.
            $table->unique(['tenant_id', 'academic_year_id', 'id'], 'infant_adaptation_plans_tenant_year_id_unique');
            $table->index(['tenant_id', 'group_id'], 'infant_adaptation_plans_tenant_group_idx');
            // Listado por alumno y lectura de la familia (#1133).
            $table->index(['tenant_id', 'student_person_id'], 'infant_adaptation_plans_tenant_student_person_idx');
        });

        foreach ([
            'status' => "status IN ('borrador', 'publicado')",
            'published_at' => "status <> 'publicado' OR published_at IS NOT NULL",
            'notes_length' => 'char_length(notes) <= 2000',
        ] as $name => $check) {
            DB::connection('pgsql_owner')->statement("ALTER TABLE infant_adaptation_plans ADD CONSTRAINT infant_adaptation_plans_{$name}_check CHECK ({$check})");
        }

        // `RN-INF-60`: un plan vivo por matrícula.
        DB::connection('pgsql_owner')->statement(
            'CREATE UNIQUE INDEX infant_adaptation_plans_tenant_enrollment_unique ON infant_adaptation_plans (tenant_id, enrollment_id) WHERE deleted_at IS NULL'
        );
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS infant_adaptation_plans');
    }
};
