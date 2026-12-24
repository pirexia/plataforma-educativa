**Hilo de issues (2026-12-24, nube).** Mezclado: #1084 (#1047, #1064, #1068, #1071, #1075, #1076), #1086 (#230, #231, #1085), #1087 (#621 y parte de #704); #1088 (#912) en CI. Cada PR con revisión propia donde se indica en su cuerpo; sin Codex en la nube.

- **Pendiente relacionado:** #704 y #677 (CSP, y HSTS al pasar a ACME de producción).
- **Siguientes por severidad:** #457 (el worker recibe las credenciales del propietario del esquema), #582 y #583 (landing), #261 (bloques de inicio), #258 y #238 (piden decisión antes de tocar código), #597 (contradice `RN-ACAD-21`: decisión).
- **Trampa local:** las bases `plataforma_test_N` clonan `plataforma_test` y no se recrean solas; tras cambiar una migración aún sin mezclar, borrarlas antes de `bases-test-paralelo.sh`.
