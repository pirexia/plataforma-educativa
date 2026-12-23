#!/usr/bin/env bash
# Falla si una imagen de terceros no va fijada por digest o una acción de CI no va fijada por SHA
# (ADR-090, anexo §2.5 y §5.1; OPEN-090-10). Exentas: las imágenes propias que se construyen o publican aquí
# (plataforma-api, -web, -backoffice y -pdf), las plantillas __X__ de install.sh, las etapas internas de un Containerfile y las acciones
# locales (./).
# Uso: comprobar-fijado.sh [raíz-del-repositorio]
set -euo pipefail

cd "${1:-.}"
fallos=0
revisadas=0

error() { echo "::error file=$1,line=$2::$3" >&2; fallos=1; }

imagen() { # <fichero> <línea> <referencia>
  local ref="${3//[\"\']/}"
  case "$ref" in
    __*__ | plataforma-api:prodlike | plataforma-web:prodlike | plataforma-backoffice:prodlike | ghcr.io/pirexia/plataforma-api:* | ghcr.io/pirexia/plataforma-web:* | ghcr.io/pirexia/plataforma-backoffice:* | ghcr.io/pirexia/plataforma-pdf:*) return 0 ;;
  esac
  revisadas=$((revisadas + 1))
  [[ "$ref" =~ @sha256:[0-9a-f]{64}$ ]] || error "$1" "$2" "imagen sin fijar por digest: $ref"
}

shopt -s nullglob globstar

# Workflows y acciones compuestas: `uses:`, `image:`, `container:` en una línea y variables *_IMAGE.
for f in .github/workflows/*.y*ml .github/actions/**/action.y*ml; do
  while IFS=: read -r n linea; do
    read -r ref _ <<<"$(sed -E 's/^[[:space:]]*(-[[:space:]]+)?uses:[[:space:]]*//' <<<"$linea")"
    ref="${ref//[\"\']/}"
    case "$ref" in
      ./*) continue ;;
      docker://*) imagen "$f" "$n" "${ref#docker://}"; continue ;;
    esac
    revisadas=$((revisadas + 1))
    [[ "$ref" =~ @[0-9a-f]{40}$ ]] || error "$f" "$n" "acción sin fijar por SHA: $ref"
  done < <(grep -nE '^[[:space:]]*(-[[:space:]]+)?uses:' "$f" || true)
  while IFS=: read -r n linea; do
    read -r _ ref _ <<<"$linea"
    imagen "$f" "$n" "$ref"
  done < <(grep -nE '^[[:space:]]*(image|container|[A-Z_]+_IMAGE):[[:space:]]+[^#[:space:]{$]' "$f" || true)
done

# Compose.
for f in **/compose*.y*ml **/docker-compose*.y*ml; do
  [[ "$f" == */node_modules/* || "$f" == */vendor/* ]] && continue
  while IFS=: read -r n linea; do
    read -r _ ref _ <<<"$linea"
    imagen "$f" "$n" "$ref"
  done < <(grep -nE '^[[:space:]]*image:' "$f" || true)
done

# Containerfile: FROM y COPY/RUN ... from= externos (solo se perdonan `scratch` y las etapas declaradas con AS).
for f in **/Containerfile* **/Dockerfile*; do
  [[ "$f" == */node_modules/* || "$f" == */vendor/* ]] && continue
  etapas=" scratch $(sed -nE 's/^[[:space:]]*[Ff][Rr][Oo][Mm][[:space:]].*[[:space:]][Aa][Ss][[:space:]]+([^[:space:]]+).*/\1/p' "$f" | tr '\n' ' ') "
  while IFS=: read -r n linea; do
    ref="$(sed -E 's/^[[:space:]]*[Ff][Rr][Oo][Mm][[:space:]]+(--platform=[^[:space:]]+[[:space:]]+)?//; s/^.*from=//; s/[[:space:],].*$//' <<<"$linea")"
    [[ "$etapas" == *" $ref "* || "$ref" =~ ^[0-9]+$ ]] && continue
    imagen "$f" "$n" "$ref"
  done < <(grep -niE '^[[:space:]]*FROM[[:space:]]|(--|,)from=' "$f" || true)
done

# Quadlet y la imagen de Traefik del instalador.
for f in infra/quadlet/*.container infra/quadlet/*.image infra/*.sh; do
  while IFS=: read -r n linea; do
    imagen "$f" "$n" "${linea#*=}"
  done < <(grep -nE '^(Image|TRAEFIK_IMAGE)=' "$f" || true)
done

if [ "$revisadas" -eq 0 ]; then
  echo "::error::no se ha revisado ninguna referencia: ¿raíz equivocada?" >&2
  exit 1
fi
[ "$fallos" -eq 0 ] && echo "Fijado correcto: $revisadas referencias."
exit "$fallos"
