<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * ADR-100, #457: `plataforma_purge` puede leer y borrar `login_attempts` (con la
 * RLS de su centro), para que el worker no necesite las credenciales del
 * propietario del esquema. El rol lo crea el aprovisionamiento
 * (`01-tenancy.sh`): el propietario no tiene `CREATEROLE`.
 */
return new class extends Migration
{
    public function up(): void
    {
        $owner = DB::connection('pgsql_owner');

        if ($owner->selectOne("SELECT 1 AS ok FROM pg_roles WHERE rolname = 'plataforma_purge'") === null) {
            throw new RuntimeException(
                'Falta el rol plataforma_purge (ADR-100). Define TENANCY_PURGE_PASSWORD y vuelve a ejecutar '.
                'infra/containers/postgres/init/01-tenancy.sh sobre esta base (SYSADMIN.md §2b) antes de migrar.'
            );
        }

        $owner->statement('GRANT SELECT, DELETE ON login_attempts TO plataforma_purge');
    }

    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('REVOKE SELECT, DELETE ON login_attempts FROM plataforma_purge');
    }
};
