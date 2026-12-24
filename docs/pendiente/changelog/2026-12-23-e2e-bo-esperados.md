## 2026-12-23 · `develop` en verde: tests esperados del E2E real del backoffice

- `e2e-real-esperados.json` pasa de 26 a 30: #1022 añadió cuatro tests y no subió el número, y `ci-web.yml` fallaba en `develop` (REQ-BO-007).
- Auditoría: restaurar un registro ya no añade una fila «updated» espuria (#1042, INV-003); era el fallo intermitente de `AuditObserverTest`.
