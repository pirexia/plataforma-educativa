## 2026-12-23 · `fix`: lote de issues pequeños (#935, #914, #592, #919, #913, #852, #782, #581)

- Una respuesta `5xx` ya no se guarda como resultado idempotente: la clave se libera y el reintento se ejecuta (#935).
- Las tablas de tenant se crean en una transacción: si un paso falla, no quedan a medias (#914).
- La subida de una imagen de marca responde `503` si el almacenamiento no la guarda, en vez de `200` (#592).
- `migrate:fresh` funciona sobre una base ya migrada (#852).
- Los avisos de borrado vetado de `acad` nombran matrículas, evaluaciones de grupo y calificaciones en los cuatro idiomas (#913).
- Test de la guarda `endpoint_no_seguro` de OIDC (#919), `timeout-minutes` en el agregador del E2E real (#782) y WCAG 2.2 en los requisitos (#581).

