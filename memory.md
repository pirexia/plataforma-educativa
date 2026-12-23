# memory.md — Estado del proyecto

> Fichero de estado entre sesiones. Claude lo lee al arrancar y lo actualiza tras cada hito.
> Solo estado **vigente**. Lo cerrado y mezclado se resume en 1-3 líneas; el detalle original, íntegro, está en `docs/proceso/memoria-archivo.md` (último volcado: «Archivado el 2026-12-07») y `docs/historial/`. Si supera ~150 líneas o ~12 KB, archiva lo antiguo en `docs/proceso/`.

---

> **Desde `ADR-098`**: las notas de «Trabajo en curso» nuevas están en `docs/pendiente/memoria/`; léelas junto a este fichero.

## Estado actual

**Lote C de seguridad (2026-12-22, rama `claude/project-thread-kl5aur`)**: #612 (purgas con `PrivateObjectStore`, `OPEN-CORE-71` = A; el resto de llamadas a `Storage` sigue en `S-2`), #867 (no explotable: las escrituras de `familia` solo admiten `todos`) y #620 (teardown E2E). Bajos abiertos de la revisión: resolutor sin `applicableScopes` y borrado S3 fallido no detectado.

**Fase 0** cerrada en la práctica (lo pendiente de `0.10`-`0.12` es sobre todo negocio; ver «Bloqueantes»). **Fase 1: bloques A, B y C completos; bloque D en curso** (`1.14`, `1.15` completas; `1.14b` cerrada con `-d1` por `OPEN-PRL-01` A; `-d2` es el paso `1.14c`, cerrado y mezclado; `-d3`/`-d4` heredadas de `1.19a` y `1.13`+#453, no ejecutables). Serie `E2E-CI` (`b` a `e`) cerrada y mezclada: E2E real completo en el CI, tres jobs (`alum`, `core`, `resto`).

**Ramas (2026-12-12)**: `main`=`12a9834` (`v0.1.0`); `staging`=`7b91419` (promocionada el 2026-12-22, sin desplegar: el usuario no quiere desplegar de momento); en el VPS, `c961fca` (2026-12-12).

**Centro `demo`**: `tests/Support/e2e-real-tenant.php setup demo` (admin `e2e-admin@example.com`); `npm run test:e2e:real` lo recrea con otra contraseña (permitido sin pedir permiso). Demo persistente = `REQ-SEED` (`1.15b`).

**Lecciones para subagentes en *worktrees***: (1) comparten `.git`: antes de commitear, `git fetch` + `git log --oneline -3`; (2) `isolation: "worktree"` debe partir de la rama actual (comprobar dentro la primera vez); (3) `curl` no sustituye una prueba de navegador real (#71). Vigilar informes poco fiables de agentes Haiku.

## Trabajo en curso

**Especificaciones de los próximos pasos: APROBADAS por el usuario el 2026-12-23 (PR 983), solo documentación.** `1.15b` (`REQ-SEED` §16-§17, cuatro entregas), `1.19a-1`/`-2` (`REQ-COM` §12, con la excepción de `AR-06` aprobada), paso `P` (`REQ-CORE/servicio-pdf.md`) y `1.17-a` (`REQ-CALIF/boletines-1.17.md`, tras `1.16-b` y `P`). Siguiente: implementar, empezando por `1.19a-1`, `P` T1 o `1.15b-a`. Detectado y no corregido: `CLAUDE.md §1` habla de tres jobs de E2E real y el workflow tiene cuatro (`backoffice`); `1.19b`/`1.19c` necesitan su propia revisión de vigencia.

**Especificación de `1.16-c` APROBADA (2026-12-23).** `competencias-1.16-c.md`: opción A en `OPEN-CALIF-36` a `-45`. Sin implementar. Siguiente paso: `1.16-c1` T1 (tres tablas, vetos y cambio en `acad`); `-c2` depende de `-c1` T2.

**Paso P (servicio de PDF), tramos T1 a T3 implementados (2026-12-23).** Verificado en `4e5e544` (ficheros afectados): conformidad 129/129 contra el servicio real, `Feature/Support/Pdf` y `Architecture` 287/287, `pint` y `composer analyse` limpios. En `04de309`: suite completa (2967 pasan; 75 de SSO fallaron por no estar la API en `:8000` y sus 8 clases pasan 87/87 con ella; `Concurrency` 98 y 1 saltado) y revisiones de seguridad y documentación en Sonnet (sin Codex), sin Críticos ni Altos (#1021 corregido). El E2E real completo lo pasa el CI del PR; en local no se repitió. Sin verificar: Podman, Quadlet, VPS, los jobs en GitHub Actions, la partición de palabras en alemán (`ADR-078 §7.3`, sin CA) y el lector de pantalla (antes de cerrar `1.17`). *Issues*: #1000 (E2E con cookie y CSRF no viable en `P`, se cierra con `CA-CALIF-064`), #999, #1009.

**T2 (hecho):** `App\Support\Pdf`, `config/pdf.php`, `tests/PdfConformance` y job `pdf-conformance`, `pdf-pila-real` (`npm run test:e2e:real:pdf`, clave `pdf-pila-real` en el grupo `resto`). CA-PDF-003 a -011 en verde.

**Roturas demostradas en T2:** URL externa permitida en `app.py` (5 fallos, incluido el canario); imagen sin Noto (falla la prueba de fuente; el `Containerfile` real ya no construiría); `worker` sin `plataforma-pdf`, `api` dentro de ella, red sin `internal` y título escrito en el registro (cada una hace fallar `pdf-pila-real`).

**T3:** hoja y *layout* base, plantilla de referencia solo en pruebas, PDF/UA-1 y PDF/A-3a validados con veraPDF sin tocar `app.py`. Roturas demostradas: sin título ni idioma, sin variante ni etiquetas, sin `VERAPDF_IMAGE`, sin paginación y `{!!` en el *layout*.

**T1:** medición §6 cumplida (1.200 boletines en 3,6 min, máximo 0,37 s, pico 186 MiB); red comprobada con Docker. Revisiones de T1 sin Críticos ni Altos (#990-#994 corregidos en `d6b9787`).

**Issues lote F (2026-12-23, rama `claude/project-thread-qroxvw`)**: #269, #486, #254, #277, #675, #757, #854, #953, #954, #961. Abierto por la revisión: #968 (mensajes de excepción en `admin_action_logs` de los jobs de backoffice).

- Probado en la nube: E2E real `test:e2e:real` completo (52 en verde), Pest `tests/Feature/Backoffice` y exportación (ficheros afectados, no la suite completa), Vitest afectados, Pint, Larastan, build y lint de web y backoffice. No se han ejecutado `test:e2e:real:prl`/`:alum` ni el E2E del backoffice (los corre el CI).
- Sin E2E propio: #254, #277 y #757 (solo Vitest), #269 y #953/#954/#961 (solo Pest; la concurrencia se simula). La aserción nueva de #675 en `core-public-locale-real` no se ha visto fallar con la función rota.

**Issues lote E (2026-12-23, rama `claude/project-thread-7w90f4`)**: #319, #333, #753; #348 y #785 cerrados como ya cubiertos.

- Probado en la nube: `AuditLogsEndpointsTest` (ficheros afectados, no la suite completa de Pest), `SessionsView.spec.ts`, Pint, Larastan del controlador, E2E real `test:e2e:real:inf` 5/5. Los tests de #319 y #333 fallan sin su arreglo.
- Sin E2E propio: #319 es solo de API (Pest por HTTP) y #333 necesita dos revocaciones solapadas, que se prueban con Vitest.
- El punto 1 de #319 (módulo desconocido da `200` vacío) es intencionado (`CA-CORE-245`) y no se cambia.
- Pendiente: #961, #954, #953 (esperan a 1.6f-b, PR 964).

**Issues lote D (2026-12-23, rama `claude/project-thread-7w90f4`)**: #950/#960, #817, #305, #304, #945, #758, #818.

- Probado en la nube: E2E real `test:e2e:real` suite `core` 33/33 y backoffice 11/11 (antes de retocar formato); Vitest web y backoffice; Garage local. No se han ejecutado Pest (no hay cambios PHP) ni las suites `prl`, `alum` y resto de `test:e2e:real` (las corre el CI).
- Los E2E de #817, #945 y #950 se han visto fallar sin su arreglo. #305 y #304 solo tienen Vitest: un `403` en `GET /me` o un `401` en una recarga no se pueden provocar contra la API real sin simular la respuesta.
- Causa de #758/#818: `garage layout show | grep -q` con `pipefail` (SIGPIPE).
- Pendiente de esta zona: #961, #954 y #953 (backoffice API), a la espera de que se mezcle 1.6f-b.

**Lote de issues pequeños (2026-12-23, rama `claude/project-thread-n15s70`)**: #935, #914, #592, #919, #913, #852, #782 y #581. Queda como Bajo que un `5xx` posterior al commit en `POST /students` permite duplicar al reintentar, y que el `503` de marca no registra la causa.

**2026-12-23 · Issues del backoffice (#968, #984, #1010, #1011).** Hecho en la rama del hilo de issues. Verificado en la nube: `tests/Feature/Backoffice` 251/251 tras la revisión, E2E real del backoffice 22/22 (y los dos nuevos fallan sin el arreglo), Pint y Larastan limpios. #968 y #1011 no tienen caso negativo por API (exigen forzar un fallo o tocar la base): los cubre Pest por HTTP. Sin Codex en la nube. Siguiente: #1006 (E2E de `alum`).

**Issues #977-#980 (2026-12-23, rama `claude/project-thread-qroxvw`)**: corregidos con tests. Siguiente: #974 (mostrar el centro en la aprobación y atar la solicitud a su baja; toca `apps/backoffice`).

**Issue #974 (2026-12-23, rama `claude/project-thread-qroxvw`)**: corregido con test, Vitest y E2E real. Con esto quedan cerrados los hallazgos #969-#980 de la auditoría. Abiertos de este hilo: #968, #984, #1006.

**Issues #973, #975 y #976 (2026-12-23, rama `claude/project-thread-qroxvw`)**: corregidos con tests (concurrencia real para #975/#976). Siguiente: #971, decidido por Andres el 23-12 (opción A: quien crea o restablece una cuenta no es segunda persona respecto a ella, y una cuenta nueva no aprueba hasta pasado un plazo; las 72 h eran un ejemplo).

**Issue #971 (doble autorización, 2026-12-23)**: rama `claude/project-thread-qroxvw`.

Decisión de Andres: opción A. Implementada en `ApproverIndependence` (RN-BO-112/113), sin migración (sale de `admin_action_logs`).
Elecciones del hilo, a confirmar con Andres: vínculo transitivo; las acciones de consola no atan ni hacen esperar; 72 h configurables.
Límite conocido: quien crea dos cuentas puede pedir con una y aprobar con otra pasada la espera.

E2E real: `bo-tenant-delete-dual-auth.spec.ts` (cuenta `derivado`), pasa con el arreglo y falla sin él.
Hallazgos Bajos sin cambiar: no queda rastro de un intento de aprobación rechazado; límite de dos cuentas de un mismo creador (documentado).

**Issues #969 y #970 (2026-12-23, Altos de la auditoría, rama `claude/project-thread-qroxvw`)**: corregidos junto con #972, con `PlatformAdminRevocationTest` (6 tests, fallan sin el arreglo). Siguiente: #975, #976 y el resto de #973 (suspender, eliminar y restablecer MFA ya van en transacción). Abierto #984. #971 espera decisión de Andres.

- Sin test de concurrencia para dos bajas cruzadas de superadministradores ni E2E de navegador (prueba HTTP real en Pest).

**#955, esperas del CI (`ADR-098`, 2026-12-23, rama `claude/project-thread-ticvg4`)**: fragmentos por PR, salto de CI en PR de documentación, cancelación y caché de imagen. Sin medir el ahorro: revisar hacia el 2026-12-30 (cola por job, conflictos) y entonces decidir #956 (partir suites largas).

**E2E de arreglos del 22 y 23-12 (2026-12-23, rama `claude/project-thread-4p2345`)**: añadidos para #969, #970, #972, #319, #333 y #277 (solo `rel`; la preferencia de columnas compartida entre usuarios está aceptada en `PRIVACY.md`). Cada uno se vio fallar con su función rota. Suites backoffice 25/25 y web `core` 33/33 en la nube.

- Sin E2E, con Pest, Vitest o sin prueba posible contra la API real: #254, #269, #304, #305, #592, #612, #757, #935, #953, #954, #961, #973, #975, #976; #867 no es provocable (las escrituras de `familia` solo admiten ámbito `todos`); #486 solo cambió documentación; #977 a #980 (PR #1007) son de concurrencia, siembra y comandos de consola.
- Pendiente posible: #913 (nombre de la causa al vetar un borrado) pediría un E2E de navegador en `alum` o `inf`.
- Sustituye, para #319, #333 y #277, a lo dicho en las notas de los lotes E y F («sin E2E propio», «solo Vitest»).

**Auditoría de seguridad de lo mezclado (2026-12-23).** Alcance: calificaciones 1.16-a, Infantil 1.18-a1 y backoffice 1.6f-a/b sobre `develop` 02c1632. Issues #969-#980; Altos #969 y #970 (confirmados ejecutando), a corregir antes de promocionar el backoffice a `staging`. #971 necesita decisión del usuario. No revisado: frontend de calif e inf, métricas, flags y salud del backoffice, dependencias.

**2026-12-23 · `1.6f-d` (flags y administración de plataforma), nota viva.** Rama `claude/project-thread-139w35`.

- **Implementado**: P-50 a P-53 (`/flags`, `/flags/:key`, `/centros/:id/flags`) y P-60 a P-62 (`/administradores`, `/lista-blanca`, `/registro`), con correcciones `422` de la API. E2E `bo-flags`, `bo-admins-ip`, `bo-audit-log`; `e2e-real-esperados.json` 25.
- **Verificado**: suite completa Pest 2971 + 92 de concurrencia (39 omitidas) antes de las revisiones; después, 24/24 de los dos ficheros afectados por #1028. Vitest 132/132. E2E real del backoffice: 24/25 en la pasada completa y 2/2 (`bo-audit-log`, `bo-flags`) tras corregir que el primero dejaba apagado un *flag* del segundo; la pasada completa (26 tests tras unir #1020) la confirma el CI. Tras unir develop: Pest Backoffice y Architecture 539/539, Vitest 132/132.
- **Sabotajes**: `bo-flags` falla enviando solo una regla o pidiendo reautenticación al apagar; `bo-admins-ip` y `bo-audit-log` fallan con la función rota (commit `fcda485`).
- **Issues**: #1028 (registro sin actor/centro dados de baja) corregido aquí; abiertos #1029 y #1030 (Bajos). Sin Codex: `security-reviewer` y `doc-reviewer` en Sonnet.
- **Hallazgos de API del tramo 1** ((1) ya corregido; (2) y (3) en #1030): (1) una regla `percentage` sin `percentage` o `role` sin `role_code` no se valida antes del `CHECK` (leído en código, probable `500`; la SPA la frena en cliente); (2) `GET /feature-flags` ignora `sort` y `q` solo busca en `key` (`api.md §3.3` dice orden y textos); (3) `impact` de `PUT .../rules` devuelve listas `newly_*`, `api.md §2.11.1` dice recuentos; (4) ninguna respuesta informa de `early_adopter_since` de un centro.

**`1.6f-c` implementada (dos tramos) en `claude/project-thread-n90pgo`, sin push** (2026-12-23). Verificado tras el tramo 2: Vitest 99/99, `vue-tsc`, ESLint, `lint:i18n`, `sync-ui --check` y Prettier en verde; Pest `PlatformE2eSeedTest` + `TenantHealthAndMetricsTest` 41/41, Pint y Larastan limpios; E2E real del backoffice 21/21 (local, imagen de producción), sabotajes de §5.2 detectados (tramo 1: `cascade: true`, `202` como aplicado; tramo 2: `0` en bloque ausente, `closed + deleted`). No cubierto por E2E: marca de incoherencia de módulos (solo Vitest), incidencia de plataforma presente (solo Vitest). **Falta**: revisiones (Codex, `security-reviewer`, `doc-precheck`/`doc-reviewer`) y PR. Accesibilidad sin herramienta automática (#932).

Verificado en `b02d0b8` (ficheros afectados). Revisiones `security-reviewer` y `doc-reviewer` (Sonnet, sin Codex) hechas: 4 Medios y Bajos de documentación corregidos, 1 Baja de selección corregida; la otra Baja (409 pegado a la clave en la masiva) no aplica porque el envío masivo no emite ningún 409 de dominio.

Verificación final tras unir develop (2026-12-23): suite completa Pest (2777 + 87 de concurrencia, 31 omitidas) y E2E real del backoffice 21/21. Siguiente: PR a `develop`; queda `1.6f-d`.

**`1.6f-b` CERRADO y mezclado el 2026-12-23 (PR #964, `7cbe4cd`, CI en verde)**: ficha del centro, transiciones, clonado, doble autorización; #931 y #952 corregidos. Sin Codex. Siguiente entrega: `1.6f-c` (módulos, salud y métricas). Abiertos: #953, #954, #961 (Bajas). La rama remota `claude/project-thread-u9wqbd` no se puede borrar desde la nube. PR de Renovate abiertos al cerrar: ninguno.

**1.19a-2 (`REQ-CORE-007`): implementada, revisada y con las correcciones de la revisión aplicadas (2026-12-23).**

- Rama: `claude/project-thread-m6ke0b` (sin push).
- Verificado antes de las correcciones: Pest Unit+Feature 3050 pasan, Vitest 2470/2470, E2E `core-notificaciones` 9/9 (demostrado que falla rompiendo el sondeo y las preferencias).
- Correcciones: auditoría `read` de la traza, índice `notification_deliveries_tenant_created_idx` (#1024), cupo ante clave de idempotencia reutilizada (#1025, #1026), `SenderName` (#1027) y documentación. Resultado de su verificación: en el mensaje del último commit.
- No probado: SMTP real. Sin revisión de Codex.
- Siguiente: entrega corta del aviso a la familia por faltas injustificadas (`OPEN-COM-34`).

**`1.19a-1` (motor de avisos en `core`, `REQ-CORE-007`), 2026-12-23**, rama `claude/project-thread-5fjud2`. Hechos los tres tramos y las correcciones de revisión (#1001-#1003, #1005). Suite completa en serie: 2967 pasan y 1 fallo corregido después (`091b70d`); tras las correcciones, `da74d1a`: 377 en verde y 7 omitidos (ficheros afectados). Revisiones de seguridad y BD en Sonnet (sin Codex en la nube). No probado: entrega SMTP real. Siguiente: `1.19a-2` (preferencias, límites, traza e interfaz).

**`1.18-a2` (REQ-INF), tres tramos hechos y revisados (2026-12-23, rama `claude/project-thread-ay3hec`).** Autorizaciones, excepciones de ratio (aforo único, consumo, veto de anulación), registro diario (`inf:record-daily-ratios`, 03:00 UTC) y E2E `inf-http` 11/11 con sabotajes en rojo. Revisiones security, db y doc en Sonnet (sin Codex): sin Críticos ni Altos; Medios corregidos (#985: el registro diario cuenta solo plazas de excepción de matrículas iniciadas; etiquetas de auditoría). E2E de la tarea diaria anotado en #453. Pendiente para `-e1`: manual y pantalla advierten de no poner nombres ni datos sanitarios en la justificación (§13.2.2, punto 9). Sin resolver (Bajo): la FK de `grant_id` admite apuntar a una fila que no es concesión. Al desplegar: `migrate --database=pgsql_owner`, `platform:sync-registry`, `inf:grant-permissions`.

**1.16-b (`REQ-CALIF`) · T1 «datos y elementos» hecho (2026-12-23).** Rama `claude/project-thread-l3t6kg`, sin push.

- Hecho: tres migraciones (`grading_components`, `component_grades`, `group_evaluation_transitions`) y modelos; `GET`/`PUT components`, `PUT component-grades`, `calculated_value` en rejilla y detalle (solo personal); P1 a P5 y P7; resolutores, vetos, `AssignmentGradeUsage`, OpenAPI, idiomas y tests (`CA-CALIF-030` a `-033`, `-035`, `-045` a `-047`). La secuencia de bloqueos de los `PUT` de clase está en `ClassWriteSequence`.
- Verificado: 335/335 Pest (`tests/Feature/Calif`, `Architecture`, `Core/SchemaInvariantsTest`, `CoreModelsTest`), 3/3 `CalifConcurrencyTest`, Pint y Larastan en verde. Suite completa sin ejecutar.
- Queda: T3 (historial, familia, E2E real de §14.5). Sin entrada de changelog todavía (cierre del paso).

**T2 «transiciones y cierre del curso» hecho (2026-12-23).** Sin push.

- Hecho: `tutoredGroupIdsFor` en `acad`; `evaluacion.aprobar` y `.publicar` con su siembra; `closure`, `reopening`, `publication` (una y en bloque) y `transitions` (`GroupEvaluationTransitionService`); validación de cierre del curso (`UnpublishedEvaluationsClosureCheck`); OpenAPI, idiomas, mapa de `AR-10`; `CA-CALIF-034` a `-037`, `-040`, `-041`, `-044`, `-048`. Ajustados tres tests de `curso`/`core` que daban por vacío el registro de cierre o contaban 129 permisos.
- Verificado: `tests/Feature/{Curso,Acad,Core,Architecture,Calif}` 1150 en verde, 10 omitidos y 3 en rojo; los 3 ficheros corregidos, 54/54 después. `CalifConcurrencyTest` 7/7, Pint y Larastan en verde. Suite completa sin ejecutar. Sin E2E (lo pone T3); sin Codex, Nemotron ni Copilot.
- Para T3: comprobar que ningún otro *spec* de la suite `alum` cierra el curso activo (ahora daría `409` con evaluaciones abiertas).

**T3 «historial, familia y E2E» hecho (2026-12-23). `1.16-b` implementado.** Sin push ni PR.

- Hecho: `StudentDirectory::personIdOfStudent` (`alum`); `AcademicRecordService` y `GET /students/{public_id}/academic-record`; OpenAPI, mapa de `AR-10`, tests (`CA-CALIF-038`, `-039`, `-042`, `-043`, `-049`); E2E `alum-timetable-calificaciones-cierre-http-real.spec.ts` (`alum-http` 26), cuenta `tutor_grupo` en `e2e-real-tenant.php` y `settleEvaluations` en `alum-group-change-real.spec.ts` (sin él recibía `409` al cerrar el curso: comprobado). Documentación, changelog y plan.
- Verificado: 357/357 Pest (`tests/Feature/Calif`, `Alum/StudentDirectoriesTest`, `Architecture`, `Concurrency/CalifConcurrencyTest`), Pint, Larastan, `lint`, `lint:i18n` y `vue-tsc`. E2E parcial: los dos *specs* de calificaciones y el de cambio de grupo (8/8); las cuatro roturas de §14.5 dan rojo.
- Queda: suite completa, E2E real completo, Codex y revisores, PR.

**Revisiones hechas (2026-12-23).** `develop` integrado (los `PUT` de elementos heredan los bloqueos de #975 y #976). `security-reviewer`, `db-reviewer` (Sonnet, sin Codex), `doc-precheck` y `doc-reviewer`: sin Críticos ni Altos. Corregido: #996 (`PUT component-grades` devuelve solo lo enviado), #997 (prueba de dos centros), desempate de `transitions`, dos tests del repositorio que fallaban en la suite completa y los Medios de documentación. No aplicado: el Bajo de recuento de vetos (lo manda `funcional.md §14.2 P3`). Queda: suite completa, E2E real y PR.

**Cierre (2026-12-23).** Suite completa 2813 + 95 en verde en `ea1ea8b`; después se integró `develop` dos veces (afectados en verde). E2E real en verde: `alum` 26 y 59, `inf` 11 y el resto (`core`, `acad`, `curso-rollover`, `fam-unit`); `prl` no lanzado (no se toca). Tres fallos de la primera pasada de `alum` eran del entorno (el worker tenía el código anterior a `develop`): reiniciado, todo en verde. Sin Codex (no hay en la nube): revisores en Sonnet. Siguiente: `1.16-c` (competencias, `OPEN-CALIF-12`) o `1.16-d` (pantallas).

**1.15b-a (REQ-SEED, cimientos), 2026-12-23.** Rama `claude/project-thread-yna3r8`, en PR a `develop`. Implementada, revisada (seguridad, base de datos, documentación; sin Codex, revisores en Sonnet) y con `develop` integrado.

- Verificado: `composer test` 2982 pasan, 31 omitidos (suite completa, antes de integrar `develop`); tras integrarlo, 418 Pest (Seed, Architecture, Tenancy, esquema, grants), Vitest `scripts/` 99/99 y E2E `test:e2e:real:demo` 5/5.
- Decidido por el coordinador (no por el usuario): lotes en la cola `default` de `worker`, no en `long` (`RN-SEED-35`).
- Sin teléfonos (no hay fuente primaria del rango); el fallo de purga del E2E no tiene prueba que lo rompa.
- **Queda**: `1.15b-b` (estructura, inf, alumnado, familias). `1.16-b` ya está mezclada: su ampliación del bloque `calif` va en `-c` si cabe (`§16.3`). Para `-d`: `lib/e2e-purge.sh` borra también `seed_run_blocks` (`CA-SEED-054`).

**Vigencia de `1.18-a2` (2026-12-23, rama `claude/project-thread-bt5l5m`, sobre la de #944).** `REQ-INF/funcional.md §13.2` **aprobada** por Andres (A en `OPEN-INF-33` a `-35`). #944 mezclado; PR de documentación a `develop`. La implementación la lleva el hilo «Implementar Infantil 1.18-a2».
**`1.18-a1` (REQ-INF) implementada, PR a `develop` desde `claude/project-thread-nilcyi` (2026-12-22).** Módulo `inf` (solo API), veto de ratio, E2E `test:e2e:real:inf`. Verificado: suite completa 2738 + 25 omitidos y concurrencia 87 + 1 antes del cambio de bajas futuras; después, ficheros afectados 993/993 (Inf, Alum, Acad, Calif, Asistencia, Architecture) y E2E `inf` 5/5 (rojo con el recuento roto). `:alum`, `:prl` y principal solo en el CI. Decidido el 2026-12-23: una baja fechada a futuro ocupa plaza hasta esa fecha (`CA-INF-018`). Al desplegar: `migrate`, `platform:sync-registry`, `inf:grant-permissions`. #940 (Bajos). Siguiente: `1.18-a2`.
**#927, E2E real de los arreglos del PR #929 (2026-12-23, rama `claude/project-thread-d76ifp`)**: `CA-E2ECI-62`, 7 tests nuevos (`core` 26→32, `fam-unit` 6→7), detalle en `docs/proceso/e2e-real-ci.md §9.14`. En local (nube, imagen PHP propia): `core` 31/32 y `fam-unit` 6/7; los dos fallos (`CA-E2ECI-40`) eran del proxy del contenedor y pasan al excluir `.plataforma.test`. No ejecutados: las demás suites, `:prl` y `:alum` (los corre el CI). Codex no disponible: security y doc en Sonnet, sin Críticos ni Altos. Abierto: #945 (Baja, texto del `429` de exportación).

**Auditoría de instrucciones de Claude (2026-12-22)**: PR #941 mezclado (`b8022ce`): `ADR-097` y datos caducados. Segundo PR desde `chore/espera-ci-test-writer-contexto`: #942 (`espera-ci`), #939 (`test-writer` sin *worktree*) y `CLAUDE.md §2` sin duplicar las dos skills importadas (fuente única: las skills). `ADR-077` y `ADR-081` (`PROPUESTA`) piden traducción humana: se resuelve al decidirlos.

**`1.16-b` (2026-12-23)**: revisión de vigencia en `REQ-CALIF/funcional.md §14`, **APROBADA** por el usuario el 2026-12-23 (`OPEN-CALIF-31` = A). Sin código: siguiente, implementar `1.16-b` (tres tramos, `§14.3`). `1.16-a` tiene 15 operaciones, no 16.

**`0.10g-b` (2026-12-22, rama `claude/project-thread-kdxlc1`)**: imágenes por digest y acciones por SHA, con `comprobar-fijado.sh` en el job requerido de Trivy. Verificado: `comprobar-fijado` (109 referencias) y `test-fijado` en `b34ce57`; Pest y E2E en el CI del PR #921. Falta en el VPS (ventana): primer despliegue con digests (`podman inspect`) y reversión de `redis`; y ver en el *Dependency Dashboard* que Renovate detecta todo.

**Tests intermitentes (lote B, 2026-12-22)**: #535, #889, #814 y #866 corregidos (Auth, Prl y escalas: 437/437); #493 ya estaba corregido. Sin confirmar que el DNS fuera la causa de #814/#866 en el CI. Entorno de Pest en la nube: imagen propia `ubuntu:25.10` + `postgres:18` + `redis:8` con `dockerd`.

**`1.16-a` (calificaciones, solo API) TERMINADO el 2026-12-22, PR a `develop` desde `feature/REQ-CALIF-001-calif-api`.** 16 rutas, 4 tablas, permisos (el `docente` lista las evaluaciones de sus clases, decisión del usuario), #897 corregido. Verificado: suite completa 2681 + 25 omitidos, concurrencia 84 + 1; E2E real principal y `:alum` en verde (no `:prl`). Codex, security, db y doc: sin Críticos ni Altos, corregidos. Al desplegar: `migrate --database=pgsql_owner`, `platform:sync-registry`, `calif:grant-permissions`. **Deuda**: bloque `REQ-SEED` de calificaciones tras `1.15b`. Siguiente: elegir paso (`1.16-b` requiere `OPEN-CALIF-07` a `-09`).

**`0.10g-a` CERRADO y mezclado el 2026-12-22 (PR #909, `073dc00`, CI en verde)**: Trivy de imagen al construir y escaneo diario de lo desplegado. Comprobado en GitHub: las dos imágenes se construyen y escanean, el SARIF se sube; `workflow_dispatch` (run 51110442293) falla solo por `vite` 8.3.4 CRITICAL en el *lockfile* de `staging` (esperado hasta promover `develop`); con `simular_critico` (run 51112303772) falla además «Imagen · simulada». `main` solo avisa hasta la primera `v*` posterior a `v0.1.0`. *Code scanning* crea el check «Trivy» en los PR; no apareció en el commit de `develop` tras el run manual. Seguimiento: #903 a #908 (`postgres` caduca el 2027-01-05). Opcional sin hacer: hacer requerido «Prueba de los controles de escaneo». Siguiente de la serie: `0.10g-b`.

**`1.6f-a` (interfaz del backoffice, PR #930 desde `claude/project-thread-q8mj6l`, 2026-12-22)**: tramos 1-3 y correcciones de revisión hechos (`450e366` verificado: Pest Backoffice 209/209, Vitest backoffice 51/51, E2E real del backoffice 11/11; suite completa solo en el CI). Cierra #902. Revisiones: security y doc sin Críticos ni Altos, corregidos; sin Codex. Abiertos: #931 (códigos de respaldo no sirven, Media), #932 (accesibilidad sin verificar, Media), #933 (API de `/tenants`, Baja), #935 (5xx guardados en idempotencia de tenant, Media). Traducciones en/de/fr de MFA y códigos **revisadas por el usuario el 2026-12-22**. **Decisión del usuario (2026-12-22)**: `1.6f-b` incluye el arreglo de #931 (códigos de respaldo en el desafío y la reautenticación). Falta: CI en verde y mezclar; después `1.6f-b`.

**Proceso (2026-12-16)**: `explorer`, `triage-ci` y `doc-precheck` consultan primero a Nemotron, con Copilot de reserva (`ADR-093`, `ADR-095`). **Pendiente para la sesión**: anotar cada consulta en `docs/metricas-agentes.md` («Piloto: uso de Nemotron y Copilot», que dice cómo medirlo) y decidir el piloto el 2026-12-28. El CI · API de `develop` salió rojo en `7c73be4` (solo documentación) por dos tests intermitentes: #535 y el de `DoorApiTest` (#889).

**`ADR-084` (2026-12-22)**: ACEPTADO (`OPEN-084-01` B: construir antes del primer centro con datos reales, no ahora; `-02` A: nombres de hoy visibles sin sesión; `-03` A: Andres prueba en iPhone y Android con certificado válido en staging). `1.13-c` = `-c1` + `-c2`.

**Auditoría de lectura de asistencia (2026-12-22, decisión del usuario, sustituye a la confirmación del 2026-12-16 de no auditar)**: toda consulta de marcas o recuentos deja fila `read` (`asistencia.md §3.7`, `RN-ACAD-194` a `-196`). Listados: solo pases con marcas; sin cupo de lectura. Rama `claude/project-thread-c0ntsj`. E2E HTTP real verde, y rojo con la función rota. Para no competir por la base de pruebas con otro hilo, sirve un pod efímero propio (Postgres en `tmpfs`, Redis y API) con el *worktree* montado y `vendor` como `:O`.

**`1.13-b` CERRADO y mezclado el 2026-12-16 (PR #887, `18bf9f1`; CI 25 en verde). `1.13-a` y `1.13-b` completas; `1.13-c` sigue parado hasta `ADR-084`. Siguiente paso elegido el 2026-12-16: `1.16-a` (`1.18-a1` depende también de `1.13`); #885 (Baja) abierta. La lectura de marcas se audita desde el 2026-12-22 (nota de arriba). PR de Renovate: ninguno abierto. Detalle del tramo:** T1 (datos y permisos): migraciones `attendance_settings` y `attendance_alerts`, permisos `asistencia.aprobar` y `configuracion_asistencia.*`, ámbito `unidad_familiar`, `PersonEnrollmentDirectory`. T2 (servicios y endpoints 7 a 14): marcas, resumen, justificar/retirar, ajustes y alertas con el umbral evaluado dentro de la transacción del pase, OpenAPI, Pest, concurrencia y E2E HTTP `alum-timetable-asistencia-justificacion-http-real.spec.ts`. T3 (interfaz, `apps/web/src/modules/asistencia`): rutas `attendance-group-report`, `attendance-student`, `attendance-alerts` y `attendance-settings`, vistas `GroupReportView`, `StudentView`, `AlertsView` y `SettingsView` (DataTable local/page, sin dependencias nuevas), cliente `api/reports.ts`, textos en los cuatro idiomas (~95 claves nuevas, en/de/fr traducidas por la sesión como borrador: **pendiente revisión de `traductor`**, más de 15 claves), manuales docente, secretaría y dirección, y E2E de pantalla `alum-attendance-reports-real.spec.ts` (3 tests; registrado en `e2e-real-alum.sh` y `e2e-real-esperados.json`: `alum-browser` 56 a 59), verde en ejecución de ese solo spec y demostrado que falla con la justificación rota (envía solo el primer día) y con «Atender» sin llamada al servidor. La vista de familia (`unidad_familiar`) no se hace: es de `1.22`. Verificado hasta el último commit del tramo: Vitest 66/66 en `src/modules/asistencia` (141/141 con `navigation` y `architecture`), ESLint (sin errores; un aviso previo en `e2e/acad-timetable.spec.ts`), `vue-tsc -b` y `lint:i18n` limpios; ficheros afectados, no suite completa; el E2E final de todas las suites no se ha lanzado. Queda por hacer: revisión de `traductor` de en/de/fr, revisiones (db-reviewer, security-reviewer, Codex), E2E final completo (`espera-e2e`) y suite completa (`composer test`) antes del PR. Correcciones de revisión aplicadas (justificar bloquea el curso antes de mirar marcas, intervalo de marcas validado, replayer de idempotencia por usuario, curso en el predicado de `reachesEnrollment`, clave de idempotencia por intento en `StudentView`): 365/365 Pest (Asistencia, Architecture, concurrencia) y 10/10 Vitest de StudentView, Pint, Larastan, ESLint, lint:i18n y vue-tsc limpios; sin suite completa ni E2E final.





**`1.13-a1` y `1.13-a2` MEZCLADOS en `develop` (2026-12-15; PR #884 y #886, CI en verde)**: interfaces de `acad`/`alum`, módulo `Asistencia`, endpoints 1 a 6 y pantalla móvil del pase. Verificado: Pest completo 2532 + 25 omitidos, `Concurrency` 79 + 1, Vitest 2391, E2E real principal y `:alum` en verde; sin probar el S3 real. Abierto: #885 (Baja, «mis grupos»). Detalle de tramos y revisiones en `docs/proceso/memoria-archivo.md` si se archiva.

**`1.14d-b` en PR (2026-12-15)**: buscador de conserjería con todo el alumnado vivo (`ADR-094` ACEPTADA, `OPEN-094-01` A y `-02` A). Verificado sobre `8933b67`: Pest completo 2450 pasados + 25 omitidos, `Concurrency` 75 + 1, Larastan, Pint, Vitest 2361, ESLint (1 aviso previo) y vue-tsc; E2E real `:prl` 21/21 y demostrado que E1 falla con el universo anterior. Codex: aprobado sin hallazgos. `security-reviewer`: 1 Medio (#879: las autorizaciones de tercero previas siguen vigentes sin unidad ni vínculo; opción A **confirmada por el usuario el 2026-12-15**). `doc-reviewer`: #880 corregido. Abiertos: #878 (E2E intermitente, Baja). Staging sin desplegar con `1.14d`.

**`1.14d-a` CERRADO y mezclado (2026-12-12; PR #868, `8b443f0`; CI 25 en verde)**: retirada automática de las autorizaciones de salida autónoma al revocar, quitar la representación legal, dar de baja el vínculo o el tutor (`AutonomousExitWithdrawal`, `GuardianLinkService`, `GuardianService`; `RN-PRL-24` c, `RN-FAM-UNIT-94`, `CA-PRL-060`). Verificado sobre `7f63398`: Pest paralelo 2446 pasados + 25 omitidos (suite completa), `Concurrency` 75 + 1 omitido, E2E real principal, `:alum` y `:prl` (19/19) verdes; demostrado que el E2E `CA-PRL-060` y el Pest fallan con la retirada de `revoke()` desactivada. La baja del tutor solo está cubierta por Pest (no por E2E: rompería el escenario compartido). Codex (2 rondas): aprobado sin hallazgos; `security-reviewer` acotado: sin hallazgos (observación fuera del diff: #867); `doc-reviewer`: 3 Medios y 3 Bajos, corregidos en `0190239`. Intermitente ajeno: #866 (`SamlCatalogTest`). No se probó el S3 real. Siguiente: `1.14d-b` (buscador de conserjería; requiere `ADR-094`).

**`1.11d` CERRADO el 2026-12-10** (solo pruebas, sin cambios de producción): Pest negativo de `RN-ACAD-85`, `-86` y `-88` y de PATCH/DELETE de escalas, y 2 E2E reales nuevos en `acad-scales` (pantalla y HTTP real con `RealSession`), demostrado que fallan al romper cada función. Verificado: Pest 2441 pasados + 25 omitidos, `Concurrency` 75, E2E real principal 24+… y `:alum` verdes. Codex: 2 Medios y 1 Bajo; aceptados 2 (aserciones de estado completo y `is_passing`), descartada la dependencia serial entre tests del E2E (patrón del repo). `RN-ACAD-88` solo se demostró roto en el E2E HTTP. PR pendiente de mezclar al escribir esto.

**`1.14c` CERRADO el 2026-12-09**: `1.14c-a` (PR #858, `a1f76c6`) y `1.14c-b` (PR #859, `726ed43`) mezclados en `develop`; CI de `develop` en verde tras la mezcla. E2E real: principal y `:alum` verdes, `:prl` 18/18; no se probó el S3 real del proveedor. `AuditView.spec.ts` salió intermitente una vez en el Vitest completo (pasa aislado; sin issue).



**Cierre de sesión 2026-12-14**: sin cambios de código desde el 2026-12-12; `develop`=`069d8dd`, limpio; CI de `develop` en verde (Web, API, Imágenes y despliegue, E2E real). PR de dependencias abiertos, los tres con CI en verde (25 checks OK, 1-3 omitidos) y sin mezclar por norma (`automerge: false`): Renovate #870 (wrangler 4.173.1) y #869 (`@lhci/cli` 0.17.0), Dependabot #861 (carbon 3.15.2); se pueden mezclar cuando el usuario lo decida. Siguiente paso sin cambios: lo de abajo (`1.14d-b` primero).

**Proceso (2026-12-14, PR #873, #874 y el de esta rama)**: `ADR-093` es ahora **Nemotron como lector auxiliar** (`infra/tools/nemotron-ask`, skill `consulta-nemotron`, piloto hasta el 2026-12-28); el ADR que preveía `1.14d-b` pasa a ser **`ADR-094`**. `gh`, `git push` y `git merge` ya no piden confirmación. `implementer`, `test-writer`, `security-reviewer` y `spec-writer` precargan además `auditoria`, `frontend-spa`, `colas-y-workers` o `datos-personales` según su papel. Dependencias abiertas con CI en verde: #870, #869 y #861.

**Siguiente paso (cierre de sesión 2026-12-12)**: `develop`=`8b443f0`, limpio y sin PR de Renovate abiertos. Hecho hoy: confirmaciones jurídicas de `1.14c` resueltas, staging igualado a `c961fca` (8 contenedores `healthy`, 0 centros), `1.14d-a` mezclado y `1.6f` (interfaz del backoffice, `apps/backoffice`) añadido al plan (PR #865; falta su especificación). Orden propuesto: (1) `1.14d-b` (buscador de conserjería con alumnado sin unidad ni vínculo): `architect` escribe `ADR-094` (enmienda `OPEN-068-06` de `ADR-068` y la decisión (a) de `ADR-092`) y hace falta un método nuevo que enumere alumnado vivo sin que `fam_unit` importe `alum` (`INV-007`); afecta a tests/E2E con conteos fijos (`Luc`, `Noel`); (2) alternativas: `1.13` asistencia o `0.10g-a`; (3) el usuario aplaza crear un centro de prueba en staging (por API de plataforma: `bo:create-admin` con MFA, `bo:allow-ip`, `POST /tenants`). Abiertos: #866 (test SAML intermitente, Baja), #867 (ámbito en `GuardiansController::update/destroy`, Baja). No encadenar pasos sin cierre previo.

**Por confirmar con el usuario**: nada de `1.14c` queda por decidir. Confirmación jurídica 1 **cerrada el 2026-12-12**: la restitución del tutor NO revive la autorización de salida autónoma (retirada automática y definitiva, `1.14d-a`). La 2 (`GET /door/students` no devuelve alumnado sin unidad familiar ni vínculo) está **aprobada y pendiente de `1.14d-b`** (buscador de conserjería; requiere `ADR-094`, que enmienda `OPEN-068-06` de `ADR-068` y la decisión (a) de `ADR-092`).

**#853** cerrado (PR #856, `be30b9c`); reiniciar *workers* al desplegar.

`CA-E2ECI-61` CUMPLIDO (2026-12-07): el usuario revisó el artefacto; única incidencia #846 (diálogo de confirmación desbordado), corregida y mezclada (PR #847, `1864411`).

**Otros pendientes sin fecha**:
- `decode-uri-component` (alerta 69): resuelta el 2026-12-10 (PR #860, `cd8e4fb`) con `override` a 0.5.1 en `apps/web` (la 0.5.1 es solo ESM; el único consumidor, `source-map-resolve` de `stylus`, no se usa en el proyecto). Retirar el `override` cuando `stylus`/`shadcn-vue` dejen de depender de él (#430, #144).
- `0.10g-a`: cerrado (ver «Trabajo en curso»); #734 cerrado (#144 sigue abierto mientras exista el `override`).
- Desplegar `develop` en staging (hecho el 2026-12-12 hasta `c961fca`; falta `1.14d-a`): `./infra/install.sh sha-<7> --user --with-mailpit`, `daemon-reload`, `restart plataforma-migrate.service` (`Result=success`), `restart api@1 web traefik worker worker-long`; se accede con `ssh -i ~/.ssh/staging_ed25519 -o IdentitiesOnly=yes deploy@panel.adagiox.eu` (certificado de pruebas; `panel` solo responde en `/api/platform`).
- #844 (2026-12-08): resuelto con `overrides` de npm: `glob` 14.0.6 en `apps/web` y `apps/landing`; `minimatch` 11.0.11 solo en `apps/web` (la 11.0.9 recibió una alerta baja el 2026-12-08). Retirarlos cuando los paquetes padre pidan versiones corregidas. Quedan 8 altas de `npm audit` en `apps/web` (`decode-uri-component`, `zod`; ya existían, #366).
- Renovate (cierre 2026-12-08): ningún PR abierto. #840, #841 y #843 (Dependabot) mezclados el 2026-12-07.
- #849 (2026-12-08): la prueba de capturas agotó los 30 s en el CI tras #847; límite de 90 s. Vigilar la duración del job `resto`.
- #826 (carrera en `core-auth-real`, arreglada en PR #830): vigilar los `push` a `develop`.
- Bajo: cabecera de `README.md` y su recuento de ADR, en el próximo cierre de fase (`CLAUDE.md §6.7`).
- Bajo: `RUNBOOK.md` dice en un punto que `CS-07` no tiene evidencia y en otro la registra completa.

## `0.10e-c` · staging (`[~]`, no cerrado; #685)

Detalle completo (evidencias `CS-*`, SELinux, `cloud-init`, trampas de Quadlet): archivo, «Archivado el 2026-12-07», y memoria `project_vps_staging_euronodes_estado`.

- VPS `adagiox-stg-lis-01`: 8 contenedores `healthy`, SELinux `Enforcing` persistente, TLS de pruebas (a 2026-11-16). Repo en `~/plataforma-educativa`, entorno en `~/.config/plataforma/`. `SecurityLabelDisable=true` solo en Traefik, provisional hasta `0.10e-d`.
- **Falta**: `CS-02` (promoción con etiqueta, cuando el usuario la pida), `CS-17` (E2E real en contenedor de un solo uso: necesita especificación), `CS-19` (relay SMTP real). `CS-05` sin cabeceras de seguridad (#704). `CS-10` a `-16` son de `0.10e-d`/`-e`.
- Tras actualizar `cloud-init`, comprobar que no vuelve el `bootcmd` que pone SELinux en `permissive`; una instancia nueva lo traería.
- Lecciones: `plataforma-migrate` es *oneshot* (`restart`, nunca `start`); Quadlet descarta en silencio un `Label=` con espacios o `\.`; sin `pcntl` los workers no paran; enmascarar `sourcerange` al inspeccionar labels.
- **Del usuario**: aceptar `ADR-088` (`OPEN-088-05`), elegir relay SMTP y dominio de envío, pasar ACME a producción, purga de la IP antigua en GitHub Support, quitar la clave `claude-staging` del VPS al terminar, borrar los `*.bak` del VPS tras elegir relay, decidir si `worker-long` necesita variables S3 (`1.6f`, `apps/backoffice`: especificación aprobada el 2026-12-14 en `docs/modulos/REQ-BO/interfaz.md`, `OPEN-BO-UI-01..10` en A, `ADR-096` `ACEPTADA` el 2026-12-22 (copia verificada en el CI, colores neutros; ojo al `<style>` en línea del `Select` con la CSP); siguiente: `1.6f-a`), ticket opcional a Euronodes.

## Landing `adagiox.com` (publicada el 2026-11-14; #579)

Cloudflare Workers; despliegue con push a `main` que toque `apps/landing/**` + aprobación en `landing-production`. **Falta**: DS de DNSSEC en Arsys (y luego las otras tres zonas), HSTS a un año (`apps/landing/scripts/headers.mjs`; fecha prevista 2026-11-21, ya pasada), DMARC de `.com` a `reject` según informes, probar `wrangler rollback` con contenido distinto, `security.txt` (diferido); del usuario: bloqueo de transferencia en Arsys y *Certificate Transparency Monitoring*. Regenerar la captura `sign-in` tras `1.15a`.

## Decisiones vigentes

Canónicas en `docs/adr/` y `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md §18`. Las que más condicionan: `049`/`050`/`069` (Codex), `056` (estandarización de módulos; ampliar excepciones exige aprobación), `061` (PostgreSQL 18: no mezclar postgres 19 sin ADR), `068` (autorizados y entrega de menores), `076` (S3; Garage nunca en servidores), `091` (E2E completo en cada PR).

**Ola 1 y ronda de decisiones (2026-11-14)**: `ADR-078`, `079`, `080`, `082`, `083` aceptadas; aprobadas `S-2`, `REQ-CALIF`, `REQ-INF` (`§1.1`) y `REQ-ACAD` solo `1.13-a`/`-b` (`1.13-c` parado hasta `ADR-084`). **Sin decidir**: `ADR-077`, `ADR-081`, `OPEN-SEED-04`, `OPEN-COM-28`, `OPEN-INF-12`, `OPEN-ACAD-56` (revisión de `architect` y `security-reviewer` antes de `1.13-a`), aprobación de `REQ-COM`. **Sin escribir**: `ADR-084` (sin conexión), `ADR-085` (categoría especial).

**Condiciones jurídicas antes de datos reales**: `OPEN-INF-04/-11/-16`, `OPEN-ACAD-47/-57`, `OPEN-CALIF-24/-27`, `OPEN-COM-25`, `OPEN-079-06/-15`, firma de `ADR-082`, y lo que marca `docs/cumplimiento/preguntas-abiertas.md` (`OPEN-STO-*`). **Riesgos aceptados por el usuario**: P-15/P-16 de `ADR-083` no son condición; conformidad S3 con el proveedor real sin probar.

**Series `0.10`**: VPS Linux europeo; marca, correo, copias y staging pendientes. No re-preguntar salvo decisión nueva.

## Bloqueantes

| ID | Descripción | Impacto |
|----|-------------|---------|
| H0 | Sin centro piloto ni ficheros de exportación de GQdalya | Salida de fase 1, `REQ-ONB-003` |
| OPEN-11 | Dónde se aloja el piloto (WSL2 no vale) | Hito H0 |
| OPEN-07 | Entidad jurídica y contrato de encargado de tratamiento | Datos reales y facturación |
| OPEN-08 | Dominio y DNS con API para certificado comodín | Multi-tenant |
| OPEN-09 | Proveedor de correo (`OPEN-079-01`, `-02`) | `REQ-AUTH`, `REQ-COM` |
| OPEN-10 | Copias en proveedor distinto del host | `REQ-BKP` |

## Problemas abiertos

La lista completa está en GitHub (`gh issue list`). Los que conviene tener presentes:

- **Media**: #6, #45, #60, #69, #81, #89, #141, #142, #261, #305, #348, #453, #457, #582, #583, #606, #621, #704, #737, #742, #744.
- **Antes de datos reales**: #371 (purga física de tenant, `1.23b`).
- **De `1.14`**: consentimiento de imagen en en/de/fr, `CA-FAM-UNIT-084`, #470, #471, #475; `SECURITY.md`/`PRIVACY.md` sin reflejar la salida de código hacia Codex (#446 cerrado: comprobar).
- **Del E2E en el CI**: #793, #796, #805, #811, #814, #815, #817, #818, #836.
- **#744**: falta comprobar *secret scanning* y *push protection* y revisar las medidas con `security-reviewer`. Sin decidir: CodeQL o gitleaks en el CI.
- **Codex (#555)**: las reglas `allow` fijan la versión `1.0.6` del plugin (cambiarla al actualizar); sin probar una revisión real con ellas.

## Lecciones de proceso y entorno

1. «Falta cobertura» puede esconder bugs: no se cierra hasta que el test nuevo pase.
2. Ningún subagente actúa fuera de su encargo: para y reporta (#150).
3. «Pasa en local» no es «pasa en CI»: analizar y *lint* sobre el estado final completo.
4. No lanzar a la vez dos suites, ni revisores que ejecuten Pest durante la suite (base compartida, #226).
5. El guion del E2E real se detiene en la primera suite que falla: eso es ejecución **parcial**, no verde. Antes de romper un job a propósito, comprobar en el guion en qué job corre la *spec*.
6. Un E2E intermitente puede ser una carrera real: capturar traza y DOM antes de reintentar.
7. El gancho de ramas protegidas lee toda la orden (también `heredoc`): SHA de 40 hex y nombres de rama literales. En `develop` bloquea `push --delete`: usar `gh pr merge --squash --delete-branch`.
8. Migraciones: `php artisan migrate --database=pgsql_owner`. Contenedores: `podman exec -w /var/www/html plataforma-api …`, `-w /app plataforma-web`; `podman start plataforma-api` antes de la suite; reconstruir la imagen cuando cambie su `Containerfile`. Pest con `-d memory_limit=512M` (#106). SPA en `demo.plataforma.test:5173`.
9. Los tests que leen `infra/quadlet` se saltan en el contenedor de desarrollo: esperar al CI. `Fixes #A y #B` solo cierra el primero. No fiarse del nombre de un módulo (`REQ-INF` es Educación Infantil).

10. El limitador de acceso (10/min por centro e IP, 5/min por correo) puede agotarse en el E2E `:prl`: los *helpers* de inicio de sesión por navegador deben esperar el `Retry-After`. Si la base `plataforma_test_3` queda con residuo (función duplicada), se recrea con `infra/containers/postgres/bases-test-paralelo.sh 6 --recrear`.
