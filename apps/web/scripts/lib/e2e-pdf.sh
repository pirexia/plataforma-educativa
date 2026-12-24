#!/usr/bin/env bash
# Se carga con `source` desde los scripts de E2E real (REQ-CORE/servicio-pdf.md §7, a imagen de lib/e2e-garage.sh).
#
# `ensure_pdf`: deja el servicio de PDF listo para `pdf-pila-real` y para los boletines de `e2e-real-alum.sh`. Crea la red interna `plataforma-pdf` si no existe (externa,
# nunca se destruye, ADR-028), levanta `pdf` (perfil `full`) y espera a que responda `/healthz` dentro de su contenedor. No toca
# `worker`: si no está en la red, la suite tiene que fallar, no arreglarlo. En el CI la imagen llega construida con caché.
# Variables: CONTAINER_RUNTIME (podman; alias CONTAINER_CLI, ADR-080 §5), API_CONTAINER, PDF_CONTAINER (plataforma-pdf).
ensure_pdf() {
  # shellcheck source=../../../../infra/lib/container-runtime.sh
  source "$(cd "$(dirname "${BASH_SOURCE[0]}")/../../../.." && pwd)/infra/lib/container-runtime.sh"
  resolve_container_runtime || return 2
  local cli="$CONTAINER_RUNTIME" api="${API_CONTAINER:-plataforma-api}" pdf="${PDF_CONTAINER:-plataforma-pdf}"
  local root
  root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../../.." && pwd)"

  # Misma guarda que `ensure_garage`: solo la pila de desarrollo.
  local app_env
  app_env="$("$cli" exec "$api" printenv APP_ENV 2>/dev/null || true)"
  case "$app_env" in
    local|testing) ;;
    *)
      echo "ensure_pdf: APP_ENV='${app_env}' en $api no es local ni testing (¿pila de desarrollo caída?); no se toca nada." >&2
      return 2
      ;;
  esac

  "$cli" network inspect plataforma-pdf >/dev/null 2>&1 \
    || "$cli" network create --internal --subnet 10.89.11.0/24 plataforma-pdf >/dev/null \
    || { echo "ensure_pdf: no se pudo crear la red plataforma-pdf." >&2; return 2; }
  (cd "$root" && "$cli" compose --profile full up -d --no-deps pdf >/dev/null 2>&1) \
    || { echo "ensure_pdf: no se pudo levantar el servicio pdf." >&2; return 2; }

  local _
  for _ in $(seq 1 60); do
    "$cli" exec "$pdf" python -c "import urllib.request; urllib.request.urlopen('http://127.0.0.1:8000/healthz', timeout=3)" >/dev/null 2>&1 && return 0
    sleep 2
  done
  echo "ensure_pdf: el servicio pdf no responde." >&2
  return 2
}
