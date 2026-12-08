<?php

namespace Tests\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Issue #851 (REQ-FAM-UNIT-005, REQ-PRL-004, INV-015): borra de `plataforma_test` las filas de tenant que un test de
 * concurrencia confirmó. Solo las de los centros creados durante el test (`tenant_id` mayor que el último emitido antes). Lo
 * usa `ConcurrentTestCase`, que comprueba antes que la base es la de test.
 *
 * Con el propietario (exento de los `REVOKE` de solo anexar y del bloqueo de cursos cerrados). El disparador que impide borrar
 * una versión publicada de un texto se desactiva solo dentro de la transacción de purga (`2026_11_05_100100` lo prevé: solo el
 * propietario); si algo falla, la transacción lo deja activo.
 */
final class CommittedTenantRows
{
    public static function purgeAbove(int $floor): void
    {
        $owner = DB::connection('pgsql_owner');

        $tables = array_map(static fn (object $row): string => $row->relname, $owner->select(<<<'SQL'
            SELECT c.relname FROM pg_class c
            JOIN pg_namespace n ON n.oid = c.relnamespace AND n.nspname = 'public'
            JOIN pg_attribute a ON a.attrelid = c.oid AND a.attname = 'tenant_id' AND NOT a.attisdropped
            WHERE c.relkind IN ('r', 'p') AND NOT c.relispartition AND c.relforcerowsecurity
            SQL));

        // La conexión de plataforma (BYPASSRLS) dice qué centros y qué tablas tienen filas.
        $pending = [];

        foreach ($tables as $table) {
            foreach (DB::connection('pgsql_platform')->table($table)->where('tenant_id', '>', $floor)->distinct()->pluck('tenant_id') as $tenantId) {
                $pending[(int) $tenantId][] = $table;
            }
        }

        foreach ($pending as $tenantId => $withRows) {
            $owner->transaction(function () use ($owner, $tenantId, $withRows): void {
                $owner->select("SELECT set_config('app.tenant_id', ?, true)", [(string) $tenantId]);
                $owner->statement('ALTER TABLE terms_versions DISABLE TRIGGER terms_versions_published_not_deleted');

                // Rompe los dos ciclos de claves foráneas: unidad ↔ tutor principal y persona ↔ usuario (autoría).
                $owner->update('UPDATE family_units SET principal_guardian_id = NULL WHERE tenant_id = ?', [$tenantId]);
                $owner->update('UPDATE people SET created_by = NULL, updated_by = NULL WHERE tenant_id = ?', [$tenantId]);

                // Sin orden fijo de dependencias: se reintenta lo que una clave foránea rechace (cada intento, en un SAVEPOINT).
                while ($withRows !== []) {
                    $left = [];

                    foreach ($withRows as $table) {
                        try {
                            $owner->transaction(fn () => $owner->delete("DELETE FROM {$table} WHERE tenant_id = ?", [$tenantId]));
                        } catch (QueryException $e) {
                            $left[$table] = $e->getMessage();
                        }
                    }

                    if (count($left) === count($withRows)) {
                        throw new RuntimeException('No se pudo purgar: '.implode(' | ', $left));
                    }

                    $withRows = array_keys($left);
                }

                $owner->statement('ALTER TABLE terms_versions ENABLE TRIGGER terms_versions_published_not_deleted');
            });
        }
    }
}
