<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.5 (1.18-a2, `REQ-INF-001`, `RN-INF-09`, `OPEN-INF-34`, `CA-INF-010`): registro diario de ratio, **solo
 * anexar**, uno por grupo y fecha. Migración *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTableAppendOnly('infant_ratio_records', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years', null, false);
            $table->foreignId('group_id');
            $table->date('record_date');
            $table->text('age_band');
            $table->integer('active_enrollments');
            $table->integer('max_allowed')->nullable();
            $table->integer('exception_places');
            $table->boolean('exceeded');
            // Nulo: lo escribe la tarea diaria, sin usuario.
            $table->foreignId('created_by')->nullable();
            $table->timestampTz('created_at');

            $table->foreign(['tenant_id', 'academic_year_id', 'group_id'], 'infant_ratio_records_tenant_year_group_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('groups');
            $table->foreign(['tenant_id', 'created_by'], 'infant_ratio_records_tenant_created_by_foreign')
                ->references(['tenant_id', 'id'])
                ->on('users');

            $table->unique(['tenant_id', 'group_id', 'record_date'], 'infant_ratio_records_tenant_group_date_unique');
            $table->index(['tenant_id', 'academic_year_id', 'group_id'], 'infant_ratio_records_tenant_year_group_idx');
            $table->index(['tenant_id', 'created_by'], 'infant_ratio_records_tenant_created_by_idx');
        });

        foreach ([
            'age_band' => "age_band IN ('0-1', '1-2', '2-3')",
            'active_enrollments' => 'active_enrollments >= 0',
            'exception_places' => 'exception_places >= 0',
            'max_allowed' => 'max_allowed IS NULL OR max_allowed >= 1',
            'exceeded' => 'exceeded = (max_allowed IS NOT NULL AND active_enrollments > max_allowed + exception_places)',
        ] as $name => $check) {
            DB::connection('pgsql_owner')->statement("ALTER TABLE infant_ratio_records ADD CONSTRAINT infant_ratio_records_{$name}_check CHECK ({$check})");
        }
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS infant_ratio_records');
    }
};
