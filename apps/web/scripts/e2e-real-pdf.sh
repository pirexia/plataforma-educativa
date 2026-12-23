#!/usr/bin/env bash
# Ejecuta `pdf-pila-real` (REQ-CORE/servicio-pdf.md §7; REQ-CALIF-002, CA-PDF-006, -008 y -009): el paso `P` no tiene endpoint ni
# flujo de usuario, así que se prueba la pila real: un trabajo de prueba en `worker` genera por `pdf` y guarda en Garage, y se
# comprueba la red. Prepara un centro sintético (apps/api/tests/Support/e2e-real-tenant.php) y lo retira al terminar, también si
# falla. Solo contenedores de desarrollo y datos sintéticos (ADR-030).
#
# Requisitos: pila de desarrollo con `api`, `worker` y `postgres`, migraciones y `platform:sync-registry` aplicados, y `.env` en
# la raíz. Levanta `garage` y `pdf` si faltan.
#
# Uso: npm run test:e2e:real:pdf -- [argumentos de playwright]
set -euo pipefail

# shellcheck source=../../../infra/lib/container-runtime.sh
source "$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)/infra/lib/container-runtime.sh"
resolve_container_runtime || exit 2

export API_CONTAINER="${API_CONTAINER:-plataforma-api}"
export WORKER_CONTAINER="${WORKER_CONTAINER:-plataforma-worker}"
export PDF_CONTAINER="${PDF_CONTAINER:-plataforma-pdf}"
DB_CONTAINER="${DB_CONTAINER:-plataforma-postgres}"
export E2E_PDF_SLUG="${E2E_PDF_SLUG:-pdfpila}"

if [[ ! "$E2E_PDF_SLUG" =~ ^[a-z0-9][a-z0-9-]{0,39}$ ]]; then
  echo "Slug no válido ($E2E_PDF_SLUG): minúsculas, dígitos y guiones, hasta 40." >&2
  exit 2
fi

# shellcheck source=lib/e2e-tiempo.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-tiempo.sh"
# shellcheck source=lib/e2e-informe.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-informe.sh"
# shellcheck source=lib/e2e-garage.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-garage.sh"
# shellcheck source=lib/e2e-pdf.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-pdf.sh"

support() { "$CONTAINER_RUNTIME" exec -e E2E_ALLOW_DESTRUCTIVE=1 "$API_CONTAINER" php tests/Support/e2e-real-tenant.php "$@"; }
field() { python3 -c 'import json,sys; print(json.load(sys.stdin)[sys.argv[1]])' "$1"; }

export E2E_ALLOW_DESTRUCTIVE=1
# shellcheck source=lib/e2e-purge.sh
source "$(dirname "${BASH_SOURCE[0]}")/lib/e2e-purge.sh"

cleanup() {
  local out id
  # Si la suite falló a medias, `pdf` puede haber quedado parado.
  "$CONTAINER_RUNTIME" start "$PDF_CONTAINER" >/dev/null 2>&1 || true
  if out="$(support teardown "$E2E_PDF_SLUG" 2>/dev/null)" && [[ "$(printf '%s' "$out" | field outcome)" == "removed" ]]; then
    id="$(printf '%s' "$out" | field tenant_id)"
    purge_tenant_rows "$id" || echo "AVISO: no se pudieron purgar las filas del tenant $id." >&2
  fi
}

inicio=$SECONDS
ensure_garage
ensure_pdf
teardown_final() { e2e_tiempo_medir pdf teardown cleanup; }
trap teardown_final EXIT
cleanup
support setup "$E2E_PDF_SLUG" >/dev/null
e2e_tiempo_emitir pdf setup "$inicio"
export E2E_REAL_API=1

e2e_tiempo_medir pdf playwright e2e_playwright pdf-pila-real e2e/pdf-pila-real.spec.ts --workers=1 "$@"
