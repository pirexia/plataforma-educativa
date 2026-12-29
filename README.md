# Plataforma de Gestión Educativa Multi-tenant

SaaS para la gestión integral de centros educativos. Segmento inicial: **centros concertados de la Comunidad de Madrid**, con primer ciclo de Educación Infantil en régimen privado.

| Campo | Valor |
|-------|-------|
| **Versión del documento** | 2.6.60 |
| **Fecha** | 2026-12-28 |
| **Estado del proyecto** | Fase 1 · MVP operativo. Bloque A (identidad y acceso) **completo y mezclado**: tenants/usuarios, autenticación local, sesiones activas, MFA (TOTP + correo), login con Google (fusión de cuentas), SSO institucional OIDC + SAML 2.0 con aprovisionamiento por emparejamiento, núcleo de autorización granular (`REQ-PERM`) y los cinco sub-pasos del backoffice de plataforma (`REQ-BO`, `1.6`-`1.6e`, incluido el motor de *feature flags*) — `1.1` a `1.6e` íntegros. Bloque B (*design system* y navegación): `1.7` · *Design system* (tokens, tema por tenant, modo oscuro) **completo y mezclado**. `1.8` · Layout, navegación y panel de inicio (`REQ-CORE-008`) implementado y mezclado (PR #264). `1.9` (Tablas de datos): especificación y `ADR-054` (aceptada) aprobados el 2026-09-30; **implementado** (componente `apps/web/src/data-table/` y migración de `MfaComplianceArea.vue`), revisión independiente hecha (sin Crítico/Alto) y mezclado. `1.9b` (usuarios e invitaciones; la especificación de las pantallas de gestión de `REQ-CORE`, aprobada el 2026-10-01, divide el trabajo en 1.9b a 1.9f) **implementado** el 2026-10-02 (pantallas de usuarios e invitaciones, exportación de usuarios, `alert-dialog`), revisión independiente hecha y mezclado. `1.9c` (importación de usuarios y catálogo cerrado de tipos de documento de identidad, `RN-CORE-90` a `-93`) **implementado** el 2026-10-02/03 (pantallas de importación, migración de datos que normaliza `people`, idioma de los mensajes de importación), revisión independiente hecha (`db-`, `security-` y `doc-reviewer`, sin Crítico/Alto) y mezclado. `1.9d` (auditoría y roles de solo lectura) **implementado** el 2026-10-03 (pantallas `core-audit` y `core-roles`, `GET /audit-logs/facets`, filtro `entity` del componente de tablas, «Ver su actividad»), revisión independiente hecha (`security-` y `doc-reviewer`, sin Crítico/Alto) y mezclado (PR #320). `1.9e` (configuración del centro, activos de marca, módulos contratados en solo lectura y perfil propio; `OPEN-CORE-37` = B, `-45` = A) **implementado** el 2026-10-03, revisión independiente hecha (sin Crítico/Alto) y mezclado (PR #325). `1.9f` (migración de las tres tablas de `REQ-AUTH` —`MfaExemptionsArea`, `AdminSsoView`, `SessionsView`— al componente de tablas, con el diálogo de confirmación común y el filtro `enum` de selección única; `OPEN-CORE-54`/`-55`/`-56` = A) **implementado** el 2026-10-04, revisión independiente hecha (`security-` sin Crítico/Alto/Medio; `doc-reviewer`, 3 Media corregidas), mezclado. **Cierra la serie 1.9b-1.9f: la interfaz de `REQ-CORE` está completa** y la lista de excepciones de `RN-CORE-53` queda vacía. Tras `1.9f`, una tanda de correcciones (2026-10-04/05) cerró las Baja #280 (una exportación sin solicitante falla en vez de exportar todo el centro), #323 y #324 (configuración de seguridad), #331, #253, #322, #239, #276 y #326. `1.5b` (`REQ-PERM`, editor de roles, matriz de concesión y permisos efectivos, más S-PERM-1, S-PERM-2 y la regla `RN-PERM-47`) **cerrado y mezclado** el 2026-10-05 (PR #354). `1.7b` (estandarización de módulos, `ADR-056`, aceptada el 2026-10-07: reglas de arquitectura `AR-*` comprobadas por test, `ARCHITECTURE.md §3.4` y plantilla de módulo actualizadas; el generador `make:module` queda diferido a `1.11b`) **cerrado y mezclado el 2026-10-07** (PR #379). `1.10` (`REQ-CURSO`, ciclo de vida del curso y bloqueo de escritura por disparador) **cerrado y mezclado** el 2026-10-08 (PR #386). `1.11` (`REQ-ACAD`, estructura académica: etapas, cursos de etapa, grupos, subgrupos, asignaturas y su asignación): `1.11-a` (infraestructura compartida, `ADR-062`/`ADR-063`) mezclada el 2026-10-12 (PR #417); `1.11-b` (módulo `acad`: seis tablas con el disparador de curso, 27 *endpoints*, cinco pantallas, selector de curso y campo traducible) **mezclada el 2026-10-12** (PR #423). `1.11d` (períodos lectivos y escalas): especificación mezclada el 2026-10-17 (PR #433) y entrega `1.11d-a` (períodos lectivos y, en `curso`, validación del cambio de fechas, bloqueo compartido y filtro por módulo contratado) **mezclada** (PR #435). `1.11d-b` (escalas de calificación: tablas, 5 *endpoints* y cuatro pantallas) **mezclada** (PR #439). `1.11c` (`REQ-CURSO`: reapertura de un curso cerrado, `ADR-059`) **mezclada** (PR #443). `1.12-a` (`REQ-ACAD-002`: asignación docente, tutorías, espacios, marcos horarios ordinarios, sesiones con detección de conflictos y vistas semanales; 21 *endpoints*) **mezclada el 2026-10-18/19** (PR #447). `1.12-b` (`REQ-ACAD-002`: marcos horarios especiales —jornada intensiva— con su efecto en los conflictos, y reservas de aulas y recursos con el ámbito `propios` en `reservas.eliminar`; 4 *endpoints* nuevos) **mezclada** (PR #449). Las Bajas de `1.12-a`/`1.12-b` (#446, #450 y #451: endurecimiento de esquema, usuario borrado con marcador neutro, notas de seguridad, E2E y prueba lenta de auditoría) están resueltas y mezcladas (PR #459). `1.12b` (`REQ-CURSO-002`: apertura del curso siguiente o *rollover* —asistente de cuatro pasos, simulación, copia y reversión en cola, participante de `acad` con la casilla opcional de asignación docente; 7 *endpoints* nuevos y un segundo proceso de cola, `worker-long`) **implementada y mezclada el 2026-10-21** (PR #460), con las revisiones independientes corregidas y el E2E contra la API real en verde. `1.14` (`REQ-FAM-UNIT`, unidad familiar y tutores): **especificación aprobada y mezclada el 2026-10-26**, implementación en cuatro entregas `1.14-a`/`-b`/`-c`/`-d` (la `-d` son las pantallas de personal). **`1.14-a` implementada y mezclada (PR #468 y Bajas #476, 2026-10-26/27)** (módulo `fam_unit`: unidades familiares, tutores, alumnado por su persona, vínculos con representación legal y contacto de emergencia, revocación por custodia con efecto inmediato, resolutor del ámbito `unidad_familiar` por vínculos activos, interfaces públicas `FamilyMembership`, `GuardianRecipients` y `FamilyUnitStudents`, y `PersonDirectory` en `Core`; 21 *endpoints*, sin pantallas todavía). `ADR-066` (fuente única del consentimiento de imagen, dos niveles `web` y `redes_sociales`) aceptada y especificación de `1.14-b` aprobada el 2026-10-27. **`1.14-b` implementada el 2026-10-27 y mezclada (#478)** (consentimiento de imagen: decisiones inmutables por portal y presencial, estado vigente calculado en origen sin tabla de estado, interfaz `ImageConsentPolicy` para los publicadores, texto legal versionado por nivel, lectura del texto publicado por el tutor, informe CSV en cola y permisos `consentimiento_imagen.*` y `texto_legal.*`; 11 *endpoints* nuevos, 32 con los de `1.14-a`, sin pantallas). **`1.14-c` implementada el 2026-10-28 y mezclada (PR #487, 5483fea)** (condiciones de uso, aceptaciones y muro de condiciones sobre el registro de muros de sesión de `ADR-067`; 3 *endpoints* nuevos, 35 con los anteriores, y la pantalla `/condiciones-de-uso`). **`1.14-d` (pantallas de personal: familias, ficha, consentimientos y condiciones de uso, solo SPA) implementada y mezclada (PR #489, cb2b714).** Paso nuevo `1.15a` (capa visual de la interfaz, `ADR-064`) antes de `1.15b`: `1.15a-a` (radio de 2 px, pantalla «Panel», selector de idioma público, #674; PR #679) **mezclada** (PR #679, `1cf897d`; `CA-UI-024` pendiente); `1.15a-b` propuesta. `0.10e-a` (flujo `develop` → `staging` → `main`, gancho, retención de imágenes; #686) mezclada; la rama `staging` existe y `CS-01` está verificado por el usuario, `CS-02` solo en parte (`main` sigue por detrás). `0.10e-c` (staging en un VPS con Podman sin privilegios, `ADR-080`, `ADR-087`, `ADR-088`): tramos 1 y 2 mezclados (#689, #692), tramo 3 en curso; **staging funciona con certificados de PRUEBAS, sin centros ni usuarios y sin datos reales**; pendientes `CS-02` completo, `CS-08`, `CS-17` y `CS-19`. **`1.14b` (personas autorizadas a recoger y entrega de menores, `REQ-FAM-UNIT-005` + `REQ-PRL-004`): especificación aprobada y `ADR-068` ACEPTADA el 2026-10-29, con `OPEN-FAM-UNIT-34`/`-35` y el *endpoint* de corrección confirmados por el usuario ese mismo día. `1.14b-a` (PR #497) y `1.14b-b` (módulo `prl`, PR #504) implementadas y mezcladas el 2026-11-02; la especificación de interfaz de `1.14b-c` (§23 de `REQ-FAM-UNIT/funcional.md`) está aprobada; `1.14b-c1` (sección «Personas autorizadas» de `fam-unit`) implementada, revisada y mezclada (PR #513), y `1.14b-c2` (conserjería de `prl`) implementada, revisada y mezclada (2026-11-04, PR #519); `1.14b-d1` (bloqueos `FOR SHARE` en la puerta y restricciones de `prl`: cierra `OPEN-FAM-UNIT-51` y `-53` puntos 2 a 4) implementada el 2026-11-04 y mezclada; la salida autónoma, antes diferida dentro de `1.14b-d`, pasó a `1.14c` (cerrado); `-d3` y `-d4` siguen diferidos como obligaciones heredadas de `1.19a` y de `1.13` más #453** (partición `1.14b-a` a `-d`). **`1.14c` (salida autónoma del menor, `REQ-FAM-UNIT-005` + `REQ-PRL-004`) cerrado: `1.14c-a` (API) y `1.14c-b` (pantallas de la ficha de familia, edades mínimas, indicador en conserjería y `E2E-1c-2`).** `1.15-a` (alumnado, `REQ-ALUM-001`) **mezclada (PR #559)**, `1.15-b` (matrícula, `REQ-ALUM-002`; PR #604) y `1.15-c` (cambio de grupo y fotografía; PR #608) **mezcladas**. `1.15-d` (pantallas y E2E de alumnado; PR #622) **mezclada**. Landing pública (`ADR-072`, `ADR-073`, #579): T1 y T2 mezclados (PR #584 y #588) y datos legales resueltos; **publicada el 2026-11-14 en https://adagiox.com** (`ADR-086`). **`1.6f-a` (2026-12-22)**: primera entrega de la interfaz del backoffice (`apps/backoffice`: acceso con MFA, inventario y alta de centros); accesibilidad pendiente (#932). `1.6f-b` (ciclo de vida de centros y doble autorización), `-c` (módulos, salud y métricas) y `-d` (*flags* y administración de plataforma) mezcladas el 2026-12-23. `1.16-a` y `1.16-b` (calificaciones: notas, elementos ponderados, cierre, publicación e historial) implementados en la API, sin pantallas. `1.17-a` añade los boletines y `1.17-b1` sus pantallas de personal y la validación del tutor de grupo (el aviso a familias queda para después). `1.16-d` añade sus pantallas de personal (configuración, evaluaciones de grupo, rejilla de notas e historial académico). `1.13-a` y `-b` (asistencia), `1.18-a1` y `-a2` (Infantil 0-3, solo API), `1.19a-1` y `-a2` (motor de avisos y campana), el paso `P` (servicio de PDF) `1.15b-a` (cimientos de los datos de demo) `1.15b-b` (centro completo de demostración) y `1.15b-c` (asistencia, calificaciones y puerta en la demo) mezclados. El 2026-12-24 se mezclaron además `1.15b-d` (purga y medición de la demo), `1.16-c1` y `-c2` (competencias LOMLOE) y `1.16-e1` (pantalla del catálogo); con la rejilla `1.16-e2` (PR #1079) el paso `1.16` queda completo. Infantil 0-3 (`1.18`, 2026-12-28): `1.18-a1` a `-d` en la API (ciclo y ratio, parte diario, informes de desarrollo y adaptación) y `1.18-e1a`/`-e1b` con las pantallas de ciclo, ratio, agenda y adaptación; `1.18-e2a` añade las pantallas de indicadores y de redacción y envío de informes; `1.18-e2b` añade la bandeja, la validación, la devolución, la publicación, la rectificación y las versiones; faltan las pantallas de familia (`1.22`). |

---

## Qué es y qué no es

Complementa a **Raíces/Roble**, no los sustituye. Raíces es el sistema oficial de registro para matrícula, evaluación final, promoción, NEAE y documentos oficiales. Esta plataforma cubre la gestión **interna** del centro y su propuesta de valor es **eliminar la doble grabación**.

Excepción: en el **primer ciclo de Infantil (0-3) en régimen privado** sí somos el sistema oficial de registro.

---

## Mapa de documentos

| Documento | Para qué | Cuándo leerlo |
|-----------|----------|---------------|
| **`CLAUDE.md`** | Normas de trabajo. Se carga en todas las sesiones. | Siempre, primero |
| **`memory.md`** | Estado entre sesiones: dónde estamos y qué toca (con las notas de `docs/pendiente/memoria/`, `ADR-098`) | Al arrancar cada sesión |
| **`PLAN-IMPLEMENTACION.md`** | Pasos de ejecución, dimensionados a sesiones de 5 h | Al arrancar cada sesión |
| **`ARCHITECTURE.md`** | Stack, estructura, despliegue, dimensionado de hardware | Antes de tocar arquitectura |
| **`SYSADMIN.md`** | Entorno de desarrollo, `compose.yaml`, operación | Antes de tocar infraestructura |
| **`docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md`** | Fuente de verdad funcional. 53 módulos especificados (secciones 5.1-5.53; hoy hay 11 bounded contexts implementados (Acad, Alum, Asistencia, Auth, Backoffice, Calif, Core, Curso, FamUnit, Inf, Prl) en `apps/api/app/Modules`), 98 números de ADR (001-098, con 085 reservado sin redactar) en el índice | Al empezar un módulo |
| **`docs/i18n.md`** | Convención de internacionalización, backend y frontend (`ADR-021`/`INV-009`) | Antes de escribir cualquier texto visible |
| **`docs/SETUP-ENTORNO.md`** | **Puesta en marcha completa**: WSL2, Podman, Claude Code, repositorio | Antes que nada |
| **`docs/SETUP-CLAUDE-CODE.md`** | Plugins, MCP, subagentes y skills | Al configurar el entorno |
| **`seed/README.md`** | Generador de datos sintéticos | Para probar con volumen |
| **`marketing/`** | Presentación comercial | Para hablar con centros |
| **`SECURITY.md`** | Arquitectura de seguridad, reporte de vulnerabilidades | Antes de tocar autenticación o permisos |
| **`PRIVACY.md`** | Tratamientos, bases legales, retención (base del RAT) | Antes de modelar cualquier dato de personas |
| **`RUNBOOK.md`** | Procedimientos operativos ante incidencias | Cuando algo falla |
| **`CONTRIBUTING.md`** | Estilo de código, flujo Git, revisión de código | Antes del primer commit |

---

## Stack

| Capa | Tecnología |
|------|-----------|
| Backend | Laravel (PHP 8.4+), API REST modular |
| Frontend | Vue 3 + TypeScript + Vite (SPA) |
| UI | Tailwind CSS + shadcn-vue + TanStack Table |
| Base de datos | PostgreSQL 18 |
| Caché y colas | Redis (caché); colas: `database` con worker `queue:work` (#128), Redis + Horizon elegido, no instalado |
| Landing pública | Sitio estático propio en `apps/landing` (`ADR-072`; datos legales en `ADR-073`, rediseño `ADR-074` y carrusel con script propio `ADR-075`: portada en inglés en `/` y `/es/`, `/de/`, `/fr/`, ocho capturas de un centro ficticio), hosting estático gestionado fuera de la plataforma; **publicada el 2026-11-14 en `https://adagiox.com`** (se despliega con push a `main` que toque `apps/landing/**`, `LANDING_DEPLOY_ENABLED = true` y la aprobación del *environment* `landing-production`) |
| Contenedores | Podman |
| Desarrollo | WSL2 en equipo personal · solo datos sintéticos |
| Identificadores | `bigint` interno + `public_id` ULID en API y URLs |
| Alojamiento del piloto | Pendiente de decidir (`OPEN-11`). VM VMware (4 vCPU / 16 GB / 160 GB) disponible como candidata si su titularidad resulta adecuada (`ADR-027`/`ADR-030`) |

---

## Reglas que no se negocian

0. **Ningún dato real en desarrollo.** El entorno es un equipo personal: solo datos sintéticos generados por `REQ-SEED`.
1. **Aislamiento de tenant** aplicado en el framework, nunca solo en el controlador.
2. **Autorización en cada endpoint**, denegando por defecto.
3. **Auditoría** de toda creación, modificación y borrado.
4. **Ningún literal** visible escrito en el código: cuatro idiomas (es, en, de, fr).
5. **Un módulo no importa** código interno de otro.
6. **Ningún requisito terminado** sin test que lo cubra y referencie su ID.
7. **Ningún módulo cerrado** sin su documentación actualizada.

Lista completa: sección 0.5 del documento de requisitos (`INV-001` a `INV-015`).

## Versiones de los documentos

| Documento | Versión |
|-----------|---------|
| `README.md` | 2.6.59 |
| `CLAUDE.md` | 2.30.0 |
| `ARCHITECTURE.md` | 2.5.15 |
| `PLAN-IMPLEMENTACION.md` | 2.3.35 |
| `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` | 3.2.51 |
| `docs/SETUP-CLAUDE-CODE.md` | 1.3.0 |
| `docs/SETUP-ENTORNO.md` | 1.3.0 |
| `SYSADMIN.md` | 0.9.10 |
| `SECURITY.md` | 0.3.21 |
| `PRIVACY.md` | 0.3.15 |
| `RUNBOOK.md` | 0.3.30 |
| `CONTRIBUTING.md` | 0.3.5 |

Historial completo en `CHANGELOG.md`.

## Puesta en marcha

Sigue `docs/SETUP-ENTORNO.md` de principio a fin. En 2-3 horas tendrás WSL2, Podman, Claude Code y el repositorio funcionando.

---

## Ramas

- `main` — producción, solo merges desde `develop` con etiqueta de versión
- `develop` — integración
- `feature/REQ-XXX-...`, `fix/REQ-XXX-...`, `chore/...` — cuelgan de `develop` y se borran tras el merge

Formato de commit: `tipo(ámbito): descripción [REQ-XXX-NNN]`

---

## Bloqueantes actuales

| ID | Qué falta | Bloquea |
|----|-----------|---------|
| **H0** | Centro piloto comprometido y ficheros de exportación de su plataforma actual | Criterio de salida de fase 1 y `REQ-ONB-003` |
| `OPEN-11` | **Dónde se aloja el piloto.** El desarrollo va en WSL2 y no puede alojar datos reales | Hito H0 |
| `OPEN-07` | Entidad jurídica y contrato de encargado de tratamiento | Datos reales y facturación |
| `OPEN-08` | Dominio y DNS con API para certificado comodín | Multi-tenant, fase 0 |
| `OPEN-09` | Proveedor de correo transaccional | `REQ-AUTH`, `REQ-COM` |
| `OPEN-10` | Almacenamiento de copias en proveedor distinto | `REQ-BKP` |
