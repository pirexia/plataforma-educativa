<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * REQ-CALIF/boletines-1.17-b.md §5, P2 (1.17-b1, `REQ-CALIF-002`, `RN-CALIF-59`): el ajuste del centro y la instantánea
 * de cada boletín. Migración *expand*: columnas con valor por defecto; la versión anterior sigue funcionando y los
 * boletines existentes quedan sin exigir validación.
 */
return new class extends Migration
{
    protected $connection = 'pgsql_owner';

    public function up(): void
    {
        // `ADD COLUMN` pide `ACCESS EXCLUSIVE`: sin límite, una transacción larga delante deja en cola todo lo que llegue
        // detrás (issue #1174). Si vence, la migración falla y se relanza.
        DB::connection('pgsql_owner')->statement("SET LOCAL lock_timeout = '5s'");

        Schema::connection('pgsql_owner')->table('report_card_settings', function (Blueprint $table): void {
            $table->boolean('tutor_validation_required')->default(false);
        });
        Schema::connection('pgsql_owner')->table('report_cards', function (Blueprint $table): void {
            $table->boolean('validation_required')->default(false);
        });
    }

    /** Solo vale sin datos que conservar: con datos se revierte el código, no el esquema (`CLAUDE.md §9`). */
    public function down(): void
    {
        Schema::connection('pgsql_owner')->table('report_card_settings', function (Blueprint $table): void {
            $table->dropColumn('tutor_validation_required');
        });
        Schema::connection('pgsql_owner')->table('report_cards', function (Blueprint $table): void {
            $table->dropColumn('validation_required');
        });
    }
};
