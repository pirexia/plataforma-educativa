<?php

use App\Support\Tenancy\TenantMigration;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CALIF/boletines-1.17-b.md §5 (1.17-b1, `REQ-CALIF-002`, `ADR-082 §4.5`): evidencia N1 de la validación de un
 * boletín. Solo anexar (sin `updated_at` ni borrado lógico; `UPDATE` y `DELETE` revocados), RLS forzada y disparador de
 * curso cerrado (`ADR-057`). Migración *expand*: tabla nueva y vacía.
 */
return new class extends Migration
{
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        TenantMigration::tenantTableAppendOnly('report_card_validations', function (Blueprint $table): void {
            $table->ulid('public_id')->unique();
            TenantMigration::tenantForeignId($table, 'academic_year_id', 'academic_years');
            $table->foreignId('report_card_id');
            TenantMigration::tenantForeignId($table, 'user_id', 'users');
            TenantMigration::tenantForeignId($table, 'person_id', 'people');
            $table->text('acting_as');
            $table->text('sha256');
            $table->text('level');
            $table->text('statement_version');
            $table->text('locale');
            $table->text('identification_method');
            $table->boolean('reauthenticated')->default(false);
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->text('request_id')->nullable();
            $table->text('evidence_sha256');
            $table->timestampTz('occurred_at');

            // Atada al curso (issue #1172): el curso de la validación es el de su boletín, que es el que mira el disparador.
            $table->foreign(['tenant_id', 'academic_year_id', 'report_card_id'], 'report_card_validations_tenant_year_card_foreign')
                ->references(['tenant_id', 'academic_year_id', 'id'])
                ->on('report_cards');
            $table->index(['tenant_id', 'academic_year_id', 'report_card_id'], 'report_card_validations_tenant_year_card_idx');
            $table->unique(['tenant_id', 'report_card_id', 'user_id'], 'report_card_validations_tenant_card_user_unique');
        });

        DB::connection('pgsql_owner')->statement(<<<'SQL'
            ALTER TABLE report_card_validations
                ADD CONSTRAINT report_card_validations_acting_as_check
                    CHECK (acting_as IN ('tutor_grupo', 'administracion')),
                ADD CONSTRAINT report_card_validations_sha256_check
                    CHECK (sha256 ~ '^[0-9a-f]{64}$' AND evidence_sha256 ~ '^[0-9a-f]{64}$'),
                ADD CONSTRAINT report_card_validations_level_check
                    CHECK (level = 'N1'),
                ADD CONSTRAINT report_card_validations_locale_check
                    CHECK (locale IN ('es-ES', 'en', 'de', 'fr')),
                ADD CONSTRAINT report_card_validations_method_check
                    CHECK (identification_method IN ('local', 'google', 'sso')),
                ADD CONSTRAINT report_card_validations_user_agent_check
                    CHECK (user_agent IS NULL OR char_length(user_agent) <= 512)
            SQL);
    }

    public function down(): void
    {
        DB::connection('pgsql_owner')->statement('DROP TABLE IF EXISTS report_card_validations');
    }
};
