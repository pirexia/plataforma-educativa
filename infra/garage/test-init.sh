#!/usr/bin/env bash
# Prueba de infra/garage/init.sh (#758, #818) con un contenedor de mentira: no necesita Garage ni podman.
set -uo pipefail
here="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
node="$(printf 'a%.0s' $(seq 64))"
# `$STUB_LAYOUT` es la salida de `layout show`; cada orden queda en $tmp/ordenes. `layout show` sigue escribiendo tras la
# fila del nodo, como el binario real: si el lector cierra la tubería, muere por SIGPIPE.
cat > "$tmp/docker" <<STUB
#!/usr/bin/env bash
if [ "\$1" = network ]; then
  echo "\$*" >> "$tmp/ordenes"
  [ "\$2" = inspect ] && exit "\${STUB_SIN_RED:-0}"
  exit 0
fi
while [ \$# -gt 0 ] && [ "\$1" != /garage ]; do shift; done
shift
echo "\$*" >> "$tmp/ordenes"
case "\$*" in
  "node id -q") echo "$node@127.0.0.1:3901" ;;
  "layout show") printf '%s\n' "\$STUB_LAYOUT"; sleep 0.2; for i in \$(seq 200); do echo "relleno \$i"; done ;;
esac
STUB
chmod +x "$tmp/docker"
ln -s docker "$tmp/podman"

fallos=0
ejecutar() {
  rm -f "$tmp/ordenes"
  PATH="$tmp:$PATH" CONTAINER_RUNTIME=docker STUB_LAYOUT="$1" GARAGE_ACCESS_KEY_ID="GK$(printf 'b%.0s' $(seq 24))" \
    GARAGE_SECRET_ACCESS_KEY="$(printf 'c%.0s' $(seq 64))" GARAGE_BUCKET=prueba bash "$here/init.sh" >"$tmp/salida" 2>&1
}
comprobar() {
  if eval "$2"; then echo "ok: $1"; else echo "FALLO: $1"; cat "$tmp/salida" "$tmp/ordenes"; fallos=1; fi
}

ejecutar "$(printf '%s  []  dc1\nCurrent cluster layout version: 1' "${node:0:16}")"
comprobar "layout ya aplicado: no se vuelve a aplicar" "! grep -q '^layout apply' '$tmp/ordenes'"
ejecutar "Current cluster layout version: 0"
comprobar "sin layout: aplica la versión 1" "grep -q '^layout apply --version 1$' '$tmp/ordenes'"
ejecutar "Current cluster layout version: 3"
comprobar "nodo sin rol con versiones usadas: aplica la siguiente" "grep -q '^layout apply --version 4$' '$tmp/ordenes'"
comprobar "red de PDF ya creada: no se vuelve a crear" "! grep -q '^network create' '$tmp/ordenes'"
STUB_SIN_RED=1 ejecutar "Current cluster layout version: 0"
comprobar "sin red de PDF: la crea interna" "grep -q '^network create --internal --subnet 10.89.11.0/24 plataforma-pdf$' '$tmp/ordenes'"
exit "$fallos"
