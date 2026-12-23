<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.4 (1.18-a2, `REQ-INF-001`, `RN-INF-07`, `CA-INF-010`): excepciones de ratio, **solo anexar**
 * (`concesion`, `consumo`, `anulacion`). `tenantTableAppendOnly()` da RLS, `UNIQUE (tenant_id, id)`, `REVOKE UPDATE, DELETE`
 * y el disparador del curso cerrado. Migración *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTableAppendOnly('infant_ratio_exceptions', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years', null, false);
            $table->foreignId('group_id');
            $table->text('kind');
            $table->foreignId('grant_id')->nullable();
            $table->foreignId('enrollment_id')->nullable();
            $table->text('justification')->nullable();
            // Nulo para actores sin usuario (consola, trabajos); la FK compuesta no se comprueba entonces (`MATCH SIMPLE`).
            $table->foreignId('created_by')->nullable();
            $table->timestampTz('created_at');

            $table->foreign(['tenant_id', 'academic_year_id', 'group_id'], 'infant_ratio_exceptions_tenant_year_group_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('groups');
            $table->foreign(['tenant_id', 'enrollment_id'], 'infant_ratio_exceptions_tenant_enrollment_foreign')
                ->references(['tenant_id', 'id'])
                ->on('enrollments');
            $table->foreign(['tenant_id', 'created_by'], 'infant_ratio_exceptions_tenant_created_by_foreign')
                ->references(['tenant_id', 'id'])
                ->on('users');

            // Destino de la FK de `grant_id`: un consumo o una anulación no pueden apuntar a la concesión de otro grupo o curso.
            $table->unique(['tenant_id', 'id', 'group_id', 'academic_year_id'], 'infant_ratio_exceptions_tenant_id_group_year_unique');

            $table->index(['tenant_id', 'academic_year_id', 'group_id'], 'infant_ratio_exceptions_tenant_year_group_idx');
            $table->index(['tenant_id', 'group_id'], 'infant_ratio_exceptions_tenant_group_idx');
            $table->index(['tenant_id', 'enrollment_id'], 'infant_ratio_exceptions_tenant_enrollment_idx');
            $table->index(['tenant_id', 'created_by'], 'infant_ratio_exceptions_tenant_created_by_idx');
            $table->index(['tenant_id', 'grant_id', 'group_id', 'academic_year_id'], 'infant_ratio_exceptions_tenant_grant_idx');
        });

        // La FK autorreferente necesita que el `UNIQUE` de destino ya exista: se añade tras crear la tabla (vacía).
        DB::connection('pgsql_owner')->statement(
            'ALTER TABLE infant_ratio_exceptions ADD CONSTRAINT infant_ratio_exceptions_tenant_grant_foreign FOREIGN KEY (tenant_id, grant_id, group_id, academic_year_id) REFERENCES infant_ratio_exceptions (tenant_id, id, group_id, academic_year_id)'
        );

        foreach ([
            'kind' => "kind IN ('concesion', 'consumo', 'anulacion')",
            'grant' => "(kind = 'concesion') = (grant_id IS NULL)",
            'enrollment' => "(kind = 'consumo') = (enrollment_id IS NOT NULL)",
            'justification' => "CASE WHEN kind = 'consumo' THEN justification IS NULL ELSE justification IS NOT NULL AND btrim(justification) <> '' END",
            'justification_length' => 'char_length(justification) <= 1000',
        ] as $name => $check) {
            DB::connection('pgsql_owner')->statement("ALTER TABLE infant_ratio_exceptions ADD CONSTRAINT infant_ratio_exceptions_{$name}_check CHECK ({$check})");
        }

        // Una concesión solo admite un desenlace: consumida o anulada (`datos.md §1.4`).
        DB::connection('pgsql_owner')->statement(
            'CREATE UNIQUE INDEX infant_ratio_exceptions_tenant_grant_unique ON infant_ratio_exceptions (tenant_id, grant_id) WHERE grant_id IS NOT NULL'
        );
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS infant_ratio_exceptions');
    }
};
