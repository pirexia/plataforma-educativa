**Issues lote E (2026-12-23, rama `claude/project-thread-7w90f4`)**: #319, #333, #753; #348 y #785 cerrados como ya cubiertos.

- Probado en la nube: `AuditLogsEndpointsTest` (ficheros afectados, no la suite completa de Pest), `SessionsView.spec.ts`, Pint, Larastan del controlador, E2E real `test:e2e:real:inf` 5/5. Los tests de #319 y #333 fallan sin su arreglo.
- Sin E2E propio: #319 es solo de API (Pest por HTTP) y #333 necesita dos revocaciones solapadas, que se prueban con Vitest.
- El punto 1 de #319 (módulo desconocido da `200` vacío) es intencionado (`CA-CORE-245`) y no se cambia.
- Pendiente: #961, #954, #953 (esperan a 1.6f-b, PR 964).
