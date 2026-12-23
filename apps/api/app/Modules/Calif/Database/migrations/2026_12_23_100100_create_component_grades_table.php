<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/datos.md §1.6, §3 (1.16-b, `REQ-CALIF-001`, `RN-CALIF-42`). Nota de una matrícula en un elemento ponderado.
 * `numeric(5,2)` como `grades`. Migración *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('component_grades', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('grading_component_id');
            $table->foreignId('enrollment_id');
            $table->decimal('numeric_value', 5, 2);

            foreach (['grading_component' => 'grading_components', 'enrollment' => 'enrollments'] as $parent => $parentTable) {
                $table->foreign(['tenant_id', 'academic_year_id', "{$parent}_id"], "component_grades_tenant_year_{$parent}_foreign")
                    ->references(['tenant_id', 'academic_year_id', 'id'])
                    ->on($parentTable);
                $table->index(['tenant_id', 'academic_year_id', "{$parent}_id"], "component_grades_tenant_year_{$parent}_idx");
            }

            // Veto de anulación de matrícula (`funcional.md §14.2` P3).
            $table->index(['tenant_id', 'enrollment_id'], 'component_grades_tenant_enrollment_idx');
        });

        // Una viva por (elemento, matrícula).
        DB::connection('pgsql_owner')->statement(<<<'SQL'
            CREATE UNIQUE INDEX component_grades_tenant_component_enrollment_unique
                ON component_grades (tenant_id, grading_component_id, enrollment_id)
                WHERE deleted_at IS NULL
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS component_grades');
    }
};
