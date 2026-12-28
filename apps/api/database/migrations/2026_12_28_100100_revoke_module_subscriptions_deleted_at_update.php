<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Issue #222 (`REQ-BO/datos.md §7`): `plataforma_app` no borra ni restaura suscripciones (no hay ruta ni
 * código de centro que lo haga; solo el backoffice, por `pgsql_platform`), así que no necesita escribir
 * `deleted_at`. La versión anterior tampoco lo escribe: compatible con el despliegue sin interrupción.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::connection('pgsql_owner')->statement('REVOKE UPDATE (deleted_at) ON module_subscriptions FROM plataforma_app');
    }

    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('GRANT UPDATE (deleted_at) ON module_subscriptions TO plataforma_app');
    }
};
