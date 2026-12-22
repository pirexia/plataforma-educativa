#!/usr/bin/env bash
# PHP embebido en FrankenPHP (ADR-090, anexo §2.3): Trivy no lo ve. Compara PHP_VERSION de la imagen con la última
# 8.4.x publicada por php.net. Falla (modo `fallo`) si la imagen va por detrás y la nueva se publicó hace más de
# 7 días; en modo `aviso` solo anota. Si php.net no responde o no se entiende la respuesta: aviso, nunca fallo.
#
# Uso: comprobar-php.sh --modo aviso|fallo --imagen <referencia>
# Variables (para la prueba): CONTAINER_CLI (docker), PHP_URL, PHP_ULTIMA y PHP_ULTIMA_FECHA (fuerzan la «última»).
set -euo pipefail

modo="" imagen="" dias=7
while [ $# -gt 0 ]; do
  case "$1" in
    --modo) modo="$2"; shift ;;
    --imagen) imagen="$2"; shift ;;
    *) echo "Opción desconocida: $1" >&2; exit 64 ;;
  esac
  shift
done
if [[ ! "$modo" =~ ^(aviso|fallo)$ ]] || [ -z "$imagen" ]; then
  echo "Uso: comprobar-php.sh --modo aviso|fallo --imagen <referencia>" >&2
  exit 64
fi

# No poder ejecutar la imagen SÍ es un fallo: el control no se habría hecho.
actual="$("${CONTAINER_CLI:-docker}" run --rm --entrypoint php "$imagen" -r 'echo PHP_VERSION;')"
if [[ ! "$actual" =~ ^8\.4\.[0-9]+$ ]]; then
  echo "::error::PHP_VERSION inesperada en $imagen: '$actual' (se esperaba 8.4.x)"
  exit 1
fi

ultima="${PHP_ULTIMA:-}"
fecha="${PHP_ULTIMA_FECHA:-}"
if [ -z "$ultima" ]; then
  url="${PHP_URL:-https://www.php.net/releases/index.php?json&version=8.4}"
  respuesta="$(curl -fsS --retry 2 --max-time 30 "$url" 2>/dev/null || true)"
  ultima="$(jq -r '.version // empty' <<<"$respuesta" 2>/dev/null || true)"
  fecha="$(jq -r '.date // empty' <<<"$respuesta" 2>/dev/null || true)"
fi

publicada="$(date -u -d "$fecha" +%s 2>/dev/null || true)"
if [[ ! "$ultima" =~ ^8\.4\.[0-9]+$ ]] || [ -z "$fecha" ] || [ -z "$publicada" ]; then
  echo "::warning::php.net no ha dado una última 8.4.x legible (versión '$ultima', fecha '$fecha'): PHP $actual sin comprobar"
  exit 0
fi

if [ "$(printf '%s\n%s\n' "$actual" "$ultima" | sort -V | tail -n1)" = "$actual" ]; then
  echo "PHP $actual en $imagen: al día (última 8.4.x: $ultima)"
  exit 0
fi

antiguedad=$((($(date -u +%s) - publicada) / 86400))
mensaje="PHP $actual en $imagen va por detrás de $ultima, publicada hace $antiguedad días ($fecha)"
if [ "$modo" = fallo ] && [ "$antiguedad" -gt "$dias" ]; then
  echo "::error::$mensaje: supera los $dias días (ADR-090 §2.3)"
  exit 1
fi
echo "::warning::$mensaje"
