<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.7, funcional.md §13.3.2 punto 12 (1.18-b, `REQ-INF-003`): parte diario de un alumno de primer ciclo.
 * Las FK a grupo y matrícula incluyen el curso. Migración *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('infant_daily_logs', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('enrollment_id');
            $table->foreignId('group_id');
            $table->foreignId('student_person_id');
            $table->date('log_date');
            $table->text('mood')->nullable();
            $table->text('day_notes')->nullable();
            $table->text('status');
            $table->timestampTz('published_at')->nullable();
            $table->foreignId('published_by')->nullable();

            $table->foreign(['tenant_id', 'academic_year_id', 'enrollment_id'], 'infant_daily_logs_tenant_year_enrollment_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('enrollments');
            $table->foreign(['tenant_id', 'academic_year_id', 'group_id'], 'infant_daily_logs_tenant_year_group_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('groups');
            $table->foreign(['tenant_id', 'student_person_id'], 'infant_daily_logs_tenant_student_person_foreign')
                ->references(['tenant_id', 'id'])
                ->on('people');
            $table->foreign(['tenant_id', 'published_by'], 'infant_daily_logs_tenant_published_by_foreign')
                ->references(['tenant_id', 'id'])
                ->on('users');

            // Destino de la FK de las anotaciones, con el curso.
            $table->unique(['tenant_id', 'academic_year_id', 'id'], 'infant_daily_logs_tenant_year_id_unique');
            $table->index(['tenant_id', 'group_id', 'log_date'], 'infant_daily_logs_tenant_group_date_idx');
        });

        foreach ([
            'mood' => "mood IN ('contento', 'tranquilo', 'inquieto', 'triste')",
            'day_notes_length' => 'char_length(day_notes) <= 2000',
            'status' => "status IN ('borrador', 'publicado')",
            'published_at' => "status <> 'publicado' OR published_at IS NOT NULL",
        ] as $name => $check) {
            DB::connection('pgsql_owner')->statement("ALTER TABLE infant_daily_logs ADD CONSTRAINT infant_daily_logs_{$name}_check CHECK ({$check})");
        }

        // `RN-INF-20`: un parte vivo por matrícula y fecha.
        DB::connection('pgsql_owner')->statement(
            'CREATE UNIQUE INDEX infant_daily_logs_tenant_enrollment_date_unique ON infant_daily_logs (tenant_id, enrollment_id, log_date) WHERE deleted_at IS NULL'
        );
        // Histórico por alumno y lectura de la familia, por cursor (datos.md §3).
        DB::connection('pgsql_owner')->statement(
            'CREATE INDEX infant_daily_logs_tenant_student_date_idx ON infant_daily_logs (tenant_id, student_person_id, log_date DESC)'
        );
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS infant_daily_logs');
    }
};
