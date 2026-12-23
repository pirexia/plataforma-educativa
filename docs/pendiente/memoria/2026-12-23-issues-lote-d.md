**Issues lote D (2026-12-23, rama `claude/project-thread-7w90f4`)**: #950/#960, #817, #305, #304, #945, #758, #818.

- Probado en la nube: E2E real `test:e2e:real` suite `core` 33/33 y backoffice 11/11 (antes de retocar formato); Vitest web y backoffice; Garage local. No se han ejecutado Pest (no hay cambios PHP) ni las suites `prl`, `alum` y resto de `test:e2e:real` (las corre el CI).
- Los E2E de #817, #945 y #950 se han visto fallar sin su arreglo. #305 y #304 solo tienen Vitest: un `403` en `GET /me` o un `401` en una recarga no se pueden provocar contra la API real sin simular la respuesta.
- Causa de #758/#818: `garage layout show | grep -q` con `pipefail` (SIGPIPE).
- Pendiente de esta zona: #961, #954 y #953 (backoffice API), a la espera de que se mezcle 1.6f-b.
