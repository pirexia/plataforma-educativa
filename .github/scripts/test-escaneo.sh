#!/usr/bin/env bash
# Prueba de los controles de escaneo de ADR-090 (anexo §5.1): demuestra que FALLAN cuando deben.
# Necesita `docker` (o CONTAINER_CLI), `trivy` en el PATH (descarga su base de datos) y `jq`.
# Uso, desde cualquier sitio: .github/scripts/test-escaneo.sh      Sale con código distinto de 0 si algún caso falla.
set -u
dir="$(cd "$(dirname "$0")" && pwd)"
raiz="$(cd "$dir/../.." && pwd)"
cd "$raiz" || exit 1
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

config=".github/trivy/bloqueo-imagen.yaml"
fail=0
total=0
ok() { total=$((total + 1)); echo "ok    $1"; }
ko() { total=$((total + 1)); fail=$((fail + 1)); echo "FALLA $1"; [ -s "$tmp/salida" ] && sed 's/^/      | /' "$tmp/salida" | tail -n 25; }

espera() { # <código esperado> <texto que debe salir o ''> <descripción> <orden...>
  local codigo="$1" texto="$2" desc="$3" real
  shift 3
  "$@" >"$tmp/salida" 2>&1
  real=$?
  if [ "$real" -eq "$codigo" ] && { [ -z "$texto" ] || grep -qF -- "$texto" "$tmp/salida"; }; then
    ok "$desc"
  else
    ko "$desc (código $real, esperado $codigo${texto:+, texto '$texto'})"
  fi
}

echo "== Control de imagen (la misma configuración que usan los flujos)"
for v in critico solo-libc limpia; do
  "$dir/imagen-de-prueba.sh" "$v" "local/escaneo-prueba:$v" || { echo "No se pudo construir la imagen $v"; exit 1; }
done

bloqueo() { trivy image --config "$config" --skip-version-check --disable-telemetry "$@"; }

espera 0 '' 'imagen limpia: pasa' bloqueo local/escaneo-prueba:limpia
espera 1 'CVE-2021-44906' 'CRITICAL con arreglo: falla' bloqueo local/escaneo-prueba:critico
espera 0 '' 'linux-libc-dev con CRITICAL con arreglo: la política lo descarta' bloqueo local/escaneo-prueba:solo-libc
espera 1 'linux-libc-dev' 'la misma imagen sin la política: falla (es la política la que la descarta)' \
  bloqueo --ignore-policy "" local/escaneo-prueba:solo-libc

printf 'CVE-2021-44906 exp:2999-01-01\n' >"$tmp/vigente.trivyignore"
printf 'CVE-2021-44906 exp:2000-01-01\n' >"$tmp/caducada.trivyignore"
espera 0 '' 'exclusión vigente: pasa' bloqueo --ignorefile "$tmp/vigente.trivyignore" local/escaneo-prueba:critico
espera 1 'CVE-2021-44906' 'exclusión caducada: vuelve a marcarse y falla' \
  bloqueo --ignorefile "$tmp/caducada.trivyignore" local/escaneo-prueba:critico
espera 1 'CVE-2021-44906' 'escaneo programado de postgres (su fichero de exclusiones): el CRITICAL simulado falla' \
  bloqueo --ignorefile .github/trivy/postgres.trivyignore local/escaneo-prueba:critico

