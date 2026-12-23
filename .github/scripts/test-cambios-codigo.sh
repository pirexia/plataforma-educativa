#!/usr/bin/env bash
# Prueba de cambios-codigo.sh (ADR-098 §2.2): demuestra que NO salta el CI cuando el cambio toca código.
set -euo pipefail
cd "$(dirname "$0")"

fallos=0
caso() {
  esperado="$1"
  shift
  if [ "$#" -eq 0 ]; then
    obtenido="$(printf '' | bash cambios-codigo.sh)"
  else
    obtenido="$(printf '%s\0' "$@" | bash cambios-codigo.sh)"
  fi
  if [ "$obtenido" != "$esperado" ]; then
    echo "FALLO: [$*] -> $obtenido (esperado $esperado)"
    fallos=$((fallos + 1))
  fi
}

caso false CHANGELOG.md
caso false memory.md CLAUDE.md docs/pendiente/changelog/x.md
caso false docs/adr/ADR-098-x.md .claude/skills/pr-check/SKILL.md .claude/hooks/require-skills.sh
caso false 'docs/con espacios/x y.md'
caso true
caso true docs/design-system.md
caso true apps/api/app/Modules/Core/X.php
caso true apps/web/README.md
caso true infra/lib/container-runtime.sh
caso true .github/workflows/ci-api.yml
caso true .github/scripts/cambios-codigo.sh
caso true compose.yaml
caso true renovate.json
caso true README.md apps/web/src/main.ts
caso false $'docs/nombre\ncon salto'
caso true $'apps/x\ndocs/y'

# Sin --no-renames, git solo lista el destino de un renombrado y mover código a docs/ saltaría el CI.
for flujo in ../workflows/ci-api.yml ../workflows/ci-web.yml ../workflows/build-images.yml ../workflows/ci-e2e-real.yml; do
  if grep -E 'git diff .*--name-only' "$flujo" | grep -qv -- '--no-renames'; then
    echo "FALLO: $flujo usa git diff --name-only sin --no-renames"
    fallos=$((fallos + 1))
  fi
  grep -qE 'git diff --no-renames --name-only' "$flujo" || { echo "FALLO: $flujo no calcula el diff"; fallos=$((fallos + 1)); }
done

[ "$fallos" -eq 0 ] || exit 1
echo "cambios-codigo: correcto"
