<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * #418 (REQ-AUTH-003, `ADR-034`), fase *contract*: retira dos índices parciales de MFA que son prefijo estricto, con el
 * mismo predicado, de otro índice de su tabla. Ningún código los nombra, así que la versión anterior sigue funcionando:
 * sus consultas usan el índice más largo.
 *
 * `$withinTransaction = false` por `CONCURRENTLY` (no bloquea escrituras). Idempotente; `down()` los rehace, también si
 * quedó uno inválido de un intento anterior.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    /** nombre => [tabla, predicado] */
    private const INDEXES = [
        'user_mfa_factors_tenant_user_confirmed_idx' => ['user_mfa_factors', 'confirmed_at IS NOT NULL AND deleted_at IS NULL'],
        'user_mfa_recovery_codes_tenant_user_unused_idx' => ['user_mfa_recovery_codes', 'used_at IS NULL AND deleted_at IS NULL'],
    ];

    public function up(): void
    {
        foreach (array_keys(self::INDEXES) as $name) {
            DB::connection('pgsql_owner')->statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
        }
    }

    public function down(): void
    {
        $owner = DB::connection('pgsql_owner');

        foreach (self::INDEXES as $name => [$table, $predicate]) {
            $owner->statement("DROP INDEX CONCURRENTLY IF EXISTS {$name}");
            $owner->statement("CREATE INDEX CONCURRENTLY {$name} ON {$table} (tenant_id, user_id) WHERE {$predicate}");
        }
    }
};
