# memory.md — Estado del proyecto

> Fichero de estado entre sesiones. Claude lo lee al arrancar y lo actualiza tras cada hito.
> Solo estado **vigente**. Lo cerrado y mezclado se resume en 1-3 líneas; el detalle original, íntegro, está en `docs/proceso/memoria-archivo.md` (último volcado: «Archivado el 2026-12-07») y `docs/historial/`. Si supera ~150 líneas o ~12 KB, archiva lo antiguo en `docs/proceso/`.

---

## Estado actual

**Lote C de seguridad (2026-12-22, rama `claude/project-thread-kl5aur`)**: #612 (purgas con `PrivateObjectStore`, `OPEN-CORE-71` = A; el resto de llamadas a `Storage` sigue en `S-2`), #867 (no explotable: las escrituras de `familia` solo admiten `todos`) y #620 (teardown E2E). Bajos abiertos de la revisión: resolutor sin `applicableScopes` y borrado S3 fallido no detectado.

**Fase 0** cerrada en la práctica (lo pendiente de `0.10`-`0.12` es sobre todo negocio; ver «Bloqueantes»). **Fase 1: bloques A, B y C completos; bloque D en curso** (`1.14`, `1.15` completas; `1.14b` cerrada con `-d1` por `OPEN-PRL-01` A; `-d2` es el paso `1.14c`, cerrado y mezclado; `-d3`/`-d4` heredadas de `1.19a` y `1.13`+#453, no ejecutables). Serie `E2E-CI` (`b` a `e`) cerrada y mezclada: E2E real completo en el CI, tres jobs (`alum`, `core`, `resto`).

**Ramas (2026-12-12)**: `main`=`12a9834` (`v0.1.0`); `staging`=`7b91419` (promocionada el 2026-12-22, sin desplegar: el usuario no quiere desplegar de momento); en el VPS, `c961fca` (2026-12-12).

**Centro `demo`**: `tests/Support/e2e-real-tenant.php setup demo` (admin `e2e-admin@example.com`); `npm run test:e2e:real` lo recrea con otra contraseña (permitido sin pedir permiso). Demo persistente = `REQ-SEED` (`1.15b`).

**Lecciones para subagentes en *worktrees***: (1) comparten `.git`: antes de commitear, `git fetch` + `git log --oneline -3`; (2) `isolation: "worktree"` debe partir de la rama actual (comprobar dentro la primera vez); (3) `curl` no sustituye una prueba de navegador real (#71). Vigilar informes poco fiables de agentes Haiku.

## Trabajo en curso

**`1.18-a2` (REQ-INF), tramo 1 de 3 HECHO (2026-12-23, rama `claude/project-thread-ay3hec`, sin PR).** Tres tablas, `config/inf.php`, `ciclo_infantil.aprobar`, contribución posterior a guardar y `occupyingEnrollmentsOfGroup` en `alum`, y *endpoints* de autorización (`CA-INF-010`, `-013`, `-100`). Verificado: 716/716 Pest (ficheros afectados: Inf, Alum, Asistencia, Calif, Architecture, permisos/roles/registro de Core y concurrencia de Inf), Pint y Larastan; suite completa y E2E sin ejecutar. Falta: tramo 2 (excepciones, consumo, aforo, veto de anulación, estado de ratio) y tramo 3 (registro diario, E2E). Al desplegar: `migrate --database=pgsql_owner`, `platform:sync-registry`, `inf:grant-permissions`.
**Vigencia de `1.18-a2` (2026-12-23, rama `claude/project-thread-bt5l5m`, sobre la de #944).** `REQ-INF/funcional.md §13.2` **aprobada** por Andres (A en `OPEN-INF-33` a `-35`). #944 mezclado; PR de documentación a `develop`. La implementación la lleva el hilo «Implementar Infantil 1.18-a2».
**`1.18-a1` (REQ-INF) implementada, PR a `develop` desde `claude/project-thread-nilcyi` (2026-12-22).** Módulo `inf` (solo API), veto de ratio, E2E `test:e2e:real:inf`. Verificado: suite completa 2738 + 25 omitidos y concurrencia 87 + 1 antes del cambio de bajas futuras; después, ficheros afectados 993/993 (Inf, Alum, Acad, Calif, Asistencia, Architecture) y E2E `inf` 5/5 (rojo con el recuento roto). `:alum`, `:prl` y principal solo en el CI. Decidido el 2026-12-23: una baja fechada a futuro ocupa plaza hasta esa fecha (`CA-INF-018`). Al desplegar: `migrate`, `platform:sync-registry`, `inf:grant-permissions`. #940 (Bajos). Siguiente: `1.18-a2`.
**#927, E2E real de los arreglos del PR #929 (2026-12-23, rama `claude/project-thread-d76ifp`)**: `CA-E2ECI-62`, 7 tests nuevos (`core` 26→32, `fam-unit` 6→7), detalle en `docs/proceso/e2e-real-ci.md §9.14`. En local (nube, imagen PHP propia): `core` 31/32 y `fam-unit` 6/7; los dos fallos (`CA-E2ECI-40`) eran del proxy del contenedor y pasan al excluir `.plataforma.test`. No ejecutados: las demás suites, `:prl` y `:alum` (los corre el CI). Codex no disponible: security y doc en Sonnet, sin Críticos ni Altos. Abierto: #945 (Baja, texto del `429` de exportación).

**Auditoría de instrucciones de Claude (2026-12-22)**: PR #941 mezclado (`b8022ce`): `ADR-097` y datos caducados. Segundo PR desde `chore/espera-ci-test-writer-contexto`: #942 (`espera-ci`), #939 (`test-writer` sin *worktree*) y `CLAUDE.md §2` sin duplicar las dos skills importadas (fuente única: las skills). `ADR-077` y `ADR-081` (`PROPUESTA`) piden traducción humana: se resuelve al decidirlos.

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