#!/usr/bin/env bash
# Decide si un commit tiene el CI en verde antes de publicar una versión (ADR-037 §5.3). Lee por stdin un array JSON
# de check runs. Se descartan los de las ejecuciones indicadas en --excluir-run (repetible):
#   - la propia ejecución del gate, que está en curso por definición (#668);
#   - las del escaneo programado de lo desplegado (ADR-090): mira `staging`, `main` e imágenes de terceros, no el
#     código del commit, y sin esto un rojo suyo impediría etiquetar aunque el commit esté bien.
set -euo pipefail

excluir=()
while [ $# -gt 0 ]; do
  case "$1" in
    --excluir-run) excluir+=("$2"); shift ;;
    *) echo "Opción desconocida: $1" >&2; exit 64 ;;
  esac
  shift
done

ids="$(printf '%s\n' "${excluir[@]+"${excluir[@]}"}" | jq -R 'select(length > 0)' | jq -s .)"
runs="$(jq --argjson ids "$ids" \
  '[.[] | select((.details_url // "") as $u | $ids | any(. as $id | $u | test("/actions/runs/" + $id + "(/|$)")) | not)]')"
count="$(jq length <<<"$runs")"

if [ "$count" -eq 0 ]; then
  echo "::error::No hay check runs — ci-api.yml/ci-web.yml no llegaron a ejecutarse sobre este commit. No se puede publicar una versión sin CI."
  exit 1
fi

pending="$(jq '[.[] | select(.status != "completed")] | length' <<<"$runs")"
failed="$(jq '[.[] | select(.conclusion != null and .conclusion != "success" and .conclusion != "neutral")] | length' <<<"$runs")"

if [ "$pending" -gt 0 ] || [ "$failed" -gt 0 ]; then
  echo "::error::CI no está en verde (pendientes: $pending, fallidos: $failed). ADR-037 §5.3 exige CI en verde antes de publicar una versión."
  exit 1
fi

echo "CI en verde ($count check runs completados)."
