# ADR-096 · Código de interfaz compartido entre `apps/web` y `apps/backoffice`: copia sincronizada y verificada en el CI

**Estado**: **ACEPTADA** (2026-12-22, el usuario: opción A, «copia verificada en CI», con los colores neutros del punto 6 de §Decisión). Redactado por `architect`; confirma y concreta la opción A de `OPEN-BO-UI-01` aprobada el 2026-12-14.
**Fecha**: 2026-12-22
**Resuelve**: `OPEN-BO-UI-01` (`docs/modulos/REQ-BO/interfaz.md §8`) y la decisión que `ADR-052 §5` aplazó a «ADR propio al abrir la SPA del backoffice».
**Se apoya en**: `ADR-023`, `ADR-046 §4.1` (SPA propia, sin *bundle* común), `ADR-052`, `ADR-054`, `ADR-064`, `ADR-090`. No sustituye a ninguno.
**Afecta a**: `1.6f-a`..`1.6f-d`, `renovate.json`, `ci-web.yml` o el flujo de CI del backoffice.

## Contexto

`ADR-046` prohíbe compartir *bundle*, no dice nada del código fuente. `apps/backoffice` necesita los componentes base, la tabla de datos y los tokens de `apps/web`. Comprobado en el código el 2026-12-22 (sin contar tests):

| Pieza | Tamaño | Dependencias internas |
|---|---|---|
| `src/components/ui/` | 15 componentes, 86 ficheros, 1.951 líneas | Solo `@/lib/utils` y entre sí |
| `src/design-system/` y `src/style.css` | `tokens.css`, color, modo de color, paleta de marca; `style.css` lleva el mapeo `@theme inline` | Ninguna fuera de sí misma (frontera probada por test, `ADR-052 §5`) |
| `src/data-table/` | 20 ficheros, 3.702 líneas | **`@/i18n`, `@/api/client` (`ApiError`), `@/layouts/errorState`, `Empty/Error/LoadingState.vue`** y `vue-router`; claves `dataTable.*` y `shell.states.*` |

Dos consecuencias:

- Los componentes y los tokens se podrían extraer a un paquete moviendo ficheros. **`data-table` no**: usa piezas de la aplicación que en el backoffice son distintas (el cliente HTTP y el catálogo de textos). Con una copia, el alias `@/` las resuelve en cada aplicación sin tocar una línea.
- No hay `package.json` raíz. Cada aplicación tiene su `package-lock.json`, y `compose.yaml` monta solo `./apps/web` en el contenedor de desarrollo.

## Opciones consideradas

| | **A** · Copia con control de deriva | **B** · Paquete `packages/ui` con *workspaces* | **C** · Copia sin control |
|---|---|---|---|
| Coste inicial | Un guion pequeño y un paso de CI | *Lockfile* único en la raíz; cambian `Containerfile`, `compose.yaml`, los 4 jobs de `ci-web.yml`, `ci-e2e-real.yml` y Renovate; `data-table` se refactoriza para recibir por inyección el cliente, los textos y los estados | Ninguno |
| A 3 años | Cada cambio en una pieza compartida lleva su copia en el mismo PR (automática) | El mejor: una sola fuente | Las copias divergen sin aviso, también en correcciones de seguridad y accesibilidad |
| Invariantes | Sin impacto | Sin impacto | Riesgo en `INV-009` y WCAG por correcciones no propagadas |
| Reversibilidad | Alta: la lista de rutas copiadas es la lista de lo que se movería a B | Media: deshacer *workspaces* vuelve a tocar CI, imágenes y desarrollo | Alta, pero con divergencias que conciliar |

## Decisión

**Opción A**, con un control que **falla**, no que avisa.

1. **Fuente única: `apps/web`.** Las copias de `apps/backoffice` no se editan a mano. Un cambio se hace en `apps/web` y se propaga en el mismo PR.
2. **Lista cerrada de rutas**, con la misma ruta relativa en ambas aplicaciones y contenido **idéntico byte a byte**, sin los `*.spec.ts`:
   - `src/components/ui/`, `src/data-table/`, `src/design-system/`
   - `src/style.css`, `src/lib/utils.ts`
   - `src/layouts/errorState.ts` y `src/layouts/components/{Empty,Error,Loading}State.vue`
   - `components.json` y `.prettierrc.json`
3. **Lo que no se copia** y el backoffice escribe propio, con la misma forma: `@/api/client` (exporta `ApiError` con `status`, `body` y `headers`) y `@/i18n` (exporta `i18n` y `useT`). `vue-tsc` detecta un contrato incompatible.
4. **Un guion sin dependencias**, `apps/backoffice/scripts/sync-ui.mjs`, con dos modos: sin argumentos copia; con `--check` falla y lista las diferencias. `--check` comprueba:
   - ficheros distintos, ausentes o sobrantes;
   - los bloques de textos `dataTable` y `shell.states`, iguales en los cuatro idiomas (los copia también el modo normal);
   - el mismo rango de versión en `package.json` para las dependencias que usan esas rutas, y los mismos `overrides`;
   - si no encuentra el origen, **falla**; nunca se salta.
