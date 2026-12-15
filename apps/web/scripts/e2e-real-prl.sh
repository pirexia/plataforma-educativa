#!/usr/bin/env bash
# Ejecuta los e2e de la puerta (REQ-PRL-004) contra la API real: `prl-autonomous-exit-api.spec.ts` (1.14c, E2E-1c-1, HTTP: salida
# autónoma, en un centro propio C porque `prl-door-api` cuenta todos los movimientos de A y B), `prl-door-api.spec.ts` (1.14b-b, HTTP),
# `prl-door-real.spec.ts` (1.14b-c2, CA-PRL-012, navegador) y `prl-z-authorization-real.spec.ts` (E2E-CI-d1: autorización en pantalla
# de conserjería y secretaría). Para el navegador el script exporta VITE_API_URL=http://<slug A>.plataforma.test:8000/api/v1 (y se
# niega si ya hay otra SPA en :5173 con otra URL). Prepara TRES centros sintéticos con `fam_unit`, `alum` y `prl` contratados,
# personal con los roles predefinidos, alumnado y matrícula (apps/api/tests/Support/e2e-real-tenant.php setup <slug> door academico), lanza
# Playwright con sus credenciales y los retira al terminar, también si falla (mismo método y mismas garantías que
# `e2e-real-api.sh`: solo contenedores de desarrollo, solo centros que lleven la marca del script, solo datos sintéticos).
#
# Requisitos: la pila de desarrollo levantada (`plataforma-api` en :8000 y `plataforma-postgres`), migraciones y
# `platform:sync-registry` aplicados, y Garage (ADR-076) como almacén S3: el script lo levanta
# (`$CONTAINER_RUNTIME compose --profile full up -d garage` (por defecto podman)), ejecuta infra/garage/init.sh y recrea api/worker si hace falta (lib/e2e-garage.sh);
# las URL firmadas apuntan a 127.0.0.1:3900.
# No necesita entradas de `hosts`: el test alcanza cada centro por 127.0.0.1:8000 con la cabecera `Host` de su subdominio.
#
# Uso: npm run test:e2e:real:prl -- [argumentos de playwright]
set -euo pipefail

# shellcheck source=../../../infra/lib/container-runtime.sh
source "$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)/infra/lib/container-runtime.sh"
resolve_container_runtime || exit 2

API_CONTAINER="${API_CONTAINER:-plataforma-api}"
DB_CONTAINER="${DB_CONTAINER:-plataforma-postgres}"
SLUG_A="${E2E_TENANT_SLUG_A:-demo}"
SLUG_B="${E2E_TENANT_SLUG_B:-demo2}"
SLUG_C="${E2E_TENANT_SLUG_C:-demo3}"

for slug in "$SLUG_A" "$SLUG_B" "$SLUG_C"; do
  if [[ ! "$slug" =~ ^[a-z0-9][a-z0-9-]{0,39}$ ]]; then
    echo "Slug no válido ($slug): minúsculas, dígitos y guiones, hasta 40." >&2
    exit 2
  fi
done

# shellcheck source=lib/e2e-tiempo.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-tiempo.sh"
# shellcheck source=lib/e2e-ci.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-ci.sh"
# shellcheck source=lib/e2e-informe.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-informe.sh"

# shellcheck source=e2e-vite-api-url.sh
source "$(dirname "${BASH_SOURCE[0]}")/e2e-vite-api-url.sh"
prepare_vite_api_url "$SLUG_A" || exit 2

# Almacén S3 de desarrollo (Garage, ADR-076): levantado, inicializado y con api/worker configurados contra él.
# shellcheck source=lib/e2e-garage.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-garage.sh"
ensure_garage || exit 2

support() { "$CONTAINER_RUNTIME" exec -e E2E_ALLOW_DESTRUCTIVE=1 "$API_CONTAINER" php tests/Support/e2e-real-tenant.php "$@"; }
field() { python3 -c 'import json,sys; print(json.load(sys.stdin)[sys.argv[1]])' "$1"; }

purge_tenant_rows() {
  local tenant_id="$1"
  [[ "$tenant_id" =~ ^[0-9]+$ ]] || { echo "tenant_id no numérico: no se purga." >&2; return 1; }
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
  LOOP
    EXECUTE format('DELETE FROM public.%I WHERE tenant_id = %s', r.relname, ${tenant_id});
  END LOOP;
END
\$\$;
COMMIT;
SQL
}

remove_tenant() {
  local out id
  if out="$(support teardown "$1" 2>/dev/null)" && [[ "$(printf '%s' "$out" | field outcome)" == "removed" ]]; then
    id="$(printf '%s' "$out" | field tenant_id)"
    purge_tenant_rows "$id" || echo "AVISO: no se pudieron purgar las filas del tenant $id." >&2
  fi
}

cleanup() {
  remove_tenant "$SLUG_A"
  remove_tenant "$SLUG_B"
  remove_tenant "$SLUG_C"
}

# Tiempo de la retirada final (`E2E_TIEMPO ... fase=teardown`); la previa a `prepare` no se mide.
teardown_final() { e2e_tiempo_medir prl teardown cleanup; }
trap teardown_final EXIT
cleanup

prepare() {
  local prefix="$1" slug="$2" json
  json="$(support setup "$slug" door academico)"

  export "E2E_${prefix}_SLUG=$slug"
  export "E2E_${prefix}_ADMIN_EMAIL=$(printf '%s' "$json" | field admin_email)"
  export "E2E_${prefix}_ADMIN_PASSWORD=$(printf '%s' "$json" | field admin_password)"
  export "E2E_${prefix}_CONSERJE_EMAIL=$(printf '%s' "$json" | field conserje_email)"
  export "E2E_${prefix}_SECRETARIA_EMAIL=$(printf '%s' "$json" | field secretaria_email)"
  export "E2E_${prefix}_STAFF_PASSWORD=$(printf '%s' "$json" | field staff_password)"
  e2e_enmascarar "$(printf '%s' "$json" | field admin_password)" "$(printf '%s' "$json" | field staff_password)"
  export "E2E_${prefix}_STUDENT_1=$(printf '%s' "$json" | field student_1)"
  export "E2E_${prefix}_STUDENT_2=$(printf '%s' "$json" | field student_2)"
  export "E2E_${prefix}_STUDENT_3=$(printf '%s' "$json" | field student_3)"
  export "E2E_${prefix}_STUDENT_4=$(printf '%s' "$json" | field student_4)"
  export "E2E_${prefix}_NON_STUDENT=$(printf '%s' "$json" | field non_student)"
  export "E2E_${prefix}_STUDENT_SOLO=$(printf '%s' "$json" | field student_solo)"
}

inicio=$SECONDS
prepare A "$SLUG_A"
prepare B "$SLUG_B"
prepare C "$SLUG_C"
e2e_tiempo_emitir prl setup "$inicio"
export E2E_REAL_API=1

# El código de salida de Playwright es el del guion; el informe lleva la clave `prl` (lib/e2e-informe.sh).
e2e_tiempo_medir prl playwright e2e_playwright prl e2e/prl-autonomous-exit-api.spec.ts e2e/prl-door-api.spec.ts e2e/prl-door-real.spec.ts e2e/prl-z-authorization-real.spec.ts e2e/prl-autonomous-exit-real.spec.ts --workers=1 "$@"
