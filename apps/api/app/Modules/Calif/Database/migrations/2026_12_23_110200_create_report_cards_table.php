<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/datos.md §1.10, §3 (1.17-a, `REQ-CALIF-002`, `RN-CALIF-55`, `-58`). Un boletín de una matrícula en un
 * idioma. `object_key` es la clave en el almacén privado y nunca se expone. `sha256` es `text` con `CHECK` porque `AR-04`
 * no admite `character(64)`. Migración *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    /** En transacción de `pgsql_owner` aunque no se pase `--database`: si no, la migración quedaba a medias. */
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTable('report_cards', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('report_card_run_id');
            $table->foreignId('group_evaluation_id');
            $table->foreignId('enrollment_id');
            $table->text('locale');
            $table->text('status')->default('pendiente');
            $table->text('object_key')->nullable();
            $table->text('sha256')->nullable();
            $table->bigInteger('size_bytes')->nullable();
            $table->integer('page_count')->nullable();
            $table->timestampTz('generated_at')->nullable();
            $table->text('failure_code')->nullable();

            // Todos los padres son del mismo curso académico que el boletín.
            foreach ([
                'report_card_run' => 'report_card_runs',
                'group_evaluation' => 'group_evaluations',
                'enrollment' => 'enrollments',
            ] as $parent => $parentTable) {
                $table->foreign(['tenant_id', 'academic_year_id', "{$parent}_id"], "report_cards_tenant_year_{$parent}_foreign")
                    ->references(['tenant_id', 'academic_year_id', 'id'])
                    ->on($parentTable);
                $table->index(['tenant_id', 'academic_year_id', "{$parent}_id"], "report_cards_tenant_year_{$parent}_idx");
            }

            // Historial de boletines de un alumno y ámbito `unidad_familiar`.
            $table->index(['tenant_id', 'enrollment_id'], 'report_cards_tenant_enrollment_idx');
            // datos.md §3: progreso y recuentos de la emisión.
            $table->index(['tenant_id', 'report_card_run_id', 'status'], 'report_cards_tenant_run_status_idx');
        });

        $owner = DB::connection('pgsql_owner');

        $owner->statement(<<<'SQL'
            ALTER TABLE report_cards
                ADD CONSTRAINT report_cards_locale_check
                    CHECK (locale IN ('es-ES', 'en', 'de', 'fr')),
                ADD CONSTRAINT report_cards_status_check
                    CHECK (status IN ('pendiente', 'generado', 'fallido', 'sustituido')),
                ADD CONSTRAINT report_cards_sha256_check
                    CHECK (sha256 IS NULL OR sha256 ~ '^[0-9a-f]{64}$'),
                ADD CONSTRAINT report_cards_generated_check
                    CHECK (status NOT IN ('generado', 'sustituido')
                        OR (object_key IS NOT NULL AND sha256 IS NOT NULL AND size_bytes IS NOT NULL AND generated_at IS NOT NULL))
            SQL);

        // `RN-CALIF-58`: un boletín vigente por (evaluación de grupo, matrícula, idioma).
        $owner->statement(<<<'SQL'
            CREATE UNIQUE INDEX report_cards_tenant_evaluation_enrollment_locale_unique
                ON report_cards (tenant_id, group_evaluation_id, enrollment_id, locale)
                WHERE status = 'generado' AND deleted_at IS NULL
            SQL);
    }

    /** Solo vale sin datos: borra la tabla. Con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS report_cards');
    }
};
