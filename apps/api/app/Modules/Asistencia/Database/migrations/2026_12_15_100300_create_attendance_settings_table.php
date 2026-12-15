<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-ACAD/asistencia.md §5.3 (1.13-b T1, `REQ-ACAD-003`, `RN-ACAD-190`, `-193`). Ajustes de asistencia del centro: una
 * fila por centro, **sin `academic_year_id`** (el umbral es del centro, no del curso; no lo congela el cierre, por eso no
 * lleva el disparador `academic_year_write_guard` ni `RN-ACAD-160` le aplica, §3.1). Migración *expand*: tabla nueva y
 * vacía; ninguna tabla existente cambia y la versión anterior, que no la conoce, sigue funcionando. Reversión: `down()`
 * elimina la tabla.
 *
 * `unjustified_absence_threshold` nulo = sin alertas; si no, de 1 a 999. Única fila viva por centro (la crea el primer
 * `PUT`, crear-o-leer bajo este único: `CA-ACAD-187`, dos `PUT` simultáneos iniciales ⇒ una sola fila). La alternativa de
 * `OPEN-ACAD-58` (almacén de ajustes de `Core`) no existe con escritura para módulos (`TenantSettingsReader` solo lee).
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantMigration::tenantTable('attendance_settings', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            $table->integer('unjustified_absence_threshold')->nullable();
        });

        $owner = DB::connection('pgsql_owner');

        $owner->statement(<<<'SQL'
            ALTER TABLE attendance_settings
                ADD CONSTRAINT attendance_settings_threshold_check
                    CHECK (unjustified_absence_threshold BETWEEN 1 AND 999)
            SQL);

        // Una fila viva por centro.
        $owner->statement(<<<'SQL'
            CREATE UNIQUE INDEX attendance_settings_tenant_unique
                ON attendance_settings (tenant_id)
                WHERE deleted_at IS NULL
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. En producción, con ajustes ya guardados, se revierte el código (expand/contract, `CLAUDE.md §9`), no el esquema. */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS attendance_settings');
    }
};
