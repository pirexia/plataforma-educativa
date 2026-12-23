<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/datos.md §1.7, §3 (1.16-b, `REQ-CALIF-001`, `RN-CALIF-23` a `-25`). Registro de solo anexar de cierres,
 * reaperturas y publicaciones (precedente `academic_year_reopenings`): `tenantTableAppendOnly()` revoca `UPDATE` y
 * `DELETE` y engancha el disparador de curso cerrado (`ADR-057`). El servicio que lo escribe es de `1.16-b` T2.
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantMigration::tenantTableAppendOnly('group_evaluation_transitions', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('group_evaluation_id');
            $table->text('kind');
            $table->text('reason')->nullable();
            $table->integer('missing_grades')->nullable();
            $table->timestampTz('occurred_at');
            TenantMigration::tenantForeignId($table, 'actor_id', 'users');

            $table->foreign(['tenant_id', 'academic_year_id', 'group_evaluation_id'], 'group_eval_transitions_tenant_year_evaluation_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('group_evaluations');
            $table->index(['tenant_id', 'academic_year_id', 'group_evaluation_id'], 'group_eval_transitions_tenant_year_evaluation_idx');
            // Historial de una evaluación de grupo.
            $table->index(['tenant_id', 'group_evaluation_id', 'occurred_at'], 'group_eval_transitions_tenant_evaluation_occurred_idx');
        });

        DB::connection('pgsql_owner')->statement(<<<'SQL'
            ALTER TABLE group_evaluation_transitions
                ADD CONSTRAINT group_evaluation_transitions_kind_check
                    CHECK (kind IN ('cierre', 'reapertura', 'publicacion', 'retirada_publicacion')),
                ADD CONSTRAINT group_evaluation_transitions_reason_check
                    CHECK ((reason IS NOT NULL) = (kind = 'reapertura')),
                ADD CONSTRAINT group_evaluation_transitions_reason_length_check
                    CHECK (reason IS NULL OR char_length(reason) BETWEEN 1 AND 500),
                ADD CONSTRAINT group_evaluation_transitions_missing_grades_check
                    CHECK ((missing_grades IS NOT NULL) = (kind = 'cierre') AND (missing_grades IS NULL OR missing_grades >= 0))
            SQL);
    }

    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS group_evaluation_transitions');
    }
};
