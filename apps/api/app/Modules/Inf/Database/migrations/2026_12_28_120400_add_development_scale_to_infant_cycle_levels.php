<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * REQ-INF/datos.md §1.1, funcional.md §13.4 (1.18-c, `OPEN-INF-09`): escala de los informes del ciclo. Fase *expand*:
 * columna nula sobre una tabla que puede tener filas. `NOT VALID` + `VALIDATE` van en la misma transacción que el
 * `ADD COLUMN`, así que NO reducen el bloqueo (dura hasta el commit) y el índice no es `CONCURRENTLY`: se admite porque
 * `infant_cycle_levels` tiene muy pocas filas por centro. En una tabla grande, `$withinTransaction = false` (#1148).
 */
return new class extends Migration
{
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        Schema::connection('pgsql_owner')->table('infant_cycle_levels', function (Blueprint $table): void {
            $table->foreignId('development_scale_id')->nullable();
            $table->index(['tenant_id', 'development_scale_id'], TenantMigration::indexName('infant_cycle_levels', 'development_scale_id'));
        });

        $owner = DB::connection('pgsql_owner');
        $owner->statement(
            'ALTER TABLE infant_cycle_levels ADD CONSTRAINT infant_cycle_levels_tenant_year_scale_foreign '
            .'FOREIGN KEY (tenant_id, academic_year_id, development_scale_id) '
            .'REFERENCES grading_scales (tenant_id, academic_year_id, id) NOT VALID'
        );
        $owner->statement('ALTER TABLE infant_cycle_levels VALIDATE CONSTRAINT infant_cycle_levels_tenant_year_scale_foreign');
    }

    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('ALTER TABLE infant_cycle_levels DROP COLUMN IF EXISTS development_scale_id');
    }
};
