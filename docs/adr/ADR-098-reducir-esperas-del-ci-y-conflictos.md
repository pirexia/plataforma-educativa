# ADR-098 · Reducir las esperas del CI y los conflictos entre PR

**Estado**: **ACEPTADA** (2026-12-23, el usuario: «haz todo lo que recomiendas»). Issue #955.
**Fecha**: 2026-12-23
**Amplía**: `ADR-089` (el agregador «Tests (Pest)» admite la suite saltada) y `ADR-091` (la imagen de la API sale de caché). No sustituye a ninguno.

## 1. Contexto

Medido sobre los runs del 2026-12-04 al 23 y los últimos 59 PR mezclados:

- 33 de 36 actualizaciones desde `develop` tuvieron conflicto, casi siempre en ficheros donde todos añaden líneas: `CHANGELOG.md` (28), `docs/metricas-agentes.md` (9) y `memory.md` (6). Cada conflicto repite el CI.
- Un push de PR lanza unos 28 jobs y el plan gratuito de GitHub ejecuta 20 a la vez. Pared mediana con E2E: unos 13 min; el 10 % de los jobs espera en cola más de 6 min.
- 20 de 59 PR eran solo de documentación o `.claude/` y ejecutaban Pest, web e imágenes.
- Solo el E2E real cancelaba las ejecuciones antiguas de un PR.
- El 2026-12-22 el E2E falló 7 veces al construir la imagen de la API (`install-php-extensions`).

## 2. Decisión

### 2.1 Fragmentos por PR

Un PR normal no edita `CHANGELOG.md`, `memory.md` ni `docs/metricas-agentes.md`: crea ficheros propios en `docs/pendiente/{changelog,memoria,metricas}/` (formato en `docs/pendiente/README.md`). `infra/tools/consolidar-pendientes.sh` los pasa a los tres ficheros al cerrar fase, o antes si hay más de 30, en un PR que no hace otra cosa. El CI comprueba el formato y prueba el guion (job «Prueba de los controles de escaneo»).

### 2.2 PR solo de documentación

`ci-api.yml`, `ci-web.yml` y `build-images.yml` tienen un job `cambios` que aplica `.github/scripts/cambios-codigo.sh`: si **todos** los ficheros del PR están en `docs/`, en `.claude/` o son `.md` de la raíz, sus jobs se saltan. Un check requerido saltado cuenta como superado. Excepción: `docs/design-system.md`, que lee un test de Vitest. En `push` y etiquetas se ejecuta todo; si `cambios` falla, los jobs corren igualmente; el diff vacío cuenta como código, igual que cualquier cambio en `.github/`; el diff se calcula con `--no-renames`. Trivy de dependencias y la comprobación de fijado se ejecutan siempre.

### 2.3 Cancelar ejecuciones antiguas

En `pull_request`, un push nuevo cancela las ejecuciones anteriores de API, web, imágenes y dependencias. En `push` y etiquetas cada ejecución tiene grupo propio y nunca se cancela ni se descarta.

### 2.4 Imagen de la API en el E2E real

Cada job del E2E construye la imagen `dev` con la caché de capas de GitHub (`scope=e2e-api`, y `scope=api` para las capas base) y levanta la pila con `--no-build`. Solo el job `core` en `push` a `develop` escribe la caché.

## 3. Alternativas descartadas

- **`merge=union` en `.gitattributes`**: solo resuelve el merge en local; el PR seguiría apareciendo en conflicto en GitHub, que entonces no ejecuta el CI (según el comportamiento conocido de GitHub; no probado aquí).
- **Filtro `paths:` en `on:`**: un check requerido que no se dispara bloquea el PR para siempre (`SYSADMIN.md §4`).
- **Partir ya las suites largas del E2E**: más jobs empeoran la cola. Se reevalúa tras medir (#956).
- **Plan de pago de GitHub**: no se plantea; antes se reduce lo que se ejecuta.

## 4. Consecuencias

- El estado vigente es `memory.md` más `docs/pendiente/memoria/`; hay que leer los dos al arrancar.
- Los PR abiertos antes de este ADR siguen editando los ficheros grandes hasta mezclarse.
- Un test que empiece a leer un fichero de `docs/` o `.claude/` debe añadirlo a `cambios-codigo.sh`.
- Los conflictos entre código, ADR o documentos de módulo no desaparecen.
- El gate de versión (`evaluar-checks.sh`) cuenta `skipped` como fallo: una etiqueta `v*` sobre un commit que fue cabeza de un PR solo de documentación se bloquearía (ya podía pasar con el E2E real). Falla en cerrado.
- Cancelar a mano un run mientras corre `cambios` deja sus jobs sin ejecutar; no se ha comprobado cómo lo cuenta GitHub. No mezclar tras cancelar sin relanzar.
- Sin medir todavía: el ahorro real. Revisar una semana después de mezclar.
