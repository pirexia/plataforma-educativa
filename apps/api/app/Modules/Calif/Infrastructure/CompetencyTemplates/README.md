# Plantillas de competencias (`REQ-CALIF`, 1.16-c)

Un fichero por etapa y versión: `<etapa>.v<N>.json` (`docs/modulos/REQ-CALIF/competencias-1.16-c.md` §3 y §4). Son
**inmutables**: una corrección es una versión nueva. Solo se publica un fichero bien formado y con `verified_on`
(texto comparado contra el BOE). Las traducciones `en`, `de` y `fr` son propias y no oficiales (`OPEN-CALIF-38`).

**Comprobación de la versión 1** (2026-12-24): texto en español extraído de la tabla del anexo I de la página consolidada del BOE (columna de la etapa) y comparado, elemento a elemento, con el XML de la API de datos abiertos del BOE: 34/34, 34/34 y 38/38 literales.

Las de prueba viven en
`tests/Support/competency-templates/` y nunca aquí.
