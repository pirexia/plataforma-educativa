---
name: asignacion-de-modelos
description: Qué modelo (Opus, Sonnet, Haiku) y qué agente usar para cada tarea del proyecto. Úsala siempre que vayas a delegar en un subagente, elegir o cambiar el modelo de un agente, crear un agente nuevo, o decidir si una tarea puede pasar a un modelo más barato.
---

# Asignación de modelos y agentes

Plan **Pro con límite de 5 horas**: el gasto de cuota es una restricción de diseño (`CLAUDE.md §2`, «Ahorro de cuota»). Esta skill es la fuente de la asignación; las definiciones de `.claude/agents/*.md` son la fuente de lo que cada agente *hace* y *no puede hacer*. Si una contradice a la otra, es un fallo de documentación: corrígelo en el mismo PR.

## Reglas que no dependen de esta skill (siguen también en `CLAUDE.md §2`)

1. **La sesión orquestadora es siempre Sonnet** (`.claude/settings.json`). Opus solo lo usan `architect` y `spec-writer` como agentes con su propio modelo; no se cambia el modelo de la sesión a Opus para orquestar. Al arrancar, comprueba el modelo activo: si no es Sonnet, `/model sonnet` antes de nada. Causa conocida de arrancar en Opus: `model` en `~/.claude/settings.json` y las sesiones iniciadas desde la app (Remote Control), que no leen `.claude/settings.json` del proyecto.
   Un subagente con nombre usa **el modelo de su definición**: al lanzarlo no se pasa `model` salvo orden explícita del usuario o la excepción de la regla 3 (sin cuota de Codex).
2. Los agentes declaran el modelo con alias (`haiku`, `sonnet`, `opus`), **nunca con un ID de versión**.
3. `security-reviewer`, `db-reviewer` y `doc-reviewer` corren en **Haiku** por decisión del usuario (2026-12-15; piloto vigilado en `docs/metricas-agentes.md`). **Codex sigue siendo la revisión independiente** (`ADR-069`) y no se sustituye. Si la calidad de sus hallazgos cae, vuelven a Sonnet.
   **Sin cuota de Codex, los tres revisores van en Sonnet** (norma del usuario, 2026-12-15): si Codex no está disponible (sin cuota, error o no se lanza), la sesión lanza `security-reviewer`, `db-reviewer` y `doc-reviewer` con `model: sonnet` explícito, porque Haiku sin la segunda revisión independiente no basta. Es la única excepción a no pasar `model` al lanzar un subagente.
4. Un subagente no lanza subagentes: quien encadena `implementer` → `traductor` → `verificador` → revisores es la sesión orquestadora.

## Tarea → modelo

| Tarea | Modelo |
|-------|--------|
| Especificaciones, arquitectura, planificación, decisiones de diseño, revisión crítica | **Opus** |
| Implementación, refactor, tests, revisión de código y de seguridad, coherencia de documentación, depuración, `memory.md` | **Sonnet** |
| Tareas mecánicas: búsquedas e inventarios, resúmenes de ficheros largos, PR y diffs, triaje de logs de CI/E2E/suite, inventario de PR de Renovate, ejecución de tests, linters y E2E real con informe literal, correcciones textuales de documentación con hallazgo cerrado, briefing de tramo previo a `implementer`, traducción de claves de interfaz no legales, trámites de Git y GitHub (issues ya clasificados, PR, borrado de ramas, entrada de `CHANGELOG.md`), comprobaciones de existencia en documentación, formateo, renombrados | **Haiku** |

## Agente → modelo

| Agente | Modelo | Para qué |
|--------|--------|----------|
| `spec-writer`, `architect` | Opus | Especificación y ADR |
| `implementer`, `test-writer` | Sonnet | Código y tests (`implementer` escribe y depura los *specs* de E2E, no ejecuta la pasada final) |
| `security-reviewer`, `db-reviewer`, `doc-reviewer` | Haiku (piloto) | Revisiones obligatorias; Codex las complementa de forma independiente |
| `explorer` | Haiku | Búsquedas, inventarios, historial de Git y de GitHub, resúmenes de ficheros largos, PR y diffs, briefing de tramo (solo lectura) |
| `triage-ci` | Haiku | Lee la salida de CI, E2E o suite fallidos y devuelve fallos literales con una etiqueta orientativa (`codigo`, `entorno`, `flaky?`); no diagnostica ni corrige |
| `renovate-triage` | Haiku | Inventario de PR de Renovate y Dependabot (CI, obsoleto, `security`) para el cierre de sesión; no mezcla ni comenta |
| `verificador` | Haiku | Ejecuta suite, linters y E2E real y devuelve el resultado literal; no corrige ni diagnostica |
| `traductor` | Haiku | Completa en/de/fr a partir de es-ES; nunca textos legales ni de consentimiento |
| `doc-precheck` | Haiku | Pasada mecánica previa a `doc-reviewer` (existencia, formato de commits, enlaces rotos, paridad de claves de idioma); no lo sustituye en la primera ronda (sí en la segunda, skill `ahorro-de-cuota`, punto 8; resumen en `CLAUDE.md §2`) |
| `janitor` | Haiku | `.gitignore`, formateo, commits rutinarios, issues ya clasificados, PR, ramas, `CHANGELOG.md`, correcciones textuales de documentación con hallazgo cerrado, filas de `docs/metricas-agentes.md`, retirada de *worktrees* mezclados |

