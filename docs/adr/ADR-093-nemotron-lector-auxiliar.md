# ADR-093 · Nemotron (NVIDIA API Catalog) como lector auxiliar gratuito

**Estado**: ACEPTADA (2026-12-14, el usuario aprueba la opción A del análisis del mismo día)
**Fecha**: 2026-12-14

> **Nota de mantenimiento (2026-12-14, misma fecha que el ADR; no cambia la decisión).** La primera llamada real mostró que `nemotron-3-super-120b-a12b` está retirado desde el 2026-10-03 (HTTP 410). El modelo grande de `nemotron-ask` es `nvidia/nemotron-3-ultra-550b-a55b` (`--model ultra`). El contexto de abajo se conserva tal como se aprobó. Detalle en `CHANGELOG.md`.

> **Retirado (2026-12-28, decisión del usuario al cerrar el piloto de `ADR-093`).** Se eliminan los guiones `infra/tools/nemotron-ask` y `copilot-ask`, sus pruebas, la skill `consulta-nemotron` y las consultas de `explorer`, `triage-ci` y `doc-precheck`. Cifras anotadas en trabajo real: 5 consultas a Nemotron (2 respondidas, una errónea; 3 fallidas), 0 de Copilot y ningún ahorro medido; en la nube no hay clave ni CLI. El texto de abajo se conserva como registro. Codex (`ADR-069`) no cambia.

## Contexto

La cuota de Claude es una restricción de diseño (`CLAUDE.md §2`). Parte de ella se gasta en **leer**: ficheros largos, logs, salidas de CI y de E2E. El usuario propuso un plan de cuatro niveles (Claude orquesta, Copilot Free por CLI, Nemotron por MCP y Codex como implementador) para descargar trabajo en modelos gratuitos.

Hechos comprobados el 2026-12-14:

- Los modelos `nvidia/nemotron-3-super-120b-a12b` y `nvidia/nemotron-3.5-lightning-30b-a3b` están en build.nvidia.com, con una API compatible con OpenAI y uso gratuito de prueba (límite de unas 40 peticiones por minuto según la comunidad, no según una cifra oficial). Se rigen por los NVIDIA API Trial Terms: prueba y desarrollo, no producción.
- Los servidores MCP `nvidia-models` y `nemo-relay` que citaba el plan no existen. Solo hay paquetes de terceros sin mantenimiento verificado.
- Copilot CLI no está instalado. El plan Free da 50 peticiones premium al mes, sin recarga.
- Codex como implementador choca con `ADR-069` y con el `deny` de `codex-companion task*`.

## Opciones consideradas

1. **El plan original**: MCP de Nemotron, Copilot como nivel propio y Codex implementador con un ADR que sustituya a `ADR-069`.
2. **Guion propio** que lee los ficheros del disco y llama a la API, más una skill de disparo estrecho.
3. **Nemotron como modelo de un subagente** mediante un proxy que traduce la API de Anthropic.
4. **No hacer nada.**

## Decisión

Opción 2.

1. **Interfaz propia** (`RNF-MANT-007`): `infra/tools/nemotron-ask`. Recibe rutas (o la entrada estándar) y una pregunta, lee los ficheros él mismo y devuelve solo la respuesta. No usa dependencias: solo la biblioteca estándar de Python 3.
2. **Solo lectura y solo como pista.** Nemotron resume, tría y opina. Lo que diga se verifica antes de actuar. No escribe ficheros, no sustituye a ningún revisor obligatorio (`security-reviewer`, `db-reviewer`, `doc-reviewer`, Codex) ni a `verificador`.
3. **Barreras de datos** en el propio guion, que tienen sus pruebas en `infra/tools/test-nemotron-ask.sh`. Solo admite ficheros dentro del repositorio, con los enlaces simbólicos resueltos; lo de fuera entra por la entrada estándar y es responsabilidad de quien llama:
   - Rechaza por ruta `.env*`, claves y certificados, `secrets/`, `backups/`, `storage/app` y `storage/framework`, volcados y comprimidos.
   - Rechaza por contenido las claves privadas, `APP_KEY`, credenciales en formato `.env` y los tokens de GitHub, NVIDIA, AWS y Slack, además de los JWT.
   - Tiene un tope de tamaño.

   Solo viajan código del repositorio, que es público, y salidas con datos de `REQ-SEED`. Nunca datos de staging ni de un centro.
4. **Clave** en `NVIDIA_API_KEY`, en el entorno del usuario y nunca en el repositorio.
5. **Skill de proyecto `consulta-nemotron`**, de disparo estrecho, y no una skill global de autoactivación. `CLAUDE.md` solo gana una línea.
6. **Piloto de dos semanas**, hasta el 2026-12-28. Cada uso se anota en `docs/metricas-agentes.md` con la estimación de los tokens de Claude evitados. Al terminar, se decide con datos si se mantiene, se amplía o se retira. Retirarlo es borrar el guion, la skill y la línea de `CLAUDE.md`.

## Alternativas descartadas y por qué

- **El MCP**: no lee el disco. Claude tendría que reescribir el fichero dentro de la llamada como tokens de salida, que son los más caros, y el ahorro desaparece justo en la lectura masiva.
- **Copilot como nivel propio**: no está instalado, da 50 peticiones al mes y su función, revisar el diff, ya la cubre Codex (`ADR-069`).
- **Codex implementador**: exige sustituir `ADR-069`, rompe la independencia de Codex como revisor y choca con los tramos secuenciales sobre un checkout compartido.
- **El proxy para un subagente**: es frágil, está fuera de soporte y cambia el modelo de toda una sesión.
- **No hacer nada**: es razonable, pero el piloto cuesta poco y se mide.
