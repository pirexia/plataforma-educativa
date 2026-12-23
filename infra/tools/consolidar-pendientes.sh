#!/usr/bin/env bash
# Pasa los fragmentos de docs/pendiente/ a CHANGELOG.md, memory.md y docs/metricas-agentes.md y los borra (ADR-098 §2.1).
# `--comprobar` solo valida el formato. Si algo no cuadra, sale con error sin modificar ningún fichero.
# `RAIZ` cambia la raíz del repositorio (la usa la prueba).
set -euo pipefail

raiz="${RAIZ:-$(cd "$(dirname "$0")/../.." && pwd)}"
modo="${1:-consolidar}"
case "$modo" in consolidar | --comprobar) ;; *) echo "uso: $0 [--comprobar]" >&2; exit 2 ;; esac
cd "$raiz"

error() { echo "consolidar-pendientes: $*" >&2; exit 1; }

# Fragmentos de una carpeta, el más reciente primero (el nombre empieza por la fecha).
listar() { find "docs/pendiente/$1" -maxdepth 1 -type f -name '*.md' | LC_ALL=C sort -r; }

# Nada fuera de las tres carpetas: un fragmento mal colocado se perdería sin consolidar.
intrusos="$(find docs/pendiente -mindepth 1 ! -path docs/pendiente/README.md ! -path docs/pendiente/changelog \
  ! -path docs/pendiente/memoria ! -path docs/pendiente/metricas \
  ! -regex 'docs/pendiente/\(changelog\|memoria\|metricas\)/\([^/]*\.md\|\.gitkeep\)')"
[ -z "$intrusos" ] || error "ficheros fuera de sitio en docs/pendiente: $intrusos"

for carpeta in changelog memoria metricas; do
  [ -d "docs/pendiente/$carpeta" ] || error "falta docs/pendiente/$carpeta"
  while IFS= read -r f; do
    [ -n "$f" ] || continue
    [[ "$(basename "$f")" =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}-[a-z0-9-]+\.md$ ]] || error "$f: el nombre no es AAAA-MM-DD-paso.md"
    primera="$(head -n 1 "$f")"
    case "$carpeta" in
      changelog) [[ "$primera" =~ ^##\ [0-9]{4}-[0-9]{2}-[0-9]{2}\ · ]] || error "$f: debe empezar por «## AAAA-MM-DD · título»" ;;
      memoria) [[ "$primera" == '**'* ]] || error "$f: debe empezar por «**»" ;;
      metricas)
        [ -n "$primera" ] || error "$f: está vacío"
        if grep -qvE '^(\|.*\|[[:space:]]*)?$' "$f" || grep -qE '^\|[[:space:]]*(Paso[[:space:]]*\||:?-)' "$f"; then
          error "$f: solo admite filas de tabla, sin cabecera"
        fi
        ;;
    esac
  done < <(listar "$carpeta")
done

grep -qx -- '---' CHANGELOG.md || error "CHANGELOG.md no tiene el separador «---»"
grep -qx '## Trabajo en curso' memory.md || error "memory.md no tiene «## Trabajo en curso»"
grep -q '^## Resumen' docs/metricas-agentes.md || error "docs/metricas-agentes.md no tiene «## Resumen»"

[ "$modo" = "consolidar" ] || { echo "consolidar-pendientes: formato correcto"; exit 0; }

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT

: > "$tmp/changelog"
while IFS= read -r f; do
  [ -n "$f" ] || continue
  # $(…) quita las líneas en blanco finales; se normaliza a una entrada y su separador.
  printf '\n%s\n\n---\n' "$(cat "$f")" >> "$tmp/changelog"
done < <(listar changelog)

: > "$tmp/memoria"
while IFS= read -r f; do
  [ -n "$f" ] || continue
  printf '\n%s\n' "$(cat "$f")" >> "$tmp/memoria"
done < <(listar memoria)

: > "$tmp/metricas"
while IFS= read -r f; do
  [ -n "$f" ] || continue
  grep -E '^\|' "$f" >> "$tmp/metricas"
done < <(listar metricas)

# Inserta un fichero después (o antes) de la primera línea que cumple el patrón.
insertar() { # destino patrón fichero despues|antes
  awk -v patron="$2" -v bloque="$3" -v donde="$4" '
    function volcar(   linea) { while ((getline linea < bloque) > 0) print linea }
    !hecho && $0 ~ patron { hecho = 1; if (donde == "antes") { volcar(); print; next } print; volcar(); next }
    { print }
  ' "$1" > "$tmp/salida"
  cat "$tmp/salida" > "$1"
}

if [ -s "$tmp/changelog" ]; then insertar CHANGELOG.md '^---$' "$tmp/changelog" despues; fi
if [ -s "$tmp/memoria" ]; then insertar memory.md '^## Trabajo en curso$' "$tmp/memoria" despues; fi
if [ -s "$tmp/metricas" ]; then
  {
    printf '### Filas consolidadas el %s\n\n' "$(date +%F)"
    echo '| Paso | Agente | Tramo / pasada | Tokens | Llamadas | Min | Tok/llamada | Notas |'
    echo '|------|--------|----------------|-------:|---------:|----:|------------:|-------|'
    cat "$tmp/metricas"
    echo
  } > "$tmp/bloque"
  insertar docs/metricas-agentes.md '^## Resumen' "$tmp/bloque" antes
fi

# Solo se borra lo que se ha leído.
for carpeta in changelog memoria metricas; do
  while IFS= read -r f; do
    if [ -n "$f" ]; then rm -- "$f"; fi
  done < <(listar "$carpeta")
done
echo "consolidar-pendientes: hecho"
