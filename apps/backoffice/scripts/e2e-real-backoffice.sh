#!/usr/bin/env bash
# E2E real del backoffice (REQ-BO-007, interfaz.md §5, OPEN-BO-UI-10 A): construye la imagen de producción de la SPA, la arranca
# en 127.0.0.1:18081, siembra la plataforma (apps/api/tests/Support/e2e-real-platform.php, solo local/testing) y lanza
# Playwright contra la API real. El borde de scripts/e2e-edge.mjs une SPA y API en el host de plataforma como Traefik.
#
# Requisitos: la pila de desarrollo levantada (postgres, api en :8000 y worker), migraciones y `platform:sync-registry`
# aplicados, y "127.0.0.1 panel.plataforma-bo.test" en hosts. El límite de canjes de invitación es de 10 por hora e IP.
#
# Uso: npm run test:e2e:real -- [argumentos de playwright]
# Variables: BACKOFFICE_E2E_IMAGE (imagen ya construida: no construye), API_CONTAINER, E2E_CHROMIUM_PATH, E2E_INFORMES_DIR (CI).
set -euo pipefail

APP="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ROOT="$(cd "$APP/../.." && pwd)"
# shellcheck source=../../../infra/lib/container-runtime.sh
source "$ROOT/infra/lib/container-runtime.sh"
resolve_container_runtime || exit 2

API_CONTAINER="${API_CONTAINER:-plataforma-api}"
SPA_CONTAINER="plataforma-backoffice-e2e"
export E2E_SPA_URL="http://127.0.0.1:18081"
# bo-headers-csp.spec.ts lee el registro de acceso del contenedor.
export CONTAINER_RUNTIME E2E_SPA_CONTAINER="$SPA_CONTAINER"
# bo-health-jobs.spec.ts inserta un trabajo fallido con la semilla, dentro del contenedor de la API.
export API_CONTAINER

support() { "$CONTAINER_RUNTIME" exec -e E2E_ALLOW_DESTRUCTIVE=1 "$API_CONTAINER" php tests/Support/e2e-real-platform.php "$@"; }

cleanup() {
  support teardown >/dev/null 2>&1 || echo "AVISO: no se pudo retirar la semilla de plataforma." >&2
  "$CONTAINER_RUNTIME" rm -f "$SPA_CONTAINER" >/dev/null 2>&1 || true
}

image="${BACKOFFICE_E2E_IMAGE:-}"
if [[ -z "$image" ]]; then
  image="plataforma-backoffice:e2e"
  "$CONTAINER_RUNTIME" build -f "$ROOT/infra/containers/backoffice/Containerfile" --target prod -t "$image" "$ROOT"
fi

trap cleanup EXIT
"$CONTAINER_RUNTIME" rm -f "$SPA_CONTAINER" >/dev/null 2>&1 || true
"$CONTAINER_RUNTIME" run -d --name "$SPA_CONTAINER" -p 127.0.0.1:18081:80 "$image" >/dev/null
for _ in $(seq 1 30); do
  curl -sf -m 2 -o /dev/null "$E2E_SPA_URL/" && break
  sleep 1
done
curl -sf -m 2 -o /dev/null "$E2E_SPA_URL/" || { echo "El contenedor de la SPA no responde." >&2; exit 1; }

E2E_BO_SEED="$(support setup)"
export E2E_BO_SEED
# En el CI, las credenciales sintéticas no se ven en los registros.
if [[ -n "${GITHUB_ACTIONS:-}" ]]; then
  node -e 'const s=JSON.parse(process.env.E2E_BO_SEED); for (const a of Object.values(s.admins)) for (const v of [a.password, a.totp_secret]) if (v) console.log(`::add-mask::${v}`); console.log(`::add-mask::${s.invitation.token}`)'
fi

cd "$APP"
# Con E2E_INFORMES_DIR (CI), informe JSON con la clave `backoffice` (apps/backoffice/e2e-real-esperados.json) y trazas aparte,
# como `e2e_playwright` en apps/web/scripts/lib/e2e-informe.sh.
if [[ -z "${E2E_INFORMES_DIR:-}" ]]; then
  npx playwright test "$@"
else
  mkdir -p "$E2E_INFORMES_DIR"
  PLAYWRIGHT_JSON_OUTPUT_NAME="$E2E_INFORMES_DIR/backoffice.json" \
    PLAYWRIGHT_HTML_OUTPUT_DIR="$E2E_INFORMES_DIR/playwright-report/backoffice" \
    npx playwright test --output="$E2E_INFORMES_DIR/test-results/backoffice" "$@"
fi
