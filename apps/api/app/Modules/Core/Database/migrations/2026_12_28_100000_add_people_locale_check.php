<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Issue #145 (`ADR-021`, `INV-009`): `people.locale` solo admite los cuatro idiomas del producto. El
 * defecto `es-ES` ya lo puso `2026_08_19_100600`; faltaba que el motor rechazara cualquier otra cadena.
 *
 * Expand puro y compatible con la versión anterior, que ya valida los cuatro idiomas en el servidor.
 * La normalización es irreversible (`down()` solo quita el `CHECK`) y, al ir por SQL, no deja fila de auditoría.
 * `$withinTransaction = false` para que `NOT VALID` y `VALIDATE CONSTRAINT` no compartan el lock
 * `ACCESS EXCLUSIVE`; es idempotente (`DROP CONSTRAINT IF EXISTS`) si hay que reintentarla.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    private const CONSTRAINT = 'people_locale_check';

    public function up(): void
    {
        $owner = DB::connection('pgsql_owner');

        $owner->statement("SET lock_timeout = '3s'");

        try {
            $owner->statement('ALTER TABLE people DROP CONSTRAINT IF EXISTS '.self::CONSTRAINT);
            // Primero el CHECK sin validar: desde aquí no entra ningún valor inválido mientras se normaliza.
            $owner->statement('ALTER TABLE people ADD CONSTRAINT '.self::CONSTRAINT
                ." CHECK (locale IN ('es-ES', 'en', 'de', 'fr')) NOT VALID");

            // `people` tiene RLS forzada, también para el propietario: se normaliza centro a centro.
            foreach (DB::connection('pgsql_platform')->table('tenants')->orderBy('id')->pluck('id') as $tenantId) {
                $owner->statement("select set_config('app.tenant_id', ?, false)", [(string) $tenantId]);
                $owner->statement(<<<'SQL'
                    UPDATE people SET locale = CASE
                        WHEN lower(locale) LIKE 'en%' THEN 'en'
                        WHEN lower(locale) LIKE 'de%' THEN 'de'
                        WHEN lower(locale) LIKE 'fr%' THEN 'fr'
                        ELSE 'es-ES'
                    END
                    WHERE locale NOT IN ('es-ES', 'en', 'de', 'fr')
                    SQL);
            }

            $owner->statement('ALTER TABLE people VALIDATE CONSTRAINT '.self::CONSTRAINT);
        } finally {
            $owner->statement("select set_config('app.tenant_id', '', false)");
            $owner->statement('RESET lock_timeout');
        }
    }

    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('ALTER TABLE people DROP CONSTRAINT IF EXISTS '.self::CONSTRAINT);
    }
};
