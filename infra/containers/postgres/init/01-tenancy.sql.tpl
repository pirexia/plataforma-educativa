-- Esquema y roles del aislamiento multi-tenant (ADR-033).
--
-- Se ejecuta a través de 01-tenancy.sh, que sustituye las variables psql
-- :'owner_password', :'app_password', :'platform_password', :'purge_password' y :"dbname"
-- desde las variables de entorno TENANCY_*_PASSWORD y POSTGRES_DB.
--
-- Nota técnica: psql no interpola variables (`:'var'`) dentro de cadenas
-- delimitadas con `$$`, así que la creación de roles no puede ir en un
-- bloque `DO $$ ... $$` directo. Se usa el patrón `SELECT format(...) \gexec`:
-- construye la sentencia como texto (ahí sí se interpola) y la ejecuta.
--
-- Idempotente: puede volver a ejecutarse a mano sin duplicar roles ni
-- perder permisos ya concedidos (necesario porque docker-entrypoint-initdb.d
-- solo corre en volúmenes nuevos; en un volumen existente se aplica a mano
-- una vez, ver SYSADMIN.md).

CREATE SCHEMA IF NOT EXISTS app;

CREATE OR REPLACE FUNCTION app.current_tenant_id() RETURNS bigint
    LANGUAGE sql STABLE PARALLEL SAFE
AS $$ SELECT nullif(current_setting('app.tenant_id', true), '')::bigint $$;

-- plataforma_owner: propietario de los objetos, ejecuta las migraciones.
SELECT format('CREATE ROLE plataforma_owner LOGIN PASSWORD %L', :'owner_password')
WHERE NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'plataforma_owner') \gexec

SELECT format('ALTER ROLE plataforma_owner WITH PASSWORD %L', :'owner_password')
WHERE EXISTS (SELECT FROM pg_roles WHERE rolname = 'plataforma_owner') \gexec

-- plataforma_app: runtime de la API y de los workers. Sin BYPASSRLS.
SELECT format('CREATE ROLE plataforma_app LOGIN PASSWORD %L', :'app_password')
WHERE NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'plataforma_app') \gexec

SELECT format('ALTER ROLE plataforma_app WITH PASSWORD %L', :'app_password')
WHERE EXISTS (SELECT FROM pg_roles WHERE rolname = 'plataforma_app') \gexec

-- plataforma_platform: backoffice y mantenimiento entre tenants. BYPASSRLS.
SELECT format('CREATE ROLE plataforma_platform LOGIN PASSWORD %L BYPASSRLS', :'platform_password')
WHERE NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'plataforma_platform') \gexec

SELECT format('ALTER ROLE plataforma_platform WITH PASSWORD %L BYPASSRLS', :'platform_password')
WHERE EXISTS (SELECT FROM pg_roles WHERE rolname = 'plataforma_platform') \gexec

-- plataforma_purge (ADR-100, #457): purgas por retención de tablas de solo anexar, desde el worker. Sin
-- BYPASSRLS ni privilegios por defecto: cada migración le concede, tabla a tabla, SELECT y DELETE.
SELECT format('CREATE ROLE plataforma_purge LOGIN PASSWORD %L', :'purge_password')
WHERE NOT EXISTS (SELECT FROM pg_roles WHERE rolname = 'plataforma_purge') \gexec

SELECT format('ALTER ROLE plataforma_purge WITH PASSWORD %L', :'purge_password')
WHERE EXISTS (SELECT FROM pg_roles WHERE rolname = 'plataforma_purge') \gexec

-- plataforma_owner es propietario de los objetos de negocio: ejecuta las
-- migraciones y queda sujeto a sus propias políticas RLS por FORCE.
GRANT ALL ON SCHEMA public TO plataforma_owner;
GRANT USAGE ON SCHEMA app TO plataforma_owner, plataforma_app, plataforma_platform, plataforma_purge;

-- ADR-057 §5.2 (REQ-CURSO, 1.10): la migración que crea
-- app.assert_academic_year_writable() corre como plataforma_owner y la
-- función debe quedar en el esquema `app`, propiedad del rol propietario.
-- Hasta 1.10 `app` solo tenía USAGE para plataforma_owner (la función
-- app.current_tenant_id() la crea el rol de arranque). CREATE es mínimo
-- necesario; no cede la propiedad del esquema.
GRANT CREATE ON SCHEMA app TO plataforma_owner;
GRANT CONNECT ON DATABASE :"dbname" TO plataforma_owner, plataforma_app, plataforma_platform, plataforma_purge;

-- Endurecimiento de TEMP (revisión de 1.11-a, #414): PostgreSQL concede
-- TEMPORARY a PUBLIC por defecto, así que plataforma_app podía crear tablas
-- temporales. Son locales a la sesión, pero se buscan ANTES que `public`
-- salvo que `pg_temp` figure en el `search_path` (config/database.php lo
-- pone al final), y ningún código de la aplicación las usa. Se revoca a
-- PUBLIC y solo el propietario (migraciones) conserva el privilegio.
-- Idempotente. CREATE DATABASE ... TEMPLATE no copia los privilegios de base:
-- bases-test-paralelo.sh lo reaplica a cada clon.
REVOKE TEMPORARY ON DATABASE :"dbname" FROM PUBLIC;
GRANT TEMPORARY ON DATABASE :"dbname" TO plataforma_owner;

-- plataforma_app y plataforma_platform solo hacen DML sobre lo que cree
-- plataforma_owner: privilegios por defecto para tablas y secuencias futuras.
ALTER DEFAULT PRIVILEGES FOR ROLE plataforma_owner IN SCHEMA public
    GRANT SELECT, INSERT, UPDATE, DELETE ON TABLES TO plataforma_app, plataforma_platform;
ALTER DEFAULT PRIVILEGES FOR ROLE plataforma_owner IN SCHEMA public
    GRANT USAGE, SELECT ON SEQUENCES TO plataforma_app, plataforma_platform;

-- Igual para lo que ya exista en este momento (necesario al aplicar el
-- script a mano sobre un volumen con tablas creadas por el rol bootstrap).
-- NUNCA sobre lo que ya es de plataforma_owner: eso lo crearon las
-- migraciones, ya tiene los privilegios por defecto y varias revocan después
-- UPDATE o DELETE (tablas de solo anexar). Volver a concederlos aquí al
-- reaplicar el script deshacía esa inmutabilidad.
DO $$
DECLARE
    r RECORD;
BEGIN
    FOR r IN SELECT tablename FROM pg_tables WHERE schemaname = 'public' AND tableowner <> 'plataforma_owner' LOOP
        EXECUTE format('GRANT SELECT, INSERT, UPDATE, DELETE ON public.%I TO plataforma_app, plataforma_platform', r.tablename);
    END LOOP;
    FOR r IN SELECT sequencename FROM pg_sequences WHERE schemaname = 'public' AND sequenceowner <> 'plataforma_owner' LOOP
        EXECUTE format('GRANT USAGE, SELECT ON public.%I TO plataforma_app, plataforma_platform', r.sequencename);
    END LOOP;
END
$$;
