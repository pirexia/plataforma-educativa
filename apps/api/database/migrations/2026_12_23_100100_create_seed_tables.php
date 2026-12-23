<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * REQ-SEED (1.15b-a T1), datos.md §1.3-§1.5: rastro y progreso del generador de datos sintéticos.
 *
 * - `seed_runs` y `seed_run_tenants`: de plataforma (`shared_tables.platform`), sin `tenant_id` y sin ningún permiso
 *   para `plataforma_app`. El centro de `seed_run_tenants` es `affected_tenant_id`, sin FK: sobrevive a la purga.
 * - `seed_run_blocks`: con `tenant_id`, RLS forzada y política de tenant. `plataforma_app` solo puede `SELECT` y
 *   `UPDATE` de las columnas de progreso (nunca `tenant_id` ni las claves): las filas las crea la plataforma. Así el
 *   lote anota «hecho» en la misma transacción que sus datos (`RN-SEED-36`). No usa `tenantTable()` porque no lleva
 *   borrado lógico ni autoría.
 *
 * Excepción a `INV-005` (confirmada por `db-reviewer`): estas tablas no tienen `deleted_at`, `created_by` ni
 * `updated_by`. No son entidades de negocio, no hay usuario autenticado (consola) y no se borran lógicamente; la purga
 * se anota como estado.
 *
 * Aditiva (`CLAUDE.md §9`): tablas nuevas que la versión anterior no usa.
 */
return new class extends Migration
{
    public function up(): void
    {
        $owner = DB::connection('pgsql_owner');

        TenantMigration::platformTable('seed_runs', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            $table->bigInteger('seed');
            $table->text('volume');
            $table->text('reference_academic_year');
            $table->text('generator_version');
            $table->text('environment');
            $table->text('status')->default('pendiente');
            // Sube con cada `--resume` o `--run`: invalida los trabajos encolados antes.
            $table->integer('generation')->default(0);
            $table->text('fingerprint')->nullable();
            $table->boolean('verifier_passed')->nullable();
            $table->text('error_summary')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();
        });

        $owner->statement("ALTER TABLE seed_runs ADD CONSTRAINT seed_runs_volume_check CHECK (volume IN ('reduced', 'full'))");
        $owner->statement(<<<'SQL'
            ALTER TABLE seed_runs ADD CONSTRAINT seed_runs_status_check
                CHECK (status IN ('pendiente', 'en_curso', 'completada', 'fallida', 'purgada'))
            SQL);
        // Como mucho una ejecución activa en toda la base (CA-SEED-038).
        $owner->statement(
            "CREATE UNIQUE INDEX seed_runs_single_active_unique ON seed_runs ((true)) WHERE status IN ('pendiente', 'en_curso')"
        );

        TenantMigration::platformTable('seed_run_tenants', function (Blueprint $table): void {
            $table->unsignedBigInteger('seed_run_id');
            $table->unsignedBigInteger('affected_tenant_id');
            $table->text('tenant_slug');
            $table->text('profile_key');
            $table->integer('student_count');
            $table->text('status')->default('pendiente');
            $table->timestampTz('purged_at')->nullable();
            $table->jsonb('purge_report')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->foreign('seed_run_id')->references('id')->on('seed_runs');
            $table->unique(['seed_run_id', 'profile_key'], 'seed_run_tenants_run_profile_unique');
            $table->unique('affected_tenant_id', 'seed_run_tenants_affected_tenant_unique');
            // Destino de la FK compuesta de seed_run_blocks: el bloque no puede colgar de un centro distinto del suyo.
            $table->unique(['id', 'affected_tenant_id'], 'seed_run_tenants_id_tenant_unique');
        });

        $owner->statement(<<<'SQL'
            ALTER TABLE seed_run_tenants
                ADD CONSTRAINT seed_run_tenants_status_check
                    CHECK (status IN ('pendiente', 'en_curso', 'completado', 'fallido', 'purgado')),
                ADD CONSTRAINT seed_run_tenants_student_count_check CHECK (student_count >= 0),
                ADD CONSTRAINT seed_run_tenants_purge_report_check
                    CHECK (purge_report IS NULL OR jsonb_typeof(purge_report) = 'object')
            SQL);

        Schema::connection('pgsql_owner')->create('seed_run_blocks', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('tenant_id');
            $table->unsignedBigInteger('seed_run_tenant_id');
            $table->text('block_code');
            $table->text('status')->default('pendiente');
            $table->integer('batches_total')->default(0);
            $table->integer('batches_done')->default(0);
            $table->jsonb('done_batches')->default('[]');
            $table->jsonb('row_counts')->default('{}');
            $table->text('block_fingerprint')->nullable();
            $table->integer('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->timestampTz('updated_at')->useCurrent();

            $table->foreign(['seed_run_tenant_id', 'tenant_id'], 'seed_run_blocks_run_tenant_foreign')
                ->references(['id', 'affected_tenant_id'])->on('seed_run_tenants');
            $table->unique(['tenant_id', 'seed_run_tenant_id', 'block_code'], 'seed_run_blocks_tenant_block_unique');
        });

        $owner->statement(<<<'SQL'
            ALTER TABLE seed_run_blocks
                ADD CONSTRAINT seed_run_blocks_status_check
                    CHECK (status IN ('pendiente', 'en_curso', 'completado', 'fallido', 'omitido')),
                ADD CONSTRAINT seed_run_blocks_counters_check
                    CHECK (batches_total >= 0 AND batches_done >= 0 AND attempts >= 0 AND batches_done <= batches_total),
                ADD CONSTRAINT seed_run_blocks_json_check
                    CHECK (jsonb_typeof(done_batches) = 'array' AND jsonb_typeof(row_counts) = 'object')
            SQL);

        $owner->statement('ALTER TABLE seed_run_blocks ALTER COLUMN tenant_id SET DEFAULT app.current_tenant_id()');
        $owner->statement('ALTER TABLE seed_run_blocks ENABLE ROW LEVEL SECURITY');
        $owner->statement('ALTER TABLE seed_run_blocks FORCE ROW LEVEL SECURITY');
        $owner->statement(<<<'SQL'
            CREATE POLICY tenant_isolation ON seed_run_blocks
                USING      (tenant_id = app.current_tenant_id())
                WITH CHECK (tenant_id = app.current_tenant_id())
            SQL);

        TenantMigration::revokeSequenceAndTable('seed_run_blocks');
        $owner->statement('GRANT SELECT ON seed_run_blocks TO plataforma_app');
        $owner->statement(<<<'SQL'
            GRANT UPDATE (status, batches_total, batches_done, done_batches, row_counts, block_fingerprint,
                          attempts, last_error, started_at, finished_at, updated_at)
                ON seed_run_blocks TO plataforma_app
            SQL);
    }

    public function down(): void
    {
        $schema = Schema::connection('pgsql_owner');

        $schema->dropIfExists('seed_run_blocks');
        $schema->dropIfExists('seed_run_tenants');
        $schema->dropIfExists('seed_runs');
    }
};
