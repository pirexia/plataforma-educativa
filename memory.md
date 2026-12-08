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

**`1.14c` (2026-12-08)**, rama `feature/REQ-PRL-1-14c-salida-autonoma`: especificación y `ADR-092` APROBADOS. **`1.14c-a` implementada entera (T1, T2, T3a, T3b)**; subida, sin PR. T3b: `autonomous_exit_authorization` en `StudentMovement` (`autonomousExitPublicIds`), `E2E-1c-1` (`prl-autonomous-exit-api.spec.ts`, esperados `prl` = 14) y *seed* `door` con alumnado; `door academico` (solo guion de `prl`) añade curso activo y matrícula, porque `curso-secretaria-real` activa el suyo en un centro `door`; `E2E-1c-1` usa un tercer centro (`demo3`). Verificado (2026-12-08, sobre `ddb5b44`): 414/414 Pest (`Feature/FamUnit` + `Feature/Prl`), `--group=arch` 240/240, Pint y Larastan limpios, `vue-tsc` y ESLint sin errores, `test:e2e:real:prl` 14/14, `E2E_ONLY=fam-unit` 6/6; con la función rota (edad, faceta de alumno en la lista, `withdrawn_at`) `E2E-1c-1` falla. `Concurrency` no relanzada desde T3a (75 y 1 omitido). **SIGUIENTE**: suite completa (`composer test`), E2E real final (sesión), revisiones y PR; después `1.14c-b` (pantallas y `E2E-1c-2`; la representación da `recorded_by` como `public_id` sin nombre y la pantalla pide «quién la registró»; `types` de `apps/web/src/modules/prl` sin el campo nuevo). `migrate:fresh` sobre base ya migrada falla (#852). **Suite completa (2026-12-08)**: `Unit`+`Feature` 2427 en verde, 25 omitidos y 2 rojos; `Concurrency` 75 en verde, 1 omitido. Un rojo corregido (nombre de *helper*, `CA-060-08`); el otro (`{stage}` en la ruta, `ADR-051`) corregido por decisión del usuario: `PUT` con la etapa en el cuerpo y `DELETE` por `public_id`. **E2E real verde (2026-12-08)**: principal 40/40, `:prl` 14/14, `:alum` 75/75. Antes hubo 4 rojos en `:alum` por #853 (Alta, preexistente: `ExecuteUserImport` deja el usuario en el *worker*; se corrige en rama `fix/` aparte) y 1 intermitente (#854). **Siguiente**: #853, revisiones de `1.14c-a` (Codex, `security-reviewer`, `db-reviewer`, documentación) y PR.

**Corte por límite de uso (2026-12-08).** #853: rama `fix/REQ-CORE-003-actor-en-worker` subida, **sin PR**; arreglo y tests hechos (35/35), E2E principal + `:alum` en el mismo *worker* verde, Codex (2 rondas), `security-reviewer` (sin hallazgos) y `doc-reviewer` (1 Bajo, corregido). Suite local: 2394 en verde y 2 rojos por tener las bases de test el esquema de la rama `1.14c-a` (el CI lo verifica en limpio). Queda por triar un Medio de la 2.ª ronda de Codex (el `AdminActionLog::creating()` de un test no se limpia): a priori descartable, porque cada test arranca una aplicación y un despachador nuevos, pero **sin comprobar**. Cierre de sesión (2026-12-08): ningún PR abierto, tampoco de Renovate. Las bases de desarrollo y de test tienen el esquema de `1.14c-a` (en la rama `fix/` la suite local da 2 rojos por ello). **Falta**: triarlo, `pr-check`, PR a `develop`, `espera-ci`, mezcla, cerrar #853 (decir que no se añade reinicio global de guards). Después: revisiones y PR de `1.14c-a` (no iniciadas), con fila de Codex y de agentes en métricas.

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
