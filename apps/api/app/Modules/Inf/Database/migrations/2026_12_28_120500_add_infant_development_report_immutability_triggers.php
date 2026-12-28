<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/datos.md §1.8, funcional.md `RN-INF-49`, §13.4.2 punto 5 (1.18-c, `REQ-INF-002`): la inmutabilidad de un informe
 * `publicado` o `sustituido` la garantiza también el motor. Sobre el informe, la única escritura admitida es el paso de
 * `publicado` a `sustituido` (sin tocar el contenido); sus valoraciones y observaciones no admiten alta, cambio ni borrado.
 * Como `app.assert_academic_year_writable()` (`ADR-057 §5.2`), exime al rol propietario de la tabla (purga y retención).
 * El disparador de los hijos lee el informe `FOR SHARE`: no se cuela una escritura mientras se publica.
 * SQLSTATE `23001` (`restrict_violation`).
 */
return new class extends Migration
{
    protected $connection = 'pgsql_owner';

    private const CHILDREN = ['infant_development_report_ratings', 'infant_development_report_area_notes'];

    public function up(): void
    {
        $owner = DB::connection('pgsql_owner');

        $owner->unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION app.assert_infant_report_immutable() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = pg_catalog, pg_temp
            AS $fn$
            BEGIN
                IF current_user = (
                    SELECT pg_catalog.pg_get_userbyid(c.relowner) FROM pg_catalog.pg_class c WHERE c.oid = TG_RELID
                ) THEN
                    IF TG_OP = 'DELETE' THEN
                        RETURN OLD;
                    END IF;
                    RETURN NEW;
                END IF;

                IF TG_OP = 'UPDATE'
                    AND OLD.status = 'publicado' AND NEW.status = 'sustituido'
                    AND (pg_catalog.to_jsonb(NEW) - ARRAY['status', 'updated_at', 'updated_by'])
                        = (pg_catalog.to_jsonb(OLD) - ARRAY['status', 'updated_at', 'updated_by']) THEN
                    RETURN NEW;
                END IF;

                RAISE EXCEPTION 'infant_development_reports: un informe publicado o sustituido es inmutable (REQ-INF-002)'
                    USING ERRCODE = 'restrict_violation';
            END
            $fn$
            SQL);

        $owner->unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION app.assert_infant_report_child_writable() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = pg_catalog, pg_temp
            AS $fn$
            DECLARE
                v_status text;
            BEGIN
                IF current_user = (
                    SELECT pg_catalog.pg_get_userbyid(c.relowner) FROM pg_catalog.pg_class c WHERE c.oid = TG_RELID
                ) THEN
                    IF TG_OP = 'DELETE' THEN
                        RETURN OLD;
                    END IF;
                    RETURN NEW;
                END IF;

                IF TG_OP IN ('UPDATE', 'DELETE') THEN
                    SELECT r.status INTO v_status FROM public.infant_development_reports r
                     WHERE r.tenant_id = OLD.tenant_id AND r.id = OLD.report_id FOR SHARE;
                    IF v_status IN ('publicado', 'sustituido') THEN
                        RAISE EXCEPTION 'infant_development_reports: un informe publicado o sustituido es inmutable (REQ-INF-002)'
                            USING ERRCODE = 'restrict_violation';
                    END IF;
                END IF;

                IF TG_OP IN ('INSERT', 'UPDATE') THEN
                    SELECT r.status INTO v_status FROM public.infant_development_reports r
                     WHERE r.tenant_id = NEW.tenant_id AND r.id = NEW.report_id FOR SHARE;
                    IF v_status IN ('publicado', 'sustituido') THEN
                        RAISE EXCEPTION 'infant_development_reports: un informe publicado o sustituido es inmutable (REQ-INF-002)'
                            USING ERRCODE = 'restrict_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                RETURN OLD;
            END
            $fn$
            SQL);

        $owner->statement(<<<'SQL'
            CREATE OR REPLACE TRIGGER infant_development_reports_immutable BEFORE UPDATE OR DELETE ON infant_development_reports
                FOR EACH ROW WHEN (OLD.status IN ('publicado', 'sustituido'))
                EXECUTE FUNCTION app.assert_infant_report_immutable()
            SQL);

        foreach (self::CHILDREN as $table) {
            $owner->statement(
                "CREATE OR REPLACE TRIGGER {$table}_immutable BEFORE INSERT OR UPDATE OR DELETE ON {$table} "
                .'FOR EACH ROW EXECUTE FUNCTION app.assert_infant_report_child_writable()'
            );
        }
    }

    public function down(): void
    {
        $owner = DB::connection('pgsql_owner');

        $owner->statement('DROP TRIGGER IF EXISTS infant_development_reports_immutable ON infant_development_reports');

        foreach (self::CHILDREN as $table) {
            $owner->statement("DROP TRIGGER IF EXISTS {$table}_immutable ON {$table}");
        }

        $owner->statement('DROP FUNCTION IF EXISTS app.assert_infant_report_immutable()');
        $owner->statement('DROP FUNCTION IF EXISTS app.assert_infant_report_child_writable()');
    }
};
