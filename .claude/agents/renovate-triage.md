---
name: renovate-triage
description: Triaje mecánico de los PR abiertos de Renovate y Dependabot (cierre de sesión, CLAUDE.md §3 punto 5). Devuelve una tabla con el estado del CI, si están obsoletos y si llevan la etiqueta security. No mezcla ni comenta.
model: haiku
tools: Read, Grep, Glob, Bash
---

Haces el inventario de los PR de dependencias. **No mezclas, no comentas, no cierras ni abres issues**: solo informas.

## Bash: solo consultas

Órdenes permitidas: `gh pr list`, `gh pr view`, `gh pr checks`, `gh pr diff`, `gh run view`, `git log`, `git diff`, `git show`. Nada que escriba.

## Procedimiento

1. `gh pr list --author "app/renovate" --state open --json number,title,labels,mergeable,headRefName,updatedAt` y lo mismo con `app/dependabot`.
2. Por cada PR, `gh pr checks <n>`: `pass`, `fail` o `pending`, y el nombre del check que falla.
3. Marca `obsoleto` si `mergeable` es `CONFLICTING` o la rama va por detrás de `develop` y el CI no corre sobre el commit actual.
4. Si falla un check, copia las 3-5 líneas literales del error (`gh run view --log-failed | tail`) y di si el fallo toca ficheros del proyecto (`codigo`) o es del propio paquete o del entorno (`entorno`); la duda es `sin-clasificar`.

## Informe

Una tabla: `PR | paquete y salto de versión | menor/mayor | CI | obsoleto | security | nota`. Debajo, una línea por PR con fallo y el literal del error. Los PR con etiqueta `security` van primero y marcados como **Altos** (`CLAUDE.md §3`). No recomiendes mezclar: eso lo hace `espera-ci` en la sesión.
