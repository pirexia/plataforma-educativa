#!/usr/bin/env bash
# Construye una imagen mínima (FROM scratch, sin descargar nada) con un inventario de paquetes SIMULADO, para
# demostrar que el control de Trivy falla (ADR-090, anexo §5.1). No se publica nunca.
# Uso: imagen-de-prueba.sh <critico|solo-libc|limpia> <etiqueta>
#   critico    librería npm minimist 1.2.5 (CVE-2021-44906, CRITICAL, arreglada en 1.2.6)
#   solo-libc  paquete Debian linux-libc-dev antiguo (CRITICAL con arreglo que la política descarta)
#   limpia     sin paquetes vulnerables
set -euo pipefail

variante="${1:?variante}"
etiqueta="${2:?etiqueta}"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

mkdir -p "$tmp/raiz/etc" "$tmp/raiz/var/lib/dpkg"
printf 'PRETTY_NAME="Debian GNU/Linux 12 (bookworm)"\nID=debian\nVERSION_ID="12"\nVERSION_CODENAME=bookworm\n' >"$tmp/raiz/etc/os-release"
printf '12.0\n' >"$tmp/raiz/etc/debian_version"
: >"$tmp/raiz/var/lib/dpkg/status"

case "$variante" in
  critico)
    mkdir -p "$tmp/raiz/app/node_modules/minimist"
    printf '{"name":"minimist","version":"1.2.5","license":"MIT"}\n' >"$tmp/raiz/app/node_modules/minimist/package.json"
    ;;
  solo-libc)
    printf 'Package: linux-libc-dev\nStatus: install ok installed\nArchitecture: amd64\nSource: linux\nVersion: 6.1.4-1\n\n' \
      >"$tmp/raiz/var/lib/dpkg/status"
    ;;
  limpia) ;;
  *) echo "Variante desconocida: $variante" >&2; exit 64 ;;
esac

printf 'FROM scratch\nCOPY raiz/ /\nCMD ["/nada"]\n' >"$tmp/Containerfile"
"${CONTAINER_CLI:-docker}" build -q -f "$tmp/Containerfile" -t "$etiqueta" "$tmp" >/dev/null
