<?php

namespace Tests;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\CommittedTenantRows;

/**
 * Variante de `TestCase` **sin** transacción envolvente: lo que el test
 * escribe se confirma de verdad, para que otras sesiones (procesos hijo)
 * lo vean. Solo para los tests de concurrencia real (issue #351); quien la
 * usa limpia lo que crea (`afterEach` borra el tenant). Las tablas de tenant no
 * tienen clave foránea a `tenants`, así que ese borrado no arrastra sus filas:
 * `tearDown` las purga (issue #851).
 */
abstract class ConcurrentTestCase extends TestCase
{
    protected $connectionsToTransact = [];

    /** Último id de centro emitido antes del test; `null` si no se ha comprobado la base (no se purga nada). */
    private ?int $tenantFloor = null;

    /**
     * Esta clase confirma datos de verdad y su `afterEach` borra TODOS los
     * tenants con un rol que se salta RLS: nunca debe correr contra una base
     * que no sea la de test (issue #360).
     */
    protected function setUp(): void
    {
        parent::setUp();

        $database = DB::connection()->selectOne('select current_database() as name')->name;

        if (! $this->app->environment('testing') || $database !== 'plataforma_test') {
            throw new RuntimeException("ConcurrentTestCase aborta: entorno «{$this->app->environment()}» y base «{$database}», se esperaba «testing» y «plataforma_test».");
        }

        $this->tenantFloor = (int) DB::connection('pgsql_owner')->selectOne('select case when is_called then last_value else last_value - 1 end as v from tenants_id_seq')->v;
    }

    protected function tearDown(): void
    {
        try {
            if ($this->tenantFloor !== null) {
                CommittedTenantRows::purgeAbove($this->tenantFloor);
            }
        } finally {
            $this->tenantFloor = null;
            parent::tearDown();
        }
    }
}
