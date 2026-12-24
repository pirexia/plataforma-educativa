<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/datos.md §1.9, §3 (1.17-a, `REQ-CALIF-002`, `RN-CALIF-50`). Una emisión de boletines de una evaluación de
 * grupo. Migración *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('report_card_runs', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('group_evaluation_id');
            $table->text('status')->default('pendiente');
            $table->integer('total')->default(0);
            $table->integer('generated')->default(0);
            $table->integer('failed')->default(0);
            $table->text('batch_id')->nullable();
            $table->unsignedBigInteger('requested_by');
            $table->timestampTz('finished_at')->nullable();

            $table->foreign(['tenant_id', 'academic_year_id', 'group_evaluation_id'], 'report_card_runs_tenant_year_evaluation_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('group_evaluations');

            // Destino de la FK de `report_cards`.
            $table->unique(['tenant_id', 'academic_year_id', 'id'], 'report_card_runs_tenant_year_id_unique');

            $table->index(['tenant_id', 'academic_year_id', 'group_evaluation_id'], 'report_card_runs_tenant_year_evaluation_idx');
            $table->index(['tenant_id', 'requested_by'], 'report_card_runs_tenant_requested_by_idx');
        });

        $owner = DB::connection('pgsql_owner');

        $owner->statement(
            'ALTER TABLE report_card_runs '.
            'ADD CONSTRAINT report_card_runs_requested_by_fkey FOREIGN KEY (tenant_id, requested_by) REFERENCES users (tenant_id, id)'
        );

        $owner->statement(<<<'SQL'
            ALTER TABLE report_card_runs
                ADD CONSTRAINT report_card_runs_status_check
                    CHECK (status IN ('pendiente', 'en_curso', 'completada', 'completada_con_errores', 'fallida')),
                ADD CONSTRAINT report_card_runs_counts_check
                    CHECK (total >= 0 AND generated >= 0 AND failed >= 0)
            SQL);

        // `RN-CALIF-50`: una emisión sin terminar por evaluación de grupo.
        $owner->statement(<<<'SQL'
            CREATE UNIQUE INDEX report_card_runs_tenant_evaluation_open_unique
                ON report_card_runs (tenant_id, group_evaluation_id)
                WHERE status IN ('pendiente', 'en_curso')
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS report_card_runs');
    }
};
