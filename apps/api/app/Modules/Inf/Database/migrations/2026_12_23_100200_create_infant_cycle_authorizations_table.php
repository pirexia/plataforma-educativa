<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.6 (1.18-a2, `REQ-INF-001`, `RN-INF-10`): autorización administrativa del ciclo. Sin curso académico
 * (abarca varios, `ADR-034`); el estado no se guarda. Migración *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('infant_cycle_authorizations', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            $table->text('reference');
            $table->text('issuing_body');
            $table->date('valid_from');
            $table->date('valid_until')->nullable();
            $table->text('notes')->nullable();
        });

        foreach ([
            'reference' => "btrim(reference) <> '' AND char_length(reference) <= 500",
            'issuing_body' => "btrim(issuing_body) <> '' AND char_length(issuing_body) <= 500",
            'validity' => 'valid_until >= valid_from',
            'notes' => 'char_length(notes) <= 2000',
        ] as $name => $check) {
            DB::connection('pgsql_owner')->statement("ALTER TABLE infant_cycle_authorizations ADD CONSTRAINT infant_cycle_authorizations_{$name}_check CHECK ({$check})");
        }
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS infant_cycle_authorizations');
    }
};
