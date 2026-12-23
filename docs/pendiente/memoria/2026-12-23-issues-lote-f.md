**Issues lote F (2026-12-23, rama `claude/project-thread-qroxvw`)**: #269, #486, #254, #277, #675, #757, #854, #953, #954, #961. Abierto por la revisión: #968 (mensajes de excepción en `admin_action_logs` de los jobs de backoffice).

- Probado en la nube: E2E real `test:e2e:real` completo (52 en verde), Pest `tests/Feature/Backoffice` y exportación (ficheros afectados, no la suite completa), Vitest afectados, Pint, Larastan, build y lint de web y backoffice. No se han ejecutado `test:e2e:real:prl`/`:alum` ni el E2E del backoffice (los corre el CI).
- Sin E2E propio: #254, #277 y #757 (solo Vitest), #269 y #953/#954/#961 (solo Pest; la concurrencia se simula). La aserción nueva de #675 en `core-public-locale-real` no se ha visto fallar con la función rota.
