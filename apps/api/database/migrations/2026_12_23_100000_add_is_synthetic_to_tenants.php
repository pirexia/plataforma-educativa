<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * REQ-SEED (1.15b-a T1), datos.md §1.1, `RN-SEED-09`, `CA-SEED-009`: marca de centro sintético.
 *
 * Aditiva (`CLAUDE.md §9`): columna `NOT NULL DEFAULT false` (sin reescritura de la tabla) que la versión anterior del
 * código ignora. Los centros existentes quedan en `false`. En producción vale siempre `false`.
 *
 * El valor es inmutable tras la inserción: lo impone un disparador, también frente a la conexión de plataforma y al
 * propietario. La función vive en `app` con `search_path` fijo (como `app.assert_academic_year_writable()`).
 * `lock_timeout` de 5 s, local a la transacción: `ALTER TABLE` y `CREATE TRIGGER` toman bloqueos fuertes sobre
 * `tenants` y una transacción larga no puede detener el despliegue indefinidamente.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->withLockTimeout(function (): void {
            $owner = DB::connection('pgsql_owner');

            $owner->statement('ALTER TABLE tenants ADD COLUMN is_synthetic boolean NOT NULL DEFAULT false');

            $owner->unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION app.reject_tenant_synthetic_change() RETURNS trigger
                LANGUAGE plpgsql
                SET search_path = pg_catalog, pg_temp
                AS $fn$
                BEGIN
                    RAISE EXCEPTION USING
                        ERRCODE = 'check_violation',
                        MESSAGE = 'tenants_is_synthetic_immutable';
                END
                $fn$
                SQL);

            $owner->statement(
                'CREATE TRIGGER tenants_is_synthetic_immutable BEFORE UPDATE ON tenants FOR EACH ROW '
                .'WHEN (OLD.is_synthetic IS DISTINCT FROM NEW.is_synthetic) '
                .'EXECUTE FUNCTION app.reject_tenant_synthetic_change()'
            );
        });
    }

    public function down(): void
    {
        $this->withLockTimeout(function (): void {
            $owner = DB::connection('pgsql_owner');

            $owner->statement('DROP TRIGGER IF EXISTS tenants_is_synthetic_immutable ON tenants');
            $owner->statement('DROP FUNCTION IF EXISTS app.reject_tenant_synthetic_change()');
            $owner->statement('ALTER TABLE tenants DROP COLUMN IF EXISTS is_synthetic');
        });
    }

    private function withLockTimeout(Closure $callback): void
    {
        $owner = DB::connection('pgsql_owner');

        $owner->transaction(function () use ($owner, $callback): void {
            $previous = $owner->selectOne("SELECT current_setting('lock_timeout') AS v")->v;
            $owner->selectOne("SELECT set_config('lock_timeout', '5s', true)");

            $callback();

            $owner->selectOne("SELECT set_config('lock_timeout', ?, true)", [$previous]);
        });
    }
};
