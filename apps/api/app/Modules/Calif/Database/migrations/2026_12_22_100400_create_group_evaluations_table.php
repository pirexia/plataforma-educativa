<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/datos.md §1.3, §3 (1.16-a, `REQ-CALIF-001`, `RN-CALIF-20`). Evaluación de un grupo en un período de
 * evaluación. Las columnas de cierre y publicación se crean ya y se usan desde `1.16-b`, para no migrar dos veces.
 * Migración *expand*: tabla nueva y vacía. Los índices `(tenant_id, closed_by)` y `(tenant_id, published_by)` son
 * soporte de las FK a `users`, no de ninguna consulta.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('group_evaluations', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('evaluation_period_id');
            $table->foreignId('group_id');
            $table->text('status')->default('abierta');
            $table->timestampTz('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->timestampTz('published_at')->nullable();
            $table->unsignedBigInteger('published_by')->nullable();

            $table->foreign(['tenant_id', 'academic_year_id', 'evaluation_period_id'], 'group_evaluations_tenant_year_period_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('evaluation_periods');
            $table->foreign(['tenant_id', 'academic_year_id', 'group_id'], 'group_evaluations_tenant_year_group_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('groups');

            // Destino de la FK de `grades`.
            $table->unique(['tenant_id', 'academic_year_id', 'id'], 'group_evaluations_tenant_year_id_unique');

            $table->index(['tenant_id', 'academic_year_id', 'evaluation_period_id'], 'group_evaluations_tenant_year_period_idx');
            $table->index(['tenant_id', 'academic_year_id', 'group_id'], 'group_evaluations_tenant_year_group_idx');
            // Resolutor `grupo` y veto de borrado de grupo.
            $table->index(['tenant_id', 'group_id'], 'group_evaluations_tenant_group_idx');
            $table->index(['tenant_id', 'closed_by'], 'group_evaluations_tenant_closed_by_idx');
            $table->index(['tenant_id', 'published_by'], 'group_evaluations_tenant_published_by_idx');
        });

        $owner = DB::connection('pgsql_owner');

        // FK compuestas a mano (precedente `attendance_marks_justified_by_fkey`): `MATCH SIMPLE`.
        $owner->statement(
            'ALTER TABLE group_evaluations '.
            'ADD CONSTRAINT group_evaluations_closed_by_fkey FOREIGN KEY (tenant_id, closed_by) REFERENCES users (tenant_id, id), '.
            'ADD CONSTRAINT group_evaluations_published_by_fkey FOREIGN KEY (tenant_id, published_by) REFERENCES users (tenant_id, id)'
        );

        $owner->statement(<<<'SQL'
            ALTER TABLE group_evaluations
                ADD CONSTRAINT group_evaluations_status_check
                    CHECK (status IN ('abierta', 'cerrada')),
                ADD CONSTRAINT group_evaluations_closed_check
                    CHECK ((closed_at IS NOT NULL) = (status = 'cerrada') AND (closed_by IS NOT NULL) = (status = 'cerrada')),
                ADD CONSTRAINT group_evaluations_published_check
                    CHECK (status <> 'abierta' OR published_at IS NULL),
                ADD CONSTRAINT group_evaluations_published_by_check
                    CHECK ((published_at IS NULL) = (published_by IS NULL))
            SQL);

        // `RN-CALIF-20`: una viva por (período de evaluación, grupo).
        $owner->statement(<<<'SQL'
            CREATE UNIQUE INDEX group_evaluations_tenant_period_group_unique
                ON group_evaluations (tenant_id, evaluation_period_id, group_id)
                WHERE deleted_at IS NULL
            SQL);

        // Validación de cierre del curso (`RN-CALIF-28`): pendientes de cerrar o de publicar.
        $owner->statement(<<<'SQL'
            CREATE INDEX group_evaluations_tenant_year_pending_idx
                ON group_evaluations (tenant_id, academic_year_id)
                WHERE deleted_at IS NULL AND (status = 'abierta' OR published_at IS NULL)
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS group_evaluations');
    }
};
