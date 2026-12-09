# memory.md — Estado del proyecto

> Fichero de estado entre sesiones. Claude lo lee al arrancar y lo actualiza tras cada hito.
> Solo estado **vigente**. Lo cerrado y mezclado se resume en 1-3 líneas; el detalle original, íntegro, está en `docs/proceso/memoria-archivo.md` (último volcado: «Archivado el 2026-12-07») y `docs/historial/`. Si supera ~150 líneas o ~12 KB, archiva lo antiguo en `docs/proceso/`.

---

## Estado actual

**Fase 0** cerrada en la práctica (lo pendiente de `0.10`-`0.12` es sobre todo negocio; ver «Bloqueantes»). **Fase 1: bloques A, B y C completos; bloque D en curso** (`1.14`, `1.15` completas; `1.14b` cerrada con `-d1` por `OPEN-PRL-01` A; `-d2` es ahora el paso `1.14c`; `-d3`/`-d4` heredadas de `1.19a` y `1.13`+#453, no ejecutables). Serie `E2E-CI` (`b` a `e`) cerrada y mezclada: E2E real completo en el CI, tres jobs (`alum`, `core`, `resto`).

**Ramas (2026-12-08)**: `main`=`12a9834` (`v0.1.0`); `staging`=`9c8cc53`, por detrás de `develop`.

**Centro `demo`**: `tests/Support/e2e-real-tenant.php setup demo` (admin `e2e-admin@example.com`); `npm run test:e2e:real` lo recrea con otra contraseña (permitido sin pedir permiso). Demo persistente = `REQ-SEED` (`1.15b`).

**Lecciones para subagentes en *worktrees***: (1) comparten `.git`: antes de commitear, `git fetch` + `git log --oneline -3`; (2) `isolation: "worktree"` debe partir de la rama actual (comprobar dentro la primera vez); (3) `curl` no sustituye una prueba de navegador real (#71). Vigilar informes poco fiables de agentes Haiku.

## Trabajo en curso

**`1.14c` · `1.14c-a` (API) terminada el 2026-12-09**, rama `feature/REQ-PRL-1-14c-salida-autonoma`, con PR a `develop` (al mezclarse queda cerrada). `ADR-092` y especificación aprobados. Verificado sobre `461a4b4` más documentación: suite completa 2436 `Unit`+`Feature` y 75 `Concurrency` en verde (26 omitidos), Pint y Larastan limpios. E2E real local del 2026-12-08 (antes de las correcciones y de mezclar #856): principal 40/40, `:prl` 14/14, `:alum` 75/75; `E2E-1c-1` falla con la función rota. Revisiones: Codex (2 rondas, sin hallazgos), `security-reviewer` y `db-reviewer` sin Crítico/Alto/Medio, documentación (6 Medios corregidos). Abiertos: #857 (4 Bajos de base de datos; B-1 y B-4 corregidos), #854 (intermitente), #852. Las bases locales conservan el nombre truncado de la FK corregida (no se recrearon; el CI parte de limpio).

**`1.14c-b` T1 (fam-unit web + nombres en la API) terminado el 2026-12-09** en `feature/REQ-PRL-1-14c-b-pantallas` (sin push): API con `recorded_by_display_name`/`withdrawn_by_display_name`, `api/autonomous-exit.ts`, sección «Salida autónoma» en la ficha, pantalla `/configuracion/salida-autonoma`, `TermsKind` ampliado, locales es/en/de/fr, tests. Verificado (ficheros afectados): Pest `AutonomousExitApiTest` 9/9 y `FamUnitOpenApiTest` 9/9, Vitest `src/modules`+`src/navigation` 1540/1540, vue-tsc, ESLint (0 errores) y `lint:i18n` limpios. **Queda para T2**: tipos y pantalla de conserjería en `apps/web/src/modules/prl` (indicador «Puede salir solo», botón «Registrar salida autónoma»), `E2E-1c-2` registrado en el script de E2E real (y demostrar que falla), documentación de módulo, suite completa y E2E real (los lanza la sesión).

**`1.14c-b` T2 (conserjería web + `E2E-1c-2`) terminado el 2026-12-09** en `feature/REQ-PRL-1-14c-b-pantallas` (sin push): `AutonomousExitDialog.vue`, indicador y botón en `DoorStudentView`, tipos y locales `prl.autonomousExit.*`, `DoorStudentView.autonomous.spec.ts`, `e2e/prl-autonomous-exit-real.spec.ts` (último de `e2e-real-prl.sh`, alumno `E2E_A_STUDENT_4` nuevo en el *seed*), documentación de `REQ-PRL` (informe `1.14c-b`, deriva C-1c-9). Verificado (ficheros afectados): Vitest `src/modules/prl` 98/98, vue-tsc, ESLint (0 errores; 3 avisos Prettier ajenos), `lint:i18n`, E2E-1c-2 4/4 y fallando con la función rota. **Queda con certeza**: suite completa (`composer test` y Vitest), E2E real completo (`espera-e2e`), revisiones (Codex, `security-reviewer`, `doc-reviewer`), manuales, CHANGELOG, documentación del módulo web y PR.

**Por confirmar con el usuario**: (1) una autorización de salida autónoma vuelve a valer sin firma nueva si el tutor revocado se restituye (`RN-PRL-24` (c); junto con la validación jurídica); (2) `GET /door/students` no devuelve alumnado sin unidad familiar ni vínculo.

**#853** cerrado (PR #856, `be30b9c`); reiniciar *workers* al desplegar.

`CA-E2ECI-61` CUMPLIDO (2026-12-07): el usuario revisó el artefacto; única incidencia #846 (diálogo de confirmación desbordado), corregida y mezclada (PR #847, `1864411`).

**Otros pendientes sin fecha**:
- **Al terminar `1.14c` (pedido por el usuario el 2026-12-08)**: corregir `decode-uri-component` (alerta Dependabot alta nº 69, `apps/web`, desarrollo; corregida en 0.5.1, probablemente con `overrides`; #430, #144).
- `1.11d` sigue `[~]` en el plan (pruebas negativas Pest y E2E real de escalas, demostrando que fallan).
- `0.10g-a` (Trivy de imágenes), tras decidir `OPEN-090-13` a `-19`.
- Desplegar `develop` en staging (incluye mailpit 1.34.1): `./infra/install.sh sha-<7> --user --with-mailpit`, `daemon-reload`, `restart plataforma-migrate.service` (`Result=success`), `restart api@1 web traefik worker worker-long`.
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
- **Del usuario**: aceptar `ADR-088` (`OPEN-088-05`), elegir relay SMTP y dominio de envío, pasar ACME a producción, purga de la IP antigua en GitHub Support, quitar la clave `claude-staging` del VPS al terminar, borrar los `*.bak` del VPS tras elegir relay, decidir si `worker-long` necesita variables S3 y si se planifica `apps/backoffice`, ticket opcional a Euronodes.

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

- **Media**: #6, #45, #60, #69, #81, #89, #141, #142, #261, #305, #348, #453, #457, #582, #583, #606, #612, #621, #704, #737, #742, #744.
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
