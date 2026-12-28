<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.8, funcional.md §13.4.2 punto 12 (1.18-c, `REQ-INF-002`): indicadores de desarrollo por área y tramo.
 * Migración *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('infant_development_indicators', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            // Sin índice propio: el único `(tenant_id, academic_year_id, id)` de abajo empieza por esas columnas (#1133).
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years', withIndex: false);
            $table->text('area');
            $table->text('age_band');
            TenantMigration::translatableColumn($table, 'text');
            $table->integer('position');

            // Destino de la FK de las valoraciones, con el curso.
            $table->unique(['tenant_id', 'academic_year_id', 'id'], 'infant_development_indicators_tenant_year_id_unique');
            $table->index(['tenant_id', 'academic_year_id', 'age_band', 'area', 'position'], 'infant_development_indicators_tenant_year_band_idx');
        });

        foreach ([
            'area' => "area IN ('armonia', 'entorno', 'comunicacion')",
            'age_band' => "age_band IN ('0-1', '1-2', '2-3')",
            'position' => 'position >= 1',
            'text_length' => "coalesce(char_length(text_translations->>'es-ES'), 0) <= 500 AND coalesce(char_length(text_translations->>'en'), 0) <= 500 "
                ."AND coalesce(char_length(text_translations->>'de'), 0) <= 500 AND coalesce(char_length(text_translations->>'fr'), 0) <= 500",
        ] as $name => $check) {
            DB::connection('pgsql_owner')->statement("ALTER TABLE infant_development_indicators ADD CONSTRAINT infant_development_indicators_{$name}_check CHECK ({$check})");
        }
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS infant_development_indicators');
    }
};
