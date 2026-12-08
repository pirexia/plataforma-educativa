<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-PRL/datos.md §8.10.2 (1.14c, `REQ-FAM-UNIT-005`, `OPEN-PRL-09` A). Edad mínima de salida autónoma por **código de etapa**,
 * estable entre cursos. Sin regla para una etapa, nadie de esa etapa sale solo. `infantil` no se admite (`OPEN-PRL-06` A).
 * Borrar una regla es borrado lógico (`INV-004`); el único parcial permite crear otra después.
 *
 * Tabla nueva y vacía: `ADD CONSTRAINT` sin `NOT VALID` e índices sin `CONCURRENTLY` son inocuos.
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantMigration::tenantTable('autonomous_exit_age_rules', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            $table->text('stage');
            $table->integer('min_age_years');
        });

        $owner = DB::connection('pgsql_owner');

        $owner->statement(<<<'SQL'
            CREATE UNIQUE INDEX autonomous_exit_age_rules_tenant_stage_unique
                ON autonomous_exit_age_rules (tenant_id, stage)
                WHERE deleted_at IS NULL
            SQL);

        $owner->statement(<<<'SQL'
            ALTER TABLE autonomous_exit_age_rules
                ADD CONSTRAINT autonomous_exit_age_rules_stage_check
                    CHECK (stage IN ('primaria', 'eso', 'bachillerato', 'fp', 'universidad')),
                ADD CONSTRAINT autonomous_exit_age_rules_min_age_check
                    CHECK (min_age_years BETWEEN 1 AND 18)
            SQL);
    }

    public function down(): void
    {
        // La configuración de edades del centro no se pierde con un rollback. Conexión de plataforma (BYPASSRLS).
        if (DB::connection('pgsql_platform')->table('autonomous_exit_age_rules')->exists()) {
            throw new RuntimeException('autonomous_exit_age_rules tiene filas: es configuración de los centros y no se revierte. Purga el centro por el procedimiento de retención (REQ-PRIV-006) antes.');
        }

        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS autonomous_exit_age_rules');
    }
};
