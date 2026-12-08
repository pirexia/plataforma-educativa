<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * REQ-PRL/datos.md §8.10.4 (`1.14c`, `REQ-PRL-004`, `RN-PRL-26`). Fase *expand* sobre una tabla de evidencia de solo anexar:
 * añade `autonomous_exit_authorization_id` (referencia de evidencia, no copia del estado) y **relaja** los `CHECK` para que
 * exista una salida sin persona que recoge respaldada por una autorización. No toca ninguna fila.
 *
 * Los `CHECK` nuevos se añaden `NOT VALID`, se validan y **después** se quitan los antiguos: la versión anterior, que siempre
 * escribe persona que recoge, los cumple. Escritos con `CASE` para que un `basis` nulo no deje la expresión en `NULL` (que un
 * `CHECK` da por buena).
 *
 * `$withinTransaction = false`, `CREATE INDEX CONCURRENTLY` y `lock_timeout` (`migracion-segura`); cada paso es idempotente.
 *
 * `down()` se **niega** si existe alguna salida autónoma (evidencia); sin ellas deja el esquema como antes.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    private const TABLE = 'student_movements';

    private const COLUMN = 'autonomous_exit_authorization_id';

    private const FOREIGN_KEY = 'student_movements_tenant_autonomous_exit_foreign';

    /** @var array<string, string> nombre => expresión */
    private const NEW_CHECKS = [
        'student_movements_basis_v2_check' => "basis IS NULL OR basis IN ('tutor', 'tercero', 'puntual', 'autonoma')",
        'student_movements_exit_shape_check' => "CASE
                WHEN basis = 'autonoma' THEN direction = 'salida' AND autonomous_exit_authorization_id IS NOT NULL
                    AND picked_up_by_person_id IS NULL AND verification_method IS NULL
                    AND guardian_student_link_id IS NULL AND pickup_authorization_id IS NULL
                ELSE autonomous_exit_authorization_id IS NULL AND (direction = 'entrada' OR picked_up_by_person_id IS NOT NULL)
            END",
        'student_movements_person_basis_method_v2_check' => "CASE
                WHEN basis = 'autonoma' THEN picked_up_by_person_id IS NULL AND verification_method IS NULL
                ELSE (picked_up_by_person_id IS NULL) = (basis IS NULL) AND (basis IS NULL) = (verification_method IS NULL)
            END",
        'student_movements_basis_reference_v2_check' => "CASE
                WHEN basis IS NULL THEN guardian_student_link_id IS NULL AND pickup_authorization_id IS NULL AND autonomous_exit_authorization_id IS NULL
                WHEN basis = 'tutor' THEN guardian_student_link_id IS NOT NULL AND pickup_authorization_id IS NULL AND autonomous_exit_authorization_id IS NULL
                WHEN basis IN ('tercero', 'puntual') THEN pickup_authorization_id IS NOT NULL AND guardian_student_link_id IS NULL AND autonomous_exit_authorization_id IS NULL
                WHEN basis = 'autonoma' THEN autonomous_exit_authorization_id IS NOT NULL AND guardian_student_link_id IS NULL AND pickup_authorization_id IS NULL
                ELSE true -- el vocabulario lo cierra student_movements_basis_v2_check
            END",
    ];

    /** @var array<string, string> los de `1.14b` (`2026_11_02_100100`), para quitarlos y para restaurarlos en `down()` */
    private const OLD_CHECKS = [
        'student_movements_basis_check' => "basis IS NULL OR basis IN ('tutor', 'tercero', 'puntual')",
        'student_movements_exit_needs_person_check' => "direction = 'entrada' OR picked_up_by_person_id IS NOT NULL",
        'student_movements_person_basis_method_check' => '(picked_up_by_person_id IS NULL) = (basis IS NULL) AND (basis IS NULL) = (verification_method IS NULL)',
        'student_movements_basis_reference_check' => "(basis IS NULL AND guardian_student_link_id IS NULL AND pickup_authorization_id IS NULL)
            OR (basis = 'tutor' AND guardian_student_link_id IS NOT NULL AND pickup_authorization_id IS NULL)
            OR (basis IN ('tercero', 'puntual') AND pickup_authorization_id IS NOT NULL AND guardian_student_link_id IS NULL)",
    ];

    public function up(): void
    {
        $this->withLockTimeout(function (): void {
            if (! Schema::connection('pgsql_owner')->hasColumn(self::TABLE, self::COLUMN)) {
                Schema::connection('pgsql_owner')->table(self::TABLE, function (Blueprint $table): void {
                    $table->unsignedBigInteger(self::COLUMN)->nullable();
                });
            }

            $this->addChecks(self::NEW_CHECKS);
        });

        $this->validate(array_keys(self::NEW_CHECKS));

        $this->withLockTimeout(fn () => $this->dropConstraints(array_keys(self::OLD_CHECKS)));

        $this->createIndexConcurrently(
            $index = TenantMigration::indexName(self::TABLE, self::COLUMN),
            "CREATE INDEX CONCURRENTLY IF NOT EXISTS {$index} ON student_movements (tenant_id, autonomous_exit_authorization_id)",
        );

        $this->withLockTimeout(function (): void {
            if (! $this->constraintExists(self::FOREIGN_KEY)) {
                DB::connection('pgsql_owner')->statement('ALTER TABLE student_movements ADD CONSTRAINT '.self::FOREIGN_KEY.' FOREIGN KEY (tenant_id, autonomous_exit_authorization_id) REFERENCES autonomous_exit_authorizations (tenant_id, id) NOT VALID');
            }
        });

        $this->validate([self::FOREIGN_KEY]);
    }

    public function down(): void
    {
        // Conexión de plataforma (BYPASSRLS): ve las filas de todos los centros.
        if (Schema::connection('pgsql_owner')->hasColumn(self::TABLE, self::COLUMN)
            && DB::connection('pgsql_platform')->table(self::TABLE)->where('basis', 'autonoma')->exists()) {
            throw new RuntimeException('student_movements tiene salidas autónomas: son evidencia de que un menor salió solo y no se revierte. Purga el centro por el procedimiento de retención (REQ-PRIV-006) antes.');
        }

        $this->withLockTimeout(fn () => $this->addChecks(self::OLD_CHECKS));
        $this->validate(array_keys(self::OLD_CHECKS));
        $this->withLockTimeout(fn () => $this->dropConstraints([...array_keys(self::NEW_CHECKS), self::FOREIGN_KEY]));

        DB::connection('pgsql_owner')->statement('DROP INDEX CONCURRENTLY IF EXISTS '.TenantMigration::indexName(self::TABLE, self::COLUMN));
        $this->withLockTimeout(fn () => DB::connection('pgsql_owner')->statement('ALTER TABLE student_movements DROP COLUMN IF EXISTS '.self::COLUMN));
    }

    /** @param  array<string, string>  $checks */
    private function addChecks(array $checks): void
    {
        foreach ($checks as $name => $expression) {
            if (! $this->constraintExists($name)) {
                DB::connection('pgsql_owner')->statement("ALTER TABLE student_movements ADD CONSTRAINT {$name} CHECK ({$expression}) NOT VALID");
            }
        }
    }

    /** @param  list<string>  $names */
    private function dropConstraints(array $names): void
    {
        foreach ($names as $name) {
            DB::connection('pgsql_owner')->statement("ALTER TABLE student_movements DROP CONSTRAINT IF EXISTS {$name}");
        }
    }

    private function constraintExists(string $name): bool
    {
        return DB::connection('pgsql_owner')->selectOne('SELECT 1 AS found FROM pg_constraint WHERE conname = ?', [$name]) !== null;
    }

    /**
     * `VALIDATE` solo si la restricción sigue `NOT VALID` (reintento tras un fallo). Aborta con la fila infractora.
     *
     * @param  list<string>  $names
     */
    private function validate(array $names): void
    {
        foreach ($names as $name) {
            $state = DB::connection('pgsql_owner')->selectOne('SELECT convalidated FROM pg_constraint WHERE conname = ?', [$name]);

            if ($state !== null && ! $state->convalidated) {
                DB::connection('pgsql_owner')->statement("ALTER TABLE student_movements VALIDATE CONSTRAINT {$name}");
            }
        }
    }

    /** Un `CREATE INDEX CONCURRENTLY` interrumpido deja un índice no válido que `IF NOT EXISTS` daría por bueno. */
    private function createIndexConcurrently(string $index, string $sql): void
    {
        $owner = DB::connection('pgsql_owner');

        if ($owner->selectOne('SELECT 1 AS found FROM pg_index i JOIN pg_class c ON c.oid = i.indexrelid WHERE c.relname = ? AND NOT i.indisvalid', [$index]) !== null) {
            $owner->statement("DROP INDEX CONCURRENTLY IF EXISTS {$index}");
        }

        $owner->statement($sql);
    }

    /** `lock_timeout` breve (y restablecido) para no encolar las escrituras detrás de un `ALTER TABLE` que espera un bloqueo. */
    private function withLockTimeout(Closure $work): void
    {
        $owner = DB::connection('pgsql_owner');
        $previous = $owner->selectOne("SELECT current_setting('lock_timeout') AS v")->v;
        $owner->statement("SET lock_timeout = '5s'");

        try {
            $work();
        } finally {
            $owner->statement("SET lock_timeout = '{$previous}'");
        }
    }
};
