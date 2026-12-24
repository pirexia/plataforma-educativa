<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/datos.md §1.8 (1.17-a, `REQ-CALIF-002`). Ajustes del boletín: como mucho una fila viva por centro, sin curso
 * académico (un boletín emitido es inmutable y no depende de ella). `tutor_validation_required` es de `1.17-b` y se
 * añade entonces. Migración *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('report_card_settings', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::translatableColumn($table, 'footer');
        });

        DB::connection('pgsql_owner')->statement(<<<'SQL'
            CREATE UNIQUE INDEX report_card_settings_tenant_unique
                ON report_card_settings (tenant_id)
                WHERE deleted_at IS NULL
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS report_card_settings');
    }
};
