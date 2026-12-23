#!/usr/bin/env bash
# Demuestra que comprobar-fijado.sh FALLA cuando debe (ADR-090 §5.1). Uso: test-fijado.sh
set -euo pipefail

guion="$(cd "$(dirname "$0")" && pwd)/comprobar-fijado.sh"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
sha="$(printf 'a%.0s' {1..40})"
dg="sha256:$(printf 'b%.0s' {1..64})"
fallos=0

caso() { # <código esperado> <nombre> <fichero> <contenido>
  local raiz codigo=0
  raiz="$(mktemp -d "$tmp/XXXXXX")"
  mkdir -p "$raiz/$(dirname "$3")"
  printf '%b\n' "$4" >"$raiz/$3"
  "$guion" "$raiz" >/dev/null 2>&1 || codigo=$?
  if [ "$codigo" -eq "$1" ]; then echo "ok   $2"; else echo "FALLA $2 (código $codigo, esperado $1)"; fallos=1; fi
}

w=.github/workflows/x.yml
c=infra/containers/api/Containerfile
caso 0 'acción por SHA'            "$w" "      - uses: actions/checkout@$sha # v7"
caso 1 'acción por etiqueta'       "$w" "      - uses: actions/checkout@v7"
caso 1 'acción por SHA corto'      "$w" "        uses: actions/checkout@abc1234"
caso 0 'servicio con digest'       "$w" "        image: postgres:18@$dg"
caso 1 'servicio sin digest'       "$w" "        image: postgres:18"
caso 1 'variable *_IMAGE sin digest' "$w" "      GARAGE_IMAGE: docker.io/dxflrs/garage:v2.5.0"
caso 1 'compose sin digest'        compose.yaml "    image: docker.io/library/redis:8-alpine"
caso 0 'compose: imagen propia'    infra/compose/compose.prodlike.yaml "    image: plataforma-api:prodlike\n    image: redis:8@$dg"
caso 0 'FROM con digest y etapa'   "$c" "FROM nginx:1-alpine@$dg AS base\nFROM base AS prod"
caso 1 'FROM sin digest'           "$c" "FROM docker.io/library/nginx:1-alpine AS prod"
caso 1 'COPY --from sin digest'    "$c" "FROM x/y@$dg\nCOPY --from=docker.io/library/composer:2 /a /b"
caso 1 'Quadlet sin digest'        infra/quadlet/redis.container "Image=docker.io/library/redis:8-alpine"
caso 1 'FROM sin etiqueta'          "$c" "FROM alpine"
caso 1 'from indentado y minúsculas' "$c" "  from alpine:3"
caso 1 'compose fuera de infra'    apps/web/docker-compose.yml "    image: redis:8"
caso 1 'imagen ajena plataforma-*' compose.yaml "    image: plataforma-x:latest"
caso 1 'digest truncado'           infra/quadlet/redis.container "Image=redis:8@sha256:abc"
caso 0 'Quadlet propio y plantilla' infra/quadlet/a.container "Image=ghcr.io/pirexia/plataforma-api:__TAG__\nImage=__TRAEFIK_IMAGE__\nImage=redis@$dg"
caso 0 'Quadlet propio: imagen pdf'  infra/quadlet/pdf.container "Image=ghcr.io/pirexia/plataforma-pdf:__TAG__\nImage=redis@$dg"
caso 1 'Containerfile pdf sin digest' infra/containers/pdf/Containerfile "FROM docker.io/library/python:3.13-slim-trixie AS prod"
caso 1 'Traefik del instalador'    infra/install-lib.sh 'TRAEFIK_IMAGE="docker.io/library/traefik:v3"'
caso 1 'raíz sin referencias'      nada.txt "vacío"

exit "$fallos"
