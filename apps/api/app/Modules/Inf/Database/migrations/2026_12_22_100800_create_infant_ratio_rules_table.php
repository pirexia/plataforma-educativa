<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.3 (1.18-a1, `REQ-INF-001`, `OPEN-INF-07`): máximo de alumnos por grupo de un tramo en un curso, sin
 * valores por defecto. Migración *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('infant_ratio_rules', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->text('age_band');
            $table->integer('max_students_per_group');
            $table->text('legal_reference');
        });

        DB::connection('pgsql_owner')->statement(
            "ALTER TABLE infant_ratio_rules ADD CONSTRAINT infant_ratio_rules_age_band_check CHECK (age_band IN ('0-1', '1-2', '2-3'))"
        );
        DB::connection('pgsql_owner')->statement(
            'ALTER TABLE infant_ratio_rules ADD CONSTRAINT infant_ratio_rules_max_check CHECK (max_students_per_group >= 1)'
        );
        DB::connection('pgsql_owner')->statement(
            "ALTER TABLE infant_ratio_rules ADD CONSTRAINT infant_ratio_rules_legal_reference_check CHECK (btrim(legal_reference) <> '')"
        );
        DB::connection('pgsql_owner')->statement(
            'ALTER TABLE infant_ratio_rules ADD CONSTRAINT infant_ratio_rules_legal_reference_length_check CHECK (char_length(legal_reference) <= 500)'
        );
        DB::connection('pgsql_owner')->statement(
            'CREATE UNIQUE INDEX infant_ratio_rules_tenant_year_band_unique ON infant_ratio_rules (tenant_id, academic_year_id, age_band) WHERE deleted_at IS NULL'
        );
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS infant_ratio_rules');
    }
};
