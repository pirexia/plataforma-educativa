<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * REQ-FAM-UNIT/datos.md §8.10.1, issue #857 (`REQ-FAM-UNIT-005`, `RN-PRL-23`): la evidencia de la salida autónoma de un menor
 * la protege también el motor. Fase *expand*, aditiva y reversible; no toca ninguna fila.
 *
 * - `REVOKE DELETE` a `plataforma_app` y `plataforma_platform` (como `pickup_alerts`, `RN-PRL-18`): no se borra físicamente.
 * - Disparador `autonomous_exit_authorizations_evidence_immutable`, `BEFORE UPDATE FOR EACH ROW`, para todos los roles
 *   (incluido el propietario), que rechaza (SQLSTATE `23001`, `restrict_violation`) cualquier cambio de una fila ya retirada
 *   y, en una vigente, el cambio de alumno, vínculo del tutor, texto aceptado, canal o quién la registró.
 */
return new class extends Migration
{
    public function up(): void
    {
        $owner = DB::connection('pgsql_owner');

        $owner->transaction(function () use ($owner): void {
            $owner->statement("SET LOCAL lock_timeout = '5s'");
            $owner->statement('REVOKE DELETE ON autonomous_exit_authorizations FROM plataforma_app, plataforma_platform');

            $owner->unprepared(<<<'SQL'
                CREATE OR REPLACE FUNCTION app.assert_autonomous_exit_authorization_evidence() RETURNS trigger
                LANGUAGE plpgsql
                SET search_path = pg_catalog, pg_temp
                AS $fn$
                BEGIN
                    IF OLD.withdrawn_at IS NOT NULL THEN
                        RAISE EXCEPTION 'autonomous_exit_authorizations: una autorización retirada es inmutable (RN-PRL-23)'
                            USING ERRCODE = 'restrict_violation';
                    END IF;

                    IF (NEW.tenant_id, NEW.public_id, NEW.student_person_id, NEW.guardian_student_link_id, NEW.terms_version_id, NEW.channel, NEW.recorded_by)
                        IS DISTINCT FROM
                       (OLD.tenant_id, OLD.public_id, OLD.student_person_id, OLD.guardian_student_link_id, OLD.terms_version_id, OLD.channel, OLD.recorded_by)
                    THEN
                        RAISE EXCEPTION 'autonomous_exit_authorizations: no se cambia quién autoriza, a quién ni con qué texto'
                            USING ERRCODE = 'restrict_violation';
                    END IF;

                    RETURN NEW;
                END
                $fn$
                SQL);

            $owner->statement(<<<'SQL'
                CREATE OR REPLACE TRIGGER autonomous_exit_authorizations_evidence_immutable
                    BEFORE UPDATE ON autonomous_exit_authorizations
                    FOR EACH ROW EXECUTE FUNCTION app.assert_autonomous_exit_authorization_evidence()
                SQL);
        });
    }

    public function down(): void
    {
        $owner = DB::connection('pgsql_owner');

        $owner->transaction(function () use ($owner): void {
            $owner->statement("SET LOCAL lock_timeout = '5s'");
            $owner->statement('DROP TRIGGER IF EXISTS autonomous_exit_authorizations_evidence_immutable ON autonomous_exit_authorizations');
            $owner->statement('DROP FUNCTION IF EXISTS app.assert_autonomous_exit_authorization_evidence()');
            $owner->statement('GRANT DELETE ON autonomous_exit_authorizations TO plataforma_app, plataforma_platform');
        });
    }
};
