## 2026-12-23 · `fix`: lote de issues (#319, #333, #753; cerrados sin cambios #348 y #785)

- La exportación de auditoría admite `actor_type` y `module` escalares con comas, como el listado (#319).
- «Mis sesiones»: con dos revocaciones seguidas, el botón de la primera no se reactiva antes de tiempo (#333).
- Los guiones de E2E `prl`, `alum` e `inf` usan la purga compartida con sus salvaguardas (#753).
- #348 y #785 ya estaban resueltos (`RN-PERM-47`, `CA-CORE-015`); se comprobaron sus tests y se cerraron.
