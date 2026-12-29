<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// #418 (REQ-AUTH-003), ADR-034, CLAUDE.md §9, INV-015. La migración *contract* retira dos índices parciales que son
// prefijo de otro con el mismo predicado. Se cierra antes la transacción del test: un DROP o CREATE INDEX CONCURRENTLY
// no debe esperar a una transacción abierta.

function mfaIndexMigration(): Migration
{
    static $migration = null;

    return $migration ??= require app_path('Modules/Auth/Database/migrations/2026_12_29_120000_drop_redundant_mfa_indexes.php');
}

/** @return array<string, string> nombre => definición de los índices válidos de la tabla */
function mfaIndexDefinitions(string $table): array
{
    $rows = DB::connection('pgsql_owner')->select(<<<'SQL'
        SELECT c.relname AS name, pg_get_indexdef(i.indexrelid) AS definition
        FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid
        WHERE i.indrelid = ?::regclass AND i.indisvalid
        ORDER BY c.relname
        SQL, [$table]);

    return array_column(array_map(fn ($r) => (array) $r, $rows), 'definition', 'name');
}

/** tabla => [índice retirado, índice que lo cubre, columna del predicado parcial propia de la tabla] */
const MFA_REDUNDANT_INDEXES = [
    'user_mfa_factors' => ['user_mfa_factors_tenant_user_confirmed_idx', 'user_mfa_factors_tenant_user_method_confirmed_unique', 'confirmed_at IS NOT NULL'],
    'user_mfa_recovery_codes' => ['user_mfa_recovery_codes_tenant_user_unused_idx', 'user_mfa_recovery_codes_tenant_user_hash_unused_idx', 'used_at IS NULL'],
];

beforeEach(function (): void {
    $connection = DB::connection();

    while ($connection->transactionLevel() > 0) {
        $connection->rollBack();
    }
});

test('#418 REQ-AUTH-003: los índices redundantes no están y siguen los que los cubren, con el mismo predicado', function (): void {
    foreach (MFA_REDUNDANT_INDEXES as $table => [$dropped, $covering, $predicate]) {
        $indexes = mfaIndexDefinitions($table);

        expect($indexes)->not->toHaveKey($dropped)
            ->and($indexes)->toHaveKey($covering);

        expect($indexes[$covering])->toContain('(tenant_id, user_id, ')->toContain($predicate)->toContain('deleted_at IS NULL');
    }
});

test('#418: down() rehace los dos índices y up() vuelve a retirarlos, también repetido', function (): void {
    try {
        mfaIndexMigration()->down();
        mfaIndexMigration()->down();

        foreach (MFA_REDUNDANT_INDEXES as $table => [$dropped, $covering, $predicate]) {
            expect(mfaIndexDefinitions($table))->toHaveKey($dropped);
            expect(mfaIndexDefinitions($table)[$dropped])->toContain('(tenant_id, user_id) WHERE')->toContain($predicate)->toContain('deleted_at IS NULL');
        }
    } finally {
        mfaIndexMigration()->up();
        mfaIndexMigration()->up();
    }

    foreach (MFA_REDUNDANT_INDEXES as $table => [$dropped]) {
        expect(mfaIndexDefinitions($table))->not->toHaveKey($dropped);
    }
});
