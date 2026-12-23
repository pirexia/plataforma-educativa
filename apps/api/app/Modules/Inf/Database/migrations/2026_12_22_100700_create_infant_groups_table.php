<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.2 (1.18-a1, `REQ-INF-001`): tramo de edad de un grupo de `acad`. Migración *expand*: tabla nueva y
 * vacía. Que el grupo sea de una etapa marcada lo valida el servicio (`RN-INF-03`).
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('infant_groups', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years', null, false);
            $table->foreignId('group_id');
            $table->text('age_band');

            $table->foreign(['tenant_id', 'academic_year_id', 'group_id'], 'infant_groups_tenant_year_group_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('groups');

            $table->index(['tenant_id', 'academic_year_id', 'group_id'], 'infant_groups_tenant_year_group_idx');
        });

        DB::connection('pgsql_owner')->statement(
            "ALTER TABLE infant_groups ADD CONSTRAINT infant_groups_age_band_check CHECK (age_band IN ('0-1', '1-2', '2-3'))"
        );
        DB::connection('pgsql_owner')->statement(
            'CREATE UNIQUE INDEX infant_groups_tenant_group_unique ON infant_groups (tenant_id, group_id) WHERE deleted_at IS NULL'
        );
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS infant_groups');
    }
};
