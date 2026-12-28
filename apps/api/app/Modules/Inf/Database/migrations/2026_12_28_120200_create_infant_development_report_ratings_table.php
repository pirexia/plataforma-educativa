<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.8 (1.18-c, `REQ-INF-002`): valoración de un indicador con un valor de la escala de `acad`.
 * Migración *expand*.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('infant_development_report_ratings', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('report_id');
            $table->foreignId('indicator_id');
            $table->foreignId('scale_value_id');

            $table->foreign(['tenant_id', 'academic_year_id', 'report_id'], 'infant_development_report_ratings_tenant_year_report_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('infant_development_reports');
            $table->foreign(['tenant_id', 'academic_year_id', 'indicator_id'], 'infant_development_report_ratings_tenant_year_indicator_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('infant_development_indicators');
            $table->foreign(['tenant_id', 'academic_year_id', 'scale_value_id'], 'infant_development_report_ratings_tenant_year_value_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('grading_scale_values');
            $table->index(['tenant_id', 'indicator_id'], 'infant_development_report_ratings_tenant_indicator_idx');
            $table->index(['tenant_id', 'scale_value_id'], 'infant_development_report_ratings_tenant_value_idx');
            $table->index(['tenant_id', 'report_id'], 'infant_development_report_ratings_tenant_report_idx');
        });

        DB::connection('pgsql_owner')->statement(
            'CREATE UNIQUE INDEX infant_development_report_ratings_tenant_indicator_unique ON infant_development_report_ratings (tenant_id, report_id, indicator_id) WHERE deleted_at IS NULL'
        );
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS infant_development_report_ratings');
    }
};
