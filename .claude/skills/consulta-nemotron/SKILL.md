---
name: consulta-nemotron
description: Consulta gratuita de solo lectura a Nemotron (NVIDIA) con el guion infra/tools/nemotron-ask, para no gastar cuota de Claude leyendo. Úsala antes de leer tú, o de lanzar explorer para resumir, un fichero o log de más de ~300 líneas, al triar la salida de un CI, E2E o suite fallidos, para un primer borrador de documentación técnica o para una segunda opinión adicional de diseño (ADR-093). No la uses para escribir código, para revisiones obligatorias ni con datos que no sean del repositorio o de REQ-SEED.
---

# Consulta a Nemotron

`ADR-093` decide el régimen; esta skill es su protocolo. Si algo de aquí contradice el ADR, manda el ADR.

## Cuándo sí

- **Leer en vez de Claude**: resumir un fichero o un conjunto de ficheros largos, localizar dónde se trata algo en un log o explicar un módulo antes de un tramo, como complemento barato del briefing de `explorer`.
- **Triar fallos**: la salida de `gh run view --log-failed`, de un E2E o de Pest. Se le pide la causa probable y las líneas clave.
- **Borradores**: el primer borrador de una sección de documentación técnica, que luego revisa la sesión.
- **Segunda opinión adicional** de diseño. Nunca en lugar de `architect`, Codex ni los revisores obligatorios.

## Cuándo no

- Escribir o parchear código o tests, decidir alcance o dar algo por verificado.
- Cualquier dato que no sea código del repositorio, que es público, o una salida con datos de `REQ-SEED`. Nada de staging, de producción ni de un centro real.
- Ficheros de menos de ~300 líneas: leerlos tú cuesta menos que redactar la consulta.

## Cómo

```bash
infra/tools/nemotron-ask -q "¿Qué hace X y dónde se valida Y? Cita fichero:línea." ruta1 ruta2
gh run view <id> --log-failed | tail -n 3000 | infra/tools/nemotron-ask --model lightning -q "Causa probable del fallo y líneas clave" -
```

- `--model ultra` (por defecto, `nemotron-3-ultra-550b-a55b`, ~15 s) para análisis y opinión; `--model lightning` para resúmenes y triaje rápidos. Los números de línea que cite son aproximados: compruébalos.
- Pide respuestas concretas y cortas, con fichero y línea. La respuesta entra en tu contexto.
- Pasa cada fichero una sola vez, y acota la entrada con `tail` o `sed -n` antes de enviarla.

## Resultado y fallos

- La respuesta es **una pista**. Contrasta en el código lo que vayas a usar antes de actuar o de afirmarlo.
- Códigos de salida: **3** si rechaza por un posible secreto o por tamaño (no lo esquives: enmascara o recorta); **4** si falta `NVIDIA_API_KEY`; **5** si falla la API tras reintentar. Con 4 o 5, sigue sin Nemotron y dilo en la traza. Nunca falles en silencio.
- **Traza**: al final de la tarea, di qué subtareas resolvió Nemotron. Por cada uso, añade una fila en `docs/metricas-agentes.md` con el agente `nemotron-ask (modelo)`, los tokens de la línea de stderr y, en Notas, una estimación de los tokens de Claude evitados. El piloto termina el 2026-12-28.
