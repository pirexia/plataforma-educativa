# memory.md — Estado del proyecto

> Fichero de estado entre sesiones. Claude lo lee al arrancar y lo actualiza tras cada hito.
> Solo estado **vigente**. Lo cerrado y mezclado se resume en 1-3 líneas; el detalle original, íntegro, está en `docs/proceso/memoria-archivo.md` (último volcado: «Archivado el 2026-12-23») y `docs/historial/`. Si supera ~150 líneas o ~12 KB, archiva lo antiguo en `docs/proceso/`.

---

> **Desde `ADR-098`**: las notas de «Trabajo en curso» nuevas están en `docs/pendiente/memoria/`; léelas junto a este fichero.

## Estado actual

**Fase 0** cerrada en la práctica (lo pendiente de `0.10`-`0.12` es sobre todo negocio; ver «Bloqueantes»). **Fase 1**: bloques A, B y C completos; bloque D en curso. Once módulos en la API. El detalle por paso está en `PLAN-IMPLEMENTACION.md`, `CHANGELOG.md` y el archivo.

**Ramas** (2026-12-24): `main`=`v0.1.0`; `staging`=`7b91419`, sin desplegar (el usuario no quiere desplegar de momento); en el VPS, `c961fca`.

**Centro `demo`**: `tests/Support/e2e-real-tenant.php setup demo` (admin `e2e-admin@example.com`); `npm run test:e2e:real` lo recrea (permitido sin pedir permiso). Demo persistente = `REQ-SEED`.

## Trabajo en curso

Las notas nuevas van en `docs/pendiente/memoria/`. Estado a 2026-12-29 (notas íntegras en `docs/proceso/memoria-archivo.md`):

- **Infantil (`1.18`)**: `-a1` a `-e2b` mezcladas (PR #1184). Diferidas `-f` a `-j`; familia en `1.22`. Sin decidir: #1134 punto 1. La regla de `#1149` (no valida quien escribió contenido) sigue como [DERIVADA] sin confirmar.
- **Boletines (`1.17-b`)**: en curso en otro hilo.
- **Siguiente paso**: `S-2` (almacén de objetos por centro, especificación aprobada), a la espera de su revisión de vigencia.
- **Modelos externos**: Nemotron y Copilot retirados (28-12); Codex sigue (`ADR-069`).
- **Por confirmar con el usuario**: `ApproverIndependence` (#971); `OPEN-SEED-16`.
- **Criterios de sesión sin aprobación del usuario (reversibles)**: en la demo, concertado 3-6, máximos por grupo y recogida por un tutor (`1.15b-b`/`-c`); en el aviso por faltas, solo tutores legales y sin el tutor de grupo.
- **Pendiente de decisión o revisión**: #289 punto 4 (producto); textos legales de #488 (revisión humana); #1123 punto 3 (skill `postgres-rendimiento`).
- **En local (Andres), antes de migrar**: «Rol de purga» de `SYSADMIN.md` (`TENANCY_PURGE_PASSWORD`, reaplicar el script, `DB_PURGE_*`); sin eso `compose` no arranca.
- **VPS**: desplegar en ventana la imagen de `postgres` en trixie y probar la reversión (`0.10g-e`).
- **Antes del primer centro con datos reales**: `1.13-c` (asistencia sin conexión).
- **Sin probar**: S3 real, SMTP real, `scheduler.service` y primer despliegue con *digests* en el VPS, lector de pantalla en boletines y backoffice, traducciones de competencias contra la versión oficial europea.
- **Al desplegar**: rol `plataforma_purge` («Rol de purga» de `SYSADMIN.md`) antes de migrar; `migrate --database=pgsql_owner`, `platform:sync-registry`, `inf:grant-permissions`, `calif:grant-permissions`, `core:grant-notification-permissions`; reiniciar *workers*.
- **Fechas**: la exclusión de Trivy de `postgres` caduca el 2027-01-05 (#904, #907, #908). Ahorro del CI de `ADR-098`: revisar hacia el 2026-12-30 (#956).

## Decisiones vigentes

Canónicas en `docs/adr/` y `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md §18`. Las que más condicionan: `049`/`050`/`069` (Codex), `056` (estandarización de módulos; ampliar excepciones exige aprobación), `061` (PostgreSQL 18: no mezclar postgres 19 sin ADR), `068` (autorizados y entrega de menores), `076` (S3; Garage nunca en servidores), `091` (E2E completo en cada PR).

**Ola 1 y ronda de decisiones (2026-11-14)**: `ADR-078`, `079`, `080`, `082`, `083` aceptadas; aprobadas `S-2`, `REQ-CALIF`, `REQ-INF` (`§1.1`) y `REQ-ACAD` solo `1.13-a`/`-b` (`1.13-c` diseñado en `ADR-084`, aceptado el 2026-12-22). **Sin decidir**: `ADR-077`, `ADR-081`, `OPEN-SEED-04`, `OPEN-COM-28`, `OPEN-INF-12`, `OPEN-ACAD-56` (revisión de `architect` y `security-reviewer` antes de `1.13-a`), aprobación del resto de `REQ-COM` (`1.19a` aprobado). **Sin escribir**: `ADR-085` (categoría especial).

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

- **Media**: #230, #231, #238, #245, #258, #261, #457, #579, #582, #583, #621, #685, #704, #737, #932.
- **Vulnerabilidades críticas en imágenes base**: #903 a #908, excluidas en Trivy hasta el 2027-01-05.
- **Antes de datos reales**: #371 (purga física de tenant, `1.23b`).
- **De `1.14`**: consentimiento de imagen en en/de/fr, `CA-FAM-UNIT-084`, #471, #475; `SECURITY.md`/`PRIVACY.md` sin reflejar la salida de código hacia Codex (#446 cerrado: comprobar).
- **Del E2E en el CI**: #793, #796, #805, #811, #815, #836.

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
