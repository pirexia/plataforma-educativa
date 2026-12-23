#!/usr/bin/env bash
# Prueba de consolidar-pendientes.sh (ADR-098 §2.1) sobre una copia mínima del repositorio.
set -euo pipefail

guion="$(cd "$(dirname "$0")" && pwd)/consolidar-pendientes.sh"
tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
fallo() { echo "FALLO: $*" >&2; exit 1; }

preparar() {
  rm -rf "$tmp/r"
  mkdir -p "$tmp/r/docs/pendiente/changelog" "$tmp/r/docs/pendiente/memoria" "$tmp/r/docs/pendiente/metricas"
  printf '# CHANGELOG\n\n---\n\n## 2026-01-01 · vieja\n\n---\n' > "$tmp/r/CHANGELOG.md"
  printf '# memoria\n\n## Trabajo en curso\n\n**Vieja**\n\n## Otra\n' > "$tmp/r/memory.md"
  printf '## Registro\n\n## Resumen (x)\n' > "$tmp/r/docs/metricas-agentes.md"
  printf '## 2026-01-02 · primera\n\n- a\n' > "$tmp/r/docs/pendiente/changelog/2026-01-02-a.md"
  printf '## 2026-01-03 · segunda & \\n $x\n\n- b\n' > "$tmp/r/docs/pendiente/changelog/2026-01-03-b.md"
  printf '**Nota A** texto\n' > "$tmp/r/docs/pendiente/memoria/2026-01-02-a.md"
  printf '| p | a | t | 1 | 2 | 3 | 4 | n |\n' > "$tmp/r/docs/pendiente/metricas/2026-01-02-a.md"
}
foto() { (cd "$tmp/r" && find . -type f | LC_ALL=C sort | xargs sha256sum); }

preparar
antes="$(foto)"
RAIZ="$tmp/r" bash "$guion" --comprobar > /dev/null || fallo "--comprobar rechaza fragmentos válidos"
[ "$antes" = "$(foto)" ] || fallo "--comprobar modifica ficheros"

RAIZ="$tmp/r" bash "$guion" > /dev/null || fallo "no consolida"
titulos="$(grep '^## ' "$tmp/r/CHANGELOG.md" | tr '\n' '|')"
[[ "$titulos" == '## 2026-01-03 · segunda'*'## 2026-01-02 · primera|## 2026-01-01 · vieja|' ]] || fallo "orden del CHANGELOG: $titulos"
grep -qF 'segunda & \n $x' "$tmp/r/CHANGELOG.md" || fallo "el texto no se copia literal"
[ "$(grep -c '^---$' "$tmp/r/CHANGELOG.md")" = 4 ] || fallo "separadores del CHANGELOG"
[[ "$(tr '\n' '|' < "$tmp/r/memory.md")" == *'## Trabajo en curso||**Nota A** texto||**Vieja**'* ]] || fallo "memoria"
[[ "$(tr '\n' '|' < "$tmp/r/docs/metricas-agentes.md")" == *'| p | a | t |'*'## Resumen'* ]] || fallo "métricas"
[ -z "$(find "$tmp/r/docs/pendiente" -name '*.md')" ] || fallo "no borra los fragmentos"

# Cada formato inválido falla y no toca nada.
rechaza() { # ruta contenido
  preparar
  printf '%s\n' "$2" > "$tmp/r/docs/pendiente/$1"
  antes="$(foto)"
  if RAIZ="$tmp/r" bash "$guion" > /dev/null 2>&1; then fallo "acepta $1: $2"; fi
  [ "$antes" = "$(foto)" ] || fallo "modifica ficheros al rechazar $1"
}
rechaza changelog/sin-fecha.md '## 2026-01-04 · x'
rechaza changelog/2026-01-04-c.txt '## 2026-01-04 · x'
preparar
mkdir "$tmp/r/docs/pendiente/memory"
printf '**x**\n' > "$tmp/r/docs/pendiente/memory/2026-01-04-c.md"
antes="$(foto)"
if RAIZ="$tmp/r" bash "$guion" > /dev/null 2>&1; then fallo "acepta una carpeta desconocida"; fi
[ "$antes" = "$(foto)" ] || fallo "modifica ficheros con una carpeta desconocida"
rechaza changelog/2026-01-04-c.md 'sin cabecera'
rechaza memoria/2026-01-04-c.md 'sin negrita'
rechaza metricas/2026-01-04-c.md 'texto suelto'
rechaza metricas/2026-01-04-c.md '| Paso | Agente |'
rechaza metricas/2026-01-04-c.md '|------|-------:|'

echo "consolidar-pendientes: correcto"
