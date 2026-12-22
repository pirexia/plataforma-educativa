<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/datos.md §1.1, §3 (1.16-a, `REQ-CALIF-001`, `RN-CALIF-10` a `-12`). Período de evaluación de una etapa.
 * Migración *expand*: tabla nueva y vacía. Reversión: `down()` elimina la tabla. RLS, autoría y disparador de curso
 * cerrado (`ADR-057`) los pone `tenantTable()`. Ninguna FK usa acciones referenciales.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('evaluation_periods', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('education_level_id');
            $table->text('kind');
            $table->foreignId('academic_period_id')->nullable();
            TenantMigration::translatableColumn($table, 'name');
            $table->integer('position');

            // La etapa y el período lectivo son del mismo curso académico que la fila.
            $table->foreign(['tenant_id', 'academic_year_id', 'education_level_id'], 'evaluation_periods_tenant_year_level_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('education_levels');
            $table->foreign(['tenant_id', 'academic_year_id', 'academic_period_id'], 'evaluation_periods_tenant_year_period_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('academic_periods');

            // Destino de la FK de `group_evaluations`.
            $table->unique(['tenant_id', 'academic_year_id', 'id'], 'evaluation_periods_tenant_year_id_unique');

            // `AR-16`: un índice no parcial por FK; el de etapa de `§3` va aparte (listado por etapa).
            $table->index(['tenant_id', 'academic_year_id', 'education_level_id'], 'evaluation_periods_tenant_year_level_idx');
            $table->index(['tenant_id', 'academic_year_id', 'academic_period_id'], 'evaluation_periods_tenant_year_period_idx');
            $table->index(['tenant_id', 'education_level_id'], 'evaluation_periods_tenant_level_idx');
        });

        $owner = DB::connection('pgsql_owner');

        $owner->statement(<<<'SQL'
            ALTER TABLE evaluation_periods
                ADD CONSTRAINT evaluation_periods_kind_check
                    CHECK (kind IN ('parcial', 'final', 'extraordinaria')),
                ADD CONSTRAINT evaluation_periods_academic_period_check
                    CHECK ((academic_period_id IS NOT NULL) = (kind = 'parcial')),
                ADD CONSTRAINT evaluation_periods_position_check
                    CHECK (position >= 1)
            SQL);

        // `RN-CALIF-11`: un período de evaluación vivo por período lectivo (sirve además al veto de `RN-CALIF-14`).
        $owner->statement(<<<'SQL'
            CREATE UNIQUE INDEX evaluation_periods_tenant_academic_period_unique
                ON evaluation_periods (tenant_id, academic_period_id)
                WHERE deleted_at IS NULL AND academic_period_id IS NOT NULL
            SQL);

        // `RN-CALIF-11`: un `final` y una `extraordinaria` vivos por etapa.
        $owner->statement(<<<'SQL'
            CREATE UNIQUE INDEX evaluation_periods_tenant_level_kind_unique
                ON evaluation_periods (tenant_id, education_level_id, kind)
                WHERE deleted_at IS NULL AND kind <> 'parcial'
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS evaluation_periods');
    }
};
