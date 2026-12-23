#!/usr/bin/env bash
# Plan del escaneo programado de lo desplegado (ADR-090, anexo §2.2; OPEN-090-16). Sin red: recibe los datos.
#
# Variables:
#   STAGING_SHA, MAIN_SHA   commits (40 hex) a los que apuntan las ramas; MAIN_SHA puede ir vacío.
#   HAY_ETIQUETA            1 si ya existe una etiqueta v*: desde entonces `main` es obligatoria; antes solo avisa.
#   STAGING_DIR             checkout del commit de staging (de él se leen las imágenes de terceros).
#   MAIN_DIR                checkout del commit de main (obligatorio si MAIN_SHA no está vacío).
#                           Las imágenes del backoffice (REQ-BO-007) y del servicio de PDF (ADR-078) solo se planifican
#                           si el commit de la rama tiene su Containerfile: los anteriores no publicaron ninguna.
#   PREFIJO                 p. ej. ghcr.io/propietario
#   SIMULAR                 `true` añade una imagen de prueba con un CRITICAL con arreglo: el flujo DEBE fallar.
# Salida (stdout): líneas `imagenes=<json>`, `lockfiles=<json>` y `sarif=<json>`, para $GITHUB_OUTPUT.
set -euo pipefail

dir="$(cd "$(dirname "$0")" && pwd)"

if [[ ! "${STAGING_SHA:-}" =~ ^[0-9a-f]{40}$ ]]; then
  echo "::error::No se ha podido leer el commit de staging" >&2
  exit 1
fi
obligatorio_main=false
[ "${HAY_ETIQUETA:-0}" = "1" ] && obligatorio_main=true
if [ "$obligatorio_main" = true ] && [[ ! "${MAIN_SHA:-}" =~ ^[0-9a-f]{40}$ ]]; then
  echo "::error::Hay etiqueta v* y no se ha podido leer el commit de main" >&2
  exit 1
fi

terceros="$("$dir/imagenes-desplegadas.sh" "${STAGING_DIR:?}")"

imagenes='[]'
lockfiles='[]'

imagen() { # <id> <referencia> <obligatoria> <ignorefile> <comprobar-php>
  imagenes="$(jq -c --arg id "$1" --arg ref "$2" --argjson obl "$3" --arg ign "$4" --argjson php "$5" \
    '. + [{id: $id, imagen: $ref, obligatoria: $obl, ignorefile: $ign, php: $php}]' <<<"$imagenes")"
}
rama() { # <rama> <sha> <obligatoria> <checkout>
  [ -d "$4/infra" ] || { echo "::error::El checkout de $1 ($4) no existe" >&2; exit 1; }
  imagen "$1-api" "${PREFIJO:?}/plataforma-api:sha-${2:0:7}" "$3" "" true
  imagen "$1-web" "${PREFIJO}/plataforma-web:sha-${2:0:7}" "$3" "" false
  if [ -f "$4/infra/containers/backoffice/Containerfile" ]; then
    imagen "$1-backoffice" "${PREFIJO}/plataforma-backoffice:sha-${2:0:7}" "$3" "" false
  fi
  if [ -f "$4/infra/containers/pdf/Containerfile" ]; then
    imagen "$1-pdf" "${PREFIJO}/plataforma-pdf:sha-${2:0:7}" "$3" "" false
  fi
  lockfiles="$(jq -c --arg id "$1" --arg sha "$2" --argjson obl "$3" '. + [{id: $id, sha: $sha, obligatoria: $obl}]' <<<"$lockfiles")"
}

rama staging "$STAGING_SHA" true "${STAGING_DIR:?}"
if [[ "${MAIN_SHA:-}" =~ ^[0-9a-f]{40}$ ]]; then rama main "$MAIN_SHA" "$obligatorio_main" "${MAIN_DIR:?}"; fi

while read -r id ref; do
  ignorefile=""
  [ "$id" = postgres ] && ignorefile=".github/trivy/postgres.trivyignore"
  imagen "$id" "$ref" true "$ignorefile" false
done <<<"$terceros"

[ "${SIMULAR:-false}" = true ] && imagen simulada "local/escaneo-prueba:critico" true "" false

printf 'imagenes=%s\n' "$imagenes"
printf 'lockfiles=%s\n' "$lockfiles"
printf 'sarif=%s\n' "$(jq -c -n --argjson i "$imagenes" --argjson l "$lockfiles" '[$i[].id] + [$l[] | "lockfiles-" + .id]')"