> **Fuera de la cuota de Claude (`ADR-093`).** `infra/tools/nemotron-ask` (Nemotron, NVIDIA, gratuito) lee y resume ficheros y logs largos, tría fallos de CI o E2E y redacta borradores, siempre como pista que la sesión verifica. `explorer`, `triage-ci` y `doc-precheck` lo consultan primero por su cuenta. Protocolo: skill `consulta-nemotron`. Si Nemotron no sirve, `infra/tools/copilot-ask` (Copilot Free, `ADR-095`, con reserva de cuota para el usuario). Ninguno de los dos escribe código ni sustituye a ningún agente de esta tabla.

> **Skills de PR (2026-11-07).** `janitor` lleva cargadas `pr-check` y `espera-ci`; la sesión orquestadora las invoca ella misma. La suite de `pr-check` la lanza siempre `verificador` desde la sesión: un subagente no lanza subagentes.

## Subagentes que heredan el modelo de la sesión

`fork`, `general-purpose` y `Plan` corren con el modelo de la sesión que los lanza. Para buscar usa `explorer`, no `general-purpose`; para tests o linters, `verificador`. Un `fork` solo si el modelo de la sesión es el adecuado: en una sesión Opus, la ejecución va a un agente con nombre aunque se pierda la caché. No uses Opus en subagentes de ejecución ni para picar código.

## Dónde encaja Haiku y dónde no (2026-12-15)

Desde el 2026-12-14 el reparto fue Sonnet 62 %, Opus 30 %, Haiku 7,5 %, y Opus hizo el 54 % de las llamadas, casi todas por orquestar en una sesión arrancada en Opus. Orden de preferencia para lectura y comprobación, de menos a más cuota de Claude:

1. `infra/tools/nemotron-ask` o `copilot-ask` (fuera de la cuota; skill `consulta-nemotron`).
2. **Haiku**: `explorer` (buscar, resumir), `triage-ci` (logs), `renovate-triage` (dependencias), `verificador` (ejecutar), `doc-precheck` (mecánico), `traductor` (claves no legales), `janitor` (trámites).
3. Sonnet solo si hay que juzgar o escribir código.

No bajan a Haiku: código de negocio, tests (`INV-015`), migraciones, permisos, aislamiento de tenant, auditoría, textos legales y los tres revisores obligatorios (hasta 2026-12-15; ahora en piloto con Haiku, regla 3).

## Cómo decidir una tarea nueva (o si una puede bajar de modelo)

- **Haiku** solo si el resultado se **verifica mecánicamente o se copia literal** (salida de una orden, una lista, una sustitución con texto exacto) y no exige juzgar código ni contrastar con una especificación. Si su error pasaría desapercibido hasta producción, no es Haiku.
- **Sonnet** si hay que juzgar o escribir código, tests, revisiones o diagnosticar un fallo.
- **Opus** si la decisión es cara de revertir (modelo de datos núcleo, dependencia nueva, ADR, partición de entregas). Separa siempre la **recopilación** (Haiku/Sonnet) de la **decisión** (Opus).
- **Nunca Haiku**: código de negocio, tests que son la red de seguridad (`INV-015`), aislamiento de tenant, permisos, auditoría, migraciones y textos legales o de consentimiento **escritos**; revisarlos sí es posible en el piloto de los revisores, con Codex detrás.
- Una ejecución corta cuesta 50-100 k tokens solo de arranque (`docs/metricas-agentes.md`): no partas un agente en varios si cada trozo es pequeño.
- Para cambiar el modelo de un agente: edita su frontmatter **y** esta skill en el mismo commit, y anota en `docs/metricas-agentes.md` qué se espera ahorrar; con <5 observaciones las cifras son orientativas.
