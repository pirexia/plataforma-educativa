<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * REQ-PRL/datos.md §8.10.3 (1.14c, `ADR-092` (c), `OPEN-PRL-08` A). Fase *expand*: el `CHECK` de `terms_versions.kind` pasa de
 * cuatro a cinco valores con `autorizacion_salida_autonoma`. Solo se **amplía** el conjunto admitido: la versión anterior de la
 * aplicación nunca escribe el valor nuevo.
 *
 * Patrón de `2026_10_30_100200` (`migracion-segura`): `DROP CONSTRAINT` + `ADD CONSTRAINT … NOT VALID` en **una** transacción
 * (ni un instante sin `CHECK`) y `VALIDATE CONSTRAINT` aparte; `lock_timeout` breve y restablecido. Reintentable.
 */
return new class extends Migration
{
    public $withinTransaction = false;

    private const CONSTRAINT = 'terms_versions_kind_check';

    private const KIND = 'autorizacion_salida_autonoma';

    public function up(): void
    {
        $owner = DB::connection('pgsql_owner');

        $state = $owner->selectOne(
            'SELECT convalidated, pg_get_constraintdef(oid) AS def FROM pg_constraint WHERE conname = ? AND conrelid = ?::regclass',
            [self::CONSTRAINT, 'terms_versions'],
        );

        $previous = $owner->selectOne("SELECT current_setting('lock_timeout') AS v")->v;
        $owner->statement("SET lock_timeout = '5s'");

        try {
            if ($state === null || ! str_contains((string) $state->def, self::KIND)) {
                $owner->transaction(function () use ($owner): void {
                    $owner->statement('ALTER TABLE terms_versions DROP CONSTRAINT IF EXISTS '.self::CONSTRAINT);
                    $owner->statement(<<<'SQL'
                        ALTER TABLE terms_versions
                            ADD CONSTRAINT terms_versions_kind_check
                                CHECK (kind IN ('condiciones_uso', 'consentimiento_imagen_web', 'consentimiento_imagen_redes', 'autorizacion_recogida', 'autorizacion_salida_autonoma')) NOT VALID
                        SQL);
                });
            } elseif ($state->convalidated) {
                return;
            }

            $owner->statement('ALTER TABLE terms_versions VALIDATE CONSTRAINT '.self::CONSTRAINT);
        } finally {
            $owner->statement("SET lock_timeout = '{$previous}'");
        }
    }

    public function down(): void
    {
        // Con una versión del tipo nuevo no se revierte: puede ser evidencia de una autorización y el `CHECK` antiguo no la
        // admite. La comprobación va por la conexión de plataforma (BYPASSRLS) para ver las filas de todos los centros.
        if (DB::connection('pgsql_platform')->table('terms_versions')->where('kind', self::KIND)->exists()) {
            throw new RuntimeException('terms_versions tiene versiones de autorizacion_salida_autonoma: son evidencia y no se revierte. Purga el centro por el procedimiento de retención (REQ-PRIV-006) antes.');
        }

        $owner = DB::connection('pgsql_owner');
        $previous = $owner->selectOne("SELECT current_setting('lock_timeout') AS v")->v;
        $owner->statement("SET lock_timeout = '5s'");

        try {
            $owner->transaction(function () use ($owner): void {
                $owner->statement('ALTER TABLE terms_versions DROP CONSTRAINT IF EXISTS '.self::CONSTRAINT);
                $owner->statement(<<<'SQL'
                    ALTER TABLE terms_versions
                        ADD CONSTRAINT terms_versions_kind_check
                            CHECK (kind IN ('condiciones_uso', 'consentimiento_imagen_web', 'consentimiento_imagen_redes', 'autorizacion_recogida')) NOT VALID
                    SQL);
            });
            $owner->statement('ALTER TABLE terms_versions VALIDATE CONSTRAINT '.self::CONSTRAINT);
        } finally {
            $owner->statement("SET lock_timeout = '{$previous}'");
        }
    }
};
