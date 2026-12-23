<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * REQ-CORE-007 (1.19a-2), REQ-COM RN-COM-09, OPEN-COM-35 = A: nombre visible del
 * remitente y dirección de contacto (`Reply-To`) del centro. Ambos opcionales: sin
 * valor, el nombre del centro y «no responder». Expand puro: columnas nullable que la
 * versión anterior ni lee ni escribe.
 *
 * `$withinTransaction = false` y `NOT VALID` + `VALIDATE` (skill `migracion-segura`):
 * `tenant_settings` ya tiene filas.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    private const CHECKS = [
        'tenant_settings_notification_sender_name_check' => 'notification_sender_name IS NULL OR char_length(notification_sender_name) BETWEEN 1 AND 200',
        'tenant_settings_notification_reply_to_check' => 'notification_reply_to IS NULL OR char_length(notification_reply_to) BETWEEN 3 AND 254',
    ];

    public function up(): void
    {
        $owner = DB::connection('pgsql_owner');

        $owner->statement('ALTER TABLE tenant_settings ADD COLUMN IF NOT EXISTS notification_sender_name text');
        $owner->statement('ALTER TABLE tenant_settings ADD COLUMN IF NOT EXISTS notification_reply_to text');

        foreach (self::CHECKS as $name => $expression) {
            $owner->statement("ALTER TABLE tenant_settings DROP CONSTRAINT IF EXISTS {$name}");
            $owner->statement("ALTER TABLE tenant_settings ADD CONSTRAINT {$name} CHECK ({$expression}) NOT VALID");
            $owner->statement("ALTER TABLE tenant_settings VALIDATE CONSTRAINT {$name}");
        }
    }

    public function down(): void
    {
        $owner = DB::connection('pgsql_owner');

        $owner->statement('ALTER TABLE tenant_settings DROP COLUMN IF EXISTS notification_sender_name');
        $owner->statement('ALTER TABLE tenant_settings DROP COLUMN IF EXISTS notification_reply_to');
    }
};
