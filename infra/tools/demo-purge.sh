#!/usr/bin/env bash
# Purga de un centro generado con `demo:seed` (REQ-SEED, api.md §4). Solo desarrollo.
#
#   bash infra/tools/demo-purge.sh <slug> --confirm <slug>
#
# `demo:purge` comprueba las tres marcas y borra los objetos del centro; este guion borra sus filas con el superusuario del
# PostgreSQL de desarrollo (apps/web/scripts/lib/e2e-purge.sh), comprueba que no queda ninguna y cierra con `--finish`.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
[[ $# -eq 3 && "$2" == "--confirm" && "$1" == "$3" && "$1" =~ ^demo-[a-z]+$ ]] \
  || { echo "Uso: demo-purge.sh <slug> --confirm <slug> (el mismo slug demo-… dos veces)." >&2; exit 2; }
slug="$1"

# shellcheck source=../lib/container-runtime.sh
source "$root/infra/lib/container-runtime.sh"
resolve_container_runtime || exit 2
API_CONTAINER="${API_CONTAINER:-plataforma-api}"
DB_CONTAINER="${DB_CONTAINER:-plataforma-postgres}"
# shellcheck source=../../apps/web/scripts/lib/e2e-purge.sh
source "$root/apps/web/scripts/lib/e2e-purge.sh"

purge() { "$CONTAINER_RUNTIME" exec "$API_CONTAINER" php artisan demo:purge "$slug" "--confirm=$slug" "$@"; }

check="$(purge)" || { code=$?; echo "$check" >&2; exit "$code"; }
tenant_id="$(sed -n 's/^TENANT_ID=\([0-9]\+\)\r\?$/\1/p' <<<"$check")"
objects="$(sed -n 's/^OBJECTS=\([0-9]\+\)\r\?$/\1/p' <<<"$check")"
[[ -n "$tenant_id" && -n "$objects" ]] && grep -qx 'DATABASE=plataforma' <<<"$check" \
  || { echo "Respuesta inesperada de demo:purge: no se borra ninguna fila." >&2; exit 1; }

db_user="$("$CONTAINER_RUNTIME" exec "$DB_CONTAINER" printenv POSTGRES_USER)"

# Antes de borrar: la base donde se va a borrar es la que validó el comando (mismo id, slug y marca).
[[ "$("$CONTAINER_RUNTIME" exec "$DB_CONTAINER" psql -qtA -U "$db_user" -d plataforma -c \
  "SELECT count(*) FROM public.tenants WHERE id = ${tenant_id} AND slug = '${slug}' AND is_synthetic")" == "1" ]] \
  || { echo "El centro de $DB_CONTAINER no coincide con el comprobado: no se borra ninguna fila." >&2; exit 1; }

# Filas del centro por tabla, como «"tabla":n,…» (vacío si no queda ninguna).
counts() {
  "$CONTAINER_RUNTIME" exec -i "$DB_CONTAINER" psql -qtA -U "$db_user" -d plataforma -v ON_ERROR_STOP=1 <<SQL | awk -F'|' 'NF == 2 { printf "%s\"%s\":%s", sep, $1, $2; sep = "," }'
SELECT format('SELECT %L, count(*) FROM public.%I WHERE tenant_id = %s HAVING count(*) > 0', c.relname, c.relname, ${tenant_id})
FROM pg_class c
JOIN pg_namespace n ON n.oid = c.relnamespace
JOIN pg_attribute a ON a.attrelid = c.oid AND a.attname = 'tenant_id' AND NOT a.attisdropped
WHERE n.nspname = 'public' AND c.relkind IN ('r', 'p') AND NOT c.relispartition AND left(c.relname, 5) <> 'seed_'
ORDER BY c.relname
\gexec
SQL
}

rows="$(counts)"
E2E_ALLOW_DESTRUCTIVE=1 purge_tenant_rows "$tenant_id"
left="$(counts)"
[[ -z "$left" ]] || { echo "Quedan filas del centro: {$left}" >&2; exit 1; }

purge --finish "--report={\"rows\":{$rows},\"objects\":$objects}"
