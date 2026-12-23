---
name: cierre-de-sesion
description: Protocolo de arranque y cierre de sesión de trabajo. Úsala al empezar cualquier sesión, cuando la cuota se esté agotando, y antes de terminar.
---

# Protocolo de sesión

El plan es Pro, con límite de 5 horas. El trabajo se corta sin aviso. **El estado debe estar siempre guardado**, no solo al final.

## Arranque y trabajo en curso

El protocolo de arranque (leer `memory.md`, `docs/pendiente/memoria/` y el plan, comprobar rama y trabajo sin commitear, resumir en 5 líneas y esperar confirmación) y las reglas de «durante la sesión» están en `CLAUDE.md §3`, que se carga siempre: no se repiten aquí para que no diverjan. Esta skill aporta lo que `CLAUDE.md` no detalla: el mecanismo de cierre por cuota y el reparto del cierre.

## Cierre automático por límite de cuota

No hay herramienta que consulte el porcentaje de cuota consumida ni la hora de reset. La señal es **reactiva**: un aviso de sistema en la conversación (p. ej. *"Usage limit approaching. Checkpoint now..."*), que no trae la hora. La tarjeta de la app que sí la muestra es interfaz del cliente y no llega a tu contexto.

En cuanto aparezca el aviso de sistema, **no esperes a que el usuario lo pida** — actúa igual que en un cierre de sesión normal, con dos añadidos:

1. Termina el paso atómico en curso (el commit o la revisión que tengas entre manos). No empieces uno nuevo.
2. Ejecuta el cierre completo de la sección "Al cerrar" de más abajo: commit, push, nota de `docs/pendiente/memoria/`, `PLAN-IMPLEMENTACION.md`, repositorio en verde.
3. **Programa la vuelta con `ScheduleWakeup`**:
   - **Pregúntale al usuario la hora de reset**, salvo que ya te la haya dado en la propia conversación (por ejemplo, leyéndotela de la tarjeta de su app) — en ese caso, úsala directamente sin volver a preguntar. No la asumas ni la calcules por tu cuenta en ningún caso: no está en tu contexto.
   - `ScheduleWakeup` admite como máximo 1 hora por llamada. Si el reset queda más lejos, no lo fuerces con un valor mayor: encadena avisos de una hora en una hora (cada aviso, al dispararse, si todavía no ha llegado la hora de reset, programa el siguiente tramo) hasta alcanzarla. No es sondeo — es un único objetivo final repartido en tramos, no una comprobación repetida de "¿ya está listo?".
   - El `prompt` del aviso debe bastar para retomar sin releer nada: qué paso estaba en curso, en qué rama, y el siguiente subpaso concreto.
4. Informa al usuario de que has cerrado por límite de cuota y de cuándo volverás, antes de que la sesión termine de responder.

## Al cerrar

**Reparto**: la verificación del punto 4 la ejecuta `verificador` (Haiku) y los trámites de Git y GitHub del punto 1 (push, PR, borrado de la rama ya mezclada) los hace `janitor` (Haiku). La nota de estado y `PLAN-IMPLEMENTACION.md` los escribe siempre la sesión principal, nunca un subagente: recogen decisiones y estado, y un error ahí se arrastra a la sesión siguiente. Con poca cuota, si lanzar el subagente cuesta más que hacerlo directamente, se hace directamente.

1. Commit y push de todo lo funcional.
2. Actualiza tu nota en `docs/pendiente/memoria/` (`ADR-098 §2.1`; `memory.md` solo cambia al consolidar):
   - Qué se completó
   - Qué queda a medias y en qué punto exacto
   - **Siguiente paso concreto**, escrito de forma que se pueda retomar sin recordar nada
   - Decisiones tomadas
   - Problemas e issues abiertos
3. Marca el progreso en `PLAN-IMPLEMENTACION.md`.
4. Deja el repositorio compilable y con tests en verde.
5. Revisa los PR de Renovate abiertos y anótalos en la nota, según `CLAUDE.md §3` (cierre de sesión, punto 5).

`memory.md` debe permanecer corto. Si al consolidar supera unas 150 líneas, archiva lo antiguo en `docs/historial/`.
