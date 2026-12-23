#!/usr/bin/env bash
# Regla de rutas del job `cambios` de ci-api.yml, ci-web.yml y build-images.yml (ADR-098 §2.2).
# Lee de la entrada estándar nombres de fichero separados por NUL (`git diff --name-only -z`) y escribe `false` si TODOS son
# documentación o configuración de Claude (no los ejercita ningún test ni imagen) y `true` en cualquier otro caso, incluido el
# diff vacío: ante la duda se ejecuta el CI.
#
# Sin código: docs/**, .claude/** y los `.md` de la raíz. Excepción: docs/design-system.md, que lee un test de Vitest
# (apps/web/src/modules/auth/components/PublicAuthShell.spec.ts). Si un test empieza a leer otro fichero de docs/, va aquí.
set -euo pipefail

ficheros=0
codigo=false
while IFS= read -r -d '' fichero; do
  ficheros=$((ficheros + 1))
  case "$fichero" in
    docs/design-system.md) codigo=true ;;
    docs/* | .claude/*) ;;
    */*) codigo=true ;;
    *.md) ;;
    *) codigo=true ;;
  esac
done
if [ "$ficheros" -eq 0 ]; then codigo=true; fi
echo "$codigo"
