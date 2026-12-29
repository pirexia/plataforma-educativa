#!/usr/bin/env bash
# Ejecuta el e2e de Infantil 0-3 (REQ-INF, 1.18-a1, -a2, -b, -c y -d, CA-INF-085 a -099, -104 a -108, -113 a -122 y -124 a -132) contra la API real, y las pantallas (`inf-cycle-screens-real.spec.ts`, 1.18-e1a, CA-INF-140 a -143, `inf-daily-screens-real.spec.ts`, 1.18-e1b, CA-INF-144 a -150, `inf-report-writing-screens-real.spec.ts`, 1.18-e2a, CA-INF-157 a -161, e `inf-report-review-screens-real.spec.ts`, 1.18-e2b, CA-INF-162 a -167; Playwright arranca la SPA
# con VITE_API_URL del centro `demo`, que necesita `demo.plataforma.test` en /etc/hosts): `inf-ratio-http-real.spec.ts` e
# `inf-daily-log-http-real.spec.ts`, `inf-adaptation-plan-http-real.spec.ts` e `inf-development-report-http-real.spec.ts` (HTTP real con cookie de sesión y CSRF, sin navegador). Prepara DOS centros sintéticos con `inf`, `alum` y `fam_unit` contratados y personal
# con los roles predefinidos (apps/api/tests/Support/e2e-real-tenant.php setup <slug> inf), lanza Playwright con sus credenciales y
# los retira al terminar, también si falla (mismo método y garantías que `e2e-real-alum.sh`: solo contenedores de desarrollo, solo
# centros con la marca del script, solo datos sintéticos). No usa S3.
#
# Requisitos: pila de desarrollo levantada (`plataforma-api` en :8000 y `plataforma-postgres`), migraciones y
# `platform:sync-registry` aplicados. Los specs HTTP no necesitan entradas de `hosts`: cada centro se alcanza por 127.0.0.1:8000 con la cabecera `Host`.
#
# Uso: npm run test:e2e:real:inf -- [argumentos de playwright]
set -euo pipefail

# shellcheck source=../../../infra/lib/container-runtime.sh
source "$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)/infra/lib/container-runtime.sh"
resolve_container_runtime || exit 2

API_CONTAINER="${API_CONTAINER:-plataforma-api}"
DB_CONTAINER="${DB_CONTAINER:-plataforma-postgres}"
SLUG_A="${E2E_TENANT_SLUG_A:-demo}"
SLUG_B="${E2E_TENANT_SLUG_B:-demo2}"

for slug in "$SLUG_A" "$SLUG_B"; do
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
prepare_vite_api_url "${E2E_TENANT_SLUG_A:-demo}" || exit 2

support() { "$CONTAINER_RUNTIME" exec -e E2E_ALLOW_DESTRUCTIVE=1 "$API_CONTAINER" php tests/Support/e2e-real-tenant.php "$@"; }
field() { python3 -c 'import json,sys; print(json.load(sys.stdin)[sys.argv[1]])' "$1"; }

# `purge_tenant_rows` (purga con el superusuario del contenedor de PostgreSQL de desarrollo), con sus salvaguardas (#753).
# Exige E2E_ALLOW_DESTRUCTIVE=1: estos guiones solo operan sobre el centro sintético de desarrollo.
export E2E_ALLOW_DESTRUCTIVE=1
# shellcheck source=lib/e2e-purge.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-purge.sh"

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
}

# Tiempo de la retirada final (`E2E_TIEMPO ... fase=teardown`); la previa a `prepare` no se mide.
teardown_final() { e2e_tiempo_medir inf teardown cleanup; }
trap teardown_final EXIT
cleanup

prepare() {
  local prefix="$1" slug="$2" json
  json="$(support setup "$slug" inf)"
  export "E2E_${prefix}_SLUG=$slug"
  export "E2E_${prefix}_ADMIN_EMAIL=$(printf '%s' "$json" | field admin_email)"
  export "E2E_${prefix}_ADMIN_PASSWORD=$(printf '%s' "$json" | field admin_password)"
  export "E2E_${prefix}_STAFF_PASSWORD=$(printf '%s' "$json" | field staff_password)"
  e2e_enmascarar "$(printf '%s' "$json" | field admin_password)" "$(printf '%s' "$json" | field staff_password)"
  export "E2E_${prefix}_SECRETARIA_EMAIL=$(printf '%s' "$json" | field secretaria_email)"
  export "E2E_${prefix}_DIRECCION_EMAIL=$(printf '%s' "$json" | field direccion_email)"
  export "E2E_${prefix}_DOCENTE_EMAIL=$(printf '%s' "$json" | field docente_email)"
  export "E2E_${prefix}_DOCENTE_USER=$(printf '%s' "$json" | field docente_user)"
  export "E2E_${prefix}_DOCENTE2_EMAIL=$(printf '%s' "$json" | field docente2_email)"
  export "E2E_${prefix}_DOCENTE2_USER=$(printf '%s' "$json" | field docente2_user)"
  export "E2E_${prefix}_TUTOR_EMAIL=$(printf '%s' "$json" | field tutor_email)"
  export "E2E_${prefix}_TUTOR_USER=$(printf '%s' "$json" | field tutor_user)"
}

inicio=$SECONDS
prepare A "$SLUG_A"
prepare B "$SLUG_B"
e2e_tiempo_emitir inf setup "$inicio"
export E2E_REAL_API=1

# Dos invocaciones (como en `alum`): primero los specs HTTP y después los de navegador, por el límite de accesos de la API. Cada una deja
# su informe (claves `inf-http` e `inf-browser`, lib/e2e-informe.sh); si falla la primera, la segunda se ejecuta igualmente.
status=0
inicio=$SECONDS
e2e_playwright inf-http e2e/inf-ratio-http-real.spec.ts e2e/inf-daily-log-http-real.spec.ts e2e/inf-adaptation-plan-http-real.spec.ts e2e/inf-development-report-http-real.spec.ts --workers=1 "$@" || status=1
e2e_playwright inf-browser e2e/inf-cycle-screens-real.spec.ts e2e/inf-daily-screens-real.spec.ts e2e/inf-report-writing-screens-real.spec.ts e2e/inf-report-review-screens-real.spec.ts --workers=1 --pass-with-no-tests "$@" || status=1
e2e_tiempo_emitir inf playwright "$inicio"
exit "$status"