echo "== Exclusiones versionadas: toda entrada lleva caducidad"
if grep -hvE '^\s*(#|$)' .trivyignore .github/trivy/*.trivyignore | grep -vqE '^\S+ exp:[0-9]{4}-[0-9]{2}-[0-9]{2}\s*$'; then
  : >"$tmp/salida"; ko 'hay una exclusión sin exp:AAAA-MM-DD'
else
  ok 'todas las exclusiones tienen exp:'
fi

echo "== Los flujos usan este control"
for f in .github/workflows/build-images.yml .github/workflows/escaneo-desplegado.yml; do
  espera 0 '' "$f usa $config" grep -q "trivy-config: $config" "$f"
done
: >"$tmp/salida"
if grep -rhE 'uses:\s*aquasecurity/' .github/workflows | tee "$tmp/salida" | grep -vqE '@[0-9a-f]{40}(\s|$)'; then
  ko 'alguna acción de aquasecurity no está fijada por SHA'
else
  ok 'las acciones de aquasecurity están fijadas por SHA'
fi

echo "== PHP_VERSION"
cat >"$tmp/cli" <<'CLI'
#!/usr/bin/env bash
printf '%s' "${PHP_DE_LA_IMAGEN:-8.4.20}"
CLI
chmod +x "$tmp/cli"
php() { CONTAINER_CLI="$tmp/cli" "$dir/comprobar-php.sh" --imagen prueba --modo "$1"; }

# Máximo de 90 días (anexo §1.2): una fecha lejana anularía la caducidad.
limite="$(date -u -d '+90 days' +%F)"
lejanas="$(grep -hvE '^\s*(#|$)' .trivyignore .github/trivy/*.trivyignore | sed -nE 's/.*exp:([0-9-]{10}).*/\1/p' | awk -v l="$limite" '$0 > l')"
if [ -n "$lejanas" ]; then
  : >"$tmp/salida"; ko "hay exclusiones que caducan después del $limite"
else
  ok 'ninguna exclusión caduca a más de 90 días'
fi

hace() { date -u -d "$1 days ago" '+%d %b %Y'; }
PHP_ULTIMA=8.4.999 PHP_ULTIMA_FECHA="$(hace 30)" espera 1 'va por detrás de 8.4.999' 'última forzada por encima, >7 días: falla' php fallo
PHP_ULTIMA=8.4.999 PHP_ULTIMA_FECHA="$(hace 30)" espera 0 '::warning::' 'en PR solo avisa' php aviso
PHP_ULTIMA=8.4.999 PHP_ULTIMA_FECHA="$(hace 3)" espera 0 '::warning::' 'publicada hace 3 días: avisa' php fallo
PHP_ULTIMA=8.4.20 PHP_ULTIMA_FECHA="$(hace 30)" espera 0 'al día' 'al día: pasa' php fallo
printf '{"version":"8.4.999","date":"01 Jan 2020"}\n' >"$tmp/php.json"
PHP_URL="file://$tmp/php.json" espera 1 '8.4.999' 'respuesta JSON de php.net leída: falla' php fallo
PHP_URL="file://$tmp/no-existe" espera 0 '::warning::' 'php.net no responde: aviso, no fallo' php fallo
printf '<html>error</html>\n' >"$tmp/html"
PHP_URL="file://$tmp/html" espera 0 '::warning::' 'respuesta ilegible: aviso, no fallo' php fallo
PHP_DE_LA_IMAGEN='' CONTAINER_CLI=false espera 1 '' 'no se puede ejecutar la imagen: falla' "$dir/comprobar-php.sh" --imagen x --modo fallo

