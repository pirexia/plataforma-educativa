## 2026-12-23 · Lote F de issues pequeños (#269, #486, #254, #277, #675, #757, #854)

- Una exportación con un `kind` sin generador se rechaza antes de crear la fila, en vez de quedar `pendiente` (#269).
- `REQ-AUTH/api.md §C.1.1`: el `403 mfa-enrollment-required` no lleva miembros de extensión (#486).
- El *favicon* del centro solo se aplica si su URL es `http:` o `https:` (#254); el enlace de descarga de exportaciones lleva `noreferrer` (#277).
- La ilustración de acceso pasa a `src/modules/auth/assets` y se publica con hash en el nombre (#675).
- «Asignar profesorado» anuncia la carga (`aria-busy`) y queda deshabilitado si las asignaturas no cargan (#757).
- E2E `acad-structure`: espera a los cursos antes de abrir el desplegable (#854).
- Backoffice (tras `1.6f-b`): el fallo de ejecución de una doble autorización guarda y devuelve el código `execution_failed`, nunca el mensaje de la excepción (#953); el desafío MFA y el paso TOTP se consumen con `UPDATE` condicional (#954); el intento de contraseña se cuenta antes de verificarla (#961).
