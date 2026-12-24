#!/usr/bin/env bash
# Se carga con `source` desde e2e-real-api.sh y landing-shots.sh. Necesita `DB_CONTAINER` definido por quien lo carga.
#
# Borra de las tablas con `tenant_id` las filas de un tenant. Cada fila de
# estas tablas es sintética; se ejecuta con triggers y FKs desactivados
# (session_replication_role = replica) dentro de una sola transacción.
purge_tenant_rows() {
  local tenant_id="$1"
  # Salvaguardas: operación destructiva con superusuario y sin triggers; solo contra el PostgreSQL de desarrollo del proyecto.
  if [[ "${E2E_ALLOW_DESTRUCTIVE:-}" != "1" ]]; then
    echo "purge_tenant_rows: rechazado, falta E2E_ALLOW_DESTRUCTIVE=1 en el entorno." >&2
    return 1
  fi
  if [[ "${DB_CONTAINER:-}" != plataforma-* ]]; then
    echo "purge_tenant_rows: rechazado, DB_CONTAINER «${DB_CONTAINER:-}» no empieza por «plataforma-»." >&2
    return 1
  fi
  [[ "$tenant_id" =~ ^[0-9]+$ ]] || { echo "tenant_id no numérico: no se purga." >&2; return 1; }
  # shellcheck source=../../../../infra/lib/container-runtime.sh
  source "$(cd "$(dirname "${BASH_SOURCE[0]}")/../../../.." && pwd)/infra/lib/container-runtime.sh"
  resolve_container_runtime || return 2
  local db_user
  db_user="$("$CONTAINER_RUNTIME" exec "$DB_CONTAINER" printenv POSTGRES_USER)"
  "$CONTAINER_RUNTIME" exec -i "$DB_CONTAINER" psql -q -U "$db_user" -d plataforma -v ON_ERROR_STOP=1 <<SQL
BEGIN;
SET LOCAL session_replication_role = replica;
DO \$\$
DECLARE r record;
BEGIN
  FOR r IN
    SELECT c.relname FROM pg_class c
    JOIN pg_namespace n ON n.oid = c.relnamespace
    JOIN pg_attribute a ON a.attrelid = c.oid AND a.attname = 'tenant_id' AND NOT a.attisdropped
    WHERE n.nspname = 'public' AND c.relkind IN ('r', 'p')
      -- RN-SEED-47: el rastro del generador sobrevive a la purga.
      AND left(c.relname, 5) <> 'seed_'
  LOOP
    EXECUTE format('DELETE FROM public.%I WHERE tenant_id = %s', r.relname, ${tenant_id});
  END LOOP;
END
\$\$;
COMMIT;
SQL
}
