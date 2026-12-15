#!/usr/bin/env bash
# Pruebas sin red y sin gastar cuota de infra/tools/copilot-ask (ADR-095): filtros compartidos con
# nemotron-ask, tamaño, reserva de cuota y fallos de Copilot, con `copilot` y `gh` sustituidos por dobles.
# Uso: infra/tools/test-copilot-ask.sh · Sale con código distinto de 0 si algún caso falla.
set -u
tool="$(cd "$(dirname "$0")" && pwd)/copilot-ask"
tmp="$(mktemp -d "$(dirname "$tool")/.test-tmp.XXXXXX")"; out="$(mktemp -d)"; trap 'rm -rf "$tmp" "$out"' EXIT
fail=0; total=0
check() { # descripción código_esperado orden...
  local desc="$1" want="$2"; shift 2; total=$((total+1))
  "$@" >"$out/stdout" 2>"$out/err"; local got=$?
  if [ "$got" = "$want" ]; then echo "ok   $desc"; else echo "FAIL $desc (esperado $want, obtenido $got): $(head -c 200 "$out/err")"; fail=$((fail+1)); fi
}
# Dobles de `gh` y `copilot`: el comportamiento lo fijan FAKE_REMAINING y FAKE_COPILOT.
bin="$out/bin"; mkdir -p "$bin"
cat > "$bin/gh" <<'G'
#!/usr/bin/env bash
[ "${FAKE_REMAINING:-}" = "error" ] && exit 1
printf '{"quota_snapshots":{"chat":{"remaining":%s,"unlimited":false}}}' "${FAKE_REMAINING:-100}"
G
cat > "$bin/copilot" <<'C'
#!/usr/bin/env bash
printf '%s\n' "$@" > "$FAKE_STDIN_LOG"; pwd > "$FAKE_CWD_LOG"; printf '%s\n' "$@" > "$FAKE_ARGS_LOG"
case "${FAKE_COPILOT:-ok}" in
  ok) echo "respuesta de prueba";;
  empty) exit 0;;
  slow) sleep 2; echo "lenta";;
  auth) echo "Error: not logged in, run copilot login" >&2; exit 1;;
  *) echo "boom" >&2; exit 3;;
esac
C
chmod +x "$bin/gh" "$bin/copilot"
export XDG_STATE_HOME="$out/state" FAKE_STDIN_LOG="$out/stdin" FAKE_CWD_LOG="$out/cwd" FAKE_ARGS_LOG="$out/args"
run() { env PATH="$bin:$PATH" "$@"; }

printf 'function a() { return 1; }\n' > "$tmp/ok.php"
printf 'DB_PASSWORD=supersecreta\n' > "$tmp/vars.txt"
printf 'x\n' > "$tmp/.env"
head -c 110000 /dev/zero | tr '\0' 'a' > "$tmp/big.txt"
printf 'x\n' > "$out/fuera.txt"

check "dry-run normal"                      0 run "$tool" --dry-run -q x "$tmp/ok.php"
check ".env rechazado (filtro compartido)"  3 run "$tool" --dry-run -q x "$tmp/.env"
check "secreto en contenido rechazado"      3 run "$tool" --dry-run -q x "$tmp/vars.txt"
check "secreto en la pregunta rechazado"    3 run "$tool" --dry-run -q "ver ghp_$(printf 'A%.0s' {1..36})" "$tmp/ok.php"
check "fuera del repositorio rechazado"     3 run "$tool" --dry-run -q x "$out/fuera.txt"
check "tamaño por encima de 100 KB"         3 run "$tool" --dry-run -q x "$tmp/big.txt"
check "llamada normal"                      0 env FAKE_REMAINING=100 PATH="$bin:$PATH" "$tool" -q "pregunta" "$tmp/ok.php"
total=$((total+1)); if grep -q "function a()" "$out/stdin" && ! grep -q "ruta-absoluta-no" "$out/stdin" && [ "$(cat "$out/cwd")" != "$(pwd)" ] && grep -qx -- "--available-tools" "$out/args" && grep -qx -- "--no-custom-instructions" "$out/args"; then echo "ok   material por stdin, sin herramientas y en directorio vacío"; else echo "FAIL material por stdin, sin herramientas y en directorio vacío"; fail=$((fail+1)); fi
check "cuota igual a la reserva: se niega"  6 env FAKE_REMAINING=50 PATH="$bin:$PATH" "$tool" -q x "$tmp/ok.php"
check "reserva configurable"                0 env FAKE_REMAINING=50 PATH="$bin:$PATH" "$tool" --reserve 10 -q x "$tmp/ok.php"
check "cuota desconocida: se niega"         6 env FAKE_REMAINING=error PATH="$bin:$PATH" "$tool" -q x "$tmp/ok.php"
check "reserva negativa rechazada"         2 env FAKE_REMAINING=100 PATH="$bin:$PATH" "$tool" --reserve -1 -q x "$tmp/ok.php"
check "reserva negativa por entorno"         2 env COPILOT_ASK_RESERVE=-5 FAKE_REMAINING=100 PATH="$bin:$PATH" "$tool" -q x "$tmp/ok.php"
# Dos llamadas a la vez: la segunda no empieza hasta que acaba la primera (candado).
total=$((total+1))
export XDG_STATE_HOME="$out/state"
( env FAKE_COPILOT=slow FAKE_REMAINING=100 PATH="$bin:$PATH" "$tool" -q x "$tmp/ok.php" >/dev/null 2>&1 ) &
sleep 0.5
t0=$(date +%s%N); env FAKE_REMAINING=100 PATH="$bin:$PATH" "$tool" -q x "$tmp/ok.php" >/dev/null 2>&1; t1=$(date +%s%N); wait
if [ $(( (t1-t0)/1000000 )) -ge 1000 ]; then echo "ok   llamadas simultáneas serializadas"; else echo "FAIL llamadas simultáneas serializadas ($(( (t1-t0)/1000000 )) ms)"; fail=$((fail+1)); fi
check "respuesta vacía: código 5"           5 env FAKE_COPILOT=empty PATH="$bin:$PATH" "$tool" -q x "$tmp/ok.php"
check "sin sesión: código 4"                4 env FAKE_COPILOT=auth PATH="$bin:$PATH" "$tool" -q x "$tmp/ok.php"
check "fallo de Copilot: código 5"          5 env FAKE_COPILOT=boom PATH="$bin:$PATH" "$tool" -q x "$tmp/ok.php"
check "sin copilot instalado: código 4"     4 env PATH="/usr/bin:/bin" /usr/bin/python3 "$tool" -q x "$tmp/ok.php"
echo "$((total-fail))/$total casos correctos"
[ "$fail" = 0 ]
