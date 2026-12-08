<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-PRL/datos.md §8.10.1 (1.14c, `REQ-FAM-UNIT-005`, `ADR-092`). Autorización de salida autónoma de un alumno: el vínculo del
 * tutor que autoriza, la versión del texto `autorizacion_salida_autonoma` aceptada, el canal, la vigencia en **fechas civiles
 * del centro** y su retirada. La retirada cambia su estado y no borra la fila (evidencia). Todas las FK son `NO ACTION`.
 *
 * - El único parcial `(tenant_id, student_person_id)` hace cumplir «una vigente por alumno» (`RN-PRL-22`) **por índice**.
 * - Que el vínculo sea del tutor de **ese** alumno y que el texto sea del `kind` correcto lo valida el servidor.
 * - `channel` solo admite `presencial`; el canal de familias lo amplía `1.22`.
 *
 * Tabla nueva y vacía: `ADD CONSTRAINT` sin `NOT VALID` e índices sin `CONCURRENTLY` son inocuos. Sin `academic_year_id`
 * (`ADR-034 §4`, `OPEN-FAM-UNIT-39`).
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantMigration::tenantTable('autonomous_exit_authorizations', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            // Un índice completo `(tenant_id, columna)` por cada FK compuesta (`AR-16`); los parciales no sirven al motor.
            TenantMigration::tenantForeignId($table, 'student_person_id', 'people', 'autonomous_exit_auth_tenant_student_foreign');
            TenantMigration::tenantForeignId($table, 'guardian_student_link_id', 'guardian_student_links', 'autonomous_exit_auth_tenant_link_foreign');
            TenantMigration::tenantForeignId($table, 'terms_version_id', 'terms_versions', 'autonomous_exit_auth_tenant_terms_foreign');
            $table->text('channel');
            $table->date('valid_from');
            $table->date('valid_until')->nullable();
            TenantMigration::tenantForeignId($table, 'recorded_by', 'users');
            $table->timestampTz('withdrawn_at')->nullable();
            $table->unsignedBigInteger('withdrawn_by')->nullable();
            $table->text('withdrawal_notes')->nullable();

            $table->foreign(['tenant_id', 'withdrawn_by'], 'autonomous_exit_auth_tenant_withdrawn_by_foreign')->references(['tenant_id', 'id'])->on('users');
            $table->index(['tenant_id', 'withdrawn_by'], TenantMigration::indexName('autonomous_exit_authorizations', 'withdrawn_by'));
        });

        $owner = DB::connection('pgsql_owner');

        $owner->statement(<<<'SQL'
            CREATE UNIQUE INDEX autonomous_exit_authorizations_live_unique
                ON autonomous_exit_authorizations (tenant_id, student_person_id)
                WHERE withdrawn_at IS NULL AND deleted_at IS NULL
            SQL);

        $owner->statement(<<<'SQL'
            ALTER TABLE autonomous_exit_authorizations
                ADD CONSTRAINT autonomous_exit_authorizations_channel_check
                    CHECK (channel IN ('presencial')),
                ADD CONSTRAINT autonomous_exit_authorizations_valid_range_check
                    CHECK (valid_until IS NULL OR valid_until >= valid_from),
                ADD CONSTRAINT autonomous_exit_authorizations_withdrawal_coherence_check
                    CHECK ((withdrawn_at IS NULL) = (withdrawn_by IS NULL)),
                ADD CONSTRAINT autonomous_exit_authorizations_withdrawal_notes_check
                    CHECK (withdrawal_notes IS NULL OR (withdrawn_at IS NOT NULL AND length(withdrawal_notes) <= 500))
            SQL);
    }

    public function down(): void
    {
        // Evidencia de que un menor pudo salir solo: no se borra con un rollback. Conexión de plataforma (BYPASSRLS).
        if (DB::connection('pgsql_platform')->table('autonomous_exit_authorizations')->exists()) {
            throw new RuntimeException('autonomous_exit_authorizations tiene filas: son evidencia de la salida autónoma de menores y no se revierte. Purga el centro por el procedimiento de retención (REQ-PRIV-006) antes.');
        }

        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS autonomous_exit_authorizations');
    }
};