echo "== Plan del escaneo programado"
a="$(printf 'a%.0s' {1..40})"
b="$(printf 'b%.0s' {1..40})"
plan() { STAGING_SHA="$1" MAIN_SHA="$2" HAY_ETIQUETA="$3" STAGING_DIR="${4:-$raiz}" MAIN_DIR="${5:-$raiz}" PREFIJO=ghcr.io/x "$dir/planificar-escaneo.sh"; }
de() { plan "$@" | sed -n 's/^imagenes=//p' | jq -r '.[] | "\(.id) \(.imagen) \(.obligatoria) \(.ignorefile)"'; }
espera 0 'main-api ghcr.io/x/plataforma-api:sha-bbbbbbb false' 'sin etiqueta v*: main solo avisa' de "$a" "$b" 0
espera 0 'main-api ghcr.io/x/plataforma-api:sha-bbbbbbb true' 'con etiqueta v*: main es obligatoria' de "$a" "$b" 1
espera 0 'staging-web ghcr.io/x/plataforma-web:sha-aaaaaaa true' 'staging siempre obligatoria' de "$a" "$b" 0
pg="$(sed -n 's/^Image=//p' "$raiz/infra/quadlet/postgres.container")"
espera 0 "postgres $pg true .github/trivy/postgres.trivyignore" 'postgres con su fichero de exclusiones' de "$a" "$b" 0
espera 0 'staging-backoffice ghcr.io/x/plataforma-backoffice:sha-aaaaaaa true' 'backoffice de staging, obligatorio' de "$a" "$b" 0
espera 0 'main-backoffice ghcr.io/x/plataforma-backoffice:sha-bbbbbbb false' 'backoffice de main sin etiqueta v*: solo avisa' de "$a" "$b" 0
# Un commit anterior al backoffice (sin su Containerfile) no publicó imagen: no se planifica y el resto sí.
mkdir -p "$tmp/viejo/infra/quadlet"
cp infra/quadlet/postgres.container infra/quadlet/redis.container infra/quadlet/mailpit.container "$tmp/viejo/infra/quadlet/"
cp infra/install-lib.sh "$tmp/viejo/infra/"
sin_bo() { local s; s="$(de "$@")" || return 1; printf '%s\n' "$s"; ! grep -q "^$SIN-backoffice " <<<"$s"; }
SIN=staging espera 0 'staging-web ' 'staging anterior al backoffice: sin su imagen' sin_bo "$a" "$b" 1 "$tmp/viejo"
SIN=main espera 0 'main-web ' 'main anterior al backoffice: sin su imagen' sin_bo "$a" "$b" 1 "$raiz" "$tmp/viejo"
espera 0 'staging-pdf ghcr.io/x/plataforma-pdf:sha-aaaaaaa true' 'servicio de PDF de staging, obligatorio' de "$a" "$b" 0
espera 0 'main-pdf ghcr.io/x/plataforma-pdf:sha-bbbbbbb false' 'servicio de PDF de main sin etiqueta v*: solo avisa' de "$a" "$b" 0
sin_pdf() { local s; s="$(de "$@")" || return 1; printf '%s\n' "$s"; ! grep -q "^$SIN-pdf " <<<"$s"; }
SIN=staging espera 0 'staging-web ' 'staging anterior al servicio de PDF: sin su imagen' sin_pdf "$a" "$b" 1 "$tmp/viejo"
SIN=main espera 0 'main-web ' 'main anterior al servicio de PDF: sin su imagen' sin_pdf "$a" "$b" 1 "$raiz" "$tmp/viejo"
espera 1 'checkout de main' 'sin checkout de main: falla' plan "$a" "$b" 1 "$raiz" "$tmp/no-existe"
for t in redis traefik mailpit; do espera 0 "$t docker.io/" "incluye la imagen de $t" de "$a" "$b" 0; done
espera 1 'staging' 'sin commit de staging: falla' plan "" "$b" 0
espera 1 'main' 'con etiqueta y sin commit de main: falla' plan "$a" "" 1
espera 1 '' 'si no encuentra las imágenes de terceros: falla' plan "$a" "$b" 0 "$tmp"
SIMULAR=true espera 0 'simulada local/escaneo-prueba:critico true' 'simulación a mano: añade la imagen con CRITICAL' de "$a" "$b" 0

echo "== Gate de CI en verde antes de publicar versión"
run() { printf '{"status":"%s","conclusion":"%s","details_url":"https://github.com/o/r/actions/runs/%s/job/1"}' "$1" "$2" "$3"; }
gate() { printf '[%s]' "$1" | "$dir/evaluar-checks.sh" "${@:2}"; }
verde="$(run completed success 1)"
espera 0 'CI en verde' 'todo en verde: pasa' gate "$verde"
espera 1 'fallidos: 1' 'un check fallido: no pasa' gate "$verde,$(run completed failure 2)"
espera 0 'CI en verde' 'el fallo del escaneo programado excluido: pasa' gate "$verde,$(run completed failure 2)" --excluir-run 2
espera 1 'fallidos: 1' 'excluir la ejecución 2 no excluye la 22' gate "$verde,$(run completed failure 22)" --excluir-run 2
espera 1 'pendientes: 1' 'un check pendiente: no pasa' gate "$verde,$(run in_progress null 3)"
espera 1 'No hay check runs' 'solo checks excluidos: no pasa' gate "$verde" --excluir-run 1

echo "$((total - fail))/$total casos correctos"
[ "$fail" -eq 0 ] || exit 1
