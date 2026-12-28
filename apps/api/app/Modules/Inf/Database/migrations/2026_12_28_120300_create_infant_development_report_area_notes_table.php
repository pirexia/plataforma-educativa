<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.8 (1.18-c, `REQ-INF-002`): observación cualitativa de un área. Migración *expand*.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('infant_development_report_area_notes', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('report_id');
            $table->text('area');
            $table->text('observation');

            $table->foreign(['tenant_id', 'academic_year_id', 'report_id'], 'infant_development_report_area_notes_tenant_year_report_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('infant_development_reports');

            $table->index(['tenant_id', 'report_id'], 'infant_development_report_area_notes_tenant_report_idx');
        });

        foreach ([
            'area' => "area IN ('armonia', 'entorno', 'comunicacion')",
            'observation_length' => 'char_length(observation) <= 4000',
        ] as $name => $check) {
            DB::connection('pgsql_owner')->statement("ALTER TABLE infant_development_report_area_notes ADD CONSTRAINT infant_development_report_area_notes_{$name}_check CHECK ({$check})");
        }

        DB::connection('pgsql_owner')->statement(
            'CREATE UNIQUE INDEX infant_development_report_area_notes_tenant_area_unique ON infant_development_report_area_notes (tenant_id, report_id, area) WHERE deleted_at IS NULL'
        );
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS infant_development_report_area_notes');
    }
};
