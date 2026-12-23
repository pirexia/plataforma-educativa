**E2E de arreglos del 22 y 23-12 (2026-12-23, rama `claude/project-thread-4p2345`)**: añadidos para #969, #970, #972, #319, #333 y #277 (solo `rel`; la preferencia de columnas compartida entre usuarios está aceptada en `PRIVACY.md`). Cada uno se vio fallar con su función rota. Suites backoffice 25/25 y web `core` 33/33 en la nube.

- Sin E2E, con Pest, Vitest o sin prueba posible contra la API real: #254, #269, #304, #305, #592, #612, #757, #935, #953, #954, #961, #973, #975, #976; #867 no es provocable (las escrituras de `familia` solo admiten ámbito `todos`); #486 solo cambió documentación; #977 a #980 (PR #1007) son de concurrencia, siembra y comandos de consola.
- Pendiente posible: #913 (nombre de la causa al vetar un borrado) pediría un E2E de navegador en `alum` o `inf`.
- Sustituye, para #319, #333 y #277, a lo dicho en las notas de los lotes E y F («sin E2E propio», «solo Vitest»).
