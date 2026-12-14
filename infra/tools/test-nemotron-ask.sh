#!/usr/bin/env bash
# Pruebas sin red de infra/tools/nemotron-ask (ADR-093): filtros de secretos, tamaño y clave ausente.
# Uso: infra/tools/test-nemotron-ask.sh  · Sale con código distinto de 0 si algún caso falla.
set -u
tool="$(cd "$(dirname "$0")" && pwd)/nemotron-ask"
# Los ficheros de prueba viven dentro del repositorio (el guion rechaza lo de fuera); se borran al salir.
tmp="$(mktemp -d "$(dirname "$tool")/.test-tmp.XXXXXX")"; out="$(mktemp -d)"; trap 'rm -rf "$tmp" "$out"' EXIT
fail=0; total=0
check() { # descripción código_esperado orden...
  local desc="$1" want="$2"; shift 2; total=$((total+1))
  "$@" >/dev/null 2>"$out/err"; local got=$?
  if [ "$got" = "$want" ]; then echo "ok   $desc"; else echo "FAIL $desc (esperado $want, obtenido $got): $(head -c 200 "$out/err")"; fail=$((fail+1)); fi
}
printf 'function a() { return 1; }\n' > "$tmp/ok.php"
printf 'APP_KEY=base64:%s\n' "$(printf 'x%.0s' {1..40})" > "$tmp/config.txt"
printf -- '-----BEGIN RSA PRIVATE KEY-----\nabc\n' > "$tmp/notes.md"
printf 'DB_PASSWORD=supersecreta\n' > "$tmp/vars.txt"
printf 'token ghp_%s\n' "$(printf 'A%.0s' {1..36})" > "$tmp/log.txt"
printf 'x\n' > "$tmp/.env"; printf 'x\n' > "$tmp/.env.testing"; printf 'x\n' > "$tmp/server.key"
mkdir -p "$tmp/secrets" "$tmp/apps/api/storage/app" "$tmp/apps/api/storage/logs"
printf 'x\n' > "$tmp/secrets/a.txt"; printf 'x\n' > "$tmp/apps/api/storage/app/f.txt"; printf 'linea\n' > "$tmp/apps/api/storage/logs/laravel.log"
head -c 500000 /dev/zero | tr '\0' 'a' > "$tmp/big.txt"

check "fichero normal en dry-run"            0 "$tool" --dry-run -q x "$tmp/ok.php"
check "log de storage/logs admitido"         0 "$tool" --dry-run -q x "$tmp/apps/api/storage/logs/laravel.log"
check "stdin normal"                         0 bash -c "echo hola | '$tool' --dry-run -q x -"
check ".env rechazado"                       3 "$tool" --dry-run -q x "$tmp/.env"
check ".env.testing rechazado"               3 "$tool" --dry-run -q x "$tmp/.env.testing"
check "*.key rechazado"                      3 "$tool" --dry-run -q x "$tmp/server.key"
check "directorio secrets/ rechazado"        3 "$tool" --dry-run -q x "$tmp/secrets/a.txt"
check "storage/app rechazado"                3 "$tool" --dry-run -q x "$tmp/apps/api/storage/app/f.txt"
check "APP_KEY en contenido rechazado"       3 "$tool" --dry-run -q x "$tmp/config.txt"
check "clave privada en contenido rechazada" 3 "$tool" --dry-run -q x "$tmp/notes.md"
check "DB_PASSWORD en contenido rechazado"   3 "$tool" --dry-run -q x "$tmp/vars.txt"
check "token de GitHub rechazado"            3 "$tool" --dry-run -q x "$tmp/log.txt"
check "secreto por stdin rechazado"          3 bash -c "cat '$tmp/vars.txt' | '$tool' --dry-run -q x -"
ln -s "$tmp/.env" "$tmp/inocente.txt"
check "enlace simbólico a .env rechazado"    3 "$tool" --dry-run -q x "$tmp/inocente.txt"
check "secreto en la pregunta rechazado"     3 "$tool" --dry-run -q "resume nvapi-$(printf 'B%.0s' {1..30})" "$tmp/ok.php"
printf 'x\n' > "$out/fuera.txt"
check "fichero fuera del repositorio rechazado" 3 "$tool" --dry-run -q x "$out/fuera.txt"
check "tamaño excesivo rechazado"            3 "$tool" --dry-run -q x "$tmp/big.txt"
check "fichero inexistente"                  2 "$tool" --dry-run -q x "$tmp/no-existe.php"
check "sin clave de API"                     4 env -u NVIDIA_API_KEY "$tool" -q x "$tmp/ok.php"
echo "$((total-fail))/$total casos correctos"
[ "$fail" = 0 ]
