## 2026-12-23 · Aviso a la familia por faltas sin justificar

- Al alcanzarse el umbral de faltas sin justificar, los tutores legales con vínculo activo reciben un aviso en la aplicación y por correo, en su idioma, con el nombre de pila y el recuento (`REQ-ACAD-003` punto 3, `RN-ACAD-197`). El correo se puede desactivar; el aviso en la aplicación, no.
- Sin migraciones. Sin variables ni colas nuevas (usa `notify`).
- Operación: tras desplegar hay que reiniciar `worker`; antes de revertir, dejar vaciarse la cola `notify`.
