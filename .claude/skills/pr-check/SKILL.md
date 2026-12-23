---
name: pr-check
description: Lista de comprobación previa a abrir un PR (rama, commits, suite completa, linters, documentación, ficheros sensibles). Úsala SIEMPRE justo antes de `gh pr create`, con el trabajo commiteado (la sesión orquestadora, o `janitor` al crear el PR), y cuando se pregunte si algo está listo para PR.
---

# Comprobación previa al PR

Las reglas viven en `CLAUDE.md` (`§3` cuándo se ejecuta la suite, `§4` Git, `§6` documentación, `§10` definición de terminado): esta skill las ordena en una pasada y **no las sustituye**. Si algo aquí contradice a `CLAUDE.md`, manda `CLAUDE.md`.

Argumento opcional: el alcance del PR (`api`, `web`, `docs`); si no se da, se deduce del diff.

## 1. Rama y estado

1. `git branch --show-current`: **no** `develop`, `staging` ni `main`; nombre `feature/REQ-XXX-…`, `fix/…`, `chore/…` o `docs/…`.
2. `git status --short`: sin cambios sin commitear. Si los hay, para y dilo.
3. `git fetch -q && git log --oneline origin/develop..HEAD`: lista de commits del PR.
4. **La base del PR es siempre `develop`.** La única excepción es el arreglo urgente de `ADR-080 §4.4` (rama `fix/…` desde `staging`, PR a `staging` con *merge commit*, y después PR `staging` → `develop`); ahí `git log` se compara contra `origin/staging` y el PR no se mezcla con `espera-ci`. Nunca se abre un PR de trabajo a `main`.

## 2. Commits y ficheros

1. Cada commit sigue `tipo(ámbito): descripción [REQ-XXX-NNN]` y cita un REQ o un issue.
2. El último commit del lote lleva `Verificado: X/X …` con alcance `(suite completa)` o `(ficheros afectados: …)`, con el número real.
3. `git diff --name-only origin/develop...HEAD`: ninguno de estos: `.env*`, claves o certificados (`*.pem`, `*.key`), volcados o copias de base de datos, `node_modules/`, `vendor/`, logs, ficheros con datos reales de alumnos, familias o personal. Si hay, **para y avisa** (`CLAUDE.md §4`).
4. Revisa `.gitignore` por si falta algo de lo que este PR genera.

## 3. Verificación (delegar en `verificador`, Haiku)

**Quién la ejecuta.** La sesión principal no ejecuta la suite: lanza el agente `verificador` y pega su resultado literal. **Un subagente (p. ej. `janitor`) no puede lanzar subagentes** (`CLAUDE.md §2`) ni debe ejecutar la suite: comprueba que el último commit del lote lleva `Verificado: X/X … (suite completa)` (o `(ficheros afectados: …)` si el diff es solo de esos ficheros) y que ese alcance cubre el diff; si falta o no lo cubre, marca ❌ «sin verificar» y devuelve el encargo a la sesión orquestadora, que lanza `verificador`. Alcance según el diff:

| El diff toca | Se ejecuta |
|---|---|
| `apps/api` | `podman exec -w /var/www/html plataforma-api composer test` (**suite completa, una vez**; `CLAUDE.md §3`), `composer lint`, `composer analyse` |
| `apps/web` | `npm run lint`, `npm run lint:i18n`, `npx vue-tsc -b`, `npm test` |
| Un flujo de usuario de extremo a extremo | además, el E2E real (`npm run test:e2e:real[:prl\|:alum]`), que lanza la sesión con la skill `espera-e2e` |
| Solo `docs/`, `*.md`, `.claude/` | nada de lo anterior; basta la sección 4 |

Reglas: antes de la suite, `podman start plataforma-api`; nunca dos `composer test` a la vez, ni con revisores ejecutando Pest. Un resultado parcial **no** se declara verde. Si no se ejecutó algo, el PR lo dice.

## 4. Documentación y estado

1. Changelog: un fichero por paso en `docs/pendiente/changelog/` (`CLAUDE.md §3` y `§6.7`, `ADR-098`). Salvo en un PR de consolidación, el diff **no** toca `CHANGELOG.md`, `memory.md` ni `docs/metricas-agentes.md`.
2. Documentación del módulo en `docs/modulos/REQ-XXX/` al día; si hay endpoints, OpenAPI.
3. Textos visibles en los cuatro idiomas (`INV-009`); `lint:i18n` limpio. Si se tradujeron textos legales, el PR lleva la sección «Textos legales traducidos» (`ADR-097`).
4. Nota del paso en `docs/pendiente/memoria/`: actualizada **en la última rama del paso, antes de mezclar**, no en un PR aparte. Solo se **comprueba**: `janitor` no la escribe ni edita `memory.md` (ni `CLAUDE.md`, `docs/adr/` ni `PLAN-IMPLEMENTACION.md`); si falta, ❌ y lo hace la sesión.
5. Revisiones del paso hechas según la skill `ahorro-de-cuota`, puntos 3 y 8 (`revision-con-codex`; `doc-precheck` antes de `doc-reviewer`).

## 5. Resultado

Devuelve una tabla corta `✅ / ❌ / ⏭ no aplica` por sección, con el motivo de cada ❌. **Si hay algún ❌, no abras el PR** salvo orden expresa del usuario.

Si todo está en verde, redacta el cuerpo del PR con: qué cambia, **qué se verificó (comando y resultado) y qué no**, issues enlazados y, al final, las líneas de atribución que pida el sistema. Después, `gh pr create --base develop`, y para esperar el CI y mezclar: skill `espera-ci`.
