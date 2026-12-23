## 2026-12-23 · E2E reales de arreglos recientes (#969, #970, #972, #319, #333, #277)

- Backoffice: `bo-admin-revocation.spec.ts` cubre que suspender o restablecer el MFA de un administrador cierra su sesión viva, que un superadministrador puede suspender, degradar y eliminar a otro, y que la sesión del primer alta de MFA rota y es revocable (`REQ-BO-007`). La suite pasa de 21 a 25 pruebas.
- Web (suite `core`): exportación de auditoría con módulos y tipos de actor separados por comas (#319), dos cierres de sesión solapados (#333) y `rel` del enlace de descarga (#277).