5. **Excepciones**: lista en el propio guion, vacía al nacer. Cada una lleva motivo y el SHA-256 del origen en el momento de divergir. Si el origen cambia, el control falla hasta que alguien revise la excepción.
6. **Aspecto**: neutros de `ADR-052`, sin marca de centro ni acento de plataforma (pregunta que dejó abierta `ADR-052 §5`). `theme/brandPalette.ts` se copia, pero no se invoca.

## Motivo

- B solo gana de verdad en mantenimiento, y el control de A cubre su riesgo principal (la deriva silenciosa). Su coste cae sobre `apps/web`, que ya funciona, y justo antes de un paso crítico de seguridad.
- Con dos consumidores y una sola persona, la duplicación cuesta ejecutar un guion. No justifica rehacer el monorepo.
- A no cierra B: se puede migrar después sin perder nada.

**Cuándo se reabre**: con un tercer consumidor de estos componentes o con más de tres excepciones vivas a la vez. Entonces, B con un ADR nuevo.

## Consecuencias

- Unas 6.000 líneas duplicadas en el repositorio y diffs dobles al tocar una pieza compartida. En la revisión basta con mirar `apps/web`: el control garantiza que la copia es igual.
- **Un cambio en `apps/web` puede romper el backoffice**, y debe verse en ese PR. El CI del backoffice (control, lint, tipos, tests, *build*) corre en todos los PR, **sin filtro de rutas**.
- **El control solo bloquea si es un check requerido.** Va dentro de un job de lint requerido, como `lint:i18n`. Si el backoffice estrena jobs, el propietario los marca como requeridos en GitHub.
- Los tests de esas piezas se quedan en `apps/web`. El backoffice tiene los suyos de arquitectura (`CA-BOUI-002`, y que solo `data-table` importe TanStack) y sus E2E.
- `CA-BOUI-002` prohíbe **importar** de `apps/web`. El guion lee esos ficheros como datos y no la incumple.
- **Renovate**: `apps/web/**` y `apps/backoffice/**` van en la misma regla de grupo. Con PR separados, la igualdad de versiones del punto 4 los dejaría en rojo.
- **Trivy**: el escaneo de ficheros ya recorre todo el repositorio y verá el segundo *lockfile*. La imagen nueva hay que añadirla a `build-images.yml` (construcción y purga) y al escaneo de imágenes de `ADR-090`. Es igual en las tres opciones.
- **CSP**: el `Select` copiado usa `SelectViewport` de `reka-ui`, que inserta un elemento `<style>` en línea (comprobado en el paquete 2.11.0, no en navegador). Choca con `style-src 'self'` y `CA-BOUI-003` de la especificación. Se resuelve en `1.6f-a` con el *hash* de ese estilo en la CSP o prescindiendo de `Select`, nunca con `'unsafe-inline'`. Ocurre en las tres opciones.
- La imagen del backoffice no necesita nada de `apps/web`: las copias están en Git.

## Verificación (entrega `1.6f-a`)

| Se rompe a propósito | Debe ocurrir |
|---|---|
| Cambiar una línea de `apps/web/src/components/ui/button/Button.vue` sin sincronizar | `--check` falla y nombra el fichero |
| Editar, borrar o añadir un fichero en la copia | Falla |
| Quitar una clave `dataTable.*` del `de.json` del backoffice | Falla |
| Subir `reka-ui` solo en una aplicación | Falla |
| Cambiar el origen de una excepción registrada | Falla hasta revisarla |
| Ejecutar `--check` sin `apps/web` presente | Falla, no se salta |

## Alternativas descartadas y por qué

- **B, ahora**: coste alto sobre código estable para dos consumidores; `data-table` exige además un refactor. Queda como evolución.
- **B sin *workspaces*** (dependencia `file:` o alias de Vite a una carpeta común): evita el *lockfile* único, pero sigue obligando a cambiar los montajes y la resolución de dependencias, y a refactorizar `data-table`.
- **Importar directamente de `apps/web`**: lo prohíbe la especificación aprobada y ata el backoffice a los cambios internos de la SPA de los centros.
- **C**: nadie se entera de que una corrección no llegó al backoffice.
- **Regenerar con la CLI de shadcn-vue**: los componentes de `apps/web` tienen cambios propios (`ADR-052 §3.3`, `ADR-064`), y la CLI no cubre `data-table` ni los tokens.
