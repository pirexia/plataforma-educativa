# REQ-FAM-UNIT · Unidad familiar y tutores · Funcional

| Campo | Valor |
|-------|-------|
| Código | `REQ-FAM-UNIT` (sección 5.3 del documento de requisitos). Este paso cubre **`REQ-FAM-UNIT-001`** (unidad familiar), **`-002`** (vinculación de tutores, custodia y restricciones de acceso por tutor), **`-003`** (condiciones de uso) y **`-004`** (consentimiento de imagen granular). **`-005`** (personas autorizadas a recoger, `ADR-032`) es del paso **`1.14b`** y queda fuera (§1.4) |
| Prioridad | MUST |
| Fase | 1 · paso **1.14** del plan (bloque D, Personas) |
| Depende de | Documento: `CORE`, `AUTH`. Real: `CORE` y `AUTH` (esenciales, ya implementados). Ninguna tabla de este módulo depende del curso académico (`ADR-034 §4`: «unidad familiar» está en la lista expresa de entidades **sin** `academic_year_id`). Propuesta: `depends_on: []` (`OPEN-FAM-UNIT-14`) |
| Esencial | Propuesta: `essential: false` (`OPEN-FAM-UNIT-14`) |
| Estado | **APROBADA por el usuario** (2026-10-26, todas las recomendaciones de `OPEN-FAM-UNIT-01..21` aceptadas tal cual; ver `funcional.md §13`). Los cinco bloqueantes de §13.1 están resueltos con su recomendación; persisten las condiciones listadas al inicio de §13. **`1.14-a` IMPLEMENTADA (2026-10-26)**: unidades, tutores, alumnado, vínculos, revocación, resolutor `unidad_familiar`, interfaces de §7.1 a §7.4 y ampliación de `Core\Domain`; decisiones de detalle en §15. **`1.14-b` IMPLEMENTADA (2026-10-27; decisiones de detalle en §18)** sobre la especificación aprobada por el usuario: enmendada según `ADR-066` (**ACEPTADA** el 2026-10-27, `OPEN-066-01..05` resueltas), con los 27 cambios de su §9 aplicados (trazabilidad en §16) y los defectos de numeración corregidos (§14.2); el usuario aprueba las recomendaciones de `OPEN-FAM-UNIT-22..25` (§13.3 y §13.4, resueltas, aplicadas en §17; no queda ninguna pregunta abierta de `1.14-b`), acepta los puntos [DERIVADA] de la enmienda y confirma los dos niveles `web` y `redes_sociales`, sin separar por red social. **Condiciones previas a cargar datos reales** (no bloquean `1.14-b` con datos sintéticos de `REQ-SEED`): validación jurídica de `OPEN-FAM-UNIT-08`, criterio jurídico sobre 14 y 18 años (`OPEN-FAM-UNIT-18`, `OPEN-066-05`) y respuesta sobre si un texto nuevo invalida los `autorizo` anteriores (`OPEN-066-02`). **`OPEN-FAM-UNIT-12` resuelta (2026-10-28)**: diseño del muro de condiciones en `ADR-067` (**ACEPTADA**; ampliaciones L1, L2, L3, L5 y L6 y `OPEN-067-01..06` aprobadas con su recomendación), aplicado en §4.10, §7.5, §10, `CA-FAM-UNIT-070` y §17.1. **`1.14-c` IMPLEMENTADA (2026-10-28; decisiones de detalle en §19)** sobre `ADR-067` (ACEPTADA): registro de muros de sesión del núcleo (`SessionWall`, `SessionWallRegistry`, `RequireSessionWalls`, que sustituye a `RequireMfaEnrollment` sin cambiar el comportamiento observable del muro de MFA), tipo `condiciones_uso` de `terms_versions` con re-aceptación, `terms_acceptances` de solo anexar, `GET /me/terms`, `POST /me/terms-acceptances`, `GET /terms-acceptances`, `session_walls` en `GET /me`, y en la SPA la ruta `fam-unit-terms-wall` y el *guard* por `session_walls`. **`1.14-d` IMPLEMENTADA (2026-10-28; decisiones de detalle en §20)**: las cuatro pantallas de personal de §10 (`/familias`, `/familias/:publicId`, `/familias/consentimientos`, `/configuracion/condiciones-de-uso`), las entradas «Familias» y «Condiciones de uso» y el E2E `CA-FAM-UNIT-084` con API simulada, solo en la SPA (sin cambios de API). **Pendiente**: el detalle de custodia (ADR). **Paso `1.14b` del plan** (`REQ-FAM-UNIT-005` + `REQ-PRL-004`; no confundir con la entrega `1.14-b`): **especificación APROBADA por el usuario (2026-10-29) en §21**, con `ADR-068` **ACEPTADA** (decisión estructural de §21.2; ampliaciones `L1`, `L2`, `L5`, `L7` a `L10` y `OPEN-068-01..08` aprobadas con la recomendación del `architect`; `OPEN-FAM-UNIT-26`, `-27`, `-28`, `-29`, `-30` y `-36` resueltas). **`1.14b-a` IMPLEMENTADA (2026-11-02; decisiones de detalle en §22)**: ampliaciones de `Core` y del núcleo, fotografías, autorizaciones, lista calculada, `AuthorizedPickupList` y los 13 *endpoints* de `api.md §8.1` a `§8.3`; `1.14b-b` (módulo `prl`) implementada y mezclada el 2026-11-02 (PR #504); la especificación de interfaz de `1.14b-c` está **aprobada en §23** (2026-11-02) y `1.14b-c1` (pantallas de `fam-unit`) **implementada y revisada (2026-11-03)**; `1.14b-c2` (conserjería) **implementada, revisada y mezclada (2026-11-04, PR #519)**; `1.14b-d` diferida. |
| Decisiones vinculantes de partida | `ADR-020`, `ADR-021`, `ADR-029`, `ADR-032` (solo para lo que `1.14` debe dejar preparado, §1.4), `ADR-033`, `ADR-034 §1`/`§4`/`§6`/`§7`, `ADR-035`, `ADR-038`, `ADR-043 §8.1`, `ADR-044` (enmendado por `ADR-063 §5.2`), `ADR-045`, `ADR-048`, `ADR-053`, `ADR-054`, `ADR-055`, `ADR-056`, `ADR-062` (contenido del centro traducible) |

> Donde esta especificación añade algo que ni los requisitos ni un ADR fijan, se marca **[DERIVADA]** y se argumenta. Donde falta información que no corresponde inventar, hay una pregunta abierta en §13 con una recomendación, y **no** una decisión.

---

## 0. Terminología, contradicciones y huecos

### 0.1 Terminología (se usa igual en los cinco ficheros)

| Término | Entidad / tabla | Qué es |
|---------|-----------------|--------|
| **Unidad familiar** | `FamilyUnit` / `family_units` | Agrupación de tutores y alumnado identificada por un código único en el centro (`REQ-FAM-UNIT-001`) |
| **Tutor** (en interfaz, «tutor/a familiar») | `Guardian` / `guardians` | **Faceta** de una `Person` (`ADR-034 §1`): la persona en su papel de tutor familiar. No es un rol. **No confundir** con «Tutor de grupo» (rol docente de `§11.1`) |
| **Alumno/a de la unidad** | `FamilyUnitStudent` / `family_unit_students` | Pertenencia de la persona de un alumno a una unidad. El alumno como entidad (`Student`) es de `REQ-ALUM` (`1.15`); aquí solo existe su persona (§0.3, C1) |
| **Vínculo** | `GuardianStudentLink` / `guardian_student_links` | Relación tutor ↔ alumno con tipo de relación, nivel de acceso, categorías restringidas, contacto de emergencia y estado (`REQ-FAM-UNIT-002`) |
| **Tutor principal** / **tutores secundarios** | Columna de `family_units` | Jerarquía de `REQ-FAM-UNIT-001` |
| **Revocación** | Estado `revocado` del vínculo | Retirada del acceso de un tutor concreto a un alumno concreto por resolución judicial, sin afectar al resto (`REQ-FAM-UNIT-002`, nota legal) |
| **Restricción de custodia** | `CustodyRestriction` / `custody_restrictions` | Documentación de la resolución que motiva la revocación. **Condicionada** a `OPEN-FAM-UNIT-05` |
| **Consentimiento de imagen** | `ImageConsentDecision` / `image_consent_decisions` (histórico, única tabla). `ImageConsent` es la **representación calculada** del estado vigente, sin tabla (`ADR-066 §5.2`) | Decisión por alumno y por nivel (`web`, `redes_sociales`) (`REQ-FAM-UNIT-004`) |
| **Quienes deciden** | — (se calcula) | Tutores con vínculo **vivo** (`activo` o `revocado`) y representación legal sobre el alumno (`ADR-066 §5.4`, `RN-FAM-UNIT-41`) |
| **Texto legal** | `TermsVersion` / `terms_versions` con `kind` (`condiciones_uso`, `consentimiento_imagen_web`, `consentimiento_imagen_redes`, `autorizacion_recogida`, `autorizacion_salida_autonoma`) | Texto del centro, versionado y traducible. Recurso de permisos `texto_legal` (`OPEN-066-03`) |
| **Condiciones de uso** | `TermsVersion` de `kind = condiciones_uso` / `TermsAcceptance` | Texto del centro, versionado, y su aceptación por cada tutor (`REQ-FAM-UNIT-003`) |

Reglas de nombre **[DERIVADA]**: el **ámbito** de permiso se llama `unidad_familiar` (`RPERM-004`, `ADR-044 §4.1`); ningún **recurso** de permiso de este módulo usa ese nombre para no confundirlos (mismo criterio que `REQ-ACAD/permisos.md §1` con `grupo`). El código de módulo propuesto es `fam_unit` y el prefijo de traducciones y errores, `fam_unit.`.

### 0.2 Contradicciones y huecos detectados

| # | Hallazgo | Fuentes | Cómo queda en esta propuesta |
|---|----------|---------|------------------------------|
| C1 | **Dependencia circular en la práctica con `REQ-ALUM`.** `REQ-FAM-UNIT` vincula tutores con alumnos, pero el alumno (`Student`) es de `REQ-ALUM` (`1.15`), que a su vez **depende** de `FAM-UNIT` (`§5.0`). No se puede depender de `ALUM` | `§5.0`, `§5.3`, `§5.6`, `§16.2` | El lado «alumno» se modela sobre **`people`** (Core, ya existe), no sobre `students`: `ADR-034 §1` ya fija que las facetas cuelgan de `people`. `ALUM` creará después la faceta `student` sobre la misma persona. Contrato en §7.4. **Consecuencia que hay que aceptar**: hasta `1.15` no hay forma por API de crear la persona de un alumno, así que las pantallas de alta de alumnos en una unidad no tienen datos reales hasta entonces. Decisión en `OPEN-FAM-UNIT-01` |
| C2 | **Cardinalidad de `§16.2` frente al caso real.** `FAMILY_UNIT ||--o{ GUARDIAN` (un tutor pertenece a una sola unidad) y `FAMILY_UNIT ||--o{ STUDENT` (un alumno a una sola unidad), pero `GUARDIAN }o--o{ STUDENT`. El caso real de un padre con hijos de dos parejas distintas, en dos unidades, no cabe si el vínculo solo puede ser dentro de la unidad | `§16.2`, `REQ-FAM-UNIT-001`/`-002` | Se respetan **literalmente** las tres cardinalidades de `§16.2` y se permite que un vínculo tutor ↔ alumno cruce unidades (opción C de `OPEN-FAM-UNIT-02`). Cambiar la cardinalidad tutor ↔ unidad exigiría ADR (`§16`: «no deben modificarse sin ADR») |
| C3 | **`INV-008` no lo puede cumplir este módulo solo.** Exige «base legal registrada y consentimiento del tutor» para **cualquier** dato personal de un menor. La base legal por campo sigue sin catálogo (`OPEN-13`, `REQ-PRIV-006`, ya señalado en `ADR-043 §8.1`), y el tratamiento ordinario de datos escolares no descansa en el consentimiento sino en otras bases legales | `INV-008`, `RSEC-GDPR-009`, `REQ-PRIV-002`, `ADR-043` | `1.14` aporta lo que es suyo: **quién es representante legal** de cada menor, con su verificación (§3.3), y el consentimiento allí donde el requisito lo pide expresamente (imagen). La lista de bases legales por campo sigue en `OPEN-13`. Se dice explícitamente que `INV-008` queda **cubierto parcialmente** (`OPEN-FAM-UNIT-08`) |
| C4 | **Tres sitios para el consentimiento de imagen.** `REQ-FAM-UNIT-004` lo define; `REQ-AUT-002` lo remite a `-004` (coherente); `REQ-PRIV-002` (fase 2) pide un «registro centralizado de todos los consentimientos: imagen…». Es el mismo riesgo de lista duplicada que `ADR-032` resolvió para la recogida | `§5.3`, `§5.13`, `§5.45` | **Fuente única en este módulo** desde `1.14`, con los campos que `REQ-PRIV-002` pedirá (versión del texto, fecha, hora, IP, canal) para que `PRIV` lo **consuma** por interfaz y no lo duplique. **Resuelto por `ADR-066` (ACEPTADA, 2026-10-27)**: `fam_unit` es la fuente única y permanente; `AUT` y `PRIV` leen por interfaz y no guardan copia (§7.3) |
| C5 | **Custodia como dato de categoría especial.** El encargo pide tratar la resolución judicial según `CLAUDE.md §8` (tabla separada, cifrada, permiso propio, auditoría de lectura). Pero (a) `§8` y `RPERM-012` enumeran solo salud, NEAE y convivencia; (b) `RPERM-012` prohíbe incluir esos permisos en **ningún** rol por defecto y `administrador_centro` tiene `special_data_access = false`, así que de serie **nadie** podría registrar una custodia; (c) `AR-09` es un cable trampa que falla en cuanto un permiso declare `is_special_category = true` hasta que la especificación de ese primer permiso diseñe el mecanismo de auditoría de lectura (`REQ-PERM/funcional.md §5.4`); y (d) **no existe mecanismo de cifrado a nivel de campo** (`RSEC-ISO-008`) diseñado en ningún ADR | `CLAUDE.md §8`, `RPERM-012`, `RPERM-015`, `RSEC-ISO-008`, `ADR-044 §4.4`, `AR-09` | Se **separa el efecto del detalle**: la revocación (lo que protege al menor) es un permiso ordinario y entra en `1.14`; el detalle documental de la resolución es categoría especial y queda **condicionado** a un ADR de cifrado y auditoría de lectura (`OPEN-FAM-UNIT-05`, bloqueante de esa parte) |
| C6 | **«Sin aceptar las condiciones, el tutor no puede acceder a la plataforma»** exige un muro tras el inicio de sesión, que hoy solo existe para MFA (`REQ-AUTH`). Un módulo no puede engancharse a la sesión de otro sin una interfaz | `REQ-FAM-UNIT-003`, `INV-007` | Contrato de «muro de sesión» en §7.5; su forma exacta era `OPEN-FAM-UNIT-12`, **resuelta por `ADR-067`** (ACEPTADA, 2026-10-28) |
| C7 | **Requisitos sin definir** que el texto da por supuestos: qué «autoriza» el tutor principal, qué escribe un tutor secundario «de lectura/escritura», qué categorías de información se pueden restringir, cómo se combinan las decisiones de dos tutores legales, qué pasa al cumplir el alumno 18 años o 14 años (edad de consentimiento de la `LOPDGDD`), qué es «periódico» en el informe de consentimientos | `REQ-FAM-UNIT-001`/`-002`/`-004` | Cada uno es una pregunta abierta con recomendación (§13). No se inventa la respuesta |

---

## 1. Alcance

### 1.1 Qué entra en `1.14`

| Pieza | Qué se entrega | Requisito |
|-------|----------------|-----------|
| Módulo `fam_unit` | `apps/api/app/Modules/FamUnit/` con su `ServiceProvider` (descriptor, catálogo de permisos, migraciones, *morph map*, resolutores), rutas, `lang/{es,en,de,fr}/fam_unit.php` y `modules.fam_unit` | `RMOD-001`, `AR-03`, `AR-12` |
| Unidades familiares | Alta, edición, consulta, baja lógica y restauración; código único por centro; tutor principal | `REQ-FAM-UNIT-001` |
| Tutores | Faceta `guardian` sobre la persona de un usuario existente; pertenencia a una unidad; alta y baja | `REQ-FAM-UNIT-001` |
| Alumnado de la unidad | Pertenencia de la persona de un alumno a una unidad (contrato con `ALUM`, §7.4) | `REQ-FAM-UNIT-001` |
| Vínculos tutor ↔ alumno | Tipo de relación, representación legal verificada, nivel de acceso, categorías restringidas, contacto de emergencia | `REQ-FAM-UNIT-002` |
| Revocación por custodia | Revocar y levantar el acceso de un tutor a un alumno, con efecto inmediato en todo el producto vía las interfaces de §7 | `REQ-FAM-UNIT-002` (nota legal) |
| Resolutor `unidad_familiar` | Para los recursos propios del módulo (§6 de `permisos.md`) y la **interfaz de pertenencia** para que otros módulos registren el suyo (`ADR-063 §5.2`) | `RPERM-004`, `ADR-044 §3` |
| Consentimiento de imagen | Decisiones por alumno y nivel, histórico inmutable, estado vigente **calculado en origen** (`ADR-066 §5.2`), texto del consentimiento versionado por nivel, informe por unidad familiar e interfaz de comprobación para `INV-014` | `REQ-FAM-UNIT-004`, `INV-014`, `RSEC-GDPR-011`, `ADR-066` |
| Textos legales versionados | Tabla `terms_versions` con `kind` y sus *endpoints* de gestión y publicación (**`1.14-b`**, los dos tipos de imagen; **`1.14-c`**, también `condiciones_uso`) | `REQ-FAM-UNIT-003`/`-004`, `ADR-066 §5.5` |
| Condiciones de uso | Tipo `condiciones_uso` de los textos legales, re-aceptación, histórico de aceptaciones y muro de aceptación | `REQ-FAM-UNIT-003` |
| Pantallas de personal del centro (**`1.14-d`**, §1.2) | Listado y ficha de unidad familiar, gestión de vínculos y consentimientos, versiones de condiciones y muro de aceptación (§10) | `INV-006` |

### 1.2 Entregas propuestas [DERIVADA]

El paso es grande y mezcla tres riesgos distintos. Precedente: `1.11-a`/`1.11-b`, `1.12-a`/`1.12-b`. Partición propuesta (`OPEN-FAM-UNIT-15`):

| Entrega | Contenido | Por qué junto |
|---------|-----------|---------------|
| **`1.14-a`** | Módulo, unidades, tutores, alumnado de la unidad, vínculos, revocación, resolutor e interfaces de §7.1-§7.4 | Es la base de todo lo demás y de `1.14b` |
| **`1.14-b`** | Consentimiento de imagen (§4.6-§4.8) e interfaz `INV-014`. **Además** (`ADR-066 §9.1`): tabla `terms_versions` **con `kind`** y sus *endpoints* de gestión y publicación (§4.9), **limitados a los tipos `consentimiento_imagen_web` y `consentimiento_imagen_redes`**: `kind = condiciones_uso` se rechaza con `422` hasta `1.14-c`, para que no se puedan publicar unas condiciones sin muro (`RN-FAM-UNIT-73`). **Y, por la aprobación del 2026-10-27 (§17)**: lectura del texto publicado de cada nivel para el tutor (`GET /image-consent-texts`, `RN-FAM-UNIT-75`), `texto_legal.leer` sembrado en `secretaria` (`OPEN-FAM-UNIT-22`) y la **regla confirmada `RN-FAM-UNIT-74`** (`legal_guardian_verified_at` solo cambia en la transición `false → true`), que `GuardianLinkService` de `1.14-a` ya cumple y queda cubierta por un test de regresión (`funcional.md §18`, D-14) | Riesgo propio (dato de menores con efecto de publicación) y no lo necesita `1.14-a`. `autorizo` exige texto publicado (`RN-FAM-UNIT-68`): sin `terms_versions` no se podría registrar |
| **`1.14-c`** (**implementada**, §19) | Condiciones de uso (tipo `condiciones_uso` de `terms_versions`), aceptaciones (`terms_acceptances`) y muro de aceptación (§4.9-§4.10) | Toca la sesión (C6) y depende de `OPEN-FAM-UNIT-12` |
| **`1.14-d`** | Pantallas de personal de §10 (`/familias`, `/familias/:publicId`, y con `1.14-b`/`-c` las de consentimientos y condiciones) y E2E `CA-FAM-UNIT-084` | Frontend de las entregas anteriores; decisión del usuario del 2026-10-26 (§15, D-9) |
| Condicionada | Detalle de la restricción de custodia (§4.5) | Solo si se aprueba antes el ADR de `OPEN-FAM-UNIT-05`; si no, se difiere sin bloquear las demás |

> Nota de nombres: `1.14-a`/`-b`/`-c` (con guion) son entregas de este paso; **`1.14b`** (sin guion) es el paso siguiente del plan (autorizados y entrega de menores). Es la misma convención que `1.12-b` frente a `1.12b`.

### 1.3 Qué NO entra, explícitamente

| Fuera de alcance | Requisito | Por qué | Dónde se retoma |
|------------------|-----------|---------|-----------------|
| Personas autorizadas a recoger, autorizaciones puntuales, salida autónoma, fotografía del autorizado, historial de entregas | `REQ-FAM-UNIT-005`, `REQ-PRL-004` | Paso propio del plan, crítico (`ADR-032`) | **`1.14b`** (§1.4) |
| Alta de la persona de un alumno, expediente, matrícula | `REQ-ALUM-001`/`-002` | Es `ALUM` (C1) | `1.15` |
| Pantallas del portal de familias (el tutor gestionando sus consentimientos, viendo su unidad) | `REQ-FAM-PORTAL-001`/`-004` | El portal es su propio módulo | `1.22`. La **API** sí entra aquí (`INV-006`): el tutor podrá operar por API con su permiso de ámbito `unidad_familiar` (`OPEN-FAM-UNIT-13`) |
| Alta de tutores por el propio tutor principal desde el portal | `REQ-FAM-UNIT-001` («añade/elimina tutores») | Crear cuentas desde una familia es una superficie de ataque (cualquier persona añadida accede a datos de un menor) y el requisito no dice cómo se valida | `OPEN-FAM-UNIT-04` |
| Bloqueo de publicación de fotos, marcado de galerías, informe sobre imágenes publicadas | `REQ-FAM-UNIT-004` (puntos 4 y 5), sus dos criterios de aceptación | No existe ningún módulo que publique imágenes. Este módulo entrega la **interfaz** que los consumidores están obligados a consultar (§7.3) | `REQ-COM` (`1.19`), `REQ-INF` (`1.18`), `REQ-WEB` (fase 3) |
| Notificación a todos los tutores de notas, incidencias y autorizaciones | `REQ-FAM-UNIT-002` | No hay motor de notificaciones | `REQ-COM` (`1.19`), con la interfaz de §7.2 |
| Aplicación efectiva de «solo el tutor principal ve datos médicos» | `REQ-FAM-UNIT-002` | No hay datos médicos hasta `REQ-SALUD` | Fase 2; aquí se guarda la restricción y se expone por §7.1 |
| Firma electrónica de consentimientos y condiciones | `REQ-AUT-001`, `ADR-012` | Prestador cualificado sin integrar | `REQ-DOC`/`REQ-AUT` (fase 2) |
| Registro centralizado de consentimientos, RAT, derechos ARCO | `REQ-PRIV-001`/`-002`/`-003` | Fase 2 | `REQ-PRIV`, que **agrega** el consentimiento de imagen leyéndolo de este módulo y no guarda filas propias (`ADR-066 §5.7`, C4) |
| Importación de unidades familiares | `REQ-ONB-002`/`-003` | Importador genérico | `1.24`/`1.25` |
| Exportación de unidades y vínculos | Ningún requisito | — | No se declara `exportar` salvo el informe de consentimientos (§4.8) |
| Eventos de dominio | — | `ADR-048`: no se emiten eventos sin consumidor. `1.14b` y `1.19` son los primeros consumidores previsibles y los declararán con su especificación | §7.6 |

**Nada de `REQ-FAM-UNIT` está marcado `FUTURO`** en el documento de requisitos. Lo anterior se difiere a pasos o fases concretos; no se descarta.

### 1.4 Qué deja preparado `1.14` para `1.14b` (`ADR-032`)

`ADR-032` exige que un tutor revocado por resolución judicial quede **excluido de la lista maestra de autorizados y de todos los servicios a la vez**, y que el sistema **lo impida, no lo advierta**. Para eso `1.14` entrega, y `1.14b` consumirá sin reabrirlo:

1. El vínculo con estado `revocado` y motivo `resolucion_judicial` (§3.5, `RN-FAM-UNIT-30`).
2. La consulta `FamilyMembership::isAccessRevoked()` (§7.1), evaluada en el momento de la consulta, sin caché (`RN-FAM-UNIT-34`).
3. La regla de que **revocar no borra el vínculo**: el histórico es la prueba ante un incidente (`REQ-FAM-UNIT-005`, último punto).

`1.14` **no** crea `AuthorizedPickup` ni `PickupRecord` ni ninguna lista de autorizados.

### 1.5 Dependencias

- **`REQ-CORE`** (implementado): `people`, `users`, `UserDirectory`. **Hacen falta dos ampliaciones aprobadas de `Core\Domain`** (precedente: `activeIdsAmong`, `findActiveByPublicId`): una interfaz de lectura de personas y la resolución usuario → persona (`OPEN-FAM-UNIT-03`). Sin ellas el módulo tendría que leer `people` directamente, que `INV-007` prohíbe.
- **`REQ-AUTH`** (implementado): la sesión. El muro de condiciones necesita un punto de extensión (C6, `OPEN-FAM-UNIT-12`).
- **`REQ-PERM`** (implementado): `ScopeResolver`, `ScopedQuery`, vocabulario de ámbitos. El ámbito `unidad_familiar` existe sin resolutor desde `1.5` (`REQ-PERM/funcional.md §1.2`).
- **`REQ-ALUM`** (`1.15`, **no implementado**): ver C1 y §7.4. `1.14` no depende de él en código; lo deja escrito como contrato.
- **`ADR-062`** (implementado en `1.11-a`): columnas traducibles para el texto de las condiciones.
- **`data_exports`** de `Core` (implementado): primitiva de exportación en cola para el informe de consentimientos; requiere ampliar su catálogo de tipos (`kind`), como hizo `1.9b` (`OPEN-FAM-UNIT-11`).

---

## 2. Actores y roles implicados

| Actor | Qué hace en este módulo |
|-------|--------------------------|
| **Administrador de Centro** | Todo lo no especial: unidades, tutores, vínculos, revocaciones, versiones de condiciones, consulta de consentimientos e informe |
| **Secretaría** | Gestión diaria de unidades, tutores y vínculos; registro de decisiones de imagen entregadas en papel; revocaciones si el centro lo decide (siembra en `OPEN-FAM-UNIT-10`) |
| **Dirección** | Consulta |
| **Tutor legal / Familia** (rol `tutor_legal`) | Consulta su unidad y sus vínculos activos; registra el consentimiento de imagen de los alumnos que representa legalmente; acepta las condiciones de uso. Todo con ámbito `unidad_familiar` |
| **Docentes, tutor de grupo** | Nada en `1.14`. Ver a los tutores de sus alumnos exige el ámbito `grupo`, que necesita matrícula (`1.15`) |
| **Conserjería / PAS** | Nada en `1.14`; es el usuario principal de `1.14b` |
| **Roles personalizados** | Ciudadanos de primera: ninguna regla de este módulo compara códigos de rol (`RN-PERM-46`, `AR-08`). La siembra por código de rol vive en un comando de `Core`, como en `acad` |
| **Módulos consumidores** | `ALUM` (registra alumnado en la unidad), `COM` (destinatarios), módulos con datos de alumnado (resolutor `unidad_familiar`), publicadores de imagen (`INV-014`), `1.14b` (revocaciones). Solo por las interfaces de §7 |
| **`soporte_plataforma`**, Super Administrador | Sin permisos de este módulo |

---

## 3. Conceptos

### 3.1 Unidad familiar

- Tiene un **código único** entre las unidades vivas del centro (`REQ-FAM-UNIT-001`). Si lo genera el sistema o lo escribe el centro: `OPEN-FAM-UNIT-06`.
- Agrupa **tutores** (cada tutor pertenece a una sola unidad, `§16.2`) y **alumnos** (cada alumno a una sola unidad, `§16.2`, «cada estudiante pertenece a una Unidad Familiar»).
- Tiene como mucho **un tutor principal**, que es uno de sus tutores (`REQ-FAM-UNIT-001`). El resto son secundarios.
- No depende del curso académico (`ADR-034 §4`).

### 3.2 Tutor (faceta)

- Es la persona de un **usuario** del centro en su papel de tutor familiar. `REQ-FAM-UNIT-001`: «cada tutor tiene su propia cuenta de usuario independiente». Por eso el alta de un tutor parte de un usuario ya creado en `Core` (con invitación o activo) y no crea personas ni cuentas (`RN-FAM-UNIT-10`).
- Es una faceta 0..1 de `people` con la forma que fija `ADR-034 §1`: `person_id` único entre las vivas y clave foránea compuesta.
- **No asigna roles.** Que el usuario tenga un rol con los permisos de familia (`tutor_legal` u otro personalizado) lo decide quien administra usuarios en `Core`. Este módulo comprueba permisos, nunca roles (`AR-08`).
- Una persona puede ser a la vez tutora y docente (`§16.3`, regla 1): dos facetas, una persona, un usuario, dos roles. La resolución multi-rol es la de `RPERM-007`.

### 3.3 Vínculo tutor ↔ alumno

Un vínculo une un tutor con la persona de un alumno. Atributos (`REQ-FAM-UNIT-002`):

| Atributo | Valores | Fuente |
|----------|---------|--------|
| Tipo de relación | `padre`, `madre`, `tutor_legal`, `abuelo`, `apoderado`, `otro` | `REQ-FAM-UNIT-001`/`-002` enumeran los cinco primeros con «…»; `otro` cierra la lista sin inventar más (`OPEN-FAM-UNIT-07`) |
| Representación legal | Sí / no, con fecha y autor de la verificación | **[DERIVADA]** de `REQ-PRIV-002` («verificación de la relación de tutela») e `INV-008`: solo quien ostenta la patria potestad o la tutela puede consentir por el menor. El tipo de relación no basta (un abuelo puede ser tutor legal por resolución; un padre puede estar privado de la patria potestad) |
| Nivel de acceso | `lectura`, `lectura_escritura` | `REQ-FAM-UNIT-001` («acceso de lectura o lectura/escritura configurable»). Qué permite escribir: `OPEN-FAM-UNIT-04` |
| Categorías restringidas | Subconjunto de un vocabulario cerrado | `REQ-FAM-UNIT-002` («restringir información sensible a ciertos tutores, ej. datos médicos»). Vocabulario: `OPEN-FAM-UNIT-07` (recomendación: solo `salud`, el único ejemplo del requisito) |
| Contacto de emergencia | Sí / no; como mucho uno por alumno | `REQ-FAM-UNIT-002` («designación de **un** tutor») |
| Estado | `activo`, `revocado` | Nota legal de `REQ-FAM-UNIT-002` |

Un vínculo **puede cruzar unidades** (C2): el padre que pertenece a la unidad A puede tener vínculo con un alumno de la unidad B. Lo que da acceso a los datos del alumno es el **vínculo activo**, no la pertenencia a la unidad (§3.6).

### 3.4 Tutor principal

Gestiona la unidad, añade o elimina tutores y «autoriza cambios» (`REQ-FAM-UNIT-001`). En `1.14` el tutor principal es un **dato** (quién es) que queda expuesto por API y por §7.1 para los módulos que lo necesiten (`1.14b` lo necesita: «el alta de un tercero requiere autorización del tutor principal»). Las **capacidades de autoservicio** del tutor principal sobre su unidad no se implementan en `1.14` hasta resolver `OPEN-FAM-UNIT-04`.

### 3.5 Revocación por custodia

- Revocar pasa el vínculo a `revocado` con motivo `resolucion_judicial`, fecha y autor. **Efecto inmediato** en todo el producto: el tutor deja de ver al alumno, deja de recibir sus comunicaciones y (desde `1.14b`) queda fuera de la lista de autorizados (§7.1).
- **No afecta al resto de la unidad** (nota legal de `REQ-FAM-UNIT-002`): los demás vínculos del mismo tutor y los de los demás tutores siguen igual.
- **Levantar** la revocación (nueva resolución) devuelve el vínculo a `activo`, con fecha y autor.
- No se borra nunca el vínculo por revocarlo. El histórico queda en `audit_logs` (`INV-003`).
- Motivo único `resolucion_judicial`: el requisito no contempla otros. Una retirada que no sea judicial es una **baja** del vínculo, no una revocación (`OPEN-FAM-UNIT-07`).
- El detalle documental de la resolución es otra cosa (§3.7, condicionado).

### 3.6 Ámbito `unidad_familiar`

**[DERIVADA]**, y es la decisión central del módulo: el ámbito se resuelve por **vínculos activos**, no por pertenencia a la unidad. Un sujeto (usuario autenticado) con ámbito `unidad_familiar` alcanza:

- de un **alumno**: solo si existe un vínculo **activo** entre la faceta de tutor de la persona del sujeto y la persona de ese alumno;
- de una **unidad familiar**: solo si el sujeto tiene al menos un vínculo activo con un alumno de esa unidad;
- de un **vínculo**: solo los vínculos **activos** cuyo alumno está alcanzado por el sujeto (ve a los demás tutores activos de sus hijos, nunca los vínculos revocados).

Por qué así: es la única forma de que la revocación de un tutor sobre un alumno «no afecte al resto de la unidad» y, a la vez, de que el tutor revocado no vea nada de ese alumno aunque siga perteneciendo a la unidad. Una resolución por pertenencia a la unidad le seguiría dejando ver al alumno.

### 3.7 Restricción de custodia (condicionada a `OPEN-FAM-UNIT-05`)

Documentación de la resolución judicial asociada a una revocación. Es la parte que el encargo pide tratar como **categoría especial** (`CLAUDE.md §8`): tabla separada, cifrado a nivel de campo, permiso propio con `is_special_category = true`, no incluido en ningún rol por defecto (`RPERM-012`) y auditoría de **lectura** (`RPERM-015`). Ningún requisito enumera sus campos: la propuesta mínima (referencia de la resolución, fecha, documento adjunto) es **[DERIVADA]** y se somete a `OPEN-FAM-UNIT-05`.

### 3.8 Consentimiento de imagen

- **Dos niveles independientes** (`REQ-FAM-UNIT-004`): `web` (portal web del centro: web pública, galerías, publicaciones internas) y `redes_sociales` (Facebook, Instagram, X, LinkedIn, *newsletters*, prensa). **Decisión del usuario (2026-10-27)**: son exactamente estos dos niveles; **no** se separa el consentimiento por red social ni por medio. Las redes, *newsletters* y prensa que enumera el requisito son ejemplos del nivel `redes_sociales`, no niveles propios. Añadir un nivel exigiría ampliar el `CHECK` de `level`, el enumerado público de §7.3 y un `kind` de texto nuevo, con su especificación.
- **Fuente única** (`ADR-066 §5.1`): este módulo es el único dueño de las decisiones, del texto al que se refieren y del estado vigente. Ningún otro módulo guarda decisiones, estados, marcas ni copias, ni en tablas, ni en columnas, ni en caché entre peticiones.
- **Estado por alumno y nivel**: `autorizo`, `no_autorizo` o `pendiente`.
- Cada **decisión** de un tutor es una fila **inmutable** (`§16.3`, regla 6: consentimientos *append-only*) con la versión del texto del consentimiento, fecha y hora, IP, canal y autor.
- El **estado vigente se calcula en cada consulta** a partir de quienes deciden (vínculos vivos con representación legal, `RN-FAM-UNIT-41`) y de sus decisiones (`RN-FAM-UNIT-45`). **No hay tabla de estado vigente ni proyección** (`ADR-066 §5.2`, `OPEN-066-01` ratificada): así el estado cambia en el instante en que cambia el conjunto de quienes deciden (alta, baja o restauración de un vínculo, cambio de `is_legal_guardian`), sin depender de ningún recálculo.
- Revocar el consentimiento es registrar `no_autorizo`: efecto inmediato (`REQ-FAM-UNIT-004`).
- Sin ninguna decisión que cuente, el estado es `pendiente`, que **bloquea** igual que `no_autorizo` (`REQ-FAM-UNIT-004`, `INV-014`).
- **Texto del consentimiento versionado** (`ADR-066 §5.5`, `OPEN-FAM-UNIT-09`): un texto por nivel (`kind` `consentimiento_imagen_web` y `consentimiento_imagen_redes` de `terms_versions`, §3.9), redactado por el centro y traducible (`ADR-062`). `autorizo` exige texto publicado; `no_autorizo`, no (`RN-FAM-UNIT-68`).
- **El tutor puede leer el texto publicado** de cada nivel, en su idioma, antes de decidir (`GET /image-consent-texts`, `RN-FAM-UNIT-75`, `OPEN-FAM-UNIT-23` resuelta): sin eso, el canal `portal` registraría la versión de un texto que el tutor no tiene forma de leer por la API.

### 3.9 Textos legales versionados y condiciones de uso

- Un único mecanismo de versiones (`terms_versions`) para tres **tipos** (`kind`): `condiciones_uso`, `consentimiento_imagen_web` y `consentimiento_imagen_redes` (`ADR-066 §5.5`). Un tipo por nivel de imagen, porque son consentimientos distintos con finalidades distintas. `1.14-b` crea la tabla y gestiona los dos tipos de imagen; `condiciones_uso` entra con `1.14-c` (`RN-FAM-UNIT-73`).
- Texto del centro (`REQ-FAM-UNIT-003`: «personalizables por el Administrador de Centro»), contenido traducible según `ADR-062` (capa 3 de `REQ-CORE-006`).
- **Versionado**: `borrador` → `publicada` → `retirada`. Como mucho una versión `publicada` a la vez **por tipo**; numeración correlativa por centro y tipo.
- Al publicar una versión nueva **de condiciones de uso**, el centro decide si **exige re-aceptación** (`REQ-FAM-UNIT-003`: «posibilidad de requerir re-aceptación»). En los tipos de imagen la re-aceptación no tiene sentido (`CHECK` de `datos.md §1.8`): publicar un texto nuevo de imagen no altera ningún estado (`RN-FAM-UNIT-70`).
- Cada aceptación es una fila inmutable con usuario, versión, fecha y hora, IP y agente de usuario (`REQ-FAM-UNIT-003`: «fecha, hora, IP y versión»).
- Las traducciones del texto legal las escribe el centro. El agente `traductor` **no** las genera (`CLAUDE.md §2`: nunca textos legales ni de consentimiento).

---

## 4. Flujos principales

Todos son **API** (`INV-006`); rutas y cuerpos en `api.md`.

### 4.1 Dar de alta una unidad familiar

1. Secretaría crea la unidad (`POST /family-units`). Código según `OPEN-FAM-UNIT-06`.
2. Añade tutores (§4.2) y alumnos (§4.3).
3. Designa el tutor principal (`PATCH /family-units/{id}` con `principal_guardian`).

### 4.2 Dar de alta un tutor

1. El usuario ya existe en `Core` (`POST /users`, con la invitación y el rol que corresponda: fuera de este módulo).
2. Secretaría crea la faceta (`POST /guardians` con el `public_id` del **usuario** y la unidad). El servidor resuelve la persona del usuario por la interfaz ampliada de `Core` (`OPEN-FAM-UNIT-03`).
3. Validación: el usuario existe, está vivo y es del centro; su persona no tiene ya una faceta de tutor viva (`RN-FAM-UNIT-11`).

### 4.3 Añadir un alumno a una unidad

1. Se indica la persona del alumno (`POST /family-units/{id}/students` con `student_person`, §7.4) — o lo hace `ALUM` por interfaz al dar de alta un alumno (§7.4).
2. Validación: la persona existe en el centro, no pertenece ya a otra unidad viva (`RN-FAM-UNIT-20`).

### 4.4 Vincular, configurar y revocar

1. Secretaría crea el vínculo (`POST /guardian-links`): tutor, alumno, tipo de relación, representación legal, nivel de acceso, categorías restringidas, contacto de emergencia.
2. Lo modifica con `PATCH /guardian-links/{id}`. Reenviar `is_legal_guardian = true` sobre un vínculo que ya lo tiene **no** reverifica la representación legal (`RN-FAM-UNIT-74`, desde `1.14-b`).
3. **Revocación**: `POST /guardian-links/{id}/revocation`. Efecto inmediato (§3.5). **Levantamiento**: `DELETE /guardian-links/{id}/revocation`.
4. Baja del vínculo (no judicial): `DELETE /guardian-links/{id}` (lógica).

### 4.5 Registrar la documentación de una custodia (condicionado a `OPEN-FAM-UNIT-05`)

`PUT /guardian-links/{id}/custody-restriction` sobre un vínculo revocado. Cada lectura (`GET`) registra un evento `read` en `audit_logs` (`RPERM-015`).

### 4.6 Registrar una decisión de imagen

**Por el propio tutor** (API; pantalla en `1.22`):

0. Lee el texto publicado de cada nivel en su idioma (`GET /image-consent-texts`, permiso `consentimiento_imagen.leer`, `RN-FAM-UNIT-75`).
1. `POST /image-consent-decisions` con alumno, nivel y decisión. Permiso `consentimiento_imagen.actualizar` con ámbito `unidad_familiar` (o `todos`).
2. Validación de negocio, además del permiso: el sujeto tiene vínculo **activo** con el alumno **y** con representación legal (`RN-FAM-UNIT-41`). Un tutor con el vínculo **revocado** no alcanza al alumno con su ámbito y no puede registrarla por sí mismo (`RN-FAM-UNIT-35`, `CA-FAM-UNIT-053`).
3. Si la decisión es `autorizo`, debe existir una versión `publicada` del texto de ese nivel **y el cliente envía la que el tutor vio** (`consent_text_version`; si ya no es la publicada, `409 text_version_outdated`); se registra esa versión y el idioma en que se mostró (`RN-FAM-UNIT-68`, `-69`, `-43`). Una decisión idéntica a la vigente no se duplica (`RN-FAM-UNIT-77`) y la petición tiene límite (`RN-FAM-UNIT-76`).
4. Se escribe la decisión (inmutable) y se audita. **No hay recálculo ni bloqueo de fila**: el estado se calcula al consultarlo (`RN-FAM-UNIT-44`). La respuesta incluye el estado resultante, calculado tras la escritura.

**Por el centro, en nombre del tutor** (papel entregado en secretaría): igual, con `on_behalf_of` (el tutor que decidió) y canal `presencial`; el autor es el usuario del centro (`RN-FAM-UNIT-43`). Puede indicar la versión del texto que firmó la familia (`publicada` o `retirada` del mismo tipo; por defecto, la publicada, `RN-FAM-UNIT-69`). **El tutor puede tener el vínculo revocado** (revocar quita el acceso, no la patria potestad, `RN-FAM-UNIT-37`): entonces el centro necesita además `consentimiento_imagen.actualizar` de ámbito `todos` **y** `revocacion_tutor.leer`; sin este último, el tutor revocado es invisible (`RN-FAM-UNIT-40`) y la petición responde igual que con un tutor no vinculado (`RN-FAM-UNIT-41`, `ADR-066 §5.4`).

### 4.7 Consultar consentimientos

`GET /image-consents` (estado vigente calculado; filtros por unidad, alumno, nivel y estado), `GET /image-consent-decisions` (histórico de un alumno) y `GET /image-consent-texts` (texto publicado de cada nivel, `RN-FAM-UNIT-75`). El listado parte de los alumnos **vivos** de las unidades (`family_unit_students`), de modo que `state=pendiente` incluye a los alumnos sin ninguna decisión (`ADR-066 §5.2`, punto 2). El histórico, con ámbito `unidad_familiar`, omite las decisiones de tutores cuyo vínculo con ese alumno está revocado (`RN-FAM-UNIT-71`).

### 4.8 Informe de consentimientos por unidad familiar

`POST /image-consents/exports`: CSV en cola por la primitiva `data_exports` de `Core` (`INV-012`), con enlace caducable, auditado como `exported`. «Informe periódico» (`REQ-FAM-UNIT-004`): si además debe generarse solo cada cierto tiempo, `OPEN-FAM-UNIT-11`.

### 4.9 Publicar una versión de un texto legal (`1.14-b` para los tipos de imagen; `1.14-c` para `condiciones_uso`)

1. El administrador crea una versión en `borrador` (`POST /terms-versions`) con su `kind`, título y texto traducibles. Desde `1.14-c`, `kind = condiciones_uso` se gestiona igual que los dos tipos de imagen (en `1.14-b` se rechazaba con `422 kind_not_available`, para que no se pudieran publicar unas condiciones sin muro, `RN-FAM-UNIT-73`).
2. La publica (`POST /terms-versions/{id}/publish`); en `condiciones_uso`, indicando si exige re-aceptación. La versión publicada anterior **del mismo tipo** pasa a `retirada` en la misma transacción; las de otros tipos no cambian.

### 4.10 Aceptar las condiciones (muro)

1. Tras iniciar sesión, un usuario **obligado** (§5, `RN-FAM-UNIT-61`) sin aceptación de la versión exigible ve el muro (`BareLayout`, como el muro de MFA de `REQ-AUTH-003`).
2. `GET /me/terms` devuelve la versión pendiente; `POST /me/terms-acceptances` registra la aceptación. Ambos por identidad, sin permiso (precedente `GET /me`).
3. Hasta aceptar, el resto de la API responde `403` con `urn:pge:error:terms-acceptance-required`. Mecanismo: **registro de muros de sesión de `ADR-067`** (ACEPTADA, 2026-10-28; resuelve `OPEN-FAM-UNIT-12`): `TermsAcceptanceWall` es el segundo muro, detrás del de alta de MFA (`ADR-067 §5.4`, orden L6). Rutas exentas propias: las 6 de la lista L3 (`api.md §2.8`); lista **efectiva**, por la herencia de exenciones del muro de MFA, 6 + 3 (`GET /auth/mfa`, `POST /auth/mfa-enrollments`, `POST /auth/mfa-factors`; `OPEN-067-01`). Con el MFA también pendiente, manda el muro de MFA: el tutor se da de alta en MFA antes de aceptar (`ADR-067 §5.4`). La SPA lleva al muro a partir de `session_walls` de `GET /me` (`OPEN-067-02`, `REQ-CORE/funcional.md §12.3.5`).

---

## 5. Reglas de negocio

### 5.1 Unidades y tutores

| ID | Regla |
|----|-------|
| `RN-FAM-UNIT-01` | El código de unidad es único entre las unidades **vivas** del centro (`UNIQUE` parcial sobre `deleted_at IS NULL`, `ADR-034 §6`). |
| `RN-FAM-UNIT-02` | Una unidad tiene como mucho un tutor principal, y debe ser un tutor **vivo de esa misma unidad**. Se comprueba en servidor (`INV-010`) y con clave foránea. |
| `RN-FAM-UNIT-03` | Dar de baja (lógica) una unidad exige que no tenga tutores ni alumnos vivos: `409 fam_unit.family_unit.has_members`. [DERIVADA] Evita dejar alumnos «sin unidad», contra `REQ-FAM-UNIT-001`. |
| `RN-FAM-UNIT-04` | La baja de una unidad, de un tutor, de una pertenencia o de un vínculo es **lógica** (`INV-004`). La restauración reaplica las mismas validaciones que el alta. |
| `RN-FAM-UNIT-10` | El alta de un tutor parte de un **usuario** del centro, vivo, en estado `pendiente` o `activo`. Este módulo no crea personas, cuentas, invitaciones ni asignaciones de rol. |
| `RN-FAM-UNIT-11` | Una persona tiene como mucho **una** faceta de tutor viva (`ADR-034 §1`), y esa faceta pertenece a **una** unidad (`§16.2`). |
| `RN-FAM-UNIT-12` | Dar de baja un tutor da de baja, en la misma transacción, sus vínculos vivos; si era tutor principal, la unidad queda sin principal (`principal_guardian = null`) y la respuesta lo indica. [DERIVADA] |
| `RN-FAM-UNIT-13` | Si el usuario de un tutor se da de baja en `Core`, la faceta **no** se borra sola en `1.14` (no hay consumidor del evento `UserDeactivated` en este módulo; `ADR-048`). El tutor deja de poder actuar porque no tiene sesión. Ver `OPEN-FAM-UNIT-16`. |
| `RN-FAM-UNIT-14` | Un tutor **no cambia de unidad**: el cuerpo de `PATCH /guardians/{id}` rechaza `family_unit` con `422 fam_unit.guardian.not_editable` (incluso si es la misma unidad). Cambiar la unidad de un tutor es darlo de baja (`RN-FAM-UNIT-12`, que limpia el principal y sus vínculos) y crearlo de nuevo en la otra. [DERIVADA, decisión del usuario del 2026-10-26] Evita decidir qué pasa con el principal de la unidad de origen y con vínculos que pueden cruzar unidades. |

### 5.2 Alumnado de la unidad

| ID | Regla |
|----|-------|
| `RN-FAM-UNIT-20` | Una persona de alumno pertenece como mucho a **una** unidad viva (`§16.2`). |
| `RN-FAM-UNIT-21` | La persona de un alumno no puede ser a la vez la persona de un tutor **vinculado a sí misma**: `422 fam_unit.link.self_link`. |
| `RN-FAM-UNIT-22` | Quitar un alumno de una unidad no borra sus vínculos (que pueden cruzar unidades, C2): se informa en la respuesta del número de vínculos vivos que conserva. [DERIVADA] |

### 5.3 Vínculos y revocación

| ID | Regla |
|----|-------|
| `RN-FAM-UNIT-30` | Hay como mucho **un** vínculo vivo por par (tutor, alumno). |
| `RN-FAM-UNIT-31` | Como mucho **un** contacto de emergencia por alumno entre sus vínculos vivos y **activos** (índice único parcial). Revocar el vínculo que lo era retira la marca en la misma transacción. |
| `RN-FAM-UNIT-32` | Las categorías restringidas son un subconjunto del vocabulario cerrado (`CHECK` en base de datos); un valor fuera de él ⇒ `422`. |
| `RN-FAM-UNIT-33` | Solo se puede revocar un vínculo `activo` y solo levantar uno `revocado`; lo contrario ⇒ `409 fam_unit.link.invalid_transition`. |
| `RN-FAM-UNIT-34` | La revocación tiene **efecto inmediato**: ninguna interfaz de §7 cachea pertenencias ni revocaciones entre peticiones; se memoiza como mucho dentro de una petición (`ADR-044 §4.7`). |
| `RN-FAM-UNIT-35` | Un vínculo `revocado` no cuenta para ningún ámbito `unidad_familiar`, ni como destinatario (§7.2), ni como contacto de emergencia, y **el tutor revocado no puede registrar por sí mismo** decisiones de imagen sobre ese alumno. El centro **sí** puede registrarlas en su nombre por el canal `presencial` (`RN-FAM-UNIT-41`), y esas decisiones cuentan para el estado: revocar quita el acceso, no la patria potestad (`RN-FAM-UNIT-37`, `ADR-066 §5.4`). Marcar como contacto de emergencia un vínculo `revocado` ⇒ `422 fam_unit.link.emergency_contact_revoked` (la base de datos lo impide además con un `CHECK`). |
| `RN-FAM-UNIT-36` | Un sujeto que solo tiene ámbito `unidad_familiar` **nunca** ve vínculos revocados, ni motivo, ni fechas de revocación, ni la existencia de una restricción de custodia, aunque sean de su propia unidad. [DERIVADA] Evita que un tutor revocado o un tercero infiera una resolución judicial. **Riesgo residual aceptado** (1.14b-a): la exclusión de una autorización sigue siendo deducible por eliminación (`funcional.md §22` D-72). |
| `RN-FAM-UNIT-37` | Revocar no cambia la representación legal del vínculo. Perder el acceso no es perder la patria potestad: el tutor revocado sigue entre quienes deciden el consentimiento de imagen (`OPEN-FAM-UNIT-08` aprobada, `ADR-066 §5.4`, `RN-FAM-UNIT-41`). |
| `RN-FAM-UNIT-66` | Revocar y levantar la revocación (`POST`/`DELETE /guardian-links/{id}/revocation`) tienen un límite por centro y usuario, con un cubo propio cada acción (30 intentos por hora por defecto, `config/fam_unit.php`); superado, `429` con `Retry-After`. Cuenta todos los intentos. Lecturas y demás escrituras, sin límite propio. [DERIVADA, decisión del usuario del 2026-10-27, issue #470] |
| `RN-FAM-UNIT-40` | Sin `revocacion_tutor.leer`, los vínculos `revocado` no se ven: `GET /guardian-links` los omite y el detalle de uno es `404` (indistinguible de un id inexistente). El filtro `status=revocado` sigue siendo `403`. Con el permiso se ven con su `revocation`. La regla vale también para `PATCH`, `DELETE` y la revocación (`GuardianLinkService::find()`, #472); el levantamiento queda exento: actúa justo sobre un revocado y lo autoriza `revocacion_tutor.eliminar`. [DERIVADA, hallazgo de `security-reviewer`, 2026-10-26] El estado revela una resolución judicial: es el motivo del permiso separado (`permisos.md §1`, `§5`). |
| `RN-FAM-UNIT-39` | Un vínculo `revocado` **no se da de baja**: ni directamente (`DELETE /guardian-links/{id}`) ni arrastrado por la baja del tutor (`RN-FAM-UNIT-12`), que se bloquea entera si alguno de sus vínculos está revocado. Ambos responden `409 fam_unit.link.revoked_not_deletable`. La revocación solo se levanta de forma explícita (`DELETE …/revocation`). [DERIVADA, decisión del usuario del 2026-10-26] Así `isAccessRevoked()` no pierde una revocación por una baja. |
| `RN-FAM-UNIT-38` | El tutor principal de una unidad no puede tener **todos** sus vínculos con alumnos de esa unidad revocados: revocar el último ⇒ la unidad queda sin principal en la misma transacción y la respuesta lo indica. [DERIVADA] |
| `RN-FAM-UNIT-74` | **La representación legal solo se verifica en la transición `false → true`** (`OPEN-FAM-UNIT-24`, aprobada por el usuario el 2026-10-27). `legal_guardian_verified_at` y `legal_guardian_verified_by` se fijan con el instante y el usuario de la petición **solo** cuando `is_legal_guardian` pasa de `false` a `true` (en `PATCH`) o cuando el vínculo se crea con `true` (`POST`). Un `PATCH` que reenvía `is_legal_guardian = true` sobre un vínculo que ya lo tiene **no** cambia ninguno de los dos campos, ni deja cambio de esos atributos en `audit_logs`. Pasar a `false` los vacía. **Regla confirmada, ya cumplida por `GuardianLinkService` de `1.14-a`** (la aprobación partía de la premisa contraria, que el código no cumplía: `funcional.md §18`, D-14) y **cubierta por un test de regresión** (`CA-FAM-UNIT-102`). Efecto sobre `RN-FAM-UNIT-72`: una edición rutinaria del vínculo no deja sin efecto las decisiones de imagen del tutor; solo una reverificación **explícita** (desmarcar y volver a marcar, `CA-FAM-UNIT-096`) lo hace. |

### 5.4 Consentimiento de imagen (`1.14-b`, enmendada por `ADR-066`)

> **Numeración**: la regla de niveles y decisiones era un segundo `RN-FAM-UNIT-40`, duplicado con el de §5.3 (visibilidad de revocados, ya referenciado por tests y código de `1.14-a`). Pasa a **`RN-FAM-UNIT-67`** (§14.2). Las reglas nuevas de `ADR-066` son `RN-FAM-UNIT-68` a `-73`; las de la aprobación del 2026-10-27 (§17), `RN-FAM-UNIT-74` (en §5.3) y `-75`.

| ID | Regla |
|----|-------|
| `RN-FAM-UNIT-67` | Niveles cerrados: `web`, `redes_sociales`. Decisiones: `autorizo`, `no_autorizo`. `pendiente` es la **ausencia** de decisión vigente que cuente, no un valor que se registra. Los dos niveles son cerrados por decisión del usuario (2026-10-27): no hay consentimiento por red social (§3.8). *(Antes, segundo `RN-FAM-UNIT-40`.)* |
| `RN-FAM-UNIT-41` | **Quienes deciden** el consentimiento de imagen de un alumno: los tutores con vínculo **vivo** (`deleted_at IS NULL`) con `is_legal_guardian = true` sobre ese alumno, **estén `activo` o `revocado`** (`OPEN-FAM-UNIT-08` aprobada, `ADR-066 §5.4`). Un tutor sin representación legal (abuelo, apoderado) no decide. Lo comprueba el servidor además del permiso: **(a) por el propio tutor** (canal `portal`): exige vínculo **activo** propio con representación legal; sin representación ⇒ `422 fam_unit.image_consent.not_legal_guardian`; con el vínculo revocado no alcanza al alumno ⇒ `404` (`RN-FAM-UNIT-35`). **(b) Por el centro en nombre de un tutor** (`on_behalf_of`, canal `presencial`, ámbito `todos`): el tutor indicado debe estar entre quienes deciden; sin vínculo vivo con el alumno ⇒ `422 fam_unit.image_consent.guardian_not_linked`; sin representación legal ⇒ `422 fam_unit.image_consent.not_legal_guardian`; si su vínculo está **revocado**, se acepta solo si el sujeto tiene además `revocacion_tutor.leer`; sin él, el revocado es invisible (`RN-FAM-UNIT-40`) y se responde exactamente igual que con un tutor no vinculado (`422 guardian_not_linked`). |
| `RN-FAM-UNIT-42` | Las decisiones son **inmutables** (`§16.3`, regla 6): tabla de solo anexar, `REVOKE UPDATE, DELETE` en el motor y modelo `AppendOnlyModel` (`ADR-034 §6`). Corregir es registrar otra decisión. |
| `RN-FAM-UNIT-43` | Cada decisión registra: alumno, nivel, decisión, tutor que decide, usuario que la registra (el propio tutor o el del centro), canal (`portal` o `presencial`), **versión del texto del consentimiento** (obligatoria con `autorizo`, registrada si existe con `no_autorizo`, `RN-FAM-UNIT-68`), **idioma en que se mostró el texto** (`shown_locale`, solo por el canal `portal`, mismo criterio que `RN-FAM-UNIT-65`: el idioma **realmente mostrado** tras la caída de `ADR-062`, no el de la petición; si no hay traducción al idioma de la petición, el idioma por defecto del centro en que se sirvió; nulo por `presencial`) [DERIVADA, `ADR-066 §9.5`; **aceptada por el usuario el 2026-10-27**; idioma efectivo por `OPEN-FAM-UNIT-25`, resuelta el mismo día], fecha y hora, IP y agente de usuario. |
| `RN-FAM-UNIT-44` | *(Sustituida por `ADR-066 §5.2`.)* **No hay estado vigente almacenado, ni recálculo, ni bloqueo de fila**: el estado se calcula en cada consulta desde quienes deciden y sus decisiones. Dos decisiones simultáneas son dos filas, y el cálculo siempre ve las dos. |
| `RN-FAM-UNIT-45` | **Regla de combinación** (`OPEN-FAM-UNIT-08` aprobada, `ADR-066 §5.4`). Decisión vigente de cada uno de quienes deciden: su última decisión **que cuente** para ese alumno y nivel, por `(occurred_at, id)` (`RN-FAM-UNIT-72`). Estado: **`no_autorizo`** si alguno tiene como decisión vigente `no_autorizo`; **`autorizo`** si hay al menos uno y **todos** tienen como decisión vigente `autorizo`; **`pendiente`** en cualquier otro caso (nadie decide, o alguno no ha decidido todavía). Una decisión de un tutor que ya no está entre quienes deciden (vínculo dado de baja o sin representación legal) se conserva como evidencia, pero no cuenta. **Condición previa a datos reales**: validar la unanimidad y que el revocado siga contando con el DPO o la asesoría del centro piloto; si cambia, cambia esta tabla (dentro de `fam_unit`, sin tocar el contrato de §7.3) y hace falta un ADR que sustituya a `ADR-066` en esa parte. |
| `RN-FAM-UNIT-46` | `pendiente` y `no_autorizo` **bloquean** la publicación en ese nivel (`INV-014`). La interfaz de §7.3 responde «no publicable», con el alumno entre los que bloquean, también si el alumno no tiene ninguna decisión, si no tiene a nadie que decida, si no existe, si no pertenece al centro o si el módulo no está contratado (fallo en cerrado). **Una lista de alumnos vacía es un error de programación y lanza una excepción**; nunca se interpreta como «publicable» (`ADR-066 §5.3`). |
| `RN-FAM-UNIT-47` | Los dos niveles son independientes: una decisión sobre `web` no altera `redes_sociales`. |
| `RN-FAM-UNIT-68` | **`autorizo` exige texto publicado**: sin una versión `publicada` del texto de su nivel (`consentimiento_imagen_web` para `web`, `consentimiento_imagen_redes` para `redes_sociales`), la petición se rechaza con `422 fam_unit.image_consent.text_not_published`, no se escribe nada y el estado sigue `pendiente`. **`no_autorizo` no la exige**: negarse no necesita información previa y no puede bloquearse por falta de texto; se registra la versión si existe. En base de datos: `CHECK (decision = 'no_autorizo' OR consent_text_version_id IS NOT NULL)` (`ADR-066 §5.5.4`). |
| `RN-FAM-UNIT-69` | **Versión del texto por canal** (`ADR-066 §5.5.5`, enmendada por decisión del usuario el 2026-10-27, revisión de seguridad M2). Por `portal`, el cliente **envía** en `consent_text_version` la versión que el tutor vio (la de `GET /image-consent-texts`) y el servidor comprueba que sigue siendo la `publicada`: con `autorizo` es obligatoria (`422 validation.required` si falta), de otro nivel, `borrador` o inexistente es `422 fam_unit.image_consent.text_version_invalid`, y una `retirada` o antigua del mismo tipo es **`409 fam_unit.image_consent.text_version_outdated`** sin escribir nada (el centro publicó otra mientras el tutor leía). Con `no_autorizo` es opcional y no se exige vigente (negarse no se bloquea por un texto desfasado): sin ella se registra la publicada, con una `publicada` o `retirada` del nivel, esa. Por `presencial` (papel firmado antes), el centro puede indicar una versión `publicada` o `retirada` **del tipo que corresponde al nivel**; nunca un `borrador` ni otro tipo (`422 text_version_invalid`); sin indicarla, la `publicada`. |
| `RN-FAM-UNIT-76` | **Límite de peticiones** (decisión del usuario, 2026-10-27, revisión de seguridad M1): `POST /image-consent-decisions` y `POST /image-consents/exports` tienen cada uno su cubo, por centro y usuario (60 y 10 por hora por defecto, `config/fam_unit.php`, `consent.rate_limit`), contando todos los intentos; superado, `429` con `Retry-After` y texto en los cuatro idiomas (`fam_unit.errors.consent_rate_limited`). Lecturas y demás escrituras, sin límite propio. Patrón de `RN-FAM-UNIT-66`. |
| `RN-FAM-UNIT-77` | **Decisión idéntica no se duplica** (decisión del usuario, 2026-10-27, M1): si la decisión que llega es idéntica a la **vigente que cuenta** de ese mismo tutor para ese alumno y nivel (misma decisión y misma versión del texto), el servidor responde `200` con la decisión existente y el estado actual, **sin insertar fila ni auditar** (cuenta para el límite de `RN-FAM-UNIT-76`). Una decisión distinta (otra decisión u otra versión del texto) es una fila nueva, `201`. |
| `RN-FAM-UNIT-70` | **Publicar una versión nueva del texto no altera ningún estado** (`ADR-066 §5.5.6`, `OPEN-066-02`): las decisiones anteriores siguen contando con la versión a la que se refieren, y el estado vigente y el histórico la muestran para que el centro sepa qué familias decidieron sobre un texto anterior. Si la asesoría responde que un texto nuevo invalida los `autorizo` anteriores (**condición previa a datos reales**), se implementará como filtro por versión mínima en el cálculo; no se construye antes (`ADR-048`). |
| `RN-FAM-UNIT-71` | En el **histórico consultado con ámbito `unidad_familiar`** no aparecen las decisiones de tutores cuyo vínculo con ese alumno esté **revocado**. Cuentan para el estado (`RN-FAM-UNIT-45`), pero mostrarlas revelaría la existencia de esa persona y su relación con el centro (`RN-FAM-UNIT-36`, `ADR-066 §5.6`). |
| `RN-FAM-UNIT-72` | **Solo cuentan las decisiones posteriores a la verificación de la representación legal** del vínculo vivo: `occurred_at > legal_guardian_verified_at` (`OPEN-066-04`). Si un tutor pierde y recupera la representación legal, o se vuelve a verificar, sus decisiones anteriores se conservan como evidencia pero dejan de contar (fallo en cerrado). Con `legal_guardian_verified_at` nulo, ninguna decisión de ese tutor cuenta [DERIVADA: el `CHECK` de `datos.md §1.4` admite `is_legal_guardian = true` con fecha nula, aunque la API la rellena siempre; **aceptada por el usuario el 2026-10-27**]. La fecha solo cambia en la transición `false → true` (`RN-FAM-UNIT-74`, `OPEN-FAM-UNIT-24` resuelta): reenviar `true` en un `PATCH` no deja sin efecto las decisiones del tutor. |
| `RN-FAM-UNIT-73` | **Textos legales por tipo** (`ADR-066 §5.5.1-2`): `kind` ∈ {`condiciones_uso`, `consentimiento_imagen_web`, `consentimiento_imagen_redes`}. Como mucho una versión `publicada` por centro **y tipo**; numeración correlativa por centro y tipo. Una versión `publicada` o `retirada` no se edita ni se borra; solo se borra un `borrador`. Una versión a la que apunta una decisión es evidencia (`datos.md §6`). **En `1.14-b`, `kind = condiciones_uso` se rechaza** en `POST /terms-versions` con `422 fam_unit.terms.kind_not_available` [DERIVADA: el código; `ADR-066 §9.1` fija solo el `422`; **aceptada por el usuario el 2026-10-27**] hasta `1.14-c`. El `kind` es inmutable tras la creación: `PATCH` con `kind` ⇒ `422 fam_unit.terms.kind_not_editable` [DERIVADA, `api.md §1.7`; **aceptada por el usuario el 2026-10-27**]. |
| `RN-FAM-UNIT-75` | **Lectura del texto publicado por el tutor** (`OPEN-FAM-UNIT-23`, aprobada por el usuario el 2026-10-27). `GET /image-consent-texts` devuelve, para cada nivel (`web`, `redes_sociales`), la versión **`publicada`** de su tipo con título y cuerpo resueltos en el idioma de la petición con la caída de `ADR-062`, y el idioma en que vienen. Un nivel sin versión publicada aparece con la versión a `null`. **Nunca** devuelve `borrador` ni `retirada` (la gestión de versiones sigue siendo `texto_legal.*`, `RN-FAM-UNIT-73`). Permiso `consentimiento_imagen.leer`, con ámbito `todos` o `unidad_familiar`. [DERIVADA; **aceptada por el usuario el 2026-10-27**] El ámbito **no filtra** la respuesta: el texto es el mismo para todo el centro y no contiene datos de ningún alumno ni tutor; basta tener el permiso concedido con cualquiera de sus dos ámbitos, también un tutor sin ningún vínculo activo. La respuesta incluye `locale`, el idioma en que vienen título y cuerpo (el mismo que se registra en `shown_locale`, `RN-FAM-UNIT-43`). Solo lectura, sin efectos ni auditoría de lectura (no es categoría especial). |

### 5.5 Condiciones de uso

| ID | Regla |
|----|-------|
| `RN-FAM-UNIT-60` | Como mucho una versión `publicada` **por tipo** (`RN-FAM-UNIT-73`). Publicar retira la anterior del mismo tipo en la misma transacción. Una versión `publicada` o `retirada` no se edita: `409`. Vale para los tres tipos; en `1.14-b`, solo para los de imagen. |
| `RN-FAM-UNIT-61` | **Usuario obligado** a aceptar: el que tiene una faceta de tutor viva con al menos un vínculo activo. [DERIVADA] `REQ-FAM-UNIT-003` habla del «tutor»; comprobarlo por faceta y no por rol mantiene `AR-08`. `OPEN-FAM-UNIT-12` (resuelta, `ADR-067`) lo deja solo en tutores; ampliarlo a alumnado exigiría una pregunta nueva. |
| `RN-FAM-UNIT-62` | **Versión exigible**: la publicada, si exige re-aceptación o si el usuario nunca aceptó ninguna; si la publicada no exige re-aceptación, basta haber aceptado cualquier versión anterior. |
| `RN-FAM-UNIT-63` | Sin versión publicada, nadie está obligado y no hay muro. |
| `RN-FAM-UNIT-64` | Las aceptaciones son **inmutables** (tabla de solo anexar, como `RN-FAM-UNIT-42`). Aceptar dos veces la misma versión es idempotente: devuelve la aceptación existente. |
| `RN-FAM-UNIT-65` | El texto de la versión se exige en el **idioma por defecto del centro** y solo en idiomas activos (`ADR-062 §5.2`, `OPEN-062-01`). Se muestra en el idioma del usuario con la caída de `ADR-062`; la aceptación registra además **en qué idioma** se mostró. [DERIVADA] Es prueba de lo que el tutor leyó. |

---

## 6. Casos límite y errores

| Caso | Comportamiento |
|------|----------------|
| Tutor que es además docente del alumno al que se le ha revocado el acceso | El vínculo revocado no le da nada como familia; como docente, ve lo que su ámbito `grupo`/`clase` le dé cuando exista. Si una resolución judicial debe bloquear también ese acceso es una cuestión legal: `OPEN-FAM-UNIT-17`. **No se resuelve aquí.** |
| Padre con hijos en dos unidades | Pertenece a una; tiene vínculos con alumnos de ambas (C2). Su ámbito `unidad_familiar` alcanza a los alumnos de los dos vínculos |
| Alumno que cumple 18 años | Los tutores siguen vinculados; el requisito no dice nada. `OPEN-FAM-UNIT-18` |
| Alumno de 14 años o más y el consentimiento de imagen | `REQ-FAM-UNIT-004` asigna la decisión al tutor; la `LOPDGDD` (art. 7) permite al mayor de 14 consentir por sí mismo. No se inventa: `OPEN-FAM-UNIT-18`. Mientras no haya regla, deciden los de `RN-FAM-UNIT-41` sea cual sea la edad (`ADR-066 §5.6`); el comportamiento puede no ser conforme con alumnado de ESO o Bachillerato, y por eso el criterio jurídico es **condición previa a datos reales** (`OPEN-066-05`) |
| Dos peticiones simultáneas de decisión de imagen sobre el mismo alumno y nivel | Sin bloqueo (`RN-FAM-UNIT-44`, sustituida): quedan las dos filas y el estado es el que dicta la regla de combinación sobre ellas, ordenadas por `(occurred_at, id)` |
| Alta de un segundo representante legal de un alumno con estado `autorizo` | El estado pasa a `pendiente` **en ese instante**, sin ninguna decisión nueva, hasta que el segundo decida; la baja de ese vínculo lo devuelve (`ADR-066 §5.2`, `CA-FAM-UNIT-087`/`-088`) |
| Alumno con un progenitor revocado que nunca decidió | Bloqueado (`pendiente`) hasta que el centro registre en papel la decisión del revocado, con `revocacion_tutor.leer` (`RN-FAM-UNIT-41`). Fallo en cerrado, aceptado en `ADR-066 §7` |
| Centro sin texto de consentimiento publicado | Nadie puede registrar `autorizo`; todo el alumnado queda `pendiente`. `no_autorizo` sí se registra (`RN-FAM-UNIT-68`) |
| Revocación mientras el tutor tiene una sesión abierta | La siguiente petición ya no alcanza al alumno (`RN-FAM-UNIT-34`). No se cierra su sesión: sigue viendo a sus otros hijos |
| Tutor sin ningún vínculo activo | Sigue siendo tutor (faceta viva) pero su ámbito `unidad_familiar` es vacío y no está obligado al muro (`RN-FAM-UNIT-61`) |
| Usuario de otro centro como tutor | `POST /guardians` con un `public_id` de otro centro ⇒ `422 fam_unit.validation.user_not_found` (nunca se revela la existencia, `INV-001`) |
| Alumno de otro centro en un vínculo o pertenencia | Igual: `422 fam_unit.validation.student_not_found` |
| Módulo no contratado | Toda ruta ⇒ `403 urn:pge:error:module-disabled` (`RMOD-009`); las interfaces de §7 fallan en cerrado (`RN-FAM-UNIT-46`, §9) |
| Cambio de idiomas activos del centro con una versión publicada | La versión publicada no se toca; se muestra con la caída de `ADR-062` |

---

## 7. Interacción con otros módulos

Todas las interfaces viven en `App\Modules\FamUnit\Domain` (nunca en `Domain\Models`) y se registran en el contenedor desde el `ServiceProvider` del módulo. Ningún módulo lee las tablas de este (`INV-007`, `RARQ-ARC-003`). Firmas exactas: trabajo de implementación; aquí se fija el **contrato funcional**. Cada interfaz trabaja con **identificadores internos de persona** (`people.id`), igual que `UserDirectory::activeIdsAmong`, porque es lo que los módulos consumidores guardan en sus claves foráneas.

### 7.1 `FamilyMembership` (lectura)

| Consulta | Devuelve | Consumidores previstos |
|----------|----------|------------------------|
| Alumnos alcanzados por una persona (con o sin una categoría de información) | Ids de persona de los alumnos con vínculo **activo** con esa persona; si se pide una categoría, excluye los vínculos que la restringen | Resolutores `unidad_familiar` de otros módulos (`ADR-063 §5.2`): `ALUM`, `CALIF`, asistencia, `SALUD` |
| Tutores activos de un alumno | Ids de persona, con tipo de relación, representación legal, nivel de acceso y si es contacto de emergencia | `1.14b`, `ALUM` (ficha) |
| ¿Está revocado el acceso de la persona P al alumno A? | Booleano. `true` si existe un vínculo revocado entre ambos | **`1.14b`** (exclusión automática de la lista maestra, `ADR-032`) |
| Unidad de un alumno y su tutor principal | `public_id` de la unidad e id de persona del principal | `1.14b` (autorización del principal) |

Contrato de rendimiento: una consulta por llamada, sin N+1, memoizada **solo** dentro de la petición (`RN-FAM-UNIT-34`).

### 7.2 `GuardianRecipients` (lectura)

Para un conjunto de alumnos y, opcionalmente, una categoría de información: los **usuarios** a los que notificar (vínculo activo, no restringido para esa categoría, usuario vivo). Consumidor: `REQ-COM` (`1.19`), para «notificación a todos los tutores de eventos relevantes» (`REQ-FAM-UNIT-002`). El idioma de cada destinatario lo resuelve `COM` con `UserDirectory`.

### 7.3 `ImageConsentPolicy` (lectura, `INV-014`, `ADR-066 §5.3`)

| Consulta | Devuelve |
|----------|----------|
| `isPublishable(nivel, alumnos)` | Booleano: `true` solo si **todos** los alumnos tienen estado `autorizo` en ese nivel |
| `blockingAmong(nivel, alumnos)` | Ids de persona de los alumnos que no están en `autorizo` |

**Contrato** (las firmas exactas son de implementación):

1. **Entrada**: el nivel es un enumerado público del propio `Domain` (`web`, `redes_sociales`); los alumnos, ids internos de persona (`people.id`). El centro es el del contexto de tenant, nunca un parámetro.
2. **Lista vacía ⇒ excepción** (error de programación), nunca «publicable» (`RN-FAM-UNIT-46`).
3. **Denegación por defecto**: «no publicable», con el alumno entre los que bloquean, si no tiene ninguna decisión que cuente, si no tiene a nadie que decida, si no existe o es de otro centro, o si el módulo no está contratado.
4. **Una consulta por llamada**, sin N+1, sea cual sea el número de alumnos; memoizada como mucho dentro de la petición, nunca entre peticiones (`ADR-044 §4.7`, `RN-FAM-UNIT-34`).
5. **Sin efectos**: no escribe, no audita lecturas (no es categoría especial, `permisos.md §5`) y no emite eventos.
6. No recibe edad, curso ni tipo de publicación: una regla jurídica futura (14 o 18 años, invalidación por texto nuevo) cambia el cálculo **dentro** de `fam_unit`, no el contrato (`ADR-066 §5.6`).

Reglas para el consumidor, que se copian en su especificación (`ADR-066 §5.7`):

1. Se consulta **en el momento de publicar y en el momento de servir** la imagen, no solo al subirla: así una revocación deja de mostrar la imagen «inmediatamente» (segundo criterio de aceptación de `REQ-FAM-UNIT-004`). Un evento no basta. El «marcado automático» de fotos se calcula al servir.
2. Falla en cerrado: alumno desconocido, de otro centro o módulo no contratado ⇒ no publicable.
3. Una foto de grupo es publicable solo si **todos** los alumnos identificables lo son (`REQ-INF-008`).
4. **Prohibido** guardar el estado, una marca o una copia del consentimiento como base de la decisión de publicar o mostrar, y esperar un evento para retirar una imagen.
5. **`REQ-AUT`** (`REQ-AUT-002`/`-003`): si muestra la autorización de imagen, la **lee** de este módulo. No ofrece plantilla, tipo ni respuesta de «uso de imagen» (ni general ni por actividad), y su caducidad no se aplica a la imagen (`OPEN-FAM-UNIT-19`).
6. **`REQ-PRIV`** (`REQ-PRIV-002`): su registro centralizado **agrega** el consentimiento de imagen leyéndolo de este módulo y no guarda filas propias. Si ofrece retirarlo, lo hace por un contrato síncrono de escritura de este módulo (`ADR-048`). No propaga revocaciones: los publicadores consultan en origen.

**Interfaces que no se construyen en `1.14-b`** (`ADR-048`): `ImageConsentRecords` (lectura de estados e histórico para `AUT` y `PRIV`) e `ImageConsentRecorder` (escritura). Las define la especificación de su primer consumidor, sobre el mismo servicio de dominio que usan los *endpoints* de este módulo.

### 7.4 Contrato con `REQ-ALUM` (`1.15`)

`ALUM` depende de `FAM-UNIT`; este módulo **no** depende de `ALUM`. El contrato:

1. El alumno se identifica **por su persona** (`people`). `ALUM` crea la persona y la faceta `student` (`ADR-034 §1`); este módulo nunca crea personas.
2. `ALUM` registra la pertenencia del alumno a una unidad mediante una interfaz de escritura de este módulo, `FamilyUnitStudents` (añadir / quitar una persona de alumno en una unidad), con las mismas reglas de §5.2, en la transacción del alta del alumno si así lo especifica `1.15`.
3. En la API de este módulo, el alumno se nombra `student_person` (`public_id` de la **persona**). Si `1.15` expone un `public_id` propio de `students`, la API de este módulo **añadirá** el campo (`ADR-038 §7`, cambio compatible), nunca lo sustituirá en la misma versión. Decisión en `OPEN-FAM-UNIT-01`.
4. Los nombres de alumnos y tutores se leen de `Core` (interfaz de personas, `OPEN-FAM-UNIT-03`), nunca de `students`.

### 7.5 Muro de sesión (`REQ-FAM-UNIT-003`)

Este módulo aporta una comprobación «¿tiene el usuario U una aceptación pendiente?» y un código de error. Cómo se engancha a la sesión lo decide **`ADR-067`** (ACEPTADA, 2026-10-28; resuelve el diseño de `OPEN-FAM-UNIT-12`):

- El núcleo expone el contrato `App\Support\Sessions\SessionWall` y el registro `SessionWallRegistry` (`OPEN-067-06`); el *middleware* `RequireSessionWalls` (alias `require-session-walls`, posición 10 del grupo `v1`) recorre los muros registrados en el orden cerrado L6, `['mfa-enrollment', 'terms-acceptance']` (`ADR-067 §5.2`-`§5.4`).
- Este módulo registra `FamUnit\Infrastructure\TermsAcceptanceWall` desde el `boot()` de `FamUnitServiceProvider`: `code()` = `terms-acceptance`, `errorType()` = `terms-acceptance-required`, `moduleCode()` = `fam_unit`, `exemptRouteNames()` = la lista L3 (`api.md §2.8`), y `blocks($user)` en **una sola consulta** con predicado de tenant explícito además de la RLS: hay versión `condiciones_uso` publicada (`RN-FAM-UNIT-63`), el usuario está obligado (`RN-FAM-UNIT-61`) y no tiene aceptación exigible (`RN-FAM-UNIT-62`) (`ADR-067 §5.7`).
- **Precedencia con exención heredada** (`ADR-067 §5.4`, `OPEN-067-01`): manda el primer muro que no exima la ruta y bloquee; una ruta exenta del muro de MFA no evalúa el de condiciones. Lista exenta **efectiva** del muro de condiciones: L3 (6) + `GET /auth/mfa`, `POST /auth/mfa-enrollments`, `POST /auth/mfa-factors` (3).
- **Sin caché** del resultado de `blocks()` entre peticiones (`ADR-067 §5.8`): activar un vínculo, restaurarlo o publicar una versión que exige re-aceptación surte efecto en la petición siguiente.
- **Módulo no contratado**: el muro no se evalúa ni consulta tablas de `fam_unit` (`ADR-067 §5.9`, §9).
- Este módulo no importa nada de `Auth` ni el núcleo nada de `fam_unit` (`INV-007`).

### 7.6 Eventos de dominio

**Ninguno en `1.14`** (`ADR-048`: sin consumidor no se emite). Los primeros consumidores previsibles los declararán con su especificación: `1.14b` (`GuardianLinkRevoked` para avisar a conserjería, si lo pide). **El consentimiento de imagen no emite eventos**, tampoco para `REQ-PRIV`: la propagación de `REQ-PRIV-002` se cumple porque toda consulta va a la fuente (`ADR-066 §5.7`). **Consume**: ninguno (ver `RN-FAM-UNIT-13` y `OPEN-FAM-UNIT-16`).

---

## 8. Descriptor del módulo (`ADR-045`, `ADR-034 §5`)

| Campo | Propuesta |
|-------|-----------|
| `code` | `fam_unit` |
| `name_key` | `modules.fam_unit` en los cuatro idiomas: «Unidad familiar», «Family unit», «Familieneinheit», «Unité familiale» |
| `phase` | `1` |
| `depends_on` | `[]` — `core` y `auth` son esenciales y siempre están activos (mismo criterio que `acad`, que solo declara `curso`) |
| `essential` | `false` (`OPEN-FAM-UNIT-14`) |
| `feature_flags` | Ninguno |

## 9. Comportamiento con el módulo desactivado

- **Interfaz**: desaparecen las entradas de navegación, rutas y bloques del panel (`RMOD-008`); el muro de condiciones no se muestra.
- **API**: toda ruta responde `403 urn:pge:error:module-disabled` (`RMOD-009`).
- **Interfaces de §7**: `ImageConsentPolicy` responde «no publicable» para todo (`RN-FAM-UNIT-46`); `FamilyMembership` y `GuardianRecipients` responden conjuntos vacíos. **Consecuencia que hay que aceptar**: con el módulo descontratado, ningún tutor alcanza a ningún alumno por ámbito `unidad_familiar` y ningún módulo puede publicar imágenes de alumnos. Es fallo en cerrado y es lo correcto con datos de menores. Los datos se conservan (`RMOD-003`).

## 10. Interfaz: *shell* del frontend (`ADR-053`)

`apps/web/src/modules/fam-unit/` con `shell.ts`, `api/`, `types/`, `locales/{es,en,de,fr}.json` (`AR-11`). Pantallas de **personal del centro**, entrega **`1.14-d`** (las del tutor son `1.22`, `OPEN-FAM-UNIT-13`):

| Ruta | `meta.layout` | `meta.permissions` (anyOf) | Contenido |
|------|---------------|----------------------------|-----------|
| `/familias` | aplicación | `familia.leer` | Listado con la tabla de datos de `ADR-054` (código, tutor principal, nº de tutores, nº de alumnos) |
| `/familias/:publicId` | aplicación | `familia.leer` | Ficha: tutores, alumnos, vínculos (con revocación si se tiene `revocacion_tutor.leer`) y consentimientos (si se tiene `consentimiento_imagen.leer`) |
| `/familias/consentimientos` | aplicación | `consentimiento_imagen.leer` | Estado vigente filtrable, histórico por alumno, informe |
| `/configuracion/condiciones-de-uso` | aplicación | `texto_legal.leer` | Versiones de los textos legales (condiciones y consentimiento de imagen por nivel, filtro por `kind`), edición del borrador con el campo traducible de `ADR-062 §5.7`, publicación. Ruta y título definitivos. Entrada de menú «Condiciones de uso» en la sección `administracion` (D-43) |
| `/condiciones-de-uso` (nombre de ruta **`fam-unit-terms-wall`**) | desnudo | `[]` | Muro de aceptación. **Amplía la lista cerrada** de rutas con `meta.permissions: []` (`src/navigation/modules.spec.ts`) de 7 a 8: ampliación L2 de `ADR-067 §6`, **aprobada** el 2026-10-28. El *shell* la declara en `sessionWalls: [{ code: 'terms-acceptance', errorType: 'terms-acceptance-required', route: 'fam-unit-terms-wall' }]` (`ADR-067 §5.11`); el *guard* lleva a ella cuando `session_walls` de `GET /me` la pone en primer lugar |

Navegación: entrada «Familias» (visible si y solo si se puede montar `/familias`) y entrada de configuración «Condiciones de uso». Bloques del panel: ninguno en `1.14`.

Accesibilidad (WCAG 2.2 AA): los estados `autorizo`/`no_autorizo`/`pendiente` y `activo`/`revocado` nunca se transmiten solo por color; el muro de condiciones es navegable por teclado, con el texto completo accesible y el botón de aceptar deshabilitado solo con explicación textual.

## 11. Internacionalización (`INV-009`, `ADR-021`)

- Claves de interfaz en `apps/web/src/modules/fam-unit/locales/{es,en,de,fr}.json` y de servidor en `apps/api/lang/{es,en,de,fr}/fam_unit.php`: nombres de recurso (`resource_label_key`), códigos de error, tipos de relación, niveles y estados de consentimiento, estados de vínculo, categorías restringidas, estados de versión.
- **Ningún literal** en código. Los enumerados viajan sin traducir en la API (`ADR-038 §3.2`) y se traducen en la SPA.
- Contenido del centro traducible: título y texto de cada versión de `terms_versions` (`ADR-062`), es decir, las condiciones de uso y el texto de cada nivel de consentimiento de imagen (`ADR-066 §5.5`).
- **Textos legales y de consentimiento**: las claves de interfaz que rodean el consentimiento («Autorizo», «No autorizo») se traducen como el resto; el **texto legal** lo redacta el centro. El agente `traductor` no traduce textos legales ni de consentimiento (`CLAUDE.md §2`): esas claves, si las hubiera fijas en código, las revisa una persona.
- El informe CSV es contrato técnico estable sin literales de interfaz (`ADR-055`).

---

## 12. Criterios de aceptación

Formato Dado/Cuando/Entonces. Cada uno es un test que referencia su ID (`INV-015`). Los marcados *(E2E)* se verifican además en navegador.

### 12.1 Unidades y tutores (`1.14-a`)

- **CA-FAM-UNIT-001** — *Dado* un administrador con `familia.crear`, *cuando* crea una unidad con un código libre, *entonces* recibe `201` con `public_id` ULID y la creación queda en `audit_logs`.
- **CA-FAM-UNIT-002** — *Dado* una unidad viva con código `X`, *cuando* se crea otra con `X`, *entonces* `422 fam_unit.family_unit.code_taken`; *y cuando* la primera se da de baja, *entonces* el código vuelve a estar disponible (`RN-FAM-UNIT-01`).
- **CA-FAM-UNIT-003** — *Dado* un usuario del centro en estado `pendiente`, *cuando* se crea su faceta de tutor en una unidad, *entonces* `201`, y no se ha creado ninguna persona, usuario, invitación ni asignación de rol (`RN-FAM-UNIT-10`).
- **CA-FAM-UNIT-004** — *Dado* una persona que ya es tutora viva, *cuando* se intenta crear otra faceta para ella (en la misma o en otra unidad), *entonces* `422 fam_unit.guardian.already_exists` (`RN-FAM-UNIT-11`).
- **CA-FAM-UNIT-005** — *Dado* un tutor de la unidad B, *cuando* se le designa principal de la unidad A, *entonces* `422 fam_unit.family_unit.principal_not_member` (`RN-FAM-UNIT-02`).
- **CA-FAM-UNIT-006** — *Dado* una unidad con un alumno vivo, *cuando* se pide su baja, *entonces* `409 fam_unit.family_unit.has_members` (`RN-FAM-UNIT-03`).
- **CA-FAM-UNIT-007** — *Dado* un tutor principal con dos vínculos vivos, *cuando* se da de baja el tutor, *entonces* sus dos vínculos quedan dados de baja en la misma transacción y la unidad queda sin principal (`RN-FAM-UNIT-12`).
- **CA-FAM-UNIT-008** — *Dado* un usuario de otro centro, *cuando* se usa su `public_id` para crear un tutor, *entonces* `422 fam_unit.validation.user_not_found` con el mismo cuerpo que para un `public_id` inexistente.
- **CA-FAM-UNIT-009** — *Dado* un tutor de la unidad A, *cuando* se envía `PATCH /guardians/{id}` con `family_unit` (la misma o cualquier otra), *entonces* `422 fam_unit.guardian.not_editable`, el tutor y el principal de la unidad no cambian, y no se escribe ninguna fila de auditoría (`RN-FAM-UNIT-14`); *y* un `PATCH` sin `family_unit` responde `200` sin cambios.

### 12.2 Alumnado de la unidad (`1.14-a`)

- **CA-FAM-UNIT-010** — *Dado* la persona de un alumno ya en la unidad A, *cuando* se añade a la unidad B, *entonces* `422 fam_unit.student.already_in_unit` (`RN-FAM-UNIT-20`).
- **CA-FAM-UNIT-011** — *Dado* la interfaz `FamilyUnitStudents`, *cuando* se invoca con las mismas entradas que el *endpoint*, *entonces* aplica exactamente las mismas reglas y produce la misma auditoría (§7.4).
- **CA-FAM-UNIT-012** — *Dado* un alumno con un vínculo vivo con un tutor de otra unidad, *cuando* se quita el alumno de su unidad, *entonces* el vínculo se conserva y la respuesta informa `remaining_links = 1` (`RN-FAM-UNIT-22`).

### 12.3 Vínculos (`1.14-a`)

- **CA-FAM-UNIT-020** — *Dado* un tutor y un alumno sin vínculo, *cuando* se crea con relación `madre`, representación legal `true`, acceso `lectura_escritura`, *entonces* `201` y queda `activo`.
- **CA-FAM-UNIT-021** — *Dado* un vínculo vivo (tutor T, alumno A), *cuando* se crea otro igual, *entonces* `422 fam_unit.link.already_exists` (`RN-FAM-UNIT-30`).
- **CA-FAM-UNIT-022** — *Dado* un alumno con un contacto de emergencia, *cuando* se marca otro vínculo suyo como contacto, *entonces* `422 fam_unit.link.emergency_contact_taken`; *y* el índice único lo impide también ante dos peticiones simultáneas (test de concurrencia, `RN-FAM-UNIT-31`).
- **CA-FAM-UNIT-023** — *Dado* un vínculo, *cuando* se envía una categoría restringida fuera del vocabulario, *entonces* `422`, y una escritura directa en base de datos con ese valor la rechaza el `CHECK` (`RN-FAM-UNIT-32`).
- **CA-FAM-UNIT-024** — *Dado* un vínculo de un tutor con un alumno de otra unidad, *cuando* se crea, *entonces* se acepta (C2) y el ámbito `unidad_familiar` del tutor alcanza a ese alumno.
- **CA-FAM-UNIT-025** — *Dado* la persona P, *cuando* se intenta vincular P como tutor de sí misma, *entonces* `422 fam_unit.link.self_link` (`RN-FAM-UNIT-21`).
- **CA-FAM-UNIT-048** — *Dado* un vínculo revocado, *cuando* lo pide quien tiene `vinculo_tutor.leer` (ámbito `todos`) sin `revocacion_tutor.leer`, *entonces* el listado no lo incluye, el detalle es `404` como un id inexistente, `status=revocado` es `403`, y los recuentos de la unidad no cambian; *y* con el permiso lo ve (`RN-FAM-UNIT-40`).
- **CA-FAM-UNIT-049** — *Dado* un vínculo revocado, *cuando* quien no tiene `revocacion_tutor.leer` pide `PATCH`, `DELETE` o `POST …/revocation` sobre él, *entonces* `404` con el mismo cuerpo que un id inexistente y no cambia nada; *y* con el permiso, `PATCH` es `200`, `DELETE` es `409 revoked_not_deletable` y revocar de nuevo es `409 invalid_transition`; *y* el levantamiento (`DELETE …/revocation`) no se oculta a quien tiene `revocacion_tutor.eliminar` (#472, `RN-FAM-UNIT-40`).
- **CA-FAM-UNIT-050** — *Dado* un límite de N intentos, *cuando* un usuario hace N+1 revocaciones (o N+1 levantamientos) en el mismo centro, *entonces* la última es `429` con `Retry-After` y texto traducido y no cambia nada; *y* el cubo de la otra acción, otro usuario y otro centro no se ven afectados, y las lecturas y otras escrituras no se limitan (`RN-FAM-UNIT-66`).
- **CA-FAM-UNIT-027** — *Dado* un vínculo `revocado`, *cuando* se pide su baja o la baja de su tutor, *entonces* `409 fam_unit.link.revoked_not_deletable`, no se escribe nada y el vínculo sigue `revocado`; *y cuando* se levanta la revocación, *entonces* la baja procede (`RN-FAM-UNIT-39`).
- **CA-FAM-UNIT-029** — *Dado* el tutor principal P de la unidad U con un único vínculo activo con un alumno de U, *cuando* se revoca ese vínculo, *entonces* en la misma transacción `principal_guardian` de U pasa a `null` y la respuesta trae `principal_cleared = true`; *y* si P conserva otro vínculo activo con un alumno de U, *entonces* sigue siendo principal y `principal_cleared = false` (`RN-FAM-UNIT-38`).

### 12.4 Revocación por custodia (`1.14-a`)

- **CA-FAM-UNIT-030** — *Dado* una madre M y un padre P vinculados a los alumnos A1 y A2, *cuando* se revoca el vínculo (P, A1) con motivo `resolucion_judicial`, *entonces* P sigue alcanzando a A2 y M sigue alcanzando a A1 y A2 (nota legal de `REQ-FAM-UNIT-002`).
- **CA-FAM-UNIT-031** — *Dado* el vínculo (P, A1) revocado, *cuando* P pide con su ámbito `unidad_familiar` el listado de vínculos, *entonces* no aparece A1 ni ningún vínculo revocado; *y cuando* pide por `public_id` el vínculo revocado o la unidad de A1 (si A1 era su único alumno en ella), *entonces* `404` como si no existiera (`ADR-044 §4.2`, `RN-FAM-UNIT-36`).
- **CA-FAM-UNIT-032** — *Dado* el vínculo (P, A1) revocado en la petición N, *cuando* P hace la petición N+1, *entonces* ya no alcanza a A1, sin esperar a ninguna caché ni a cerrar sesión (`RN-FAM-UNIT-34`).
- **CA-FAM-UNIT-033** — *Dado* el vínculo (P, A1) revocado, *cuando* se consulta `FamilyMembership::isAccessRevoked(P, A1)`, *entonces* `true`; *y* `GuardianRecipients` para A1 no devuelve a P (contrato para `1.14b` y `1.19`).
- **CA-FAM-UNIT-034** — *Dado* un vínculo `activo`, *cuando* se pide levantar la revocación, *entonces* `409 fam_unit.link.invalid_transition`; *y* lo mismo al revocar uno `revocado` (`RN-FAM-UNIT-33`).
- **CA-FAM-UNIT-035** — *Dado* un vínculo revocado, *cuando* se levanta la revocación, *entonces* vuelve a `activo`, P vuelve a alcanzar a A1, y `audit_logs` conserva las dos transiciones con autor y fecha.
- **CA-FAM-UNIT-036** — *Dado* el vínculo (P, A1) que era contacto de emergencia, *cuando* se revoca, *entonces* deja de serlo en la misma transacción (`RN-FAM-UNIT-31`).
- **CA-FAM-UNIT-037** — *Dado* un usuario con `vinculo_tutor.actualizar` pero sin `revocacion_tutor.crear`, *cuando* intenta revocar, *entonces* `403`; *y* ni `PATCH /guardian-links/{id}` acepta `status` (`422`): revocar solo se hace por su *endpoint*.
- **CA-FAM-UNIT-038** — *Dado* el vínculo (P, A1) revocado, *cuando* se evalúan los consumidores de un vínculo, *entonces* no cuenta para el ámbito `unidad_familiar` de P (`FamilyMembership` no devuelve a A1), no es destinatario (`GuardianRecipients`), no es contacto de emergencia, y `PATCH` con `is_emergency_contact = true` sobre él responde `422 fam_unit.link.emergency_contact_revoked` (`RN-FAM-UNIT-35`; la parte de decisiones de imagen se prueba en `CA-FAM-UNIT-053`, `1.14-b`).
- **CA-FAM-UNIT-039** — *Dado* un vínculo con `is_legal_guardian = true` verificado, *cuando* se revoca y después se levanta la revocación, *entonces* `is_legal_guardian`, `legal_guardian_verified_at` y `legal_guardian_verified_by` no cambian en ningún momento (`RN-FAM-UNIT-37`).

### 12.5 Ámbito `unidad_familiar` y aislamiento (`1.14-a`)

- **CA-FAM-UNIT-040** — *Dado* un tutor con `familia.leer` de ámbito `unidad_familiar` y otra familia en el centro, *cuando* pide el listado de unidades, *entonces* solo ve la suya; *y cuando* pide por `public_id` la unidad de la otra familia, *entonces* `404` (listado **y** detalle, `ADR-044 §4.2`).
- **CA-FAM-UNIT-041** — Igual que `-040` para `vinculo_tutor.leer` (vínculos) y `consentimiento_imagen.leer` (estado vigente e histórico).
- **CA-FAM-UNIT-042** — *Dado* un permiso de este módulo concedido con un ámbito que no admite (por ejemplo `grupo`), *cuando* se intenta conceder, *entonces* `422` (`ADR-044 §4.1`).
- **CA-FAM-UNIT-043** — *Dado* dos centros con unidades, tutores, vínculos, decisiones y aceptaciones equivalentes, *cuando* se ejercitan **todos** los *endpoints* del módulo y las interfaces de §7 desde el centro A, *entonces* ningún dato del centro B se devuelve, modifica ni cuenta (`INV-001`).
- **CA-FAM-UNIT-044** — *Dado* un usuario que es docente y tutor (dos roles), con `deny` sobre `familia.leer` en uno de ellos, *cuando* pide el listado, *entonces* `403` (`RPERM-007`).
- **CA-FAM-UNIT-045** — Lectura de curso cerrado: **no aplica**. Ninguna tabla del módulo tiene `academic_year_id` (`ADR-034 §4`).
- **CA-FAM-UNIT-046** — *Dado* el mapa cerrado de `AR-10`, *cuando* se ejecuta el grupo `arch`, *entonces* `familia`, `vinculo_tutor` y `consentimiento_imagen` figuran con sus modelos y sus únicos ficheros sancionados.

### 12.6 Consentimiento de imagen (`1.14-b`, enmendado por `ADR-066`)

> **Numeración**: el antiguo `CA-FAM-UNIT-050` de esta sección (alumno sin decisiones) estaba duplicado con el `CA-FAM-UNIT-050` de §12.3 (límite de revocaciones, ya referenciado por `RevocationRateLimitTest.php` y `CHANGELOG.md`). Pasa a **`CA-FAM-UNIT-086`** (§14.2). Los criterios nuevos de `ADR-066` son `CA-FAM-UNIT-087` a `-101`. En todos, «texto publicado» significa una versión `publicada` del tipo del nivel, salvo que se diga lo contrario.

- **CA-FAM-UNIT-086** *(antes `-050` de §12.6)* — *Dado* un alumno vivo en una unidad sin ninguna decisión, *cuando* se consulta su estado en `web` y `redes_sociales`, *entonces* ambos son `pendiente` y `ImageConsentPolicy` responde «no publicable» en los dos, con el alumno entre los que bloquean.
- **CA-FAM-UNIT-051** — *Dado* un tutor con vínculo activo y representación legal, único representante legal del alumno, y texto publicado de `web`, *cuando* registra `autorizo` en `web`, *entonces* `201`, la decisión es inmutable, guarda la versión publicada, el estado de `web` es `autorizo` y `redes_sociales` no cambia (`RN-FAM-UNIT-47`, `-68`).
- **CA-FAM-UNIT-052** — *Dado* un tutor con vínculo activo **sin** representación legal, *cuando* intenta registrar una decisión por sí mismo, *entonces* `422 fam_unit.image_consent.not_legal_guardian` y no se escribe nada (`RN-FAM-UNIT-41`).
- **CA-FAM-UNIT-053** — *Dado* un tutor con vínculo **revocado**, *cuando* intenta registrar por sí mismo una decisión sobre ese alumno, *entonces* `404` (el alumno no está en su ámbito) y no se escribe nada (`RN-FAM-UNIT-35`).
- **CA-FAM-UNIT-054** — *Dado* un alumno con `autorizo` en `redes_sociales`, *cuando* un tutor que decide registra `no_autorizo`, *entonces* la respuesta trae el estado `no_autorizo` e `ImageConsentPolicy` responde «no publicable» en la consulta siguiente (revocación con efecto inmediato, `REQ-FAM-UNIT-004`).
- **CA-FAM-UNIT-055** — Tabla de verdad de `RN-FAM-UNIT-45`, **un test por fila**. *Dado* un alumno con los representantes legales indicados y texto publicado, *cuando* se consulta el estado (y `ImageConsentPolicy`), *entonces*:

  | # | Quienes deciden y su decisión vigente | Otros tutores | Estado | Publicable |
  |---|---|---|---|---|
  | a | Nadie decide: el alumno no tiene ningún vínculo vivo con representación legal | — | `pendiente` | No |
  | b | R1 `autorizo` | — | `autorizo` | Sí |
  | c | R1 `no_autorizo` | — | `no_autorizo` | No |
  | d | R1 `autorizo`, R2 sin decisión | — | `pendiente` | No |
  | e | R1 `autorizo`, R2 `autorizo` | — | `autorizo` | Sí |
  | f | R1 `autorizo`, R2 `no_autorizo` | — | `no_autorizo` | No |
  | g | R1 `no_autorizo`, R2 sin decisión | — | `no_autorizo` | No |
  | h | R1 `autorizo` (activo), R2 **revocado** sin decisión | — | `pendiente` | No |
  | i | R1 `autorizo` (activo), R2 **revocado** con `autorizo` registrado por el centro | — | `autorizo` | Sí |
  | j | R1 `autorizo` (activo), R2 **revocado** con `no_autorizo` registrado por el centro | — | `no_autorizo` | No |
  | k | Nadie decide | Tutor T que registró `autorizo` cuando tenía representación legal y al que después se le retira (`is_legal_guardian = false`); su decisión se conserva pero **no cuenta**. Un abuelo sin representación legal no puede registrar ninguna (`CA-FAM-UNIT-052`) | `pendiente` | No |
  | l | R1 `no_autorizo` y después `autorizo` (última por `(occurred_at, id)`) | — | `autorizo` | Sí |
  | m | R1 `autorizo` | Vínculo de R2 **dado de baja** (borrado lógico) con `no_autorizo` previo: no cuenta | `autorizo` | Sí |

- **CA-FAM-UNIT-056** — *Dado* `PATCH` o `DELETE` sobre una decisión por cualquier vía (API, modelo, SQL con el rol de aplicación), *entonces* se rechaza (`RN-FAM-UNIT-42`: `AppendOnlyModel` y `REVOKE` en el motor).
- **CA-FAM-UNIT-057** — *Dado* una decisión registrada por secretaría en nombre de un tutor, *cuando* se consulta el histórico, *entonces* muestra el tutor que decidió, el usuario que la registró, el canal `presencial` y la versión del texto (`RN-FAM-UNIT-43`).
- **CA-FAM-UNIT-058** — *Dado* dos representantes legales que registran a la vez decisiones sobre el mismo alumno y nivel (test de concurrencia, dos procesos), *cuando* terminan, *entonces* **quedan las dos filas** y el estado coincide con aplicar `RN-FAM-UNIT-45` sobre ambas, sin bloqueo de fila (`RN-FAM-UNIT-44`, sustituida).
- **CA-FAM-UNIT-059** — *Dado* `ImageConsentPolicy` con una lista de alumnos donde uno es de otro centro o no existe, *entonces* «no publicable» y ese id aparece entre los que bloquean (`RN-FAM-UNIT-46`).
- **CA-FAM-UNIT-060** — *Dado* el módulo descontratado, *cuando* otro módulo consulta `ImageConsentPolicy`, *entonces* «no publicable» para todos (§9).
- **CA-FAM-UNIT-061** — *Dado* un usuario con `consentimiento_imagen.exportar`, *cuando* pide el informe, *entonces* se encola, la respuesta es `202` con el recurso de exportación, el CSV tiene el esquema cerrado de `api.md` y la solicitud queda auditada como `exported`; *y* con `q` en el cuerpo ⇒ `422` (`ADR-054 §9`).
- **CA-FAM-UNIT-062** — *Dado* un alumno con estado `no_autorizo`, *cuando* un módulo de prueba que simula un publicador consulta `ImageConsentPolicy` antes de publicar, *entonces* recibe «no publicable» con ese alumno entre los que bloquean (contrato de `INV-014`; el bloqueo real lo verifica cada consumidor, §7.3).
- **CA-FAM-UNIT-087** — *Dado* un alumno con un único representante legal R1 que decidió `autorizo` en `web` (estado `autorizo`), *cuando* secretaría da de alta un vínculo de R2 con representación legal sobre ese alumno, *entonces* en la consulta siguiente el estado de `web` es `pendiente` e `ImageConsentPolicy` responde «no publicable», **sin que se haya registrado ninguna decisión nueva** (`ADR-066 §5.2`). Igual al marcar `is_legal_guardian = true` en un vínculo existente de R2 que no lo tenía (transición `false → true`, `RN-FAM-UNIT-74`).
- **CA-FAM-UNIT-088** — *Dado* el estado de `CA-FAM-UNIT-087` (`pendiente` por R2 sin decidir), *cuando* se da de baja el vínculo de R2 (o se desmarca su `is_legal_guardian`), *entonces* el estado vuelve a `autorizo` sin ninguna decisión nueva; *y cuando* se crea de nuevo un vínculo de R2 con representación legal, *entonces* vuelve a `pendiente` (una decisión de R2 anterior a la nueva verificación tampoco contaría, `RN-FAM-UNIT-72`).
- **CA-FAM-UNIT-089** — *Dado* un nivel sin texto publicado (ninguna versión, o solo `borrador`/`retirada`), *cuando* un representante legal registra `autorizo`, *entonces* `422 fam_unit.image_consent.text_not_published`, no se escribe ninguna fila ni auditoría y el estado sigue `pendiente` (`RN-FAM-UNIT-68`).
- **CA-FAM-UNIT-090** — *Dado* un nivel sin texto publicado, *cuando* un representante legal registra `no_autorizo`, *entonces* `201` con `consent_text_version = null` y estado `no_autorizo`; *y* una inserción directa con `decision = 'autorizo'` y `consent_text_version_id` nulo la rechaza el `CHECK` del motor (`RN-FAM-UNIT-68`).
- **CA-FAM-UNIT-091** — *Dado* un alumno con R1 `autorizo` y R2 con el vínculo **revocado** sin decisión (estado `pendiente`), *cuando* un usuario con `consentimiento_imagen.actualizar` de ámbito `todos` **y** `revocacion_tutor.leer` registra `autorizo` con `on_behalf_of = R2` y canal `presencial`, *entonces* `201`, la decisión queda con `guardian = R2`, `recorded_by` = ese usuario y canal `presencial`, y el estado pasa a `autorizo` (`RN-FAM-UNIT-41`, `-35`, `-37`).
- **CA-FAM-UNIT-092** — *Dado* lo mismo que `CA-FAM-UNIT-091` pero el usuario **sin** `revocacion_tutor.leer`, *cuando* envía la misma petición, *entonces* `422 fam_unit.image_consent.guardian_not_linked` con **el mismo cuerpo** que con un tutor sin ningún vínculo con el alumno, y no se escribe nada (`RN-FAM-UNIT-40`, `-41`).
- **CA-FAM-UNIT-093** — *Dado* un alumno con una decisión de R2 (vínculo revocado) registrada por el centro y una de R1 (activo), *cuando* R1 consulta el histórico con su ámbito `unidad_familiar`, *entonces* solo ve su propia decisión, el `meta` de paginación no delata la otra, y el estado que ve es el calculado con las dos; *y cuando* lo consulta personal con ámbito `todos`, *entonces* ve las dos (`RN-FAM-UNIT-71`).
- **CA-FAM-UNIT-094** — *Dado* `ImageConsentPolicy`, *cuando* se invoca `isPublishable` o `blockingAmong` con una lista de alumnos vacía, *entonces* lanza una excepción y no devuelve `true` (`RN-FAM-UNIT-46`).
- **CA-FAM-UNIT-095** — *Dado* una unidad con un alumno sin ninguna decisión y otro con `autorizo`, *cuando* se pide `GET /image-consents?state=pendiente` y el informe `POST /image-consents/exports` con el mismo filtro, *entonces* ambos incluyen al alumno sin decisiones (con `last_decision_at` vacío) y no al otro (`ADR-066 §5.2`, `api.md §3`, `§4`).
- **CA-FAM-UNIT-096** — *Dado* R1 con `autorizo` registrado y estado `autorizo`, *cuando* se desmarca y se vuelve a marcar su `is_legal_guardian` (nueva `legal_guardian_verified_at`), *entonces* el estado es `pendiente` hasta que R1 decida de nuevo, y su decisión anterior sigue en el histórico (`RN-FAM-UNIT-72`, `OPEN-066-04`).
- **CA-FAM-UNIT-097** — *Dado* una versión `retirada` y otra `publicada` del texto de `web`, *cuando* el centro registra por `presencial` una decisión indicando la `retirada`, *entonces* `201` y la decisión guarda la `retirada`; *y cuando* indica un `borrador`, o una versión del tipo de `redes_sociales`, *entonces* `422 fam_unit.image_consent.text_version_invalid` y no se escribe nada; *y* por el canal `portal`, enviar la `retirada` con `autorizo` es `409 text_version_outdated` (`RN-FAM-UNIT-69`, `CA-FAM-UNIT-107`).
- **CA-FAM-UNIT-098** — *Dado* un alumno con `autorizo` registrado sobre la versión 1 del texto de `web`, *cuando* se publica la versión 2, *entonces* el estado sigue `autorizo`, la versión 1 pasa a `retirada` y el histórico muestra la decisión con la versión 1 (`RN-FAM-UNIT-70`).
- **CA-FAM-UNIT-099** — *Dado* `1.14-c` desplegada, *cuando* se crea una versión con `kind = condiciones_uso`, *entonces* `201` en `borrador` con su propia numeración (en `1.14-b` era `422 fam_unit.terms.kind_not_available`, retirado con el muro); *y cuando* se publica una versión de `consentimiento_imagen_web`, *entonces* la publicada de `consentimiento_imagen_redes` no cambia, y una segunda publicada del mismo tipo es imposible también ante dos publicaciones simultáneas (índice único, `RN-FAM-UNIT-73`, `-60`).
- **CA-FAM-UNIT-100** — *Dado* una versión `publicada` o `retirada` referenciada por una decisión, *cuando* se intenta editar o borrar por la API, *entonces* `409 fam_unit.terms.not_draft`; *y* un borrado directo en base de datos lo impide la clave foránea `RESTRICT` (`RN-FAM-UNIT-73`, `datos.md §1.6`).
- **CA-FAM-UNIT-101** — *Dado* un tutor que registra una decisión por el canal `portal` con la petición en `de` y el texto publicado traducido al alemán, *cuando* se consulta la decisión en base de datos, *entonces* `shown_locale = 'de'`; *y* si el texto publicado **no** tiene traducción `de` y el idioma por defecto del centro es `es-ES`, *entonces* `shown_locale = 'es-ES'`, el mismo valor que `GET /image-consent-texts` devuelve en `locale` (`OPEN-FAM-UNIT-25`); *y* una decisión registrada por `presencial` tiene `shown_locale` nulo (`RN-FAM-UNIT-43`) [DERIVADA, `ADR-066 §9.5`; aceptada por el usuario el 2026-10-27].

**Criterios de la aprobación del 2026-10-27** (§17; numeración a continuación del máximo, `CA-FAM-UNIT-101`):

- **CA-FAM-UNIT-102** *(regresión de `1.14-a`)* — *Dado* un vínculo de R1 con `is_legal_guardian = true` verificado en T0 por el usuario U0, y una decisión `autorizo` de R1 en `web` posterior a T0 (estado `autorizo`), *cuando* el usuario U1 envía en T1 `PATCH /guardian-links/{id}` con `is_legal_guardian = true` y otro campo cambiado (p. ej. `access_level`), *entonces* `200`, `legal_guardian_verified_at` sigue siendo T0 y `legal_guardian_verified_by` sigue siendo U0, la fila de `audit_logs` de esa edición no incluye cambios de esos dos atributos, y el estado de `web` sigue `autorizo`; *y cuando* se envía `is_legal_guardian = false` y después `true`, *entonces* la fecha pasa a la de la segunda petición y el estado pasa a `pendiente` (`RN-FAM-UNIT-74`, `-72`, `CA-FAM-UNIT-096`). El test cita `RN-FAM-UNIT-74` y `CA-FAM-UNIT-102` y falla con el comportamiento actual de `GuardianLinkService`.
- **CA-FAM-UNIT-103** — *Dado* un tutor con `consentimiento_imagen.leer` de ámbito `unidad_familiar`, el texto de `web` con una versión `retirada` (v1), una `publicada` (v2) con traducción `fr` y un `borrador` (v3), y ninguna versión publicada de `redes_sociales`, *cuando* pide `GET /image-consent-texts` en `fr`, *entonces* `200` con dos entradas: `web` con la v2, su título y cuerpo en francés y `locale = 'fr'`; `redes_sociales` con `terms_version`, `title`, `body` y `locale` a `null`; y en ningún caso aparecen la v1 ni la v3 (`RN-FAM-UNIT-75`).
- **CA-FAM-UNIT-104** — *Dado* la v2 publicada de `web` sin traducción `de` y el idioma por defecto del centro `es-ES`, *cuando* se pide `GET /image-consent-texts` en `de`, *entonces* el título y el cuerpo vienen en `es-ES` y `locale = 'es-ES'` (caída de `ADR-062`, `RN-FAM-UNIT-75`).
- **CA-FAM-UNIT-105** — *Dado* un usuario sin `consentimiento_imagen.leer` (aunque tenga `texto_legal.leer` o `familia.leer`), *cuando* pide `GET /image-consent-texts`, *entonces* `403`; *y* un tutor con el permiso de ámbito `unidad_familiar` pero sin ningún vínculo activo recibe `200` con el mismo contenido que cualquier otro sujeto con el permiso (el ámbito no filtra, `RN-FAM-UNIT-75` [DERIVADA, aceptada por el usuario el 2026-10-27]); *y* el aislamiento entre centros lo cubre `CA-FAM-UNIT-043` (el texto del centro B nunca aparece).
- **CA-FAM-UNIT-106** — *Dado* un centro nuevo (`ProvisionTenantDefaults`) o uno existente tras `fam_unit:grant-permissions` con `1.14-b` desplegada, *cuando* se consultan los permisos del rol predefinido `secretaria`, *entonces* tiene `texto_legal.leer` con ámbito `todos` y **ninguno** de `texto_legal.crear`, `.actualizar`, `.eliminar` ni `.publicar`; *y* puede listar las versiones `retirada` de un tipo para indicarla en una decisión `presencial` (`OPEN-FAM-UNIT-22`, `RN-FAM-UNIT-69`, `permisos.md §4`).
- **CA-FAM-UNIT-107** *(decisión del usuario, 2026-10-27, M2)* — *Dado* un tutor que leyó la versión 1 del texto de `web` y un centro que publica la 2, *cuando* el tutor registra `autorizo` por `portal` enviando la 1, *entonces* `409 fam_unit.image_consent.text_version_outdated`, no se escribe nada y el estado sigue `pendiente`; *y cuando* envía la 2, *entonces* `201`; *y* una versión de otro nivel, un borrador o inexistente es `422 text_version_invalid` y la versión ausente con `autorizo`, `422 validation.required`; con `no_autorizo` la versión es opcional y no se exige vigente (`RN-FAM-UNIT-69`).
- **CA-FAM-UNIT-108** *(M1)* — *Dado* un límite de N intentos, *cuando* un usuario hace N+1 peticiones a `POST /image-consent-decisions` en el mismo centro, *entonces* la última es `429` con `Retry-After` y texto traducido y no cambia nada; *y* otro usuario, otro centro y las lecturas no se ven afectados (`RN-FAM-UNIT-76`).
- **CA-FAM-UNIT-109** *(M1)* — *Dado* un límite de N intentos, *cuando* se hacen N+1 peticiones a `POST /image-consents/exports`, *entonces* la última es `429` con `Retry-After`; el cubo es independiente del de las decisiones (`RN-FAM-UNIT-76`).
- **CA-FAM-UNIT-110** *(M1)* — *Dado* un tutor con una decisión vigente `autorizo` sobre la versión V de `web`, *cuando* envía otra idéntica (misma decisión y versión), *entonces* `200` con la decisión existente y el estado actual, sin fila nueva ni entrada en `audit_logs`; *y* otra decisión u otra versión del texto sí es `201` (`RN-FAM-UNIT-77`).

### 12.7 Condiciones de uso (`1.14-c`)

- **CA-FAM-UNIT-070** — *Dado* una versión publicada y un tutor con vínculo activo, sin MFA pendiente, que nunca aceptó, *cuando* pide cualquier *endpoint* que no sea de la lista exenta **efectiva** del muro de condiciones, *entonces* `403 urn:pge:error:terms-acceptance-required`; *y cuando* acepta, *entonces* la siguiente petición pasa. La lista exenta efectiva es la de `ADR-067 §5.4` (`OPEN-067-01`, aprobada el 2026-10-28): las 6 rutas propias de L3 (`core.me.show`, `fam-unit.me-terms.show`, `fam-unit.me-terms-acceptances.store`, `auth.session.destroy`, `auth.csrf-cookie`, `core.tenant.branding`) más las 3 que hereda del muro de MFA (`GET /auth/mfa`, `POST /auth/mfa-enrollments`, `POST /auth/mfa-factors`), que responden sin `403` de este muro. Los criterios del mecanismo (cobertura de todas las rutas, precedencia, sin caché, coste) son `CA-067-01` a `-09` de `ADR-067 §7`.
- **CA-FAM-UNIT-071** — *Dado* una aceptación, *cuando* se consulta, *entonces* registra usuario, versión, idioma mostrado, fecha y hora, IP y agente de usuario (`REQ-FAM-UNIT-003`, `RN-FAM-UNIT-65`), y no se puede modificar ni borrar.
- **CA-FAM-UNIT-072** — *Dado* un tutor que aceptó la v1, *cuando* se publica la v2 **sin** exigir re-aceptación, *entonces* no ve el muro; *y cuando* se publica la v3 **exigiendo** re-aceptación, *entonces* sí (`RN-FAM-UNIT-62`).
- **CA-FAM-UNIT-073** — *Dado* un docente sin faceta de tutor, *cuando* hay versión publicada, *entonces* no ve el muro (`RN-FAM-UNIT-61`).
- **CA-FAM-UNIT-074** — *Dado* una versión publicada, *cuando* se intenta editar, *entonces* `409`; *y cuando* se publica otra, *entonces* la anterior pasa a `retirada` en la misma transacción (`RN-FAM-UNIT-60`).
- **CA-FAM-UNIT-075** — *Dado* un borrador sin texto en el idioma por defecto del centro, *cuando* se publica, *entonces* `422` (`RN-FAM-UNIT-65`).
- **CA-FAM-UNIT-076** *(E2E)* — *Dado* un tutor en navegador real con versión pendiente, *cuando* inicia sesión, *entonces* aterriza en el muro, no puede navegar a otra ruta, y tras aceptar llega a su inicio.
- **CA-FAM-UNIT-077** — *Dado* aceptar dos veces la misma versión, *entonces* la segunda devuelve la aceptación existente y no crea fila (`RN-FAM-UNIT-64`).

### 12.8 Transversales

- **CA-FAM-UNIT-080** — *Dado* cualquier alta, modificación o baja de unidad, tutor, pertenencia, vínculo, revocación, versión, decisión o aceptación, *entonces* existe su fila en `audit_logs` con la política de `datos.md` (`INV-003`), y **ningún** valor redactado aparece en `changes`.
- **CA-FAM-UNIT-081** — *Dado* el módulo descontratado, *cuando* se llama a cualquier ruta, *entonces* `403 urn:pge:error:module-disabled`, y la navegación no muestra ninguna entrada del módulo (`RMOD-008`, `RMOD-009`).
- **CA-FAM-UNIT-082** — *Dado* las claves de `fam_unit` en `es`, *entonces* existen en `en`, `de` y `fr` (`AR-12`, `lint:i18n`), y cada recurso declara `resource_label_key` en los cuatro idiomas (`CA-PERM-134`).
- **CA-FAM-UNIT-083** — *Dado* el código del módulo, *entonces* ninguna regla compara códigos de rol (`AR-08`) y ningún fichero fuera del módulo importa sus clases internas (`AR-01`, `AR-02`).
- **CA-FAM-UNIT-084** *(E2E, `1.14-d`)* — *Dado* un usuario del centro con los permisos de secretaría más `revocacion_tutor.crear` (por defecto solo `administrador_centro` revoca, `permisos.md §4`; **corrección aprobada por el usuario el 2026-10-28**, antes decía «secretaría» a secas) en navegador real, *cuando* crea una unidad, añade un tutor, vincula un alumno de prueba y revoca el vínculo, *entonces* la ficha refleja cada paso y el estado revocado se distingue sin depender del color (WCAG 2.2 AA).
- **CA-FAM-UNIT-085** (condicionado a `OPEN-FAM-UNIT-05`) — *Dado* un usuario con `restriccion_custodia.leer` concedido desde un rol con `special_data_access = true`, *cuando* lee el detalle, *entonces* recibe los datos descifrados y se escribe un evento `read` en `audit_logs` sin valores; *y* desde un rol sin el atributo, la concesión es inerte y responde `403`.

---

## 13. Preguntas abiertas

**Resolución (2026-10-26): el usuario aprueba todas las recomendaciones de esta sección, tal cual, y la partición en `1.14-a`/`-b`/`-c`.** Quedan estas condiciones, que la aprobación no elimina:
- `OPEN-FAM-UNIT-05`: solo entra la revocación como permiso ordinario; el detalle documental de la custodia espera a un ADR de `architect` (cifrado por campo y auditoría de lectura). No se implementa antes.
- `OPEN-FAM-UNIT-12`: el registro de «muros de sesión» y la ampliación de las listas cerradas de `AR-07a` y de rutas `[]` quedan aprobados; el diseño pasa por `architect` antes de `1.14-c`. **Resuelta: diseño en `ADR-067` (ACEPTADA, 2026-10-28)**, con las ampliaciones L1, L2, L3, L5 y L6 y `OPEN-067-01` a `-06` aprobadas con su recomendación (§17).
- `OPEN-FAM-UNIT-08`: unanimidad para `autorizo`, y el revocado sigue decidiendo; **concretada por `ADR-066 §5.4` (ACEPTADA, 2026-10-27)**. Su validación jurídica es **condición previa a datos reales**.
- `OPEN-FAM-UNIT-17`, `-18` y `-20`: la recomendación es no inventar reglas jurídicas; permanecen sin regla hasta que haya criterio legal, y no bloquean `1.14-a` ni `1.14-b`. **`OPEN-FAM-UNIT-18` pasa a ser condición previa a datos reales** (`OPEN-066-05`, aprobada el 2026-10-27).
- `OPEN-066-02` (`ADR-066`): en `1.14-b` un texto nuevo no invalida los `autorizo` anteriores (`RN-FAM-UNIT-70`); la respuesta jurídica es **condición previa a datos reales**.

**Condiciones previas a cargar datos reales del consentimiento de imagen** (resumen; ninguna bloquea `1.14-b` con datos sintéticos de `REQ-SEED`): (1) validación jurídica de `OPEN-FAM-UNIT-08`; (2) criterio jurídico sobre 14 y 18 años, `OPEN-FAM-UNIT-18`; (3) respuesta a `OPEN-066-02`.

Texto original de la propuesta (cada pregunta lleva su recomendación): **Bloqueantes** (§13.1): resueltos el 2026-10-26 con la recomendación; la columna «Bloquea» indica la parte afectada por las condiciones que persisten.

### 13.1 Bloqueantes

| ID | Pregunta | Opciones | Recomendación | Bloquea |
|----|----------|----------|---------------|---------|
| `OPEN-FAM-UNIT-01` | ¿Cómo se identifica al alumno mientras `ALUM` (`1.15`) no existe? | **A**: por su persona (`people`), con el contrato de §7.4; las pantallas de alta de alumnos en una unidad quedan sin datos reales hasta `1.15`. **B**: ampliar `Core` para que este módulo cree personas de menores ya en `1.14` (invade `ALUM` y adelanta un alta de menores sin la base legal de `INV-008`). **C**: reordenar el plan para implementar `1.15` antes (imposible: `ALUM` depende de `FAM-UNIT`) | **A**. Es lo que fija `ADR-034 §1` y no inventa altas de menores | Todo `1.14-a` |
| `OPEN-FAM-UNIT-03` | Ampliación de `Core\Domain` | Interfaz de lectura de personas (por `public_id`, por ids: nombre visible, `public_id`, si está viva; **y la fecha de nacimiento** solo para las reglas de edad de `OPEN-FAM-UNIT-18`) y la resolución usuario → persona | Aprobarla, con la misma disciplina que `activeIdsAmong` (una consulta, sin memoización entre llamadas, sin exponer el modelo) | Todo `1.14-a` (`INV-007`) |
| `OPEN-FAM-UNIT-05` | Detalle de la restricción de custodia como categoría especial (C5) | **A**: diseñar ahora, con ADR de `architect`, el cifrado a nivel de campo (gestión de claves: `APP_KEY` frente a clave por centro, rotación, imposibilidad de buscar) y el mecanismo de auditoría de lectura que sustituye al cable trampa `AR-09`; tabla `custody_restrictions` con permiso `restriccion_custodia.*` especial. **B**: no guardar el detalle en la plataforma: solo la revocación (§3.5) y, fuera del sistema, el expediente en papel. **C**: guardarlo como dato ordinario (contradice `CLAUDE.md §8` según el encargo) | **A, en dos tiempos**: la revocación (lo que protege al menor) entra en `1.14-a` sin esperar; el detalle se difiere hasta que el ADR esté aceptado. Hay que aceptar además que, por `RPERM-012`, **ningún rol predefinido** podrá leerlo: el centro tendrá que darlo a un rol con `special_data_access` | Solo §3.7/§4.5 |
| `OPEN-FAM-UNIT-08` | Regla de combinación del consentimiento de imagen (dos representantes legales que deciden distinto) y efecto de la revocación sobre ello. También: ¿pueden decidir tutores sin representación legal (abuelo, apoderado)? | **A**: unanimidad de los representantes legales con vínculo vigente para `autorizo`, cualquier `no_autorizo` bloquea (falla en cerrado). **B**: la última decisión gana. **C**: basta un representante legal | **A**, y solo deciden representantes legales. La decisión del revocado: cuenta su `no_autorizo` y su `autorizo` sigue siendo necesario (pierde el acceso, no la patria potestad, `RN-FAM-UNIT-37`); si queda bloqueado, secretaría registra su decisión en papel. **Es una cuestión jurídica: conviene validarla con el DPO o asesoría del centro piloto** | `1.14-b`. **Concretada por `ADR-066 §5.4`** (`RN-FAM-UNIT-41`, `-45`); validación jurídica antes de datos reales |
| `OPEN-FAM-UNIT-12` | Muro de condiciones: cómo se engancha a la sesión y qué rutas quedan exentas | **A**: registro de «muros de sesión» en `Core` (el de MFA de `Auth` pasaría a ser uno más), con lista cerrada de rutas exentas (`/me`, `/me/terms*`, `/logout`, `GET /tenant/branding`) y ampliación aprobada de la lista cerrada de rutas `[]` de la SPA. **B**: comprobación dentro del *middleware* de MFA (acopla dos módulos). **C**: solo en la SPA (no cumple `INV-010`: la API seguiría abierta) | **A**. Conviene que lo revise `architect` porque toca la cadena de *middleware* de todo el producto. ¿El muro aplica solo a tutores (`RN-FAM-UNIT-61`) o también a alumnado? El requisito dice «tutor»; se recomienda solo tutores | `1.14-c`. **Diseño en `ADR-067` (ACEPTADA, 2026-10-28)** |

### 13.2 No bloqueantes (afectan al detalle; tienen recomendación aplicable)

| ID | Pregunta | Recomendación |
|----|----------|---------------|
| `OPEN-FAM-UNIT-02` | Padre con hijos en dos unidades (C2). **A** vínculo que cruza unidades (respeta `§16.2`); **B** tutor en varias unidades (cambia `§16.2`, exige ADR); **C** prohibido (caso real sin solución) | **A** |
| `OPEN-FAM-UNIT-04` | Qué puede hacer el tutor principal por sí mismo («gestiona la unidad, añade/elimina tutores, autoriza cambios») y qué escribe un secundario de `lectura_escritura`. El requisito no lo concreta | En `1.14`, nada de autoservicio sobre la composición de la unidad: lo gestiona el centro. Que el principal **proponga** altas que el centro valida, y qué cambios «autoriza», se especifica con `1.22` (portal) o `1.14b` (autorizados), cuando haya un caso concreto. `lectura_escritura` se guarda ya y su efecto lo definen los módulos que tengan algo que escribir (p. ej. `AUT`) |
| `OPEN-FAM-UNIT-06` | Código de la unidad: generado por el sistema o escrito por el centro | Generado (`UF-` + número secuencial por centro), inmutable, y que el importador (`1.24`/`1.25`) pueda aportar el de la plataforma de origen en un campo aparte si hace falta. Alternativa: texto libre único |
| `OPEN-FAM-UNIT-07` | Vocabularios cerrados: tipos de relación (`padre`, `madre`, `tutor_legal`, `abuelo`, `apoderado`, `otro`), categorías restringibles, motivos de revocación | Relación: la lista del requisito más `otro`. Categorías: **solo `salud`** (único ejemplo del requisito); se añaden con la especificación del módulo que las consuma. Revocación: **solo `resolucion_judicial`**; otra retirada es baja del vínculo |
| `OPEN-FAM-UNIT-09` | ¿Se versiona el **texto** del consentimiento de imagen como el de las condiciones (fuente única, C4)? `REQ-FAM-UNIT-004` no lo pide; `REQ-PRIV-002` sí («versión del texto aceptado») | Sí, reutilizando el mismo mecanismo de versiones con un tipo de documento, para que `REQ-PRIV` consuma y no duplique. Y un ADR corto «fuente única de consentimientos de imagen», análogo a `ADR-032`. **Resuelta por `ADR-066` (ACEPTADA, 2026-10-27)**: `terms_versions` con `kind` desde `1.14-b` (`RN-FAM-UNIT-68` a `-70`, `-73`) |
| `OPEN-FAM-UNIT-10` | Siembra en roles predefinidos (`permisos.md §4`) | La propuesta de `permisos.md §4`: administrador todo lo no especial; secretaría gestión diaria sin revocación ni condiciones; dirección lectura; `tutor_legal` lectura de su familia y decisión de imagen con `unidad_familiar`. Revocar, solo administrador (decisión con consecuencias legales) |
| `OPEN-FAM-UNIT-11` | Informe «periódico» de consentimientos | Bajo demanda en `1.14` (exportación en cola). Si «periódico» significa envío programado, que lo especifique `COM` (`1.19`), que es quien envía. Requiere ampliar el catálogo de tipos de `data_exports` de `Core` (precedente `1.9b`) |
| `OPEN-FAM-UNIT-13` | Pantallas del tutor (ver su unidad, decidir sobre imagen) en `1.14` o en `1.22` | API en `1.14`, pantallas en `1.22` (`REQ-FAM-PORTAL-004` las nombra). Hasta entonces el centro registra las decisiones en papel (`RN-FAM-UNIT-43`). Excepción: el muro de condiciones sí va en `1.14-c` porque bloquea el acceso |
| `OPEN-FAM-UNIT-14` | `essential` y `depends_on` | `essential: false`, `depends_on: []` (§8). Consecuencia en §9 |
| `OPEN-FAM-UNIT-15` | Partición en `1.14-a`/`-b`/`-c` | Aprobarla (§1.2). **Ampliada con `1.14-d` (pantallas de personal y `CA-FAM-UNIT-084`) por decisión del usuario del 2026-10-26** |
| `OPEN-FAM-UNIT-16` | ¿Qué pasa con la faceta de tutor cuando su usuario se da de baja en `Core`? | Nada automático en `1.14` (`ADR-048`); la ficha muestra al tutor como «usuario dado de baja» como usuario eliminado (`removed = true` y nombre vacío en `displayNamesByIds`, #446). Si se quiere baja en cascada, consumir `UserDeactivated` en una entrega posterior |
| `OPEN-FAM-UNIT-17` | ¿Una revocación judicial debe bloquear también el acceso del tutor revocado si además es **personal** del centro con ámbito sobre ese alumno? | Cuestión jurídica: no se decide. Mientras tanto, §7.1 expone `isAccessRevoked()` para que el módulo que lo necesite pueda aplicarlo. Recomendación: preguntar a la asesoría del centro piloto |
| `OPEN-FAM-UNIT-18` | Mayoría de edad (18) y edad de consentimiento propio (14, `LOPDGDD` art. 7) | No inventar reglas. Recomendación: avisar en la ficha cuando el alumno cumple 18 y dejar la decisión de retirar vínculos al centro; sobre los 14 años, decidir con la asesoría si el consentimiento de imagen pasa al alumno. Requiere la fecha de nacimiento de `OPEN-FAM-UNIT-03` |
| `OPEN-FAM-UNIT-19` | ¿El consentimiento de imagen se renueva cada curso académico? | El requisito no lo pide y `ADR-034 §4` excluye la unidad familiar del curso. No renovar en `1.14`; si el centro lo pide, una acción masiva «volver a pendiente» con su propia especificación |
| `OPEN-FAM-UNIT-21` | Restaurar una copia anterior a una revocación (o a un `no_autorizo`) devolvería el acceso al tutor revocado (o la publicabilidad de la imagen) (`operacion.md §7`) | Que `REQ-BKP` (`1.26`) trate revocaciones y retiradas de consentimiento como `REQ-BKP-005` trata las supresiones: registro que se reaplica tras toda restauración. Se anota en el plan de `1.26`; no se resuelve en `1.14` |
| `OPEN-FAM-UNIT-20` | Representación de los datos de contacto de los otros tutores ante un tutor con ámbito `unidad_familiar` (casos de violencia de género: un tutor no debe ver el domicilio o teléfono del otro si hay orden de protección) | En `1.14` el tutor ve solo **nombre y tipo de relación** de los demás tutores activos, nunca sus datos de contacto. Lo amplía `1.22` si se pide |

### 13.3 Resueltas: abiertas por la enmienda de `ADR-066` (2026-10-27)

**Resolución (2026-10-27): el usuario aprueba la recomendación de las tres, tal cual.** Se aplican en §17 (`RN-FAM-UNIT-74`, `-75`, `CA-FAM-UNIT-102` a `-106`, `api.md §2.7`, `permisos.md §2` y `§4`). No queda ninguna pregunta abierta de la enmienda. Texto original:

| ID | Pregunta | Recomendación (aprobada) | Bloqueaba |
|----|----------|---------------|---------|
| `OPEN-FAM-UNIT-22` | **Siembra de `texto_legal`.** La siembra aprobada (`OPEN-FAM-UNIT-10`) da las versiones de texto solo a `administrador_centro`. Pero secretaría registra en papel decisiones `presencial` y puede tener que indicar la versión `retirada` que firmó la familia (`RN-FAM-UNIT-69`): sin `texto_legal.leer` no puede listar las versiones para elegirla | Sembrar `texto_legal.leer` (solo lectura, `todos`) también en `secretaria`. Alternativa: dejarlo al administrador del centro con un rol propio | Solo la siembra; no el resto de `1.14-b` |
| `OPEN-FAM-UNIT-23` | **Lectura del texto vigente por el tutor.** Por el canal `portal`, la decisión registra la versión y el idioma en que se **mostró** el texto (`RN-FAM-UNIT-43`), pero ningún *endpoint* de `1.14-b` permite a un tutor con ámbito `unidad_familiar` leer el texto publicado de cada nivel (`texto_legal.leer` solo admite `todos`). `ADR-066` no lo prevé | Añadir en `1.14-b` una lectura del texto publicado de los dos niveles con `consentimiento_imagen.leer` (ámbitos `todos` y `unidad_familiar`), p. ej. `GET /image-consent-texts`, que devuelva título y cuerpo resueltos en el idioma de la petición. Alternativa: diferirlo a `1.22` (portal) y aceptar que hasta entonces el canal `portal` solo se usa por API sin interfaz | `1.22` sin falta; en `1.14-b`, solo si se quiere que el canal `portal` sea utilizable por API de forma informada |
| `OPEN-FAM-UNIT-24` | **Reverificación involuntaria** (interacción de `RN-FAM-UNIT-72` con `1.14-a`). Hoy `PATCH /guardian-links/{id}` con `is_legal_guardian = true` vuelve a fijar `legal_guardian_verified_at = now()` **aunque el vínculo ya tuviera representación legal** (`GuardianLinkService`, comprobado en el código de `1.14-a`). Con `RN-FAM-UNIT-72`, una edición rutinaria que reenvíe ese campo (p. ej. un formulario completo de `1.14-d`) dejaría **sin efecto todas las decisiones de imagen** de ese tutor, que volverían a `pendiente`. Falla en cerrado, pero sorprenderá al centro | Que `legal_guardian_verified_at` solo cambie en la transición `false → true` (reenviar `true` sobre un vínculo que ya lo tiene no reverifica). Es un cambio de comportamiento de `1.14-a` y lo debe aprobar el usuario; si se aprueba, entra en `1.14-b` con su `CA` | `RN-FAM-UNIT-72` en producción; no el resto de `1.14-b` |

**Cómo quedan**: `OPEN-FAM-UNIT-22` ⇒ `secretaria` recibe `texto_legal.leer` (`todos`) en la siembra (`permisos.md §4`, `CA-FAM-UNIT-106`). `OPEN-FAM-UNIT-23` ⇒ `GET /image-consent-texts` en `1.14-b` (`RN-FAM-UNIT-75`, `api.md §2.7`, `CA-FAM-UNIT-103` a `-105`). `OPEN-FAM-UNIT-24` ⇒ `RN-FAM-UNIT-74` y `CA-FAM-UNIT-102`, cambio de `GuardianLinkService` con test de regresión en `1.14-b`.

### 13.4 Resuelta: surgida al aplicar la aprobación (2026-10-27)

**Resolución (2026-10-27): el usuario aprueba la recomendación.** `shown_locale` registra el idioma **realmente mostrado** (`RN-FAM-UNIT-43` corregida para coincidir con `RN-FAM-UNIT-65`; `CA-FAM-UNIT-101`, `api.md §2.7`, `datos.md §1.6`). No queda ninguna pregunta abierta de `1.14-b`. Texto original:

| ID | Pregunta | Recomendación (aprobada) | Bloqueaba |
|----|----------|---------------|---------|
| `OPEN-FAM-UNIT-25` | **Idioma registrado cuando el texto cae al idioma por defecto.** `RN-FAM-UNIT-43` dice que `shown_locale` es el idioma de la petición, «mismo criterio que `RN-FAM-UNIT-65`», y `RN-FAM-UNIT-65` dice que se registra «en qué idioma se mostró». Si el texto publicado no tiene traducción al idioma de la petición, `ADR-062` lo sirve en el idioma por defecto (`CA-FAM-UNIT-104`): los dos criterios dan valores distintos, y `CA-FAM-UNIT-101` no distingue el caso | Registrar el idioma **efectivamente mostrado** tras la caída (el mismo que `GET /image-consent-texts` devuelve en `locale`), que es lo que prueba qué leyó el tutor. Mientras no se decida, `1.14-b` implementa `RN-FAM-UNIT-43` y `CA-FAM-UNIT-101` tal como están, con texto traducido en el idioma de la petición en el test | Nada de `1.14-b`; es exactitud de la evidencia antes de datos reales |

---

## 14. Diferimientos y huecos

> Antes había **dos** secciones `## 14` («Resumen: qué se difiere y adónde» y «Huecos detectados en la revisión de documentación»). Se agrupan como §14.1 y §14.2 sin cambiar el número de §15, que citan `datos.md`, `api.md`, `permisos.md`, `ADR-066` y el código (corrección del 2026-10-27, `ADR-066 §9.14`).

### 14.1 Resumen: qué se difiere y adónde

| Qué | Adónde |
|-----|--------|
| `REQ-FAM-UNIT-005` completo y `REQ-PRL-004` | `1.14b` (especificación APROBADA el 2026-10-29 en §21) |
| Alta de la persona del alumno | `1.15` (`ALUM`) |
| Pantallas del tutor | `1.22` (`FAM-PORTAL`) |
| Notificaciones a tutores | `1.19` (`COM`) |
| Bloqueo efectivo de publicación y galerías | Cada publicador (`COM`, `INF`, `WEB`) |
| Efecto de la restricción `salud` | `REQ-SALUD` (fase 2) |
| Registro centralizado de consentimientos | `REQ-PRIV` (fase 2), leyendo de este módulo sin copia (`ADR-066 §5.7`) |
| Interfaces `ImageConsentRecords` e `ImageConsentRecorder` | Especificación de su primer consumidor (`REQ-AUT`/`REQ-PRIV`, fase 2) |
| Decisión del propio alumno (14 años) e invalidación por texto nuevo | Cuando haya criterio jurídico (`OPEN-FAM-UNIT-18`, `OPEN-066-02`); cambio *expand* con su especificación |
| Tipo `condiciones_uso`, aceptaciones y muro | `1.14-c` (implementada, §19) |
| Detalle de la restricción de custodia | Tras el ADR de `OPEN-FAM-UNIT-05` |
| Marcado `FUTURO` en el documento | Ninguno |

### 14.2 Huecos detectados en la revisión de documentación (2026-10-26) y correcciones de numeración (2026-10-27)

No cambian el alcance aprobado; `1.14-a` los cierra al empezar, antes de escribir código, y si alguno exige decidir se pregunta al usuario. **Estado tras `1.14-a`:**

1. **Cerrado salvo `RN-FAM-UNIT-63`.** `RN-FAM-UNIT-35`, `-37` y `-38` (unidad sin principal al revocar el último vínculo, `principal_cleared`) tienen ya su `CA` (`CA-FAM-UNIT-038`, `-039` y `-029`). `RN-FAM-UNIT-63` (sin versión publicada no hay muro) es de `1.14-c` y la cubre el primer paso de `CA-FAM-UNIT-070` (`TermsAcceptanceWallTest`).
2. **Cerrado.** `PATCH /guardians/{id}` no cambia de unidad (decisión del usuario del 2026-10-26): `RN-FAM-UNIT-14` y `CA-FAM-UNIT-009`.
3. **Sigue vigente (informativo).** Los `CA` que exigen la persona de un alumno (`CA-FAM-UNIT-010`, `-012`, `-084` y los de consentimiento) se prueban con fábricas y con `REQ-SEED` (`CLAUDE.md §11`): no hay alta de alumno por API hasta `1.15`.
4. **Cerrado (2026-10-27): identificadores duplicados** detectados por `architect` en `ADR-066 §9.14`. Se conserva siempre el identificador que ya citan tests, código o documentación mezclados en `develop` (búsqueda en `apps/api`, `CHANGELOG.md`, `SECURITY.md` y los cinco ficheros del módulo), y se mueve el duplicado de `1.14-b`, que no tiene ningún test todavía, al siguiente libre:

   | Identificador | Se queda con | Referenciado por (no se toca) | El duplicado pasa a |
   |---|---|---|---|
   | `RN-FAM-UNIT-40` | §5.3: vínculos revocados invisibles sin `revocacion_tutor.leer` | `GuardianLinksApiTest.php`, `GuardianLinkRevocationTest.php`, `FamUnitOpenApiTest.php`, `GuardianLinkService.php`, `openapi/paths/fam-unit.yaml`, `CHANGELOG.md`, `SECURITY.md`, `api.md`, `permisos.md §7` | **`RN-FAM-UNIT-67`** (§5.4: niveles y decisiones cerrados). `datos.md §1.6` actualizado |
   | `CA-FAM-UNIT-050` | §12.3: límite de revocaciones (`RN-FAM-UNIT-66`) | `RevocationRateLimitTest.php`, `CHANGELOG.md` | **`CA-FAM-UNIT-086`** (§12.6: alumno sin decisiones) |
   | `## 14` | §14.1 y §14.2 de una sola §14 | — | §15 conserva su número |

---

## 15. Decisiones de implementación de `1.14-a`

Donde la especificación aprobada deja una elección de detalle, `1.14-a` fija lo siguiente. Ninguna cambia el alcance; todas son revisables por el usuario.

| # | Decisión | Motivo |
|---|----------|--------|
| D-1 | `POST /family-units`: `code` es **opcional**. Sin él, el sistema genera `UF-` + número de seis cifras, secuencial por centro (máximo existente, vivas y borradas, + 1, bajo bloqueo consultivo del centro). Con él, se valida (1 a 40 caracteres, sin caracteres de control) y es único entre las vivas. `PATCH` admite cambiar `code` | `OPEN-FAM-UNIT-06` (generado) y `api.md §2.1`/`CA-FAM-UNIT-002` (el cliente escribe el código, `PATCH` lo cambia) se contradicen si se leen como excluyentes; esta lectura cumple las dos |
| D-2 | `GET /guardian-links?status=revocado` sin `revocacion_tutor.leer` ⇒ `403 forbidden`, e `include_deleted` sin `familia.eliminar` ⇒ `403`. **Corregido tras la revisión de seguridad (M1, 2026-10-26)**: sin `revocacion_tutor.leer`, el listado omite los vínculos revocados y el detalle de uno es `404` (`RN-FAM-UNIT-40`, `CA-FAM-UNIT-048`); con el permiso se ven con `revocation` | `api.md §3` dice «exige» el permiso sin fijar el código; el estado `revocado` revela una resolución judicial |
| D-3 | `isAccessRevoked()` **no** depende de que el módulo esté contratado; los conjuntos de `FamilyMembership` y `GuardianRecipients` sí (vacíos si no lo está, `§9`) | `§9` solo nombra los conjuntos. Una revocación judicial no debe «deshacerse» al descontratar el módulo |
| D-4 | La ampliación de `Core\Domain` (`OPEN-FAM-UNIT-03`) se entrega como `PersonDirectory` (sin fecha de nacimiento: la única regla que la usaría, `OPEN-FAM-UNIT-18`, no existe todavía y `ADR-048` pide no construir sin consumidor) | `ADR-048` |
| D-5 | `PATCH /guardians/{id}` no tiene ningún campo editable en `1.14-a`: sin `family_unit`, responde `200` con el tutor sin cambios | `RN-FAM-UNIT-14` |
| D-6 | `ImageConsentPolicy` y los permisos de `consentimiento_imagen`, `condiciones_uso` y `aceptacion_condiciones` **no** se declaran en `1.14-a`; entran con `1.14-b` y `1.14-c`. *(2026-10-27: `condiciones_uso` se renombra `texto_legal` y entra en `1.14-b`, `OPEN-066-03`; ver §16)* | `§1.2`: un permiso sin *endpoint* invita a concederlo creyendo que hace algo |
| D-7 | Códigos de error añadidos a los de `api.md §7` por necesidad de las reglas aprobadas: `fam_unit.guardian.user_not_eligible` (`RN-FAM-UNIT-10`: usuario `inactivo`), `fam_unit.link.emergency_contact_revoked` (`RN-FAM-UNIT-35`), `fam_unit.guardian.not_editable` (`RN-FAM-UNIT-14`) y `fam_unit.validation.{principal_guardian_not_found, relationship_invalid, access_level_invalid, restricted_category_invalid, reason_invalid, required, boolean_invalid, reference_invalid, filter_forbidden}` para los vocabularios cerrados (`RN-FAM-UNIT-32`), los `public_id` mal formados y los campos obligatorios | La especificación exige un `422` en esos casos sin nombrar el código |
| D-8 | Mapa cerrado de `AR-10` (`permisos.md §3.1`): `familia` es un recurso de **tres** modelos (`FamilyUnit`, `Guardian`, `FamilyUnitStudent`) con tres servicios sancionados (`FamilyUnitService`, `GuardianService`, `FamilyUnitStudentService`) y `vinculo_tutor` de uno (`GuardianLinkService`). El test pasa de `model` a `models` por recurso. Los vínculos se leen desde `familia` por la relación `Guardian::links()`, nunca por consulta estática | Los tres modelos se piden entre sí dentro de las mismas reglas de dependencia; un único servicio por modelo habría exigido dependencias circulares |
| D-9 | **Resuelta (decisión del usuario, 2026-10-26)**: las pantallas de personal de §10 (`/familias`, `/familias/:id`) y el E2E `CA-FAM-UNIT-084` pasan a una entrega propia, **`1.14-d`** (§1.2). `1.14-a` no lleva frontend; la API está completa y documentada (`INV-006`) | «No inventes pantallas» |
| D-10 | **Resuelta (decisión del usuario, 2026-10-26)**: un vínculo `revocado` no se puede dar de baja, ni directamente ni arrastrado por la baja del tutor: `409 fam_unit.link.revoked_not_deletable` (`RN-FAM-UNIT-39`, `CA-FAM-UNIT-027`). `isAccessRevoked()` sigue contando solo vínculos vivos, y ya no puede perder una revocación por una baja; solo el levantamiento explícito la retira | `ADR-032`: la exclusión del tutor revocado de la lista de autorizados de `1.14b` depende de que la revocación se conserve |
| D-11 | `FamilyUnit` añade `deleted_at` a su representación **solo** cuando la unidad está dada de baja (listado con `include_deleted`); sin él, ese listado no distinguiría las bajas | `api.md §1.1` no lo prevé |
| D-12 | Índices de `datos.md §3` **no creados** por redundantes: `guardians (tenant_id, family_unit_id)`, `family_unit_students (tenant_id, family_unit_id)` y `guardian_student_links (tenant_id, student_person_id)`, parciales sobre las vivas, ya cubiertos por el índice completo `(tenant_id, <columna>)` que `tenantForeignId()` crea en cada clave foránea. Sí están el caliente de vínculos activos por tutor y el de prefijo de código | Un índice sin consulta que lo necesite es deuda (`datos.md §3`) |
| D-13 | `student_person` en los filtros y cuerpos es el `public_id` de la **persona**; `family_unit_students` no comprueba que la persona tenga o vaya a tener faceta `student` (no existe hasta `1.15`) | `OPEN-FAM-UNIT-01` |

---

## 16. Enmienda por `ADR-066` (2026-10-27): trazabilidad de los 27 cambios de su §9

`ADR-066` (fuente única del consentimiento de imagen) fue **aceptado** por el usuario el 2026-10-27 con estas resoluciones: `OPEN-066-01` ratificada (estado calculado en origen, sin `image_consents`); `OPEN-066-02`, en `1.14-b` un texto nuevo no invalida los `autorizo` anteriores, con validación jurídica antes de datos reales; `OPEN-066-03`, el recurso de permisos `condiciones_uso` pasa a ser `texto_legal`; `OPEN-066-04`, solo cuentan las decisiones posteriores a `legal_guardian_verified_at`; `OPEN-066-05`, el criterio sobre 14 y 18 años (`OPEN-FAM-UNIT-18`) es condición previa a datos reales junto a la validación de `OPEN-FAM-UNIT-08`.

| # (`ADR-066 §9`) | Dónde queda aplicado |
|---|---|
| 1 | §1.1, §1.2, §3.9, §4.9, `RN-FAM-UNIT-73`, `CA-FAM-UNIT-099` |
| 2 | §0.1, §3.8 |
| 3 | `RN-FAM-UNIT-41` (vínculo vivo, `activo` o `revocado`; revocado solo `presencial` con `revocacion_tutor.leer`), §4.6 |
| 4 | `RN-FAM-UNIT-35` |
| 5 | `RN-FAM-UNIT-43` (versión no condicional y `shown_locale` [DERIVADA]), `CA-FAM-UNIT-101` |
| 6 | `RN-FAM-UNIT-44` (sustituida), §6, `CA-FAM-UNIT-058` |
| 7 | `RN-FAM-UNIT-45` |
| 8 | `RN-FAM-UNIT-46`, §7.3, `CA-FAM-UNIT-094` |
| 9 | `RN-FAM-UNIT-68` (`autorizo` exige texto), `-69` (versión por canal), `-70` (texto nuevo no altera estados), `-71` (histórico sin revocados con `unidad_familiar`); además `-72` (`OPEN-066-04`) |
| 10 | §7.3 (contrato y prohibiciones a consumidores) |
| 11 | §7.6 |
| 12 | §12.6: `CA-FAM-UNIT-055` (tabla de verdad por filas), `-058` (sin bloqueo), nuevos `-087` a `-101` |
| 13 | §13 (`OPEN-FAM-UNIT-08` y `-09` concretadas) |
| 14 | §14.2 punto 4 (`RN-FAM-UNIT-40` → `-67`, `CA-FAM-UNIT-050` → `-086`, dos `## 14` → §14.1/§14.2) |
| 15-20 | `datos.md §1.6`, `§1.7`, `§1.8`, `§2`, `§3`, `§4`, `§6` |
| 21-24 | `api.md §1.5`, `§1.6`, `§2.7`, `§2.8`, `§3`, `§7` |
| 25-26 | `permisos.md §1`, `§2`, `§3`, `§3.1`, `§4` |
| 27 | `operacion.md §2`, `§3` |

**Defectos además de los de `ADR-066 §9.14`, corregidos en la misma enmienda**: `RN-FAM-UNIT-41`, `RN-FAM-UNIT-35` y la regla de `on_behalf_of` de `api.md §2.7` exigían «vínculo activo», en contradicción con la recomendación aprobada de `OPEN-FAM-UNIT-08` (el revocado sigue decidiendo). Quedan alineadas con `ADR-066 §5.4`.

**[DERIVADAS] de esta enmienda, ACEPTADAS por el usuario el 2026-10-27** (ya no son rechazables; se conserva la marca [DERIVADA] como trazabilidad de origen): `shown_locale` en las decisiones (`ADR-066 §9.5`, `RN-FAM-UNIT-43`, `CA-FAM-UNIT-101`); los códigos `fam_unit.terms.kind_not_available` (`RN-FAM-UNIT-73`) y `fam_unit.terms.kind_not_editable` (`api.md §1.7`); que no cuenten las decisiones de un vínculo con `legal_guardian_verified_at` nulo (`RN-FAM-UNIT-72`); y que `last_decision_at` se calcule solo con las decisiones que cuentan (`api.md §1.5`). Preguntas nuevas: `OPEN-FAM-UNIT-22` a `-24`, **resueltas** el mismo día (§13.3, §17).

---

## 17. Aprobación de `1.14-b` (2026-10-27)

El usuario aprueba la especificación enmendada de `1.14-b`. Queda lista para implementar (**implementada el 2026-10-27**, §18), con las condiciones previas a datos reales de §13 (validación jurídica de `OPEN-FAM-UNIT-08`, criterio sobre 14 y 18 años de `OPEN-FAM-UNIT-18`/`OPEN-066-05` y respuesta a `OPEN-066-02`), que no bloquean la implementación con datos sintéticos de `REQ-SEED`.

| Decisión | Dónde queda aplicada |
|----------|----------------------|
| `OPEN-FAM-UNIT-24`: `legal_guardian_verified_at`/`_by` solo cambian en la transición `false → true` | `RN-FAM-UNIT-74` (§5.3), `RN-FAM-UNIT-72`, §4.4, `CA-FAM-UNIT-087`, `CA-FAM-UNIT-102`, `api.md §2.4`, `datos.md §1.4`, `operacion.md §6` |
| `OPEN-FAM-UNIT-23`: lectura del texto publicado de cada nivel por el tutor | `RN-FAM-UNIT-75`, §3.8, §4.6, §4.7, `CA-FAM-UNIT-103` a `-105`, `api.md §1.9`, `§2.7`, `§3`, `permisos.md §2`, `§3.1` |
| `OPEN-FAM-UNIT-22`: `texto_legal.leer` para `secretaria` | `permisos.md §4`, `operacion.md §3`, `CA-FAM-UNIT-106` |
| [DERIVADAS] de la enmienda, aceptadas | §16 (último párrafo), `RN-FAM-UNIT-43`, `-72`, `-73`, `api.md §1.5`, `§1.7`, `§7`, `datos.md §1.6` |
| Dos niveles, `web` y `redes_sociales`, sin separar por red social | §3.8, `RN-FAM-UNIT-67` |
| `OPEN-FAM-UNIT-25`: `shown_locale` = idioma realmente mostrado | `RN-FAM-UNIT-43`, `CA-FAM-UNIT-101`, §13.4, `api.md §2.7`, `datos.md §1.6` |
| [DERIVADAS] de la aprobación, aceptadas: `GET /image-consent-texts` legible por cualquier sujeto con el permiso (también un tutor sin vínculos activos) y con campo `locale`; con ámbito `unidad_familiar`, `last_decision_at` nunca refleja la decisión de un tutor revocado | `RN-FAM-UNIT-75`, `CA-FAM-UNIT-105`, `api.md §1.5`, `§1.9`, `§2.7`, `permisos.md §3.1` |

**Tareas de implementación que añade la aprobación** (además de las de §16):

1. **Regla `RN-FAM-UNIT-74` (confirmada)**: `legal_guardian_verified_at`/`_by` solo cambian cuando `is_legal_guardian` pasa de `false` a `true` en `PATCH` (y al crear con `true`). `GuardianLinkService` de `1.14-a` ya la cumple; se añade el test de regresión `CA-FAM-UNIT-102`, se comprueba que `CA-FAM-UNIT-039` sigue en verde y se actualiza la descripción de `PATCH /guardian-links/{id}` en `apps/api/openapi/paths/fam-unit.yaml`.
2. **`GET /image-consent-texts`** (`RN-FAM-UNIT-75`): ruta con `RequireAuthenticatedUser` → `module-enabled:fam_unit` → `permission:consentimiento_imagen.leer`, documentada en `apps/api/openapi/paths/fam-unit.yaml` con su esquema (`api.md §1.9`) y cubierta por el test de OpenAPI del módulo.
3. **Siembra de `texto_legal.leer` en `secretaria`** (`ProvisionTenantDefaults::FAMILY_PERMISSION_GRANTS` y `fam_unit:grant-permissions`, `CA-FAM-UNIT-106`).
4. **Traducciones** (`ADR-066 §9.23`, `api.md §7`), en `apps/api/lang/{es,en,de,fr}/fam_unit.php`: las claves de error nuevas de `1.14-b` — `image_consent.not_legal_guardian`, `image_consent.guardian_required`, `image_consent.guardian_not_linked`, `image_consent.text_not_published`, `image_consent.text_version_invalid`, `terms.kind_not_available`, `terms.kind_not_editable`, `terms.kind_invalid`, `terms.requires_reacceptance_not_allowed`, `terms.not_draft`, `terms.default_locale_missing` y `export.q_not_allowed` — y las etiquetas de recurso `fam_unit.permissions.resources.consentimiento_imagen` y `fam_unit.permissions.resources.texto_legal` (`CA-FAM-UNIT-082`). `GET /image-consent-texts` y `RN-FAM-UNIT-74` no añaden claves. Los **textos legales del centro** (título y cuerpo de `terms_versions`) son contenido del centro (`ADR-062`): ni se escriben en ficheros de idioma ni los toca el agente `traductor` (§11).

### 17.1 `OPEN-FAM-UNIT-12` resuelta: `ADR-067` aceptada (2026-10-28)

El usuario acepta `ADR-067` (registro de muros de sesión), que resuelve el diseño de `OPEN-FAM-UNIT-12`, con las ampliaciones de listas cerradas L1, L2, L3, L5 y L6 de su §6 y las preguntas `OPEN-067-01` a `-06` con la recomendación de cada una. Es la entrada de diseño de `1.14-c`; no cambia nada de `1.14-a` ni de `1.14-b`.

| Decisión de `ADR-067` | Dónde queda aplicada |
|---|---|
| Registro de muros en el núcleo (`App\Support\Sessions`, `OPEN-067-06`), `RequireSessionWalls` en la posición 10, `TermsAcceptanceWall` del módulo | §4.10, §7.5 |
| `OPEN-067-01`: herencia de exenciones; lista exenta efectiva 6 + 3 | §4.10, §7.5, `CA-FAM-UNIT-070` |
| L3: rutas exentas del muro de condiciones (añade `auth.csrf-cookie`; sin `core.me.update`, `OPEN-067-04`) | `api.md §2.8` |
| `OPEN-067-05`: el `403` del muro sin `params.version` | `api.md §2.8` |
| L1: `GET /me/terms` y `POST /me/terms-acceptances` en `AR-07a` (35 → 37), con sus nombres de ruta | `permisos.md §2`, `api.md §2.8` |
| L2: ruta `fam-unit-terms-wall` con `meta.permissions: []` (7 → 8) | §10 |
| L5: `urn:pge:error:terms-acceptance-required` en el catálogo de `ADR-038 §6.2` | `api.md §2`, `§2.8`, `§7` |
| `OPEN-067-02`/`-03`: `session_walls` en `GET /me` y *guard* de la SPA | §4.10; `REQ-CORE/funcional.md §12.3.4`/`§12.3.5`, `REQ-CORE/api.md §3` |
| Migración del muro de MFA a `MfaEnrollmentWall` | `REQ-AUTH/funcional.md §C.4.9`, `REQ-AUTH/api.md §8`, `REQ-BO` (`CA-BO-011`) |

---

## 18. Decisiones de implementación de `1.14-b`

Donde la especificación aprobada deja una elección de detalle, o el código encontrado la contradice, `1.14-b` fija lo siguiente. Ninguna cambia el alcance; todas son revisables por el usuario.

| # | Decisión | Motivo |
|---|----------|--------|
| D-14 | **`RN-FAM-UNIT-74` es una regla confirmada, ya cumplida por `GuardianLinkService` de `1.14-a`**, no un cambio de comportamiento: `update()` ya solo fija `legal_guardian_verified_at`/`_by` cuando `is_legal_guardian` cambia (`$input['is_legal_guardian'] !== (bool) $link->is_legal_guardian`), y `create()` lo hace con `true`; nunca lo hacía en todo `PATCH` con `true`. Por eso **no se cambia el servicio** y el test de regresión (`CA-FAM-UNIT-102`, `LegalGuardianVerificationTest` e `ImageConsentStateTest`) pasa antes y después: la instrucción de §17 tarea 1 («debe fallar antes del cambio») no era comprobable. Se conservan los tests como cobertura de la regla y se actualiza la descripción del `PATCH` en OpenAPI | Comprobado ejecutando los tests sobre el código sin tocar |
| D-15 | `occurred_at` y `legal_guardian_verified_at` son `timestamptz(0)` (precisión de segundos, como todo el esquema): **una decisión en el mismo segundo que la verificación no cuenta** (`occurred_at > legal_guardian_verified_at`, fallo en cerrado). Las pruebas avanzan el reloj entre pasos. **Enmendada el 2026-11-05 (issue #483, ver D-73)**: ambas columnas son ahora `timestamptz(6)` | `RN-FAM-UNIT-72` literal; en uso real, un tutor no verifica y decide en el mismo segundo |
| D-16 | El estado vigente se calcula en **una sola sentencia SQL** (CTE con `DISTINCT ON`) dentro de `ImageConsentService`, servicio sancionado de `AR-10` para `consentimiento_imagen`; lee `guardian_student_links` e `image_consent_decisions` y lleva `tenant_id` explícito además de la RLS. `ImageConsentPolicy` (`isPublishable`/`blockingAmong`) la usa sin memoizar ni cachear | `permisos.md §3.1`: «el cálculo del estado lee vínculos y decisiones dentro del servicio sancionado del recurso» |
| D-17 | Política de auditoría de `ImageConsentDecision`: **`Selective`** (se registra el valor de `level`, `decision`, `channel`, `consent_text_version_id`, `shown_locale`, `occurred_at`; `student_person_id`, `guardian_id`, `recorded_by`, `ip_address` y `user_agent` se redactan como `identifier`), no `Full` como decía `datos.md §4`. `TermsVersion` sí es `Full` | `datos.md §4` dejaba la IP y el agente a decidir con `db-reviewer`; `ADR-035`: nada identificativo en `audit_logs.changes` |
| D-18 | **Informe**: `data_exports.kind = image_consents` (migración *expand* de `Core`, patrón de `1.9b`). El trabajo `GenerateImageConsentsExport` vive en `FamUnit` (cola `default`) y recorre los estados de la solicitud por una interfaz nueva de `Core\Domain`, `ExportJobLifecycle` (`start`/`complete`/`fail`), porque `FamUnit` no puede importar `DataExport` (`INV-007`) ni `Core` leer datos de `FamUnit`. `GET /data-exports/{id}` autoriza `image_consents` con `consentimiento_imagen.exportar`. **Sin tope de filas** (`RNF-LIM-004` no se aplica: dos filas por alumno, `api.md §4`). El trabajo repite la comprobación de permiso y de módulo contratado al ejecutarse | `api.md §4` y `operacion.md §4` hablan de «el trabajo genérico de `data_exports`», que no existe: cada `kind` tiene el suyo |
| D-19 | Códigos de error añadidos a los de `api.md §7` por necesidad de las reglas aprobadas: `fam_unit.validation.{level_invalid, decision_invalid, channel_invalid, state_invalid, cursor_invalid}` (`level`, `decision`, `channel` y `state` fuera del vocabulario cerrado, canal que no corresponde al modo, cursor ajeno) | La especificación exige un `422` en esos casos sin nombrar el código |
| D-20 | Longitudes máximas de los textos legales: **título 200 y cuerpo 20 000 caracteres por idioma** (`TermsVersionService::TITLE_MAX_LENGTH`/`BODY_MAX_LENGTH`) | `ADR-062 §5.2` exige un máximo por módulo y la especificación no lo fijaba |
| D-21 | **Modo de `POST /image-consent-decisions`**: si `on_behalf_of` falta o es el propio tutor **y** el sujeto tiene vínculo activo con el alumno ⇒ canal `portal`; si no, con ámbito `todos` ⇒ el centro en nombre de un tutor (`presencial`, `on_behalf_of` obligatorio); con solo `unidad_familiar` ⇒ `404` (alumno no alcanzado) o `403` si alcanza al alumno e intenta actuar por otro tutor. `channel` es opcional y, si viene, debe corresponder al modo (`422 channel_invalid`). Un alumno inexistente es `422 student_not_found` para el centro y `404` para quien solo tiene `unidad_familiar` | `api.md §2.7` dice «ámbito» y «alumno no alcanzado» sin cubrir el solape de un tutor que además es personal ni al tutor que actúa por otro |
| D-22 | `locale` de `GET /image-consent-texts` y `shown_locale`: el primer idioma de la caída de `ADR-062` para el que existen **a la vez título y cuerpo**, de modo que una sola etiqueta describe el texto entero | `OPEN-FAM-UNIT-25` habla de «el idioma en que vienen título y cuerpo» en singular |
| D-23 | `GET /image-consents`: orden por defecto `last_decision_at` ascendente con los nulos primero (los alumnos que nunca han decidido, que el centro tiene que perseguir); con ámbito `unidad_familiar`, el orden y la fecha usan solo las decisiones visibles (`RN-FAM-UNIT-71`). `GET /image-consent-decisions`: `limit` 1-200 (defecto 50, `LimitParam`), alumno desconocido o no alcanzado ⇒ `404`; el cursor es de `FamUnit` (réplica de la de `Core`, `INV-007`) | `api.md §3` no fijaba el orden por defecto ni el tope del cursor |
| D-24 | La representación `ImageConsent` de la respuesta de `POST` lleva `family_unit = null` si el alumno no pertenece a ninguna unidad viva (puede tener vínculos sin unidad) | La respuesta es del alumno, no de la unidad |

| D-25 | **Revisión de seguridad M2 (decisión del usuario, 2026-10-27)**: por `portal` el cliente envía la versión del texto que el tutor vio y el servidor la contrasta con la `publicada` (`RN-FAM-UNIT-69`, `409 text_version_outdated`, `CA-FAM-UNIT-107`). Con `no_autorizo` la versión es opcional y no se exige vigente, para que negarse no se bloquee | La versión registrada es la que el tutor vio, no la que había al llegar la petición |
| D-26 | **Revisión de seguridad M1 (decisión del usuario, 2026-10-27)**: límite por centro y usuario en `POST /image-consent-decisions` (60/h) y `POST /image-consents/exports` (10/h) y decisión idéntica a la vigente → `200` sin fila ni auditoría (`RN-FAM-UNIT-76`, `-77`, `CA-FAM-UNIT-108` a `-110`). Los valores por defecto son una elección de implementación | Evita inflar `audit_logs` y la tabla de evidencia |
| D-27 | **Ampliación de `Core` ratificada por el usuario el 2026-10-27**: `ExportJobLifecycle`, el `kind` `image_consents` de `data_exports` (migración `2026_10_27_100100`) y su permiso en `DataExportsController` (D-18). Documentada en `REQ-CORE/{datos,api,funcional,permisos}.md` | `INV-007` |
| D-28 | **Revisión de `db-reviewer`**: B-1, la FK `student_person_id` de `image_consent_decisions` no crea índice propio (el del estado ya empieza por `(tenant_id, student_person_id)`); B-3, el `down()` de `image_consent_decisions` y de `terms_versions` lanza una excepción si hay filas (evidencia legal). Se editaron las migraciones existentes porque `1.14-b` aún no estaba mezclada | `datos.md §3`, `operacion.md §3` |

### 18.1 Verificado

Ver `CHANGELOG.md` (entrada de `1.14-b`) y el mensaje del último commit de la rama: número de tests Pest de la suite completa, Larastan, Pint y comprobaciones de OpenAPI y de traducciones. Lo que **no** se probó: el informe contra un almacenamiento S3 real (las pruebas usan `Storage::fake`), el procedimiento de reversión sobre un servidor (no hay servidor, `OPEN-11`) y la carga de una cola real (las pruebas usan la cola `sync`).

---

## 19. Decisiones de implementación de `1.14-c`

Sobre `ADR-067` (**ACEPTADA**, con L1, L2, L3, L5 y L6 y `OPEN-067-01..06` aprobadas con su recomendación el 2026-10-28), §4.9, §4.10, §5.4 (`RN-FAM-UNIT-61` a `-65`), §12.7 y §17.1. Donde la especificación deja una elección de detalle, `1.14-c` fija lo siguiente. Ninguna cambia el alcance; todas son revisables por el usuario.

| # | Decisión | Motivo |
|---|----------|--------|
| D-29 | **Política de auditoría de `TermsAcceptance`: `Selective`**, no `Full` como decía `datos.md §4`. Se registra el valor de `terms_version_id`, `shown_locale` y `accepted_at`; `user_id`, `ip_address` y `user_agent` se redactan como `identifier` (el autor ya consta en la entrada de auditoría) | `Full` guardaría la IP y el agente de usuario en `audit_logs.changes`, y `ADR-035` no admite nada identificativo ahí; es el mismo criterio que `D-17` para `ImageConsentDecision` |
| D-30 | **`GET /me/terms`**: `required = true` y `version` = la `condiciones_uso` publicada solo si el usuario está **pendiente** (la misma condición que el muro, `RN-FAM-UNIT-61`/`-62`/`-63`); en cualquier otro caso `{ "required": false, "version": null }`. Es la «versión pendiente» de `§4.10` punto 2; quien ya aceptó no recibe el texto por esta ruta | `api.md §2.8` dice `TermsVersion\|null` sin precisar cuándo es `null` |
| D-31 | **`POST /me/terms-acceptances`** lo puede usar **cualquier usuario autenticado** del centro con `fam_unit` activo, esté o no obligado, y solo acepta la **versión publicada** de `condiciones_uso`: una versión inexistente, de otro centro o de otro tipo es `422 fam_unit.validation.terms_version_not_found`; una `borrador` o `retirada`, `409 fam_unit.terms.version_not_current`. La lectura y la escritura se hacen sobre el propio usuario: no hay ningún identificador de usuario en la petición | La especificación no restringe quién acepta; que lo haga alguien aún no obligado es inocuo (`RN-FAM-UNIT-62`: basta haber aceptado) y no obliga a duplicar la regla de `RN-FAM-UNIT-61` en la escritura **Aceptada por el usuario el 2026-10-28** (no exigir ser tutor; efecto lateral: quien acepta sin estar obligado y luego pasa a tutor ya consta aceptado si la versión no exige re-aceptación; seguimiento en `#488`). |
| D-32 | **`GET /terms-acceptances`** (`aceptacion_condiciones.leer`, solo `todos`) se implementa en la API: cursor sobre `(accepted_at DESC, id DESC)` con `ImageConsentCursor` (cifrado, ligado al centro y a los filtros), filtros `terms_version` y `user`, `limit` 1-200 (defecto 50); un `public_id` desconocido no coincide con nada y uno mal formado es `422`. La pantalla de personal es de `1.14-d`. El permiso se siembra en `administrador_centro` y `secretaria` (`ProvisionTenantDefaults::FAMILY_PERMISSION_GRANTS`, `fam_unit:grant-permissions`, `permisos.md §4`) | `api.md §2.8` lo asigna a `1.14-c` |
| D-33 | **`fam_unit.terms.kind_not_available` desaparece** de `TermsVersionService`, de los cuatro ficheros de idioma, de OpenAPI y de `api.md §7`; entran `fam_unit.terms.version_not_current` y `fam_unit.validation.terms_version_not_found` (con la etiqueta de recurso `fam_unit.permissions.resources.aceptacion_condiciones`). El `type` `urn:pge:error:terms-acceptance-required` tiene `title` y `detail` en `errors.php` (los cuatro idiomas) | `RN-FAM-UNIT-73`: el rechazo existía solo mientras no había muro |
| D-34 | **`SessionWallRegistry::register()` recibe la clase y lee `code()` con `ReflectionClass::newInstanceWithoutConstructor()`**, sin pasar por el contenedor. Así el registro valida el código contra L6 **en el arranque** (`LogicException` si no está o está duplicado) sin resolver `MfaPolicy` (`scoped()`) en el `boot()` del *ServiceProvider*, que capturaría una instancia de esa fase para la primera petición (`ADR-067 §5.2`, `INV-001`). Consecuencia que el contrato documenta: `SessionWall::code()` no puede depender del constructor | `ADR-067 §5.2` exige las dos cosas (registrar la clase y validar el código en el arranque) y no dice cómo se obtiene el código |
| D-35 | **`UserProfilePresenter` calcula `session_walls`** con el registro, el contenedor y `ModuleAvailability` inyectados; no usa el atajo de exención (`ADR-067 §5.10`). También lo devuelve `POST /auth/session` (mismo recurso, `ADR-038 §7`) | El presentador lo comparten `GET /me` y el inicio de sesión (`REQ-AUTH/funcional.md §4.2` punto 6.6) |
| D-36 | **SPA**: `SessionStatus` pasa de `mfa-required` a `wall-required` y `useSession()` gana `activeWall` (código del muro que detuvo `GET /me`); los *shells* declaran `sessionWalls` (`SessionWallEntry { code, errorType, route }`) y `navigation/registry.ts` ofrece `allSessionWalls`, `findSessionWallByCode` y `findSessionWallByErrorType`; el cliente HTTP y `useSession` dejan de nombrar el muro de MFA y resuelven el muro por el `type` de su `403`; el *guard* lleva a la ruta del primer código de `session_walls` también para el MFA (`OPEN-067-03`) y no bloquea un código que la SPA no conoce (lo hace cumplir la API). Los tests de `client`, `useSession`, `guard`, `LoginView.session.integration` y `modules.spec` se actualizaron por ese cambio de la SPA aprobado en `OPEN-067-03` | `ADR-067 §5.11` |
| D-37 | **Pantalla `/condiciones-de-uso`** (`TermsWallView`): título, texto del centro pintado como **texto** (nunca HTML) en una región con nombre y alcanzable con el teclado, un único botón de aceptación, «cerrar sesión» siempre visible, y recarga de `GET /me` **antes** de navegar al inicio. Si el servidor responde `409 version_not_current` vuelve a pedir el texto y avisa de que cambió. Sin casilla de verificación: el botón es la acción explícita | La especificación no detalla la pantalla (`§10` solo nombra la ruta) |
| D-38 | **Traducciones**: las claves de interfaz nuevas (`famUnit.termsWall.*` en la SPA; `errors.title/detail.terms-acceptance-required` y las de `fam_unit.php` en la API) quedan en en/de/fr con el texto en español, pendientes de `traductor` (no son textos legales). El texto de las condiciones es contenido del centro (`ADR-062`) y no pasa por ficheros de idioma | `CLAUDE.md §2`, skill `i18n-cuatro-idiomas` |
| D-39 | **E2E `CA-FAM-UNIT-076`** con Playwright contra la API **simulada** (`page.route`, patrón de `e2e/auth-sessions.spec.ts`): aterriza en el muro, el *guard* lo devuelve al muro ante otra ruta, y tras aceptar llega a su inicio. La prueba contra la API real (`npm run test:e2e:real`) recrea el centro de demostración y no se ha ejecutado | `test:e2e:real` exige permiso expreso |
| D-40 | `errors.title.mfa-enrollment-required` y `errors.detail.mfa-enrollment-required` **no existen** en `lang/*/errors.php`: el `403` del muro de MFA responde hoy con la clave sin traducir como `title`. **No se corrige en `1.14-c`** (`ADR-067 §5.6`: el comportamiento observable del muro de MFA no cambia); es un hallazgo para issue | Verificado con `grep` en los cuatro idiomas |

### 19.1 Verificado

Ver `CHANGELOG.md` (entrada de `1.14-c`) y el mensaje del último commit de la rama: número de tests Pest de la suite completa, Vitest, Larastan, Pint, ESLint, `lint:i18n` y `vue-tsc`. Lo que **no** se probó: el E2E contra la API real (`D-39`), el procedimiento de reversión sobre un servidor (no hay servidor, `OPEN-11`) y la carga de una cola (el módulo no encola nada).

---

## 20. Decisiones de implementación de `1.14-d`

Sobre §10, §11, `CA-FAM-UNIT-084`, §1.2 y §15 D-9 (pantallas de personal del centro; **solo SPA**, sin cambios de API ni de la lista cerrada de rutas con `meta.permissions: []`, que sigue en 8). Donde la especificación deja una elección de detalle, `1.14-d` fija lo siguiente. Ninguna cambia el alcance; todas son revisables por el usuario.

| # | Decisión | Motivo |
|---|----------|--------|
| D-41 | **La columna «Tutor principal» del listado dice si la unidad lo tiene** («Definido» / «Sin tutor principal»), no quién es. El nombre está en la ficha, donde «Principal» se muestra en texto junto al tutor | `api.md §1.1` entrega solo el `public_id` del tutor principal; resolver su nombre en cada fila obligaría a una petición por fila (`GET /guardians` filtra por una unidad) |
| D-42 | **Alta de tutor**: con `usuario.leer`, selector con búsqueda sobre el directorio de usuarios de `Core` (`GET /users`, estados `pendiente` y `activo`; superficie pública de `core`); sin ese permiso, campo para el identificador público del usuario. **Alta de alumno**: campo para el identificador público de la persona (`OPEN-FAM-UNIT-01`, opción A: no hay buscador de alumnos hasta `REQ-ALUM`, `1.15`). El servidor valida igualmente (`user_not_found`, `user_not_eligible`, `student_not_found`, `INV-010`) | No hay otra forma de identificar a la persona. La siembra de `Core` da `usuario.leer` a `secretaria`, así que su selector busca por nombre o correo |
| D-43 | **Navegación**: las entradas «Familias» (`fam-unit.units` → `/familias`) y «Condiciones de uso» (`fam-unit.terms` → `/configuracion/condiciones-de-uso`) van en la sección `administracion`: el catálogo de secciones es cerrado (`ADR-053 §4.2`) y no existe «configuración». Los ids llevan guion (`fam-unit.`), lo que obliga a ampliar el patrón de `src/navigation/modules.spec.ts` (`[a-z]+` → `[a-z]+(-[a-z]+)*`). `/familias/consentimientos` y la ficha no tienen entrada propia: se llega por enlace (cabecera del listado y fila), con migas de pan bajo «Familias» | `ADR-053 §4.2`, `§4.4` |
| D-44 | **Acciones de la ficha** (cada una con el permiso de su *endpoint*, `RN-CORE-61`): añadir tutor (`familia.crear`), marcar tutor principal y añadir alumno (`familia.actualizar`), quitar tutor (`familia.eliminar`) y quitar alumno (`familia.actualizar`), con confirmación; nuevo vínculo (`vinculo_tutor.crear`); revocar (`revocacion_tutor.crear`) y levantar la revocación (`revocacion_tutor.eliminar`), con confirmación. La sección de vínculos exige `vinculo_tutor.leer`; el detalle de la revocación, `revocacion_tutor.leer`; la de consentimientos, `consentimiento_imagen.leer`. **No se implementan en pantalla** (siguen disponibles por API): editar el código de la unidad, borrar y restaurar unidades, editar y borrar vínculos, registrar decisiones de imagen (las registra el tutor en el portal, `1.22`, o el centro por API) y la restricción de custodia (condicionada a `OPEN-FAM-UNIT-05`) | §10 describe contenidos, no acciones; el mínimo es el flujo de `CA-FAM-UNIT-084` más sus inversas |
| D-45 | **Revocación**: el único motivo es `resolucion_judicial` y la pantalla no ofrece texto libre (`RN-FAM-UNIT-36`); la confirmación nombra al tutor, al alumno y el motivo. Un `409`, `422` o `429` (límite de `RN-FAM-UNIT-66`) se muestra con el `detail` del servidor junto a la acción y la ficha no cambia hasta que la acción tiene éxito | `ADR-038 §6.3`, `RN-CORE-64` |
| D-46 | **Tablas** (`ADR-054`, y `CA-CORE-200`, que prohíbe pintar una tabla a mano): listado de unidades (`page`, con `q` y filtro «con tutor principal»), consentimientos (`page`, filtros `level` y `state`, informe), versiones (`page`, filtros `kind` y `status`), aceptaciones y histórico de decisiones (`cursor`). Las cuatro secciones de la ficha usan el modo `local` con lo que la ficha ya cargó (una página de 100 por sección, `api.md §3`: una unidad tiene decenas de personas como mucho) | La ficha necesita los nombres de tutores y alumnos para pintar los vínculos |
| D-47 | **Campo traducible** (`ADR-062 §5.7`): título y texto de cada versión se editan con `TranslatableField`, que gana la prop aditiva `multiline` (cada entrada es un `textarea`) para el texto largo; es el **único cambio compartido** de `1.14-d` fuera del módulo, con su test. El tipo (`kind`) solo se elige en el alta. El texto se muestra siempre como **texto**, nunca como HTML. Publicar ofrece `requires_reacceptance` solo en `condiciones_uso` (un texto de imagen se publica sin el campo, `RN-FAM-UNIT-70`) | `ADR-062 §5.7` pide un único componente |
| D-48 | **Aceptaciones** (`D-32`): sección bajo las versiones, con `aceptacion_condiciones.leer`. Columnas: fecha, versión, idioma mostrado y el `public_id` del usuario, **sin nombre** (`api.md §1.8` no lo entrega) y sin filtros por versión ni usuario en esta entrega | §10 no la nombra; `D-32` la asignó a esta entrega |
| D-49 | **Accesibilidad** (WCAG 2.2 AA): `activo`/`revocado` y `autorizo`/`no_autorizo`/`pendiente` se pintan con texto e icono propios (`StatusBadge`), el color solo refuerza; cada botón de fila lleva un nombre accesible único; el texto de una versión va en una región con nombre alcanzable con el teclado; los errores del servidor van en `role="alert"` enlazados al campo | `funcional.md §10` |
| D-50 | **Traducciones**: las claves de consentimiento y de textos legales (`enums.consent*`, `enums.decision`, `enums.channel`, `enums.terms*`, `consents.*`, `terms.*`, `flash.terms*`) las tradujo a en/de/fr la implementación; el resto de `famUnit.*` lo tradujo `traductor` (commit `faf8d92`). Solo quedan en es-ES tres claves: `famUnit.termsWall.accept` (decisión del usuario, #488) y `famUnit.links.form.legalHint` y `famUnit.links.confirmRevoke.description` (de sentido legal: pendientes de revisión humana, no de `traductor`; añadidas al issue #488). El contenido de las versiones es del centro y no pasa por ficheros de idioma | `i18n-cuatro-idiomas` **Decisión del usuario del 2026-10-28**: los estados de consentimiento (`consentState` y `decision`) van como estado y no en primera persona (en «Authorised»/«Not authorised», de «Erlaubt»/«Nicht erlaubt», fr «Autorisé»/«Non autorisé»), con la grafía británica que ya usa el proyecto; `legalHint`, `confirmRevoke.description` y `termsWall.accept` siguen en es-ES hasta su revisión humana (`#488`). |
| D-51 | **E2E `CA-FAM-UNIT-084`** (`e2e/fam-unit-staff.spec.ts`) con la API **simulada** (`page.route` con un almacén en memoria, patrón de `fam-unit-terms-wall.spec.ts`). **No hay variante contra la API real**: exigiría ampliar el centro de pruebas de `npm run test:e2e:real` (`tests/Support/e2e-real-tenant.php`) con una persona de alumno de prueba y contratar `fam_unit`; ese comando recrea el centro de demostración y requiere permiso expreso, y no se ha ejecutado. Con los permisos por defecto, `secretaria` no revoca (`permisos.md §4`): el E2E usa un rol con `revocacion_tutor.crear`. **El usuario decide el 2026-10-28 no conceder ese permiso a la secretaría** y corregir el redactado de `CA-FAM-UNIT-084` | `CLAUDE.md §10` |

### 20.1 Verificado

Ver el mensaje del último commit de la rama: Vitest de la suite completa, `vue-tsc`, ESLint y `lint:i18n`, y Playwright (`e2e/fam-unit-staff.spec.ts`). Lo que **no** se probó: el E2E contra la API real (`D-51`), la revisión de contraste y de lector de pantalla en un navegador real más allá de lo que comprueban los tests (roles, nombres accesibles y texto de los estados), y las pantallas con un centro con datos sintéticos de `REQ-SEED`.

---

## 21. Paso `1.14b`: personas autorizadas a recoger y entrega de menores (`REQ-FAM-UNIT-005`, `REQ-PRL-004`) — APROBADA (2026-10-29)

| Campo | Valor |
|-------|-------|
| Estado | **APROBADA por el usuario** (2026-10-29, con ajustes finales el 2026-10-30). **Solo están aprobadas** las preguntas `OPEN-FAM-UNIT-26`, `-27`, `-28`, `-29`, `-30`, `-34`, `-35` (el canal `telefono` entra ya en `1.14b-a`, 2026-10-30), `-36`, `-44` y `OPEN-068-01` a `-08`; **siguen abiertas**, con su recomendación, `-32`, `-33` (**`-31` resuelta A el 2026-12-08**, paso `1.14c`), `-37` a `-43`, `-46`, `-47`, `-49` y `-50`, y pendiente para transporte `-45`; **`-48` resuelta el 2026-11-02** (orden persona → autorización → fotografía). `ADR-068` **ACEPTADA** (2026-10-29), que decide §21.2 y fija las correcciones de §21.1 (H3, H4, H5, H9). **Paso crítico** del plan (datos de menores y de terceros, riesgo físico). **`1.14b-a` implementada** (§22); **`1.14b-b` implementada (módulo `prl`, 2026-11-02; decisiones en `docs/modulos/REQ-PRL/funcional.md`)**; `1.14b-c` y `-d1` implementadas; `-d2` es el paso `1.14c` (API implementada, pantallas no); `-d3` y `-d4` sin implementar. Condición previa a cargar **datos reales**: `OPEN-FAM-UNIT-36` (validación jurídica); no bloquea la implementación con datos de `REQ-SEED`. Sigue abierta `OPEN-FAM-UNIT-45` (transporte) |
| Requisitos | `REQ-FAM-UNIT-005` (dato: lista maestra) y `REQ-PRL-004` (proceso operativo en la puerta), `ADR-032` |
| Consumidores futuros | `REQ-TRAN-005` (fase 2), `REQ-COMED`, `REQ-EXTRA`, `REQ-ACOG` (fase 3), `REQ-INF` (`1.18`) |
| Hereda | Todo lo aprobado en §0-§20. Numeración a continuación del máximo: `RN-FAM-UNIT-78` en adelante, `CA-FAM-UNIT-111` en adelante, `OPEN-FAM-UNIT-26` en adelante. El proceso de puerta usa prefijo propio `RN-PRL-`, `CA-PRL-`, `OPEN-PRL-` porque, con la recomendación de §21.2, vive en otro módulo |
| Documentación | Esta sección y las §8 de `datos.md`, `api.md` y `permisos.md` y §12 de `operacion.md`. Aprobada la opción B de §21.2 (`OPEN-068-01`), las partes marcadas «`prl`» se trasladan sin cambios de contenido a `docs/modulos/REQ-PRL/` antes de implementar |

> Igual que en el resto de este documento: **[DERIVADA]** marca lo que añade esta propuesta sin que lo fije un requisito o un ADR; lo que no corresponde decidir aquí es una pregunta abierta con recomendación (§21.13).

### 21.1 Contradicciones, huecos y dependencias no implementadas

| # | Hallazgo | Fuentes | Cómo queda |
|---|----------|---------|-----------|
| H1 | **`REQ-PRL` es de fase 2 y depende de `COM`, `RRHH` y `ESP`**, ninguno implementado. `REQ-PRL-004` está «adelantado a fase 1». Lo que de verdad necesita `REQ-PRL-004` de esas dependencias es el aviso al tutor principal y el escalado (`COM`, `1.19`) | `§5.35`, `ADR-032` | La parte sin `COM` entra en `1.14b`; el aviso automático y el escalado se difieren (§21.11, `OPEN-FAM-UNIT-32`/`-33`). El descriptor del módulo de puerta declara solo la dependencia real (`fam_unit`) |
| H2 | **Sin `ALUM` (`1.15`) ni asistencia (`1.13`) no se sabe la etapa ni el grupo del alumno, ni si está hoy en el centro.** Tres puntos lo necesitan: la edad mínima «por etapa» de la salida autónoma, la excepción del primer ciclo de Infantil y la alerta de «alumno no recogido al cierre». Además `PersonDirectory` no expone la fecha de nacimiento (`§15`, D-4) | `REQ-FAM-UNIT-005`, `REQ-PRL-004`, `§7.4` | El alumno sigue identificado por su persona (`OPEN-FAM-UNIT-01`). La salida autónoma y la alerta de no recogido se difieren a una entrega posterior a `1.15`/`1.13` (`OPEN-FAM-UNIT-31`, `-32`); hasta entonces **ningún alumno puede salir solo** (fallo en cerrado) |
| H3 | **No existe primitiva de ficheros reutilizable entre módulos.** La única subida validada del producto es la del *branding* (`Core\Application\UploadBrandingAsset`, tipo real por `finfo`, tamaño por tipo, clave por tenant; `Core\Infrastructure\BrandingAssetUrlSigner`, URL firmada con `core.signed_url_ttl_minutes`). Es interna de `Core`: `fam_unit` no la puede importar (`INV-007`). **Corrección (`ADR-068`, hecho 7): además, la imagen del contenedor no tiene ninguna extensión de imagen** (`Containerfile`: `pdo_pgsql pgsql zip intl mbstring redis opcache`; `ci-api.yml`: sin `gd`, `imagick` ni `exif`); `fileinfo` sí. Hacen falta `gd` y `exif` (`L8`) | Código, `CLAUDE.md §8`, `ADR-013` | Decisión estructural de §21.2 (D3), `ADR-068 §5.3` y `L8` |
| H4 | **Los terceros autorizados no son usuarios ni existen como personas.** `people` ya tiene nombre, `document_type`/`document_number` (únicos por centro) y `contact_phone`, y deja **fuera a propósito la fotografía** (migración `2026_08_18_100200`). No hay interfaz de `Core\Domain` para **crear** una persona sin cuenta. **Corrección (`ADR-068`, hechos 3 y 4): tampoco hay camino para corregir ni suprimir una persona sin usuario** (el único `Person::create` es `CreateUser`, y `Core` solo expone personas por `/users`), y `PersonDirectory` **no expone teléfono ni documento** ni busca por documento. Se resuelve con `PersonRegistrar::correctUnaccounted` (`OPEN-068-07`) y `PersonDirectory::findByDocument()` y `contactDetailsByIds()` (`OPEN-068-05`) | `§16.3` regla 1, `ADR-034 §1`, código | Decisión estructural de §21.2 (D2), `ADR-068 §5.2` |
| H5 | **No existe mecanismo de auditoría de lectura.** El vocabulario de `audit_logs.event` admite `read` (`ADR-039`) pero no hay escritor; `REQ-PERM` lo reserva para el primer permiso especial (`AR-09`). `REQ-PRL-004` exige «auditoría de consulta» de datos **no** especiales. **Corrección (`ADR-068`, hecho 10): `AuditRecorder` exige un modelo y no puede registrar una lectura sobre una persona sin él; hace falta `AuditRecorder::recordRead()`** | `REQ-PRL-004`, `RPERM-015`, código | Decisión estructural de §21.2 (D4), `ADR-068 §5.4` |
| H6 | **«Documento identificativo» es ambiguo**: el número del documento o una copia (imagen) del documento | `REQ-FAM-UNIT-005` | `OPEN-FAM-UNIT-27`, **resuelta 2026-10-29 (A: tipo y número, sin copia)** |
| H7 | **Contradicción parcial con `REQ-TRAN-005`**: transporte define su propia «autorización para que el alumno baje solo, con consentimiento del tutor y edad mínima configurable», mientras `REQ-FAM-UNIT-005` define la «autorización de salida autónoma» en la lista maestra y `ADR-032` dice que cada servicio solo **restringe**. Una autorización de bajada sola propia de transporte **amplía** (entrega a nadie) | `REQ-TRAN-005`, `REQ-FAM-UNIT-005`, `ADR-032` | **No bloquea `1.14b`**: la salida autónoma ya se difiere (H2) y `TRAN` es de fase 2. Se señala para que lo decida el usuario antes de especificar `TRAN` (`OPEN-FAM-UNIT-45`) |
| H8 | **«Autorizaciones de recogida» de `REQ-AUT`** (fase 2): ninguna línea del documento dice que `AUT` gestione recogidas, pero su plantilla genérica permitiría crear una. Mismo riesgo que `ADR-066` resolvió para la imagen | `§5.13`, `ADR-032` | Regla para consumidores en §21.8: ningún módulo ofrece plantillas, tipos ni respuestas de «autorización de recogida» |
| H9 | **El buscador de alumnos de conserjería** necesita buscar personas por nombre; `PersonDirectory` solo resuelve por identificador | `REQ-PRL-004` («consulta rápida»), código | Ampliación de `Core\Domain` dentro de la decisión D2 (§21.2) |

### 21.2 Decisión estructural (`ADR-068`, **ACEPTADA** el 2026-10-29)

Cinco decisiones que cambian la estructura del producto y no puede tomar esta especificación. Se escriben aquí como **propuesta de contenido** para el ADR; el ADR es el que decide. **Aprobadas el 2026-10-29** (`OPEN-068-01` = B, `-02` = A, `-03` = A, `-04` = A); donde `ADR-068` concreta o corrige el texto que sigue, manda el ADR (correcciones señaladas en cada decisión).

**D1 · Dónde vive el proceso de puerta (`REQ-PRL-004`).** El dato vive en `fam_unit` sin discusión (`ADR-032`).

| | Opción | A favor | En contra |
|---|---|---|---|
| A | Dentro de `fam_unit` | Sin módulo nuevo ni interfaces nuevas; menos código | Mezcla un registro operativo diario y voluminoso (una fila por alumno y día lectivo) con el dato maestro; contradice el texto de `ADR-032` («el proceso operativo sí puede vivir en `REQ-PRL`»); no prueba la interfaz que usarán transporte, comedor y extraescolares |
| **B** (recomendada) | Módulo nuevo `prl` (código `prl`, `phase 1`, `depends_on: ['fam_unit']`, no esencial), que en `1.14b` contiene **solo** `REQ-PRL-004`; el resto de `REQ-PRL` llega en fase 2 a este mismo módulo | Es lo que dice `ADR-032`; `prl` es el **primer consumidor** de la lista maestra y valida el contrato antes de que lleguen `TRAN`, `COMED` y `EXTRA`; `INV-007` obliga a que lo haga por interfaz, igual que ellos | Un módulo más en el catálogo y una contratación más (`ADR-045`): un centro que contrate `fam_unit` y no `prl` tiene lista pero no proceso de puerta. Cuando lleguen las dependencias de fase 2 (`COM`, `RRHH`, `ESP`), `depends_on` crecerá y obligará a contratarlas también para la puerta (`RMOD-006`) — habrá que valorarlo entonces |
| C | Módulo propio de «control de acceso» | — | Descartada expresamente por `ADR-032` (alternativas) |

**D2 · Identidad de los terceros autorizados.** Recomendación: **son `people` de `Core`** (regla 1 de `§16.3`: una persona, un registro; un abuelo autorizado para dos nietos, o que además es empleado, es la misma persona), creados por una **ampliación de `Core\Domain`** de escritura mínima (`PersonRegistrar`: crear una persona sin cuenta con nombre, documento y teléfono; reutilizar la viva con el mismo documento **sin modificar nunca sus datos**) y una ampliación de lectura (`PersonDirectory`: búsqueda por nombre acotada a una lista de ids, una consulta, para el buscador de conserjería, H9). **Concretado por `ADR-068 §5.2` (aprobado 2026-10-29)**: `PersonRegistrar` gana `correctUnaccounted(personId, datos)`, que solo actúa sobre personas **sin usuario** y audita `Core` (`OPEN-068-07`); `PersonDirectory` gana `searchByNameAmong()` (`OPEN-068-02`), `findByDocument()` y `contactDetailsByIds()` (`OPEN-068-05`, `L5`), y el enmascarado del documento es de `fam_unit`. Alternativa descartada en la propuesta: tabla propia de terceros en `fam_unit` (duplica `people`, rompe la regla 1 y el índice único de documento). Precedente: `OPEN-FAM-UNIT-03`.

**D3 · Primitiva de ficheros privados.** Recomendación: extraer a `App\Support\Files` (núcleo, sin dependencia de ningún módulo; precedente `App\Support\Csv`, `ADR-054`) la validación de tipo real por contenido, el tamaño máximo, la clave de objeto con prefijo de tenant, la escritura en el *bucket* privado y la emisión de URL firmada de caducidad corta, **y** el reprocesado de imágenes que elimina metadatos (EXIF, incluida la geolocalización). `fam_unit` la usa para las fotografías; el *branding* de `Core` puede migrar a ella después, sin obligación en este paso (sería refactorizar código ajeno al objetivo: se avisa, no se hace). **Verificado por `ADR-068` (hecho 7): la imagen del contenedor no tiene extensión de imagen**; se añaden `gd` y `exif` (`L8`, aprobada 2026-10-29) en `infra/containers/api/Containerfile` (etapa `base`) y en las dos listas de `ci-api.yml`, sin dependencia de Composer nueva.

**D4 · Auditoría de lectura de datos no especiales.** Recomendación: un registro de lectura **por consulta de la lista de un alumno** (no por campo ni por foto), en `audit_logs` con `event = read`, `changes` nulo, sujeto = la persona del alumno y metadatos sin valores personales (número de entradas devueltas, número de fotografías firmadas, finalidad: `gestion` o `puerta`), escrito **por `fam_unit` dentro de la propia interfaz** que devuelve fotografías y documentos (§21.8), para que ningún consumidor pueda olvidarlo. **Concretado por `ADR-068 §5.4`**: la escritura es `AuditRecorder::recordRead()` (`L6`), porque `AuditRecorder` exige un modelo (H5). El mecanismo debe ser compatible con el que diseñe el ADR de custodia (`OPEN-FAM-UNIT-05`) para la auditoría de lectura de categoría especial, sin anticiparlo; si `architect` prefiere diseñar los dos juntos, esta parte del paso espera a ese ADR.

**D5 · Contrato de la lista maestra para consumidores** (§21.8): interfaz pública en `FamUnit\Domain`, sin eventos (`ADR-048`), consulta en origen en el momento de usarla, sin caché entre peticiones, fallo en cerrado; los consumidores **no guardan** copia de la lista ni del estado de una autorización, y solo pueden restringir. Es el mismo patrón que `ADR-066 §5.3`/`§5.7` aplicado a la recogida.

### 21.3 Alcance

**Entra** (con la partición de §21.12):

| Pieza | Módulo | Requisito |
|-------|--------|-----------|
| Fotografía de recogida por persona (tutor o tercero), privada, reprocesada sin metadatos | `fam_unit` | `REQ-FAM-UNIT-005` («fotografía, para que quien entrega pueda verificar visualmente») |
| Terceros autorizados (personas de `Core`) y sus autorizaciones permanentes, con autorización del tutor principal, versión del texto aceptado, vigencia y retirada inmediata | `fam_unit` | `REQ-FAM-UNIT-005` |
| Autorizaciones puntuales para un día y un motivo, con caducidad automática por fecha | `fam_unit` | `REQ-FAM-UNIT-005` |
| Lista maestra **calculada** por alumno: tutores con vínculo activo ∪ terceros vigentes ∪ puntuales del día, **menos** toda persona con acceso revocado al alumno | `fam_unit` | `REQ-FAM-UNIT-005`, `ADR-032`, issue #473 |
| Interfaz pública de la lista para consumidores (`AuthorizedPickupList`) | `fam_unit` | `ADR-032`, `INV-007` |
| Texto legal nuevo `autorizacion_recogida` (cuarto `kind` de `terms_versions`) | `fam_unit` | «versión aceptada» de `REQ-FAM-UNIT-005` |
| Consulta rápida de la lista desde conserjería, con fotografía | `prl` | `REQ-PRL-004` |
| Registro de la salida efectiva (quién recoge, a qué hora, quién entrega, cómo se verificó) | `prl` | `REQ-PRL-004` |
| Alerta inmediata cuando quien se presenta no figura, con protocolo y registro del aviso al tutor principal (llamada manual hasta `1.19`) | `prl` | `REQ-PRL-004` |
| Entradas y salidas fuera de horario, con motivo y responsable (marcadas por el personal) | `prl` | `REQ-PRL-004` |
| Auditoría de consulta y trazabilidad completa | ambos | `REQ-PRL-004`, `REQ-FAM-UNIT-005` |
| Pantallas de personal (gestión de autorizados en la ficha de familia y pantalla de conserjería) | SPA | `INV-006` |

**No entra**, explícitamente:

| Fuera | Por qué | Dónde se retoma |
|-------|---------|-----------------|
| Autorización de salida autónoma | Necesita etapa y edad del alumno (H2) | Entrega posterior a `1.15` (`OPEN-FAM-UNIT-31`) |
| Alerta de alumno no recogido al cierre y su escalado | Necesita saber quién está hoy en el centro (`1.13`), un planificador desplegado (issue #453) y notificaciones (`1.19`) | `OPEN-FAM-UNIT-32` |
| Aviso automático al tutor principal | No hay motor de notificaciones | `1.19` (`OPEN-FAM-UNIT-33`) |
| Alta de terceros y autorizaciones puntuales por el propio tutor desde el portal | Superficie de ataque nueva (una familia introduce datos de terceros y su foto) sin diseño de verificación; las pantallas del tutor son `1.22` | `OPEN-FAM-UNIT-29` |
| Detección automática de «fuera del horario habitual» | Necesita el horario del alumno (grupo, `1.15`) | Tras `1.15`; en `1.14b` lo marca el personal |
| Restricciones de cada servicio (parada, turno de comedor) | Son de cada consumidor, sobre la lista (`ADR-032`) | `TRAN`, `COMED`, `EXTRA`, `ACOG`, `INF` |
| Funcionamiento sin conexión | `REQ-PRL-004` no lo pide (`REQ-TRAN-006` sí, para transporte); guardar fotos de terceros en un dispositivo es una fuga | `OPEN-FAM-UNIT-41` |
| Reconocimiento facial o cualquier tratamiento automatizado de la fotografía | No se pide; convertiría la foto en dato biométrico (art. 9 RGPD) | Prohibido (`RN-FAM-UNIT-83`) |

### 21.4 Conceptos

- **Persona de recogida**: una `Person` de `Core` que figura o puede figurar en la lista de algún alumno: un tutor (faceta `guardian`) o un **tercero** (persona sin cuenta, o con cuenta pero sin vínculo con ese alumno).
- **Fotografía de recogida**: una por persona, de uso exclusivo para verificar la identidad en la entrega (limitación de finalidad). No es la foto de perfil de nadie ni se muestra fuera de los contextos de recogida.
- **Autorización de tercero**: alumno × persona, con relación (`abuelo`, `personal_apoyo`, `otra_familia`, `otro` — los ejemplos del requisito más `otro`, `OPEN-FAM-UNIT-07` como precedente), tipo `permanente` o `puntual`, vigencia, tutor que autoriza, versión del texto aceptado, canal y estado.
- **Autorización puntual**: válida **solo** en una fecha civil del centro (zona horaria del tenant, `§16.3` regla 8) y con un motivo; caduca sola al acabar el día, sin tarea programada.
- **Lista maestra** de un alumno en un instante: conjunto **calculado** (no almacenado, como el estado de imagen de `ADR-066 §5.2`) de entradas `{persona, base}` con base `tutor` (vínculo activo), `tercero` o `puntual`, del que se excluye a toda persona con acceso revocado al alumno.
- **Salida** (`prl`): hecho inmutable de que un alumno dejó el centro, con quién, cuándo, quién lo entregó y cómo se verificó. **Movimiento fuera de horario**: entrada o salida marcada como tal por el personal, con motivo.
- **Alerta de entrega** (`prl`): incidente abierto cuando se presenta alguien que no figura, con su resolución.

### 21.5 Flujos

**21.5.1 Alta de un tercero autorizado (canal presencial, secretaría).** (1) Secretaría recibe el papel firmado por el tutor principal. (2) Busca la persona por documento entre las de recogida; si no existe, la crea con nombre, documento y teléfono (`PersonRegistrar`, D2). (3) `POST /pickup-authorizations` con alumno, persona, relación, tipo `permanente`, vigencia opcional, `authorized_by` = el tutor principal, versión del texto `autorizacion_recogida` que firmó, canal `presencial`; el servidor valida (§21.6) y la autorización se crea, **pero no es vigente** hasta que la persona tenga fotografía (`RN-FAM-UNIT-84`, `ineffective_reason = sin_foto`). (4) Sube la fotografía de la persona (que desde el paso 3 ya es alcanzable por `/pickup-persons`, `api.md §8.2`): la autorización pasa a figurar en la lista en la petición siguiente. **Orden definitivo persona → autorización → fotografía** (`OPEN-FAM-UNIT-48`, resuelta por el usuario el 2026-11-02; antes la fotografía iba en el paso 3 y la autorización en el 4).

**21.5.2 Autorización puntual.** Igual, con tipo `puntual`, una fecha y un motivo. Desde `1.14b`, por secretaría (en papel o por correo, canal `presencial`; o por llamada con devolución de llamada, canal `telefono`, `OPEN-FAM-UNIT-35`); por el portal, en `1.22`.

**21.5.3 Retirada.** `POST /pickup-authorizations/{id}/withdrawal`: efecto en la petición siguiente en todos los consumidores (`REQ-FAM-UNIT-005`: «revocación con efecto inmediato»). No se borra (historial).

**21.5.4 Revocación judicial (ya existe, `§4.4`).** Revocar el vínculo (P, A) excluye a P de la lista de A **por cualquier base**, también como tercero o puntual, en la petición siguiente; levantar la revocación lo devuelve si alguna base sigue vigente.

**21.5.5 Entrega en la puerta (`prl`).** **Trasladado a `docs/modulos/REQ-PRL/funcional.md (flujo 21.5.5)`** (módulo `prl`, `ADR-068 §5.1`), sin cambios de contenido. Esta referencia sustituye al texto original.

**21.5.6 Movimiento fuera de horario (`prl`).** **Trasladado a `docs/modulos/REQ-PRL/funcional.md (flujo 21.5.6)`** (módulo `prl`, `ADR-068 §5.1`), sin cambios de contenido. Esta referencia sustituye al texto original.

### 21.6 Reglas de negocio: lista maestra (`fam_unit`)

| ID | Regla |
|----|-------|
| `RN-FAM-UNIT-78` | **Fuente única** (`ADR-032`): la lista de un alumno solo la calcula `fam_unit`. Ningún otro módulo guarda personas autorizadas, copias de la lista, ni el estado de una autorización como base para entregar a un menor. |
| `RN-FAM-UNIT-79` | **Composición**: en el instante T, la lista del alumno A contiene (a) la persona de cada tutor con vínculo **vivo y `activo`** con A (`OPEN-FAM-UNIT-26`: cualquier tipo de relación, recomendación A), (b) cada persona con autorización de tercero `permanente` **vigente** en T, y (c) cada persona con autorización `puntual` cuya fecha es la fecha civil de T en la zona horaria del centro. Una persona aparece **una vez**, con todas sus bases. |
| `RN-FAM-UNIT-80` | **Exclusión por revocación, misma regla que `isAccessRevoked()`** (`ADR-032`, issue #473): se excluye de la lista de A a toda persona P para la que exista un vínculo **vivo** con estado `revocado` entre P y A, **sea cual sea la base** por la que P aparecería (tutor, tercero o puntual). El predicado es literalmente el de `FamilyMembership::isAccessRevoked(P, A)` (vínculos vivos; un revocado no se puede dar de baja, `RN-FAM-UNIT-39`) y se evalúa **en la misma consulta** que compone la lista, no en una segunda llamada. Un test comprueba la equivalencia para cada persona (`CA-FAM-UNIT-112`). Como `isAccessRevoked()` (`§15`, D-3), la exclusión no depende de que el módulo esté contratado. «El sistema lo impide, no lo advierte». |
| `RN-FAM-UNIT-81` | **Sin caché**: la lista y `isAuthorized` se calculan en cada consulta; como mucho se memoizan dentro de una petición (`RN-FAM-UNIT-34`). Retirar una autorización, revocar o levantar una revocación surten efecto en la petición siguiente. |
| `RN-FAM-UNIT-82` | **Vigencia de una autorización de tercero `permanente`**: vigente en T si no está retirada ni dada de baja, `valid_from ≤ fecha(T)` y (`valid_until` nulo o `fecha(T) ≤ valid_until`), y cumple `RN-FAM-UNIT-84` (fotografía) y `RN-FAM-UNIT-85` (texto aceptado). Sin renovación por curso (`OPEN-FAM-UNIT-46`). **Puntual**: una sola fecha, motivo obligatorio, caduca sola. |
| `RN-FAM-UNIT-83` | **Fotografía**: una por persona; JPEG, PNG o WebP por **tipo real** (nunca por extensión ni por `Content-Type`); tamaño máximo y dimensiones máximas configurables [DERIVADA: 5 MB y 1024 px por defecto]; se **reprocesa** en el servidor eliminando todos los metadatos antes de guardarla; clave de objeto con prefijo del tenant y nombre ULID (nunca el nombre de la persona); *bucket* privado; solo se entrega por URL firmada de caducidad corta [DERIVADA: 5 minutos por defecto] tras comprobar permiso, generada en cada respuesta y nunca cacheada. **Prohibido** cualquier tratamiento automatizado de la imagen (reconocimiento facial, comparación automática): la verificación la hace una persona. Sustituir la foto deja la anterior huérfana y se purga (§21.10). |
| `RN-FAM-UNIT-84` | **Fotografía obligatoria para terceros** (`OPEN-FAM-UNIT-28`, aprobada 2026-10-29): una autorización de tercero (permanente o puntual) sin fotografía de su persona **no es vigente**. Un **tutor** sin fotografía sí figura, marcado `has_photo = false`, para que la puerta exija el documento. |
| `RN-FAM-UNIT-85` | **Autorización del tutor principal** (`REQ-FAM-UNIT-005`): toda autorización de tercero indica el tutor que autoriza, que debe ser el **tutor principal** de la unidad del alumno **y** tener vínculo vivo `activo` con representación legal sobre ese alumno [DERIVADA: el principal podría no tener vínculo con ese alumno concreto]; si no se cumple ⇒ `422 fam_unit.pickup.principal_required`. Se registra fecha y hora, canal (`presencial` o `telefono` en `1.14b`; `telefono` solo en autorizaciones `puntual`, `OPEN-FAM-UNIT-35`), usuario que la registra y **versión publicada** del texto `autorizacion_recogida` (o la `retirada` que firmó la familia por `presencial`, criterio de `RN-FAM-UNIT-69`); sin texto publicado del tipo ⇒ `422 fam_unit.pickup.text_not_published` y no se escribe nada (fallo en cerrado, precedente `RN-FAM-UNIT-68`). Alumno sin unidad o unidad sin principal ⇒ el mismo `422 principal_required`: nadie puede autorizar terceros hasta que el centro designe principal. |
| `RN-FAM-UNIT-86` | **No elegibles como tercero**: la persona de un usuario cuyo vínculo con ese alumno está revocado, o la persona del propio alumno. La creación responde `422 fam_unit.pickup.person_not_eligible` con **el mismo cuerpo** en ambos casos (no revela una resolución judicial). Aunque se colara (p. ej. revocación posterior), `RN-FAM-UNIT-80` la excluye al calcular. |
| `RN-FAM-UNIT-87` | **Retirada** (`OPEN-FAM-UNIT-30`, aprobada 2026-10-29): puede retirar una autorización de tercero el personal con permiso y, desde `1.22`, cualquier tutor con vínculo activo y representación legal sobre el alumno (retirar es fallo en cerrado). La retirada es inmediata, no se deshace (se crea otra) y no borra la fila. |
| `RN-FAM-UNIT-88` | **Una autorización viva por (alumno, persona, tipo permanente)**; las puntuales pueden coexistir por fechas distintas, una por (alumno, persona, fecha). |
| `RN-FAM-UNIT-89` | **Personas de `Core`**: `fam_unit` nunca escribe en `people` salvo por `PersonRegistrar` (D2), que crea o reutiliza la persona viva con el mismo documento **sin modificar sus datos**; un dato distinto del registrado no se sobrescribe y se informa al personal para que lo corrija: si la persona **no tiene usuario**, con `PersonRegistrar::correctUnaccounted` (auditado por `Core`, con `autorizado_recogida.actualizar`, `OPEN-068-07`); si tiene usuario, por `/users` de `Core` con su permiso. Por el canal de familias (`1.22`) la coincidencia de documento no se revela nunca (`OPEN-FAM-UNIT-29`). |
| `RN-FAM-UNIT-90` | **Documento a la vista**: la API devuelve el número de documento **enmascarado** (últimos 4 caracteres) en toda lectura de la lista; el número completo solo en la lectura de una persona concreta por el personal con permiso de gestión (`OPEN-FAM-UNIT-38`). Nunca se copia a `audit_logs` (`ADR-035`). |
| `RN-FAM-UNIT-91` | **Ámbito `unidad_familiar`** (lectura del tutor, API desde `1.14b`, pantalla en `1.22`): ve la lista de los alumnos que alcanza por vínculo activo (`§3.6`), sin documento de terceros y sin bases de otros tutores revocados; un tutor revocado no alcanza al alumno ⇒ `404` (`RN-FAM-UNIT-36`). Ver fotografías de terceros por la familia: `OPEN-FAM-UNIT-43`. |
| `RN-FAM-UNIT-92` | **Auditoría** (`INV-003`): alta, retirada y cambio de vigencia de cada autorización, y alta y sustitución de cada fotografía, con política `Selective` (sin nombre, documento, teléfono, motivo libre ni clave de objeto en `changes`). **Auditoría de lectura** (D4): cada lectura de la lista de un alumno que devuelva fotografía o documento escribe un `read` sin valores. **Enmienda (decisión del usuario del 2026-11-02)**: también escriben un `read` sobre la persona, sin valores (`ADR-035`), `GET /pickup-persons` cuando hay coincidencia (devuelve el documento completo) y `GET /pickup-persons/{person}`; y la búsqueda por documento y el alta de personas de recogida (incluida la reutilización) tienen **cada una su cubo de frecuencia propio** por centro y usuario (60 por hora [DERIVADA], `429` con `Retry-After`), porque sin freno permitirían sondear documentos de personas del centro. |
| `RN-FAM-UNIT-93` | **Límite de lectura** [DERIVADA, patrón `RN-FAM-UNIT-66`]: las lecturas de lista con fotografía tienen un cubo por centro y usuario (300 por hora por defecto, configurable); superado, `429` con `Retry-After`. Frena la descarga masiva de fotos de terceros por una cuenta comprometida. |

### 21.7 Reglas de negocio: proceso de puerta (`prl`)

> **Trasladado a `docs/modulos/REQ-PRL/funcional.md (RN-PRL-01 a RN-PRL-11)`** (módulo `prl`, `ADR-068 §5.1`), sin cambios de contenido. Esta referencia sustituye al texto original.

### 21.8 Interfaz pública para consumidores: `AuthorizedPickupList` (`FamUnit\Domain`)

| Consulta | Devuelve | Notas |
|----------|----------|-------|
| `isAuthorized(persona, alumno)` | Booleano | Una consulta. Sin auditoría de lectura (no devuelve datos personales). Falso si cualquiera de los dos no existe, es de otro centro o está excluido |
| `entriesFor(alumno, finalidad)` | Entradas `{person_id, display_name, bases[], relationship, valid_until, has_photo, photo_url_firmada, contact_phone, document_masked}` | **Auditada** (`read`, D4) y con límite (`RN-FAM-UNIT-93`). La URL firmada la genera `fam_unit`; el consumidor no ve la clave del objeto |
| `authorizedAmong(alumno, personas)` | Ids de las personas que figuran | Para consumidores que restringen sobre la lista (elegir quién recoge en una parada); una consulta |
| `grantFor(persona, alumno)` (añadida en `1.14b-b`, `REQ-PRL/funcional.md` `DP-1`, **aprobada por el usuario el 2026-11-02**) | `PickupGrant {person_id, bases[] (con el id interno de la referencia), has_photo}` o `null` | Cómo figura **una** persona en la lista del alumno ahora, sin datos personales y sin auditoría de lectura (`grantFor !== null` ⇔ `isAuthorized`). Para que `prl` guarde la base y la referencia de evidencia de una salida y exija documento al tutor sin fotografía sin pedir la lista entera |
| `studentsMatching(term, limit)` (añadida por `ADR-068 §5.5`) | `{student_person_id, student_public_id, display_name, family_unit_code}` | Para `GET /door/students`. `fam_unit` acota el universo de alumnos y llama a `PersonDirectory::searchByNameAmong()`. Universo antes de `1.15` (`OPEN-068-06`, aprobada 2026-10-29): toda persona con pertenencia viva a una unidad familiar **o** con algún vínculo vivo (activo o revocado) como alumno; desde `1.14c-a`, de esas, solo las que tienen **faceta de alumno viva**, matriculadas o no (`ADR-092`, que sustituye «con `1.15`, alumnado matriculado»). Sin auditoría de lectura (no devuelve foto ni documento) |
| `autonomousExitFor(alumno)` (`1.14c-a`) | `AutonomousExitGrant` (la autorización que lo respalda) o `null` | Si el alumno puede salir **solo** ahora (`REQ-PRL/funcional.md RN-PRL-24`); no dice por qué no. Sin auditoría de lectura ni cupo |
| `autonomousExitForLocked(alumno)` (`1.14c-a`) | Igual | Mismo predicado con `FOR SHARE` previo, dentro de una transacción (`RN-PRL-28`) |
| `autonomousExitPublicIds(ids)` (`1.14c-a`) | Mapa id interno → `public_id` | Autorizaciones que respaldan salidas ya registradas, también retiradas (evidencia) |

**Instante** (`OPEN-068-08`, aprobada 2026-10-29): las consultas **no reciben el instante**; siempre es el del servidor, para que ningún consumidor «planifique» consultando una fecha futura (punto 2 del contrato). Los tests fijan el reloj. Esto sustituye la firma con `instante` de la propuesta original.

**Contrato** (vinculante para `prl`, `TRAN`, `COMED`, `EXTRA`, `ACOG` e `INF`; se copia en su especificación):

1. Personas y alumnos por **id interno de persona**; el centro es el del contexto, nunca un parámetro.
2. **Consulta en el momento de entregar**, no al planificar. Una restricción del servicio («recoge en la parada 4 solo la abuela») se guarda en el consumidor y **se interseca** con la lista en el momento de la entrega: si la persona deja de figurar, la restricción no la mantiene (`ADR-032`: restringir, nunca ampliar).
3. **Prohibido** guardar la lista, una copia de una autorización o su estado como base para entregar, y esperar un evento para retirar a alguien.
4. Fallo en cerrado: alumno o persona desconocidos, de otro centro o módulo `fam_unit` no contratado ⇒ no autorizado.
5. Sin efectos salvo la auditoría de lectura de `entriesFor`. No emite eventos (`ADR-048`; `GuardianLinkRevoked` no hace falta: la consulta en origen lo cubre).
6. Ningún módulo (tampoco `REQ-AUT`) ofrece plantillas, tipos o respuestas de «autorización de recogida» (H8).

### 21.9 Casos límite

| Caso | Comportamiento |
|------|----------------|
| Padre revocado sobre A1 que es tercero autorizado de A1 por decisión de la madre principal | Excluido de A1 (`RN-FAM-UNIT-80`); la creación ya se rechazaba (`RN-FAM-UNIT-86`) |
| Padre revocado sobre A1 y con vínculo activo con A2 | Figura en la lista de A2, no en la de A1 (revocación por alumno) |
| Revocación entre que el conserje abre la lista y registra la salida | `422` sin escribir (`RN-PRL-02`) |
| Autorización puntual para hoy registrada a las 23:30 hora del centro | Vigente hasta las 23:59:59 del mismo día civil del centro; al día siguiente no figura sin ninguna tarea |
| Unidad sin tutor principal (p. ej. tras `RN-FAM-UNIT-38`) | No se pueden crear terceros (`RN-FAM-UNIT-85`); los existentes siguen vigentes (fueron autorizados válidamente) |
| El tutor principal deja de serlo | Las autorizaciones que dio siguen vigentes [DERIVADA]; las retira quien tenga capacidad (`RN-FAM-UNIT-87`) |
| Tutor cuyo usuario se dio de baja en `Core` | Sigue en la lista mientras el vínculo esté activo: recoger no depende de tener cuenta (`RN-FAM-UNIT-13`) |
| Persona de tercero borrada en `Core` | Deja de figurar (persona no viva). Hoy **no existe camino para borrar una persona sin usuario** (`ADR-068`, hecho 3): `correctUnaccounted` corrige datos, no suprime; el caso solo se da por la supresión de `1.23b` (`OPEN-068-07`) |
| Dato de un tercero registrado mal (teléfono, apellido) | Se corrige con `PersonRegistrar::correctUnaccounted` por personal con `autorizado_recogida.actualizar`; solo si la persona **no tiene usuario** (`RN-FAM-UNIT-89`) |
| Alumno que deja el centro (pertenencia dada de baja) | Su lista se sigue calculando por vínculos; desde `1.14c-a` la puerta solo atiende a personas con faceta de alumno viva, sin exigir matrícula (`ADR-092`, `OPEN-FAM-UNIT-44`) |
| Conserje busca a un tutor revocado por su nombre | No hay búsqueda de personas en la puerta: se busca al **alumno**; el revocado simplemente no figura |
| Dos salidas del mismo alumno el mismo día | Se registran las dos (sale a mediodía y vuelve): no es error. Una salida duplicada por reintento la evita `Idempotency-Key` |
| `fam_unit` descontratado con `prl` contratado | Imposible por `RMOD-006`; si ocurriera, fallo en cerrado (`RN-PRL-11`) |
| Caída de la conexión en la puerta | No hay modo sin conexión (`OPEN-FAM-UNIT-41`): procedimiento de contingencia del centro, sin listados impresos con fotografías |

### 21.10 Datos personales de terceros, retención y RGPD

- **Quiénes**: terceros sin cuenta (abuelos, personal de apoyo, otra familia): nombre, documento, teléfono (en `people`) y fotografía (en `fam_unit`). Son datos **identificativos**, no de categoría especial (la verificación visual por una persona no es tratamiento biométrico; por eso se prohíbe el automatizado, `RN-FAM-UNIT-83`). No contienen datos judiciales: la revocación es un código de `fam_unit` y aquí solo produce una exclusión, sin motivo visible (`RN-FAM-UNIT-36`, `RN-PRL-02`).
- **Base legal e información al interesado** (art. 6 y 14 RGPD): los datos los aporta el tutor, no el tercero. Quién informa al tercero, con qué texto y si hace falta su consentimiento para la fotografía es una **cuestión jurídica** que no se decide aquí (`OPEN-FAM-UNIT-36`). Propuesta: el texto `autorizacion_recogida` incluye la declaración del tutor de haber informado al tercero, y el centro dispone de una cláusula informativa. **Condición previa a datos reales.**
- **Minimización**: sin copia del documento (`OPEN-FAM-UNIT-27`); documento enmascarado en las lecturas (`RN-FAM-UNIT-90`); fotografía sin metadatos y de finalidad única; nada de datos de terceros en URL, asuntos de correo, logs ni trazas.
- **Retención** (catálogo de `1.23b`, sin plazos inventados): la fotografía de un **tercero** se purga del *bucket* cuando no tiene ninguna autorización vigente ni futura, tras un plazo de gracia (`OPEN-FAM-UNIT-37`); la de un tutor, al darse de baja su faceta. Autorizaciones, salidas y alertas son **evidencia** («ante un incidente con un menor, el registro es la prueba») y se conservan con la retención que fije el catálogo; una supresión solicitada por el tercero retira la autorización y la foto, y **anonimiza** su identidad en `people` solo cuando venza la obligación de conservar los registros que la referencian (`ADR-004`).
- **Restauración de copias** (`REQ-BKP`, `1.26`): restaurar a un punto anterior a una retirada o a una revocación devolvería a alguien a la lista: se suma a `OPEN-FAM-UNIT-21` (reaplicación tras restaurar).
- **Encargados de tratamiento**: ninguno nuevo (almacenamiento S3 ya contemplado).

### 21.11 Interacción con otros pasos

- **`1.15` (`ALUM`)**: el alumno sigue siendo su persona (`OPEN-FAM-UNIT-01`); cuando exista `students.public_id`, la API **añade** el campo (`ADR-038 §7`). `1.15` habilita: búsqueda por grupo en la puerta, acotar la lista a alumnado matriculado, la etapa y la edad para la salida autónoma.
- **`1.13` (asistencia)**: necesaria para la alerta de no recogido (quién está hoy).
- **`1.19` (`COM`)**: aviso al tutor principal y escalado; entonces `prl` emitirá un evento de dominio con consumidor (`ADR-048`).
- **`1.22` (portal)**: alta de terceros y puntuales por el tutor, retirada por la familia y visibilidad de la lista; con el diseño de verificación de `OPEN-FAM-UNIT-29`.
- **`1.23b`** (purga y retención): incluye las tablas nuevas (§8 de `datos.md`) y los objetos del *bucket*.
- **`1.15b` (`REQ-SEED`)**: terceros ficticios con documentos de dígito de control inválido y **fotografías que no sean de personas reales** (`REQ-SEED-005`): siluetas o imágenes generadas sin rostro real.

### 21.12 Entregas [DERIVADA] (`OPEN-FAM-UNIT-44`, partición **aprobada** el 2026-10-29)

| Entrega | Contenido |
|---------|-----------|
| `1.14b-a` | Ampliaciones aprobadas por ADR-068 (`App\Support\Files`, `PersonRegistrar` con `correctUnaccounted`, `PersonDirectory` con `searchByNameAmong`, `findByDocument` y `contactDetailsByIds`, `AuditRecorder::recordRead`; extensiones `gd` y `exif`; `L1`, `L2`, `L5`, `L7`, `L8`, `L9`, `L10`); en `fam_unit`: fotografías, autorizaciones de tercero y puntuales, `kind` `autorizacion_recogida`, lista calculada, `AuthorizedPickupList`, *endpoints* de §8.1-§8.3 de `api.md` |
| `1.14b-b` | Módulo `prl`: búsqueda y lista de puerta, salidas, movimientos fuera de horario, alertas (*endpoints* de §8.4 de `api.md`) |
| `1.14b-c1` | Pantallas de `fam-unit`: sección «Personas autorizadas» en la ficha de familia, con E2E real `CA-FAM-UNIT-142` (partición aprobada el 2026-11-02, `OPEN-FAM-UNIT-61` A; detalle en §23.10) |
| `1.14b-c2` | Pantallas de `prl`: pantalla de conserjería, con E2E real `CA-PRL-012` y `-013` (§23.10) |
| `1.14b-d` (partida; `1.14b` cerrado el 2026-12-05 con `-d1`) | Salida autónoma → paso propio `1.14c` (`1.15` ya completa); avisos automáticos → `1.19a`; alerta de no recogido con escalado → `1.13` y #453 |

### 21.13 Preguntas abiertas

#### 21.13.1 Bloqueantes (todas **resueltas el 2026-10-29**, con la recomendación)

| ID | Pregunta | Opciones | Recomendación | Bloquea |
|----|----------|----------|---------------|---------|
| `OPEN-068-01` | Dónde vive el proceso de puerta (D1) | A `fam_unit`; B módulo `prl`; C módulo de control de acceso | **B** · **resuelta 2026-10-29** | `1.14b-b` y la carpeta de documentación |
| `OPEN-068-02` | Identidad de terceros y ampliaciones de `Core\Domain` (D2) | A `people` + `PersonRegistrar` + búsqueda; B tabla propia en `fam_unit` | **A** · **resuelta 2026-10-29** | `1.14b-a` |
| `OPEN-068-03` | Primitiva de ficheros (D3) | A `App\Support\Files`; B interfaz en `Core\Domain`; C duplicar en `fam_unit` | **A** · **resuelta 2026-10-29** | Fotografías |
| `OPEN-068-04` | Auditoría de lectura no especial (D4) | A una fila `read` por consulta de lista, escrita en la interfaz; B por foto; C esperar al ADR de custodia | **A**, compatible con el futuro mecanismo especial · **resuelta 2026-10-29** | Lecturas con foto |
| `OPEN-FAM-UNIT-27` | «Documento identificativo»: ¿número o copia? | A tipo y número en `people` (ya existe); B además imagen del documento | **A** · **resuelta 2026-10-29** (minimización; la copia de un DNI de un tercero es una fuga grave y no la pide la verificación en puerta) | Modelo de datos |
| `OPEN-FAM-UNIT-28` | ¿Es obligatoria la fotografía? | A obligatoria para terceros, opcional para tutores con aviso; B obligatoria para todos; C opcional | **A** · **resuelta 2026-10-29**: B dejaría a las familias sin poder recoger el primer día; C vacía de sentido el requisito para los terceros | Vigencia (`RN-FAM-UNIT-84`) |
| `OPEN-FAM-UNIT-29` | Canal de alta de terceros en `1.14b` | A solo presencial por secretaría; B también API del tutor principal ya | **A** · **resuelta 2026-10-29**; el canal familia se diseña con `1.22`, con verificación del centro cuando el documento coincide con una persona existente, sin revelarlo | Alcance de `1.14b-a` |
| `OPEN-FAM-UNIT-36` | Base legal, deber de información al tercero (art. 14) y consentimiento para su fotografía | Jurídica | **Resuelta para la implementación (2026-10-29)** con la recomendación: validar con el DPO o la asesoría del centro piloto; el texto `autorizacion_recogida` recoge la declaración del tutor. La validación jurídica sigue siendo **condición previa a datos reales** (no a la implementación con datos de `REQ-SEED`) | Datos reales |
| `OPEN-068-05` | ¿Se amplía `PersonDirectory` con `findByDocument()` y `contactDetailsByIds()` (`ADR-068 §5.2`, `L5`)? | Sí / alternativa: que `fam_unit` lea `people` (contra `INV-007`) | **Sí** · **resuelta 2026-10-29**. `GET /pickup-persons?document_type=&document_number=` ya no depende de nada pendiente | `1.14b-a` |
| `OPEN-068-06` | ¿Qué alumnos busca la puerta (`studentsMatching`) antes de `1.15`? | Todos los de la unidad familiar / solo con vínculo / matriculados | Persona con pertenencia viva a una unidad familiar **o** con algún vínculo vivo (activo o revocado) como alumno; con `1.15`, matriculados (sustituido por `ADR-092`: faceta de alumno viva) · **resuelta 2026-10-29** | `1.14b-b` |
| `OPEN-068-07` | ¿Cómo se corrigen y suprimen los datos de una persona sin cuenta (`ADR-068`, hecho 3)? | Método de `PersonRegistrar` / endpoint en `Core` / diferir | `PersonRegistrar::correctUnaccounted(personId, datos)`, solo sobre personas **sin usuario**, auditado por `Core`, invocado por `fam_unit` con `autorizado_recogida.actualizar` por `PATCH /pickup-persons/{person}` (*endpoint* confirmado por el usuario el 2026-10-29, `api.md §8.2`); la supresión se resuelve con la retención de `1.23b` · **resuelta 2026-10-29** | `1.14b-a` (condición previa a datos reales) |
| `OPEN-068-08` | ¿`AuthorizedPickupList` recibe el instante como parámetro? | Parámetro / siempre el del servidor | **El del servidor** · **resuelta 2026-10-29** (§21.8) | `1.14b-a` |

#### 21.13.2 No bloqueantes (con recomendación aplicable; `-26`, `-30`, `-34`, `-35` y `-44` aprobadas el 2026-10-29; `-31` a `-33`, `-37` a `-43`, `-46` y `-47` **siguen abiertas** con su recomendación; `-45` pendiente para transporte)

| ID | Pregunta | Recomendación |
|----|----------|---------------|
| `OPEN-FAM-UNIT-26` | ¿Qué tutores figuran por defecto? A todo vínculo activo; B solo con representación legal | **A** · **resuelta 2026-10-29** (literal: «tutores de la unidad familiar»); quien no deba recoger no debe tener vínculo, o se revoca si hay resolución |
| `OPEN-FAM-UNIT-30` | ¿Quién retira un tercero? | Personal con permiso y, desde `1.22`, cualquier tutor con vínculo activo y representación legal (retirar es fallo en cerrado) · **resuelta 2026-10-29** |
| `OPEN-FAM-UNIT-31` | Salida autónoma: entrega, quién autoriza y retira, edad por etapa | Diferir a `1.14b-d` tras `1.15`; autoriza un representante legal con vínculo activo, retira cualquiera; edad mínima por etapa en la configuración del módulo; primer ciclo de Infantil sin excepción. Validación jurídica. **RESUELTA A por el usuario el 2026-12-08** (especificación del paso `1.14c` APROBADA en `docs/modulos/REQ-PRL/funcional.md`, «Paso `1.14c`», `RN-PRL-21` a `-25`); la validación jurídica sigue siendo condición previa a datos reales |
| `OPEN-FAM-UNIT-32` | Alerta de no recogido al cierre y escalado | Diferir (necesita `1.13`, planificador #453 y `1.19`); no se construye configuración sin consumidor (`ADR-048`) |
| `OPEN-FAM-UNIT-33` | Aviso al tutor principal | Hasta `1.19`, teléfono a la vista en la alerta y registro manual de la llamada; después, evento de `prl` consumido por `COM` |
| `OPEN-FAM-UNIT-34` | ¿La puerta distingue «no figura» de «excluido por resolución judicial»? | **Criterio aprobado 2026-10-29 (`ADR-068`); aprobada por el usuario el 2026-10-29 (confirmación explícita posterior).** **No**: misma respuesta y mismo protocolo (no entregar, avisar); quien tiene `revocacion_tutor.leer` (dirección) lo ve en la escalada. Evita revelar un dato judicial a conserjería; contrapartida aceptada: el conserje no sabe que la persona es especialmente peligrosa salvo que el centro lo comunique fuera del sistema |
| `OPEN-FAM-UNIT-35` | Recogida no prevista autorizada por teléfono | **Criterio aprobado 2026-10-29 (`ADR-068`); aprobada por el usuario el 2026-10-29 (confirmación explícita posterior); el canal `telefono` entra ya en `1.14b-a` (aprobado el 2026-10-30).** Solo mediante autorización puntual registrada por personal con `autorizado_recogida.crear` (no conserjería por defecto), canal `telefono`, con devolución de llamada al teléfono del principal registrado en `Core`; el `CHECK` de canal es `('presencial','telefono')` desde el alta de la tabla (`datos.md §8.2`, `RN-FAM-UNIT-85`, `CA-FAM-UNIT-131`). Validación jurídica |
| `OPEN-FAM-UNIT-37` | Retención de fotografías y registros | Foto de tercero: purga tras 30 días sin autorización vigente ni futura [propuesta, a ratificar en `1.23b`]; registros: catálogo de `1.23b` |
| `OPEN-FAM-UNIT-38` | Documento completo o enmascarado | Enmascarado en toda lista; completo solo en la ficha de la persona para gestión |
| `OPEN-FAM-UNIT-39` | ¿`academic_year_id` en movimientos y alertas? | **No**: son hechos fechados; con `academic_year_id`, cerrar un curso sin abrir el siguiente bloquearía registrar salidas en verano (aula matinal, días no lectivos). La consulta histórica es por fecha |
| `OPEN-FAM-UNIT-40` | Protocolo de actuación ante persona no autorizada | Texto del centro traducible (`ADR-062`) en la configuración del módulo `prl` (`modulo.actualizar`, `ADR-045`); sin texto, un protocolo mínimo fijo del producto en los cuatro idiomas («no entregar, retener al alumno, avisar a dirección y al tutor principal») |
| `OPEN-FAM-UNIT-41` | Sin conexión | No en `1.14b`; procedimiento de contingencia en `RUNBOOK.md`, sin listados con fotos |
| `OPEN-FAM-UNIT-42` | Docentes que entregan en la puerta del aula | Sin siembra por defecto; el centro concede `entrega_menor.*` a un rol propio |
| `OPEN-FAM-UNIT-43` | ¿La familia ve la foto de los terceros? | Ve nombre, relación y vigencia; la foto solo si es de un tercero que ella misma autorizó (`1.22`) |
| `OPEN-FAM-UNIT-44` | Partición y acotar la lista a alumnado matriculado | **Aprobada 2026-10-29** la partición de §21.12; el acotado se hizo en `1.14c-a`, a faceta de alumno viva en vez de matriculado (`ADR-092`) |
| `OPEN-FAM-UNIT-45` | Contradicción `REQ-TRAN-005` (bajada sola propia) frente a `ADR-032` (H7) | **Pendiente para transporte.** Que la salida/bajada autónoma sea dato de la lista maestra y `TRAN` solo la restrinja por parada. Decidir antes de especificar `TRAN`; no afecta a `1.14b`. Si se aprueba, hará falta un ADR que sustituya ese punto de `ADR-032` (`ADR-068 §10`) |
| `OPEN-FAM-UNIT-46` | ¿Caducan los terceros por curso? | No renovar por curso (como `OPEN-FAM-UNIT-19`); `valid_until` opcional |
| `OPEN-FAM-UNIT-47` | Almacenamiento caído en la puerta: ¿se puede entregar sin ver la foto? | Sí a quien figura, exigiendo método `documento` (la foto existe pero no se puede mostrar); no se bloquea la salida de todo el alumnado por una caída técnica (`operacion.md §12.2`) |
| `OPEN-FAM-UNIT-48` | Contradicción entre §21.5.1 (la fotografía se sube **antes** de la autorización) y `api.md §8.2` (una persona solo es alcanzable por `/pickup-persons` si es tutor o figura en una autorización viva): ¿qué orden y qué regla de alcance? | **Resuelta 2026-11-02 (decisión del usuario)**: orden **persona → autorización → fotografía**; se mantiene la regla de alcance de `api.md §8.2` y §21.5.1 se corrige para coincidir. La autorización no es vigente hasta tener fotografía (`sin_foto`) |
| `OPEN-FAM-UNIT-49` | **Abierta** (security-reviewer B1). Con ámbito `unidad_familiar`, la lista devuelve `contact_phone` de **todas** las personas, incluido el de otros tutores y el de los terceros: `RN-FAM-UNIT-91` solo oculta el documento | Recomendación: la familia ve el teléfono **solo del propio tutor autenticado**, y no el de otros tutores ni el de terceros (dato de un tercero que la familia no aportó), salvo decisión expresa del usuario; cambia solo `PickupListReader` (parámetro `restricted`) |
| `OPEN-FAM-UNIT-50` | **Abierta** (security-reviewer B2). `AuditRecorder::recordRead()` en modo plataforma con propósito de backoffice **retorna sin escribir fila** (como `record()`), de modo que una lectura de la lista hecha desde el backoffice no deja `read` en `audit_logs`; su rastro sería `admin_action_logs`, que hoy no registra lecturas | Recomendación: en modo plataforma, `recordRead()` lanza (fallo en cerrado) hasta que `REQ-BO` defina el rastro de lecturas de datos de un centro en `admin_action_logs` (`ADR-046`); no hay hoy ningún acceso del backoffice a la lista, así que no cambia comportamiento observable |
| `OPEN-FAM-UNIT-51` | **Cerrada en `1.14b-d1` T2 (2026-11-04)**: `AuthorizedPickupList::grantForLocked` y `PersonDirectory::lockLiveByPublicIds` bloquean con `FOR SHARE` antes de decidir; `PickupAlertService::raise()` comprueba al alumno dentro de la transacción (`REQ-PRL/funcional.md` «Implementación del tramo T2»). Texto original: **Abierta** (`1.14b-b`, `REQ-PRL/funcional.md DP-9`). **Riesgo residual TOCTOU**: `prl` recomprueba la lista dentro de la transacción de escritura pero no bloquea filas de `fam_unit` (`INV-007`); una retirada o revocación confirmada entre la comprobación y el `INSERT` no se detecta | **Aceptado por el usuario el 2026-11-02 y diferido a `1.14b-d`.** **Misma clase, hallado por Codex en `1.14b-b` (Medio, 2026-11-02):** `PickupAlertService::raise()` (`PickupAlertService.php:50-67`) resuelve y valida al alumno antes de abrir la transacción; si se borra lógicamente entre la lectura y el `INSERT`, se persiste una alerta para un alumno ya borrado (el contrato exige 404). Se trata como parte de este riesgo y se cierra en `1.14b-d` moviendo la comprobación dentro de la transacción, con test de dos conexiones. Recomendación: un método de `AuthorizedPickupList` que compruebe la autorización con bloqueo compartido de las filas implicadas y se invoque dentro de la transacción de `prl`. **Especificación del cierre APROBADA (2026-11-04)** en `docs/modulos/REQ-PRL/funcional.md`, «Entrega `1.14b-d`» (`1.14b-d1`, `RN-PRL-12` a `-16`, `OPEN-PRL-02`), aprobada e implementada |
| `OPEN-FAM-UNIT-52` | **Cerrada en `1.14c-a`** (detectada por security-reviewer B2/B3, `1.14b-b`). Hallazgo original: `GET /door/students/{studentPersonPublicId}/pickup-list` y el `student_person` de `POST /student-movements` y `POST /pickup-alerts` aceptan **cualquier persona viva del centro**, no solo alumnado: es un oráculo de existencia de personas (acotado por el permiso `entrega_menor.*` y el cupo de lectura) | Recomendación: exigir que sea alumno cuando exista `1.15` (`OPEN-FAM-UNIT-44`); hasta entonces se acepta, no se cambia código. Propuesta (2026-11-04): se cierra en `1.14c` (antes `1.14b-d2`; `1.15` ya está completa) (`REQ-PRL/funcional.md`, «Entrega `1.14b-d`», `OPEN-PRL-01`). **Cierre APROBADO por el usuario el 2026-12-08** e implementado en `1.14c-a`: `REQ-PRL/funcional.md`, «Paso `1.14c`», `RN-PRL-30`, `CA-PRL-047`; universo = faceta de alumno viva (`OPEN-PRL-07` A, `ADR-092`) |
| `OPEN-FAM-UNIT-53` | **Parcialmente cerrada: puntos 2 a 4 implementados en `1.14b-d1`; punto 1 abierto** (db-reviewer Bajos 1, 3, 4, `1.14b-b`). (1) `delivered_by` se valida como usuario vivo y activo del centro, **sin comprobar que el usuario lo consienta** ni que tenga `entrega_menor.crear`; (2) `DELETE` sobre `pickup_alerts` no está revocado al rol de la aplicación (solo no hay *endpoint*); (3) una alerta cerrada es modificable por `UPDATE` directo (sin disparador que la congele); (4) `off_schedule = false` con motivo y la corrección entre alumnos distintos solo se validan en aplicación, no en el motor | Recomendación: `REVOKE DELETE` y un disparador de inmutabilidad de la alerta cerrada en una entrega posterior (migración *expand*), y un `CHECK` o disparador para las coherencias del punto 4; sin cambios de código en `1.14b-b`. **Puntos 2 a 4 IMPLEMENTADOS en `1.14b-d1` T1 (2026-11-04); punto 1 pendiente de `OPEN-PRL-03` (quedó en C, no implementado)**. Especificación APROBADA (2026-11-04): puntos 2 a 4 en `1.14b-d1` (`REQ-PRL/funcional.md` `RN-PRL-17` a `-19`, `REQ-PRL/datos.md §8.9`); punto 1 pendiente de `OPEN-PRL-03` |

### 21.14 Criterios de aceptación

**Lista maestra (`fam_unit`, `1.14b-a`)**

- **CA-FAM-UNIT-111** — *Dado* un alumno A con madre M y padre P con vínculo activo, un abuelo T con autorización permanente vigente con foto, y una vecina V con puntual para hoy, *cuando* se pide la lista de A, *entonces* contiene a M y P (base `tutor`), T (`tercero`) y V (`puntual`), una vez cada uno.
- **CA-FAM-UNIT-112** *(issue #473)* — *Dado* el vínculo (P, A) revocado, *cuando* se pide la lista de A y se consulta `isAuthorized(P, A)`, *entonces* P no figura y es `false`; *y* para **toda** persona X de los datos de prueba, `X ∈ lista(A)` implica `isAccessRevoked(X, A) = false` (test de equivalencia que cita `RN-FAM-UNIT-80`).
- **CA-FAM-UNIT-113** — *Dado* P revocado sobre A y una autorización de tercero de P para A creada antes de la revocación, *cuando* se pide la lista, *entonces* P no figura; *y* crear ahora otra autorización de P para A ⇒ `422 person_not_eligible` con el mismo cuerpo que para la persona del propio alumno (`RN-FAM-UNIT-86`).
- **CA-FAM-UNIT-114** — *Dado* P revocado sobre A1 y activo sobre A2, *entonces* figura en la lista de A2 y no en la de A1.
- **CA-FAM-UNIT-115** — *Dado* una revocación, una retirada o un levantamiento en la petición N, *cuando* se consulta en la N+1, *entonces* la lista ya lo refleja, sin caché (`RN-FAM-UNIT-81`).
- **CA-FAM-UNIT-116** — *Dado* una puntual para la fecha D en un centro con zona `Europe/Madrid`, *cuando* se consulta a las 23:59 y a las 00:01 hora del centro, *entonces* figura y deja de figurar, sin ninguna tarea programada (`RN-FAM-UNIT-82`).
- **CA-FAM-UNIT-117** — *Dado* un tercero sin fotografía, *entonces* su autorización no es vigente y no figura; *y* un tutor sin fotografía figura con `has_photo = false` (`RN-FAM-UNIT-84`).
- **CA-FAM-UNIT-118** — *Dado* que el tutor indicado no es el principal de la unidad del alumno, o no tiene vínculo activo con representación legal sobre él, o la unidad no tiene principal, *cuando* se crea una autorización, *entonces* `422 principal_required` y no se escribe nada (`RN-FAM-UNIT-85`).
- **CA-FAM-UNIT-119** — *Dado* que no hay versión publicada de `autorizacion_recogida`, *cuando* se crea una autorización, *entonces* `422 text_not_published`; *y* con texto publicado se registra la versión, el canal, quién la registra, el tutor que autoriza y el instante.
- **CA-FAM-UNIT-120** — *Dado* una autorización vigente, *cuando* se retira, *entonces* deja de figurar en la petición siguiente, la fila se conserva con `withdrawn_at`/`withdrawn_by` y una segunda retirada es `409 invalid_transition` (`RN-FAM-UNIT-87`).
- **CA-FAM-UNIT-121** — *Dado* un PNG con extensión `.jpg`, un SVG, un fichero de 6 MB o un JPEG con EXIF de geolocalización, *cuando* se sube como fotografía, *entonces* los tres primeros se rechazan (`422`/`415`/`413`) sin escribir en el *bucket*, y el cuarto se guarda sin ningún metadato (comprobado leyendo el objeto guardado) bajo una clave con el prefijo del tenant y nombre ULID (`RN-FAM-UNIT-83`).
- **CA-FAM-UNIT-122** — *Dado* una lectura de la lista con fotografía, *entonces* la URL caduca a los N minutos configurados, cambia en cada respuesta, y se escribe **una** fila `read` en `audit_logs` sin nombre, documento, teléfono ni clave de objeto (`RN-FAM-UNIT-92`, D4).
- **CA-FAM-UNIT-123** — *Dado* un tutor con `autorizado_recogida.leer` de ámbito `unidad_familiar`, *cuando* pide la lista de su hijo, *entonces* la recibe sin número de documento de terceros; *y* la de otro alumno, o la de su hijo estando él revocado, es `404` (listado **y** detalle, `RN-FAM-UNIT-91`).
- **CA-FAM-UNIT-124** — *Dado* dos centros con familias, terceros, fotos y autorizaciones equivalentes, *cuando* se ejercitan todos los *endpoints* nuevos y `AuthorizedPickupList` desde A, *entonces* nada de B se devuelve, modifica ni cuenta, y ninguna clave de objeto de B es firmable desde A (`INV-001`).
- **CA-FAM-UNIT-125** — *Dado* `AuthorizedPickupList` con un alumno o una persona inexistentes o de otro centro, o con `fam_unit` descontratado, *entonces* lista vacía e `isAuthorized = false` (§21.8, punto 4).
- **CA-FAM-UNIT-126** — *Dado* una persona viva en `Core` con documento D y nombre N, *cuando* secretaría crea un tercero con D y otro nombre, *entonces* se reutiliza la persona, **no** cambia su nombre ni su teléfono, y la respuesta lo indica para corrección en `Core` (`RN-FAM-UNIT-89`).
- **CA-FAM-UNIT-127** — *Dado* N+1 lecturas de lista con fotografía por el mismo usuario y centro, *entonces* la última es `429` con `Retry-After`; otro usuario no se ve afectado (`RN-FAM-UNIT-93`).
- **CA-FAM-UNIT-128** — *Dado* el alta, la retirada y la sustitución de foto, *entonces* hay fila en `audit_logs` con política `Selective` y ningún valor redactado en `changes` (`INV-003`, `RN-FAM-UNIT-92`).
- **CA-FAM-UNIT-129** — *Dado* un tutor con vínculo activo cuyo usuario está dado de baja en `Core`, *entonces* sigue figurando; *y* un vínculo dado de baja (no revocado) no figura.
- **CA-FAM-UNIT-130** — *Dado* una persona de recogida sin usuario, *cuando* personal con `autorizado_recogida.actualizar` envía `PATCH /pickup-persons/{person}` con un teléfono o apellido corregido, *entonces* `200`, el dato cambia por `PersonRegistrar::correctUnaccounted` y `Core` registra la auditoría; *y* sobre una persona con usuario, o no alcanzable por estos *endpoints*, o de otro centro, `404` sin modificar nada; *y* sin permiso, `403`; *y* un cuerpo con `document_type`/`document_number` es `422` (`RN-FAM-UNIT-89`, `OPEN-068-07`).
- **CA-FAM-UNIT-131** *(`OPEN-FAM-UNIT-35`)* — *Dado* personal con `autorizado_recogida.crear`, *cuando* registra una autorización `puntual` con `channel = telefono` y motivo, *entonces* `201` y queda el canal `telefono`; *y* con `permanente` ⇒ `422 pickup.channel_requires_puntual` sin escribir nada (también lo impide el `CHECK`); *y* un usuario de conserjería con el rol por defecto (sin `autorizado_recogida.crear`) ⇒ `403`.

**Proceso de puerta (`prl`, `1.14b-b`)**

> **Trasladado a `docs/modulos/REQ-PRL/funcional.md (CA-PRL-001 a CA-PRL-013)`** (módulo `prl`, `ADR-068 §5.1`), sin cambios de contenido. Esta referencia sustituye al texto original.

**Estado de la aprobación (2026-10-30).** La especificación está aprobada y `ADR-068` aceptada; `1.14b-a` puede implementarse (cumplido en `1.14b-a` y `1.14b-b`). De §21.13 solo están aprobadas las preguntas citadas en la cabecera de §21; las demás siguen abiertas con la recomendación que figura en la tabla y no bloquean `1.14b-a` (`-31` a `-33` y `-37` a `-43` afectan a `1.14b-b` en adelante o a la operación; `-46` y `-47` se cierran al implementarlas).

---

## 22. Decisiones de implementación de `1.14b-a`

Sobre §21 (aprobada), `ADR-068` (ACEPTADA), `api.md §8.1` a `§8.3`, `datos.md §8.1` a `§8.3` y `permisos.md §8`. `1.14b-a` implementa las ampliaciones de `Core` y del núcleo (`App\Support\Files`, `PersonRegistrar` con `correctUnaccounted`, `PersonDirectory` con `searchByNameAmong`, `findByDocument` y `contactDetailsByIds`, `AuditRecorder::recordRead`, extensiones `gd` y `exif`) y, en `fam_unit`, las fotografías, las autorizaciones de tercero y puntuales, el `kind` `autorizacion_recogida`, la lista calculada, `AuthorizedPickupList` y los 13 *endpoints*. **No** incluye el módulo `prl` (`1.14b-b`), las pantallas (`1.14b-c`) ni lo diferido (`1.14b-d`). Donde la especificación deja una elección de detalle, o se contradice, `1.14b-a` fija lo siguiente. Ninguna cambia el alcance; todas son revisables por el usuario.

| # | Decisión | Motivo |
|---|----------|--------|
| D-52 | **Orden persona → autorización → fotografía (`OPEN-FAM-UNIT-48`, resuelta por el usuario el 2026-11-02).** §21.5.1 ponía la fotografía antes de la autorización, pero `api.md §8.2` dice que una persona es alcanzable por `/pickup-persons` «si es tutor del centro o figura en alguna autorización viva»; con esa regla una persona recién creada y sin autorización es `404` al subirle la foto. El usuario fija el orden definitivo **crear la persona → registrar su autorización → subir la fotografía** y mantiene la regla de alcance literal (es la que protege el «no es un directorio de personas», `INV-001`); §21.5.1 queda corregido. La autorización no es vigente hasta tener foto (`ineffective_reason = sin_foto`, que `api.md §8.1` ya prevé). «Viva» se entiende como en el resto del módulo: no dada de baja (`deleted_at IS NULL`), retirada o no. Una persona **reutilizada** por `POST /pickup-persons` que estos *endpoints* no alcanzan (p. ej. un empleado) se devuelve con solo su identificador y los indicadores `reused` y `data_mismatch`, y no se encuentra por `GET` ni se corrige. Las pantallas de `1.14b-c` siguen ese orden | Evita convertir los *endpoints* en un directorio de personas del centro |
| D-53 | **Ámbito `unidad_familiar`** (`RN-FAM-UNIT-91`, `OPEN-FAM-UNIT-43` abierta): la familia lee la lista y las autorizaciones de los alumnos que alcanza por vínculo **activo** (`404` si no; un tutor revocado no alcanza al alumno), **sin el documento de los terceros** (el de los tutores va enmascarado) y **sin ninguna URL de fotografía** (`has_photo` sí); `GET /pickup-persons/{person}/photo` es `404` para ese ámbito. El teléfono de contacto sí se devuelve. El motivo (`reason`) solo con ámbito `todos`. El resolutor devuelve ninguna fila para `PickupPhoto` (fallo en cerrado) | `OPEN-FAM-UNIT-43` recomienda que la familia vea solo nombre, relación y vigencia hasta `1.22`; el teléfono no se menciona en `RN-FAM-UNIT-91` |
| D-54 | **Auditoría de lectura** (`ADR-068 §5.4`): una fila `read` por **cada** consulta de lista (`PickupListReader`) y por cada `GET …/photo`, no solo las que devuelven foto o documento (la lista siempre lleva el documento enmascarado de algún tutor o tercero); sujeto la persona del alumno (lista) o de la foto, `context = {purpose, entries, photos}`. `AuditRecorder::recordRead()` **lanza** sin centro en curso (a diferencia de `record()`, que retorna en silencio): sin rastro no hay datos. `isAuthorized` y `authorizedAmong` no se auditan | `RN-FAM-UNIT-92`, fallo en cerrado |
| D-55 | **`PickupListService` es el único fichero sancionado de `AR-10`** para `PickupAuthorization` y `PickupPhoto` (recurso `autorizado_recogida`, `L1`): autorizaciones, fotografías, la lista y la vigencia calculada viven ahí; `PickupListReader`, `PickupAuthorizationService`, `PickupPhotoService` y `PickupPersonService` lo orquestan. La exclusión por revocación va en la **misma sentencia** que compone la lista, con el predicado de `isAccessRevoked()` (vínculo vivo `revocado` de un tutor vivo) | `ADR-068 §5.5`, `RN-FAM-UNIT-80` |
| D-56 | **Límite de lectura** (`RN-FAM-UNIT-93`): un solo cubo por centro y usuario (300 por hora, `fam_unit.pickup.read_rate_limit`) compartido por la lista (`PickupListReader`, también vía la interfaz pública, con `AuditActor::resolveUserId()`; los trabajos y la consola comparten un cubo propio) y `GET …/photo`; cuenta todos los intentos. Se aplica **dentro** de la lectura, no en el controlador | `ADR-068 §5.5` |
| D-57 | **Política de fotografía** [DERIVADA]: 5 MB, 1024 px de lado mayor, URL de 5 minutos y **12 000 000 píxeles de entrada** (`fam_unit.pickup.photo.max_input_pixels`, una foto de móvil de 4000 × 3000; acota la memoria de `gd` y se comprueba antes de decodificar). El orden de las comprobaciones es: bytes ⇒ tipo real ⇒ extensión declarada ⇒ píxeles ⇒ decodificar, así que un fichero grande de un tipo no admitido responde `413`, no `415`. Un contenido ilegible o un WebP animado es `422 type_mismatch`. HEIC no se admite (sin decodificador fiable en `gd`) | `RN-FAM-UNIT-83`, `ADR-068 §5.3` |
| D-58 | **Barrido de fotografías huérfanas** (`datos.md §8.8`): `PurgeOrphanPickupPhotos` (cola `default`) y `php artisan fam_unit:purge-orphan-photos`, programado `daily()` en `routes/console.php` (el planificador no está desplegado, issue #453: se lanza a mano, `RUNBOOK.md`). Primero da de baja la fotografía viva de las personas que no son tutoras y no tienen autorización vigente ni futura, ni retirada o caducada en los últimos `orphan_grace_days` días (`OPEN-FAM-UNIT-37`, recomendación aplicada); después borra los objetos del área `fam-unit/pickup-photos` sin fila viva con más de esos días. El plazo se cuenta desde la fecha del objeto, así que una fotografía sustituida o dada de baja permanece hasta 30 días en el *bucket* | `datos.md §8.8` |
| D-59 | **Siembra** (`L9`, `permisos.md §8.4`): en `1.14b-a` se siembra solo `autorizado_recogida` (administrador y secretaría los cuatro, dirección `leer`, `tutor_legal` `leer` con `unidad_familiar`). `entrega_menor.*` y `alerta_entrega.*` de conserjería y dirección llegan con `1.14b-b`, porque un permiso sin *endpoint* invita a concederlo creyendo que hace algo y el comando `fam_unit:grant-permissions` exige que todos existan en el registro. **Cumplido en `1.14b-b`** (2026-11-02): se declaran en `PrlServiceProvider` y se siembran con la misma constante y el mismo comando (`docs/modulos/REQ-PRL/funcional.md` `DP-8`). Conserjería no recibe `autorizado_recogida.crear` | `permisos.md §8.4` |
| D-60 | **Cuerpo de `POST /pickup-authorizations`**: `valid_from`, `channel` y las cuatro referencias son obligatorios (sin valores por defecto ocultos); `authorized_at` futuro es `422 validation.authorized_at_future`; en `puntual`, `valid_until` se omite o es igual a `valid_from` y se guarda igual. `pickup.text_version_outdated` está definido y traducido pero **no se usa** hasta el canal `portal` (`1.22`): por `presencial` y `telefono` basta una versión publicada o retirada | `api.md §8.3` |
| D-61 | **`PATCH /pickup-authorizations/{id}`**: solo `valid_until` (obligatorio; fecha o `null`), de una `permanente` no retirada; cualquier otro campo de la autorización es `422 pickup.not_editable`, no solo los cuatro nombrados | `api.md §8.3`: «solo `valid_until`» |
| D-62 | **`PersonRegistrar`**: `dataMismatch` compara solo los datos aportados (nombre, primer apellido y, si se dan, segundo apellido y teléfono) con el valor recortado, sin plegar mayúsculas ni acentos; `correctUnaccounted` se niega solo si la persona tiene un usuario **vivo**; `PersonCorrection` admite `null` en `family_name_2` y `contact_phone`. `PersonDirectory::searchByNameAmong` casa también con el nombre visible («Nombre Apellido») además de cada campo | `ADR-068 §5.2` |
| D-63 | **Documento enmascarado** (`RN-FAM-UNIT-90`): los 4 últimos caracteres a la vista y `•` en el resto; un número de 4 o menos caracteres va entero oculto | `RN-FAM-UNIT-90` |
| D-64 | **Reloj**: la fecha civil de «hoy» sale de `now()` del framework en la zona horaria del centro, de modo que los tests la fijan con `travelTo` (`CarbonImmutable::now()` no la respeta) | `OPEN-068-08` |
| D-65 | **Parámetros de ruta**: `api.md §8` escribe `{person}` y `{student_person}`; en el código y en OpenAPI son `{personPublicId}` y `{studentPersonPublicId}`, porque la comprobación de arquitectura de `ADR-051 §5.2` exige que todo parámetro de ruta sea `publicId` o termine en `PublicId` (las autorizaciones usan `{publicId}`, como el resto del módulo). El contrato no cambia: son los `public_id` de la persona | `ADR-051 §5.2` |
| D-66 | **Decisión del usuario del 2026-11-02 (enmienda de `RN-FAM-UNIT-92`)**: fila `read` (`recordRead`, sin valores, `ADR-035`; `context = {purpose: gestion, entries: 1, photos: 0}`) en `GET /pickup-persons` cuando hay coincidencia y en `GET /pickup-persons/{person}` (devuelven el documento completo), escrita **antes** de devolver; y cubo de frecuencia propio para la búsqueda por documento (`lookup`) y para el alta con reutilización (`register`), por centro y usuario, 60 por hora cada uno [DERIVADA] (`fam_unit.pickup.person_rate_limit.*`), `429` con `Retry-After` y `fam_unit.errors.pickup_person_rate_limited`. Los cubos son distintos entre sí y del de la lista (`D-56`). **Ampliación por la 2ª revisión de seguridad (N1)**: también escriben esa fila `read`, antes de devolver, las respuestas de `POST /pickup-persons` **con reutilización**, `PATCH /pickup-persons/{p}` y `PUT …/photo`, porque devuelven el documento completo de una persona ya existente (el evento de escritura —`updated` de `Person`, `created` de `pickup_photo`— registra el cambio, no la exposición del documento); el alta de una persona **nueva** no la escribe (devuelve lo que el solicitante acaba de enviar) | M4/M5 de la revisión de seguridad |
| D-67 | **Decisión del usuario del 2026-11-02 (driver S3)**: se añade `league/flysystem-aws-s3-v3` `^3.0` (instalado 3.35.3, publicada el 2026-08-08; licencia **MIT**; paquete oficial de The PHP League, el mismo que exige Laravel para el disco `s3`; mantenimiento activo: releases frecuentes, la 3.x es la rama vigente; arrastra `aws/aws-sdk-php` 3.402.5, Apache-2.0, publicada el 2026-10-30, mantenido por AWS). `composer audit` no reporta nada de estos dos paquetes (las dos alertas existentes son de `phpunit/phpunit` y `symfony/mime`). Queda detrás de `PrivateObjectStore` (`RNF-MANT-007`): ningún módulo la toca. **`PrivateObjectStore` falla en cerrado con un disco `local` fuera del entorno `testing`** *(ajuste del 2026-11-02, aprobado por el usuario: solo en `production` y `staging`; con `APP_ENV=local` o `testing` el disco local es válido, para que el perfil reducido de desarrollo, sin Garage (antes sin MinIO), tenga fotografías y activos de marca; `compose.yaml` fija `FILESYSTEM_DISK` a `local` por defecto y `s3` con el perfil `full`)*, con un mensaje que pide `FILESYSTEM_DISK=s3` y `AWS_*`. `compose.yaml` (api y worker) fija `FILESYSTEM_DISK=s3` y las `AWS_*` de Garage (`ADR-076`) (el `.env` de la API no es editable desde esta sesión, mismo patrón de parche temporal que las demás variables) y `infra/quadlet/plataforma.env.example` las declara. **Efecto en desarrollo**: sin el perfil `full` (Garage, `ADR-076`) y su *bucket* `plataforma-dev`, los activos de marca y las fotografías fallan | M1 de la revisión de seguridad |
| D-68 | **Decisión del usuario del 2026-11-02**: sin `revocacion_tutor.leer`, **toda** causa de no vigencia (`retirada`, `fuera_de_vigencia`, `sin_foto`, `persona_excluida`) sale como `no_vigente`; con él, la causa concreta. Antes solo se ocultaba `persona_excluida`, lo que permitía deducirla por descarte | M6 |
| D-69 | **Índices de las FK** (`db-reviewer`): `pickup_photos (tenant_id, person_id)` y `pickup_authorizations (tenant_id, student_person_id)` tienen su índice **completo** además de los parciales, porque el motor no usa un índice parcial para comprobar una clave foránea; `PickupSchemaTest` exige `indpred IS NULL` en la cobertura de cada FK. Migraciones editadas en su sitio (no estaban mezcladas) | `datos.md §8.1`, `§8.2`, `§8.6` |
| D-70 | **Límites de subida y memoria** (security M2): el `Containerfile` fija `upload_max_filesize = 6M`, `post_max_size = 8M` y `memory_limit = 256M` (holgura sobre los 5 MB para que responda la aplicación con su `413`, y dos copias de una imagen de 12 MP en `gd`, ~100 MB). Una fotografía de 4000 × 3000 con EXIF 6 se reprocesa en **0,38 s** y sale de 768 × 1024 sin metadatos (`PickupPersonsApiTest`, medido en el anfitrión de desarrollo; dentro del objetivo de 2 s de `ADR-068 §5.3`). **`PUT` multipart verificado en FrankenPHP**: `frankenphp php-server` (el modo de producción) dentro de la imagen reconstruida rellena los ficheros de un `PUT multipart` mediante `request_parse_body()` (PHP 8.4), que es lo que usa `Request::createFromGlobals()` de Symfony 8 para `PUT`/`PATCH`/`DELETE`; el contrato `PUT` no cambia | M2 |
| D-71 | **`PurgeOrphanPickupPhotos::$tenantId`** (B3) deja de ser un campo muerto: `handle()` comprueba que el contexto de centro (fijado por el listener a partir del payload) coincide con él y lanza `LogicException` si no, de modo que un trabajo nunca barre otro centro | B3 |
| D-72 | **Riesgo residual aceptado (B1, 2ª revisión de seguridad; `RN-FAM-UNIT-36`)**: con el motivo de no vigencia enmascarado como `no_vigente` (D-68), quien lee las autorizaciones sin `revocacion_tutor.leer` aún puede **deducir por eliminación** que una persona está excluida por revocación: la autorización tiene `is_effective = false`, no está retirada (`withdrawn_at` nulo), su vigencia está en curso y la persona tiene fotografía (`has_photo = true`). Solo lo ve quien ya tiene `autorizado_recogida.leer` con ámbito `todos` (o, con `unidad_familiar`, la familia de ese alumno, para quien un revocado no es nada nuevo). No se cambia código; cerrarlo del todo exigiría ocultar también `withdrawn_at`, la vigencia o `has_photo`, que son datos de gestión legítimos | Se acepta por proporcionalidad; revisable con `OPEN-FAM-UNIT-49` |

### 22.1 Verificado

Suite completa **dentro del contenedor** `plataforma-api` reconstruido el 2026-11-02 (`podman exec -w /var/www/html plataforma-api composer test`), con Pint `--test` y Larastan en el anfitrión; las cifras de cada pasada están en el mensaje del último commit. **Verificado además**: `php -m` del contenedor lista `gd` y `exif`; la subida `PUT` multipart en FrankenPHP (`D-70`); la medición de 12 MP (`D-70`). **No probado**: el ciclo subir/firmar/leer/borrar contra **MinIO** (`D-67`) (histórico; desde `S-1b`, Garage, `ADR-076`): la imagen `docker.io/minio/minio` ya no se puede descargar (`requested access to the resource is denied`; tampoco `quay.io/minio/minio`) y un servidor S3 alternativo no se ha ejecutado; la firma S3 se comprueba solo en el test de `PrivateObjectStore` con un disco `s3` de prueba (URL de estilo de ruta bien formada, sin red). Tampoco el *bucket* S3 real, la reversión en servidor ni el planificador (#453).

---

## 23. Especificación de interfaz de `1.14b-c` (personas autorizadas y conserjería) — APROBADA (2026-11-02)

> **Estado**: **APROBADA por el usuario (2026-11-02)**, con la recomendación de `spec-writer` en todas las preguntas abiertas de §23.11: `-61` A (partición en `1.14b-c1` `fam-unit` y `1.14b-c2` `prl`), `-47` (documento obligatorio en el diálogo, sin cambio de servidor), `-54` A (la llamada la registra dirección), `-55` A, `-56` A (`administracion`, «Conserjería» con `shortcut: true`; sin enmienda de `ADR-053`), `-57` A, `-58` A (en memoria del módulo, nunca en `history.state`), `-59` **B** (decisión del usuario M6: claves **[NT]** en es-ES en los cuatro ficheros hasta la revisión humana), `-60` A, `-62` A (aserciones explícitas, sin `@axe-core/playwright`) y `-63` A (historial y correcciones fuera). `-40` queda con su recomendación (texto solo en español hasta traducción humana, decisión del centro). **Condición abierta, no del implementador**: `CA-FAM-UNIT-143` se cierra cuando el revisor humano incorpora los textos **[NT]** en/de/fr en un commit aparte. **Enmiendas del 2026-11-02 tras `doc-reviewer`** (sin reabrir decisiones): M4 (`-55`), M5 (`-47`), M6 (`-59` B), M7 (`-58`), B1, B3 a B9; criterios nuevos `CA-FAM-UNIT-144`..`-146` y `CA-PRL-024`..`-025`. **Clasificación del paso: crítico** (`ADR-069 §4.2`). Desarrolla la fila `1.14b-c` de §21.12 («sección "Personas autorizadas" en la ficha de familia y pantalla de conserjería, con E2E `CA-PRL-012`»). **Solo `apps/web`**: ningún *endpoint*, permiso, tabla ni clave de `apps/api/lang` nuevos; consume los 13 *endpoints* de `api.md §8.1`-`§8.3` (`1.14b-a`) y los 9 de `REQ-PRL/api.md §8.4` (`1.14b-b`) tal como están. Si la implementación descubre que hace falta tocar la API, **para y lo reporta** (sería otra entrega). Las pantallas de `prl` se especifican aquí, y no en `REQ-PRL/funcional.md`, porque la entrega `1.14b-c` está definida en §21.12 y comparte vocabulario, estados y criterios con la sección de `fam_unit`; `REQ-PRL/funcional.md` remite a esta sección.
>
> Donde esta sección fija algo que ni el requisito, ni un ADR, ni §21/§22 ni `REQ-PRL` fijan, va marcado **[DERIVADA]** con su motivo. Las preguntas de §23.11 están resueltas (2026-11-02) salvo la heredada `-40`, que sigue abierta.

**Clasificación del paso: crítico** (`ADR-069 §4.2`). Aunque no hay *endpoint*, migración ni permiso nuevos en servidor, el paso: (a) **sube ficheros** (fotografía por `PUT …/photo`, multipart); (b) pinta y envía **datos personales de menores y de terceros** (nombre del alumno, nombre, teléfono, documento y fotografía de quien recoge, descripción de quien se presenta); (c) añade **rutas con `meta.permissions`** y ocultación de acciones por permiso en un módulo nuevo (`prl`), que no autorizan pero deben coincidir con el servidor; (d) dispara **lecturas auditadas y con cupo** (`RN-FAM-UNIT-92`/`-93`, `DP-11`) cuya frecuencia depende de cómo esté hecha la pantalla. Cualquiera de (a) o (b) basta según la lista de `ADR-069 §4.2`; ante la duda, crítico. Consecuencia: `security-reviewer` entra tras Codex con su columna del reparto.

### 23.1 Fuentes y lo que no se reabre

| Fuente | Qué fija para la interfaz |
|--------|---------------------------|
| `REQ-FAM-UNIT-005`, §21.4-§21.6, §21.9, §22 (`D-52`, `D-53`, `D-60`, `D-61`, `D-63`, `D-66`, `D-67`, `D-68`, `D-70`) | Orden persona → autorización → fotografía; vigencia calculada; causas de no vigencia enmascaradas como `no_vigente` sin `revocacion_tutor.leer`; documento enmascarado salvo en la ficha de la persona; `reason` solo con ámbito `todos`; sin URL de foto con ámbito `unidad_familiar`; 5 MB, JPEG/PNG/WebP, URL de 5 minutos |
| `REQ-PRL-004`, `RN-PRL-02`..`-09`, `DP-2`..`DP-7`, `DP-11`, `CA-PRL-001`..`-013` | Recomprobación en servidor; mismo `422` para «no figura», «excluida» e «inexistente»; método `documento` obligatorio sin fotografía; motivos de fuera de horario; alerta con protocolo y teléfonos solo mientras está abierta; `Idempotency-Key` opcional; lecturas de alertas y movimientos auditadas y con cupo |
| `api.md §8.1`-`§8.3`, `REQ-PRL/api.md §8.4`-`§8.7` | Contrato exacto. Parámetros de ruta `{personPublicId}`, `{studentPersonPublicId}`, `{publicId}` (`D-65`) |
| `permisos.md §8`, `REQ-PRL/permisos.md §8` | Permisos de cada acción; siembra (conserjería sin `autorizado_recogida.*` y sin `alerta_entrega.actualizar`) |
| `ADR-053`, `docs/design-system.md §22`, `CLAUDE.md §1` | `shell.ts` con tres listas; catálogo cerrado de secciones (`inicio`, `cuenta`, `administracion`); shadcn-vue único, tablas con `@/data-table` (TanStack); iconos de `@lucide/vue`; estados de carga y vacío siempre |

**Decisiones cerradas que no se reabren**: `OPEN-FAM-UNIT-28` (foto obligatoria para terceros, opcional para tutores), `-34` (la puerta no distingue «no figura» de «excluido»), `-35` (canal `telefono` solo en puntual, por personal con `autorizado_recogida.crear`), `-48` (orden persona → autorización → fotografía).

### 23.2 Principios transversales de las pantallas

| # | Regla | Origen |
|---|-------|--------|
| UI-1 | **La interfaz oculta, el servidor decide.** Cada sección y cada acción se muestran si y solo si el permiso de su *endpoint* está en `/me.permissions` (`usePermissions().can`, patrón de `FamilyUnitDetailView`, `RN-CORE-61`); nunca se comprueba un rol. Un `403`/`404` del servidor se respeta aunque el permiso esté en `/me` (deny de otro rol, ámbito) y se pinta como estado «sin permiso» o «no encontrado», sin reintento | `INV-002`, `RPERM-007`, `RPERM-011` |
| UI-2 | **Lecturas auditadas bajo demanda.** Ninguna lectura que escriba un `read` (`GET /pickup-lists/{…}`, `GET /pickup-persons*`, `GET …/photo`, `GET /door/students/{…}/pickup-list`, `GET /pickup-alerts/{id}` abierta, el listado `GET /pickup-alerts` (si hay resultados, `DP-11` enmendada el 2026-11-04), `GET /student-movements*`; y `POST /pickup-alerts` y `PATCH /pickup-alerts/{id}` sobre alerta abierta, que también escriben `read` y gastan el cupo de `prl` por devolver los teléfonos, `DP-11`) se lanza al montar una pantalla, en segundo plano, por sondeo ni por *prefetch*: solo por una acción explícita del usuario (abrir la lista de **un** alumno, abrir la ficha de **una** persona). Sin refresco automático. *Nota del 2026-11-05 (issue #512, decisión del usuario):* retirar una autorización o quitar una fotografía **descarta** la lista ya cargada, sin ninguna petición; no contradice esta regla, porque no lee nada. [DERIVADA: cada lectura gasta el cupo de 300/h (`D-56`, `DP-11`) y deja una fila de auditoría; una pantalla que carga las listas de todos los alumnos de una unidad multiplicaría ambas cosas sin que nadie haya mirado] | `RN-FAM-UNIT-92`, `-93`, `DP-11` |
| UI-3 | **Sin persistencia local de datos de personas.** Nada de la lista, fotografías, documentos, teléfonos ni términos de búsqueda en `localStorage`, `sessionStorage`, IndexedDB, caché de Service Worker ni en la URL de la SPA, ni en `history.state` (que el navegador persiste en el historial y restaura tras recargar), ni en `document.title` (el término de búsqueda de conserjería no se refleja en `route.query` ni en el historial). Las URL firmadas viven solo en memoria del componente y se descartan al desmontarlo; el nombre del alumno elegido en la búsqueda vive solo en un estado reactivo en memoria del módulo `prl` (§23.5.2, `OPEN-FAM-UNIT-58`) y se pierde al recargar | §21.10 (minimización), `OPEN-FAM-UNIT-41` |
| UI-4 | **Fotografía**: `<img>` con la URL firmada tal cual, `referrerpolicy="no-referrer"`, `alt` traducido con el nombre de la persona (nunca vacío: es información, no decoración), sin descarga ni «abrir en pestaña nueva». Si la carga falla (URL caducada a los 5 minutos o almacenamiento caído), se sustituye por el estado «fotografía no disponible» con texto e icono y un botón «Volver a cargar la lista» (acción explícita, UI-2). Una persona con `has_photo = false` muestra «Sin fotografía» y el aviso «Verifica con el documento». En conserjería, una persona con `has_photo = true` cuya imagen falla al cargar se trata como sin fotografía en el diálogo de salida: solo «Por el documento» (§23.5.3, `OPEN-FAM-UNIT-47` resuelta) | `RN-FAM-UNIT-83`, `RN-PRL-06`, `OPEN-FAM-UNIT-47` |
| UI-5 | **Nada judicial a la vista.** La interfaz no pinta ni deduce revocaciones: muestra el `ineffective_reason` que devuelve el servidor (ya enmascarado, `D-68`) y nada más. En la puerta, una persona que no figura no tiene ninguna representación (no hay búsqueda de personas, §21.9) | `RN-FAM-UNIT-36`, `OPEN-FAM-UNIT-34` |
| UI-6 | **Errores del servidor**: el mensaje de cada error de validación es el `message` traducido que trae `errors[campo][]` (`ADR-038 §6`; idioma por `Accept-Language`), pintado junto al campo o la acción (patrón `ActionNotices` de `fam-unit`); los `409`/`422`/`429` no cambian la pantalla hasta que la acción tiene éxito. Un `429` muestra el mensaje con su `Retry-After` y **no reintenta**. Los códigos de enumerado (`relationship`, `basis`, `verification_method`…) llegan como código técnico y la SPA traduce su etiqueta (`lang/*/prl.php`, cabecera) | `ADR-038`, `INV-010` |
| UI-7 | **Validación en cliente solo como ayuda** (campos obligatorios, longitud, tamaño y tipo declarado del fichero antes de subirlo); el servidor valida siempre y su respuesta manda | `INV-010` |
| UI-8 | **Datos de prueba**: los E2E y los ejemplos usan solo `REQ-SEED` (`@example.com`, documentos con dígito de control inválido, fotografías sin rostro real, `REQ-SEED-005`) | `ADR-030`, `CLAUDE.md §11` |

### 23.3 Rutas SPA y navegación

| Ruta | Nombre | Módulo | `meta.permissions` (anyOf) | Layout | Notas |
|------|--------|--------|----------------------------|--------|-------|
| `/familias/:publicId` (existente) | `fam-unit-detail` | `fam-unit` | `['familia.leer']` (sin cambios) | `app` | Gana la sección «Personas autorizadas» (§23.4). No se crea ruta nueva en `fam-unit` |
| `/conserjeria` | `prl-door` | `prl` (nuevo) | `['entrega_menor.leer']` | `app` | Búsqueda de alumno (§23.5.1) |
| `/conserjeria/alumnos/:studentPersonPublicId` | `prl-door-student` | `prl` | `['entrega_menor.leer']` | `app` | Lista de puerta del alumno y acciones (§23.5.2). Sin entrada de menú; `breadcrumbParent: 'prl-door'` (`ADR-053 §4.4`). El nombre del alumno **no** va en la ruta, solo su `public_id` |
| `/conserjeria/alertas` | `prl-alerts` | `prl` | `['alerta_entrega.leer']` | `app` | Listado de alertas (§23.5.4) |
| `/conserjeria/alertas/:publicId` | `prl-alert-detail` | `prl` | `['alerta_entrega.leer']` | `app` | Detalle y resolución (§23.5.4); `breadcrumbParent: 'prl-alerts'`. Declarada después de `/conserjeria/alertas` y de `/conserjeria/alumnos/:…` |

Ninguna ruta usa `permissions: []`: no se amplía la lista cerrada de `src/navigation/modules.spec.ts`.

**Entradas de menú** (`ADR-053 §4.1`; se ven solo si el usuario puede montar la ruta, `RMOD-008`; con `prl` descontratado `/me.permissions` deja de traer sus permisos y desaparecen): `prl.door` («Conserjería», icono `DoorOpen`, ruta `prl-door`) y `prl.alerts` («Alertas de entrega», icono `ShieldAlert`, ruta `prl-alerts`). Ambas en la sección **`administracion`**, con `shortcut: true` en `prl.door` (`OPEN-FAM-UNIT-56` A, resuelta 2026-11-02; sin enmienda de `ADR-053`). Sin bloques de panel en esta entrega. Orden en `src/navigation/modules.ts`: `prlShell` inmediatamente después de `famUnitShell` (dependencia funcional, `depends_on ['fam_unit']`).

**Módulo web `prl`** (piezas de `AR-11`, skill `modulo-nuevo`): `apps/web/src/modules/prl/{shell.ts, api/index.ts, types/index.ts, locales/{es,en,de,fr}.json, views/, components/, composables/}`, la línea del `shell` en `src/navigation/modules.ts` y los cuatro imports en `src/i18n/index.ts`. **`prl` no importa nada de `fam-unit`** salvo, si hiciera falta, su `api/`, `types/` o `shell` (`AR-11`); como la lista de puerta tiene su propio *endpoint* y sus propios tipos, `prl` **no** importa nada de `fam-unit` y define en `prl/types` las formas que consume (`DoorStudent`, `DoorPickupList`, `PickupListEntry` según `openapi/components.yaml`, `StudentMovement`, `PickupAlert`). Los componentes compartibles (tarjeta de persona con foto) se duplican en vez de importarse de los internos de otro módulo; si la duplicación resultara grande, el implementador lo reporta en vez de moverlos a `src/components/` por su cuenta.

### 23.4 Sección «Personas autorizadas» en `FamilyUnitDetailView` (`fam-unit`)

**Visibilidad**: la sección existe si `can('autorizado_recogida.leer')`. Sin ese permiso no se monta y no se hace **ninguna** petición a `/pickup-*`. La vista actual tiene 684 líneas: la sección se implementa como componente propio `components/PickupPersonsSection.vue` que recibe la unidad, sus alumnos y su tutor principal ya cargados por la vista (no vuelve a pedirlos).

#### 23.4.1 Árbol de componentes

```
FamilyUnitDetailView.vue (existente)
└─ PickupPersonsSection.vue                      ← sección <section aria-labelledby>, <h2>
   ├─ StudentPicker (Select/RadioGroup de shadcn-vue) ← alumnos de la unidad (ya cargados)
   ├─ PickupListPanel.vue                         ← lista vigente del alumno elegido, bajo demanda (UI-2)
   │  ├─ Button «Ver lista de recogida»           ← GET /pickup-lists/{student}
   │  ├─ LoadingState / ErrorState (existentes)
   │  └─ PickupPersonCard.vue × N                 ← Card: foto o «Sin fotografía», nombre, bases, documento enmascarado, teléfono
   ├─ PickupAuthorizationsTable.vue               ← DataTable (@/data-table, TanStack) paginado
   │  └─ acciones de fila: vigencia · retirar · fotografía · datos de la persona
   ├─ PickupAuthorizationWizard.vue               ← Dialog de 3 pasos: persona → autorización → fotografía
   │  ├─ PickupPersonStep.vue                     ← búsqueda por documento y alta/reutilización
   │  ├─ PickupAuthorizationStep.vue              ← tipo, relación, vigencia, canal, texto, firma
   │  └─ PickupPhotoStep.vue                      ← subida (input file + vista previa)
   ├─ PickupValidityDialog.vue                    ← PATCH valid_until
   ├─ PickupPhotoDialog.vue                       ← sustituir / quitar fotografía (reutiliza la subida del paso 3)
   ├─ PickupPersonDialog.vue                      ← ficha de la persona (documento completo) y corrección de datos
   └─ ConfirmDialog (existente)                   ← retirada
```

Componentes de `src/components/ui/` previstos: `Button`, `Dialog`, `Input`, `Label`, `Select`, `RadioGroup`, `Checkbox`, `Textarea`, `Badge`, `Card`, `Alert`. Si alguno no está vendorizado, se añade con `shadcn-vue add` y se revisa según `docs/design-system.md §12.2`; ninguna otra librería de componentes.

#### 23.4.2 Mapeo de acciones a *endpoint* y permiso

| Acción | *Endpoint* | Permiso que la muestra | Notas |
|--------|------------|------------------------|-------|
| Ver lista vigente de un alumno | `GET /pickup-lists/{studentPersonPublicId}` | `autorizado_recogida.leer` | Bajo demanda, una petición por pulsación; auditada (`gestion`) y con cupo |
| Ver autorizaciones del alumno | `GET /pickup-authorizations?student_person=…` | `autorizado_recogida.leer` | Paginado, orden `valid_from` desc; filtros `kind`, `effective`. **No** escribe `read` (sin foto ni documento): se carga al elegir alumno |
| Nueva autorización (asistente) | `GET /pickup-persons?document_type=&document_number=` → `POST /pickup-persons` → `POST /pickup-authorizations` → `PUT /pickup-persons/{p}/photo` | Botón **habilitado** solo con `autorizado_recogida.crear` **y** `texto_legal.leer` (`OPEN-FAM-UNIT-55` A); con `.crear` sin `texto_legal.leer`, el botón se muestra deshabilitado con la explicación `actions.newDisabledNoTermsRead`; el paso de búsqueda por documento, con `.actualizar`; el paso de fotografía, con `.actualizar` (sin él, §23.4.3 punto 3) | §23.4.3 |
| Cambiar fecha de fin | `PATCH /pickup-authorizations/{publicId}` (`{ valid_until }`) | `autorizado_recogida.actualizar` | Solo en filas `permanente` no retiradas (`D-61`); `null` = sin fecha de fin. `409 pickup.withdrawn` (la retiró otra persona entre medias) ⇒ mensaje del servidor en el diálogo, que se cierra sin aplicar el cambio y ofrece recargar la tabla (acción explícita); `422 pickup.not_editable` o `validation.*` ⇒ junto al campo |
| Retirar | `POST /pickup-authorizations/{publicId}/withdrawal` | `autorizado_recogida.eliminar` | Con confirmación (`RN-CORE-64`); irreversible (`RN-FAM-UNIT-87`): el texto lo dice. Tras éxito, se recarga la tabla y **se descarta la lista de recogida ya cargada** (sin pedir nada al servidor; la sección vuelve al estado «lista no cargada», que invita a pulsar «Ver lista de recogida»), no se recarga la lista: UI-2. Enmienda del 2026-11-05 (issue #512, decisión del usuario: descartar, no avisar de que esté desactualizada) |
| Subir / sustituir fotografía | `PUT /pickup-persons/{personPublicId}/photo` (multipart, campo `file`) | `autorizado_recogida.actualizar` | Vista previa local con `URL.createObjectURL`, liberada al cerrar |
| Quitar fotografía | `DELETE /pickup-persons/{personPublicId}/photo` | `autorizado_recogida.actualizar` | Con confirmación: el texto advierte que las autorizaciones de un tercero dejan de ser vigentes (`RN-FAM-UNIT-84`). Tras éxito, igual que «Retirar»: se recarga la tabla y se descarta la lista cargada (issue #512, 2026-11-05) |
| Ver ficha de la persona (documento completo) | `GET /pickup-persons/{personPublicId}` | `autorizado_recogida.actualizar` | Bajo demanda; auditada (`D-66`). Devuelve además `given_name`, `family_name_1` y `family_name_2` (issue #509, 2026-11-05, cambio aditivo) y el diálogo los precarga; al guardar solo se envía lo que cambia |
| Corregir datos de la persona | `PATCH /pickup-persons/{personPublicId}` | `autorizado_recogida.actualizar` | Nombre, apellidos y teléfono; **documento no editable** (campo de solo lectura). `404` ⇒ «Esta persona no se puede corregir desde aquí; si tiene cuenta, se corrige en Usuarios» (sin decir cuál de los dos casos, `api.md §8.2`) |
| Elegir versión del texto firmado | `GET /terms-versions?kind=autorizacion_recogida&status=publicada,retirada` (filtros `kind` y `status`, valores múltiples separados por comas, `ADR-038 §5.2`; tabla de `api.md §3`, ruta en `api.md §2.8`) | `texto_legal.leer` | `OPEN-FAM-UNIT-55` A. Se carga al abrir el asistente (no escribe `read`). Sin ninguna `publicada` ⇒ aviso `authorization.noPublishedText` (el servidor decide con `422 text_not_published`; la interfaz no bloquea el envío) |

#### 23.4.3 Asistente de alta (orden persona → autorización → fotografía, `OPEN-FAM-UNIT-48`)

1. **Persona.** Tipo y número de documento. Si el usuario tiene `.actualizar`, «Buscar» llama a `GET /pickup-persons?…`: con coincidencia, se muestra la persona (nombre y documento) y se ofrece «Usar esta persona»; sin coincidencia, se abre el formulario de alta. Sin `.actualizar`, se va directo al alta. El alta (`POST /pickup-persons`) pide nombre, primer apellido, segundo apellido (opcional) y teléfono, y el documento ya escrito. Respuesta `200 reused = true`: aviso «Ya existía una persona con ese documento; se usará la existente sin cambiar sus datos»; si `data_mismatch = true`, aviso adicional «Los datos que has escrito no coinciden con los registrados; revísalos después en la ficha de la persona» (`RN-FAM-UNIT-89`, `CA-FAM-UNIT-126`). La persona reutilizada no alcanzable solo trae `person` (`D-52`): el asistente no muestra más datos de ella.
2. **Autorización.** Alumno (preseleccionado el del panel; seleccionable entre los de la unidad); relación (`abuelo`, `personal_apoyo`, `otra_familia`, `otro`); tipo (`permanente` / `puntual`); `valid_from` (por defecto hoy) y `valid_until` opcional (solo `permanente`; en `puntual` es la misma fecha y no se pide, `D-60`); motivo (obligatorio y visible solo en `puntual`); canal (`presencial`; `telefono` habilitado **solo** con `puntual`, `OPEN-FAM-UNIT-35`); versión del texto `autorizacion_recogida` firmada (por defecto la publicada vigente); `authorized_at` (fecha y hora de la firma o de la llamada, por defecto ahora, no futura); **tutor que autoriza**: el tutor principal de la unidad, mostrado como dato de solo lectura y enviado como `authorized_by` [DERIVADA: `RN-FAM-UNIT-85` no admite a otro, así que ofrecer un selector solo produciría `422`]. Si la unidad **no tiene tutor principal**, el botón «Nueva autorización» está deshabilitado con la explicación visible «Para autorizar a terceros, la unidad necesita un tutor principal» (el servidor respondería `422 principal_required`). Errores de servidor por campo (UI-6), incluidos `principal_required`, `text_not_published`, `text_version_invalid` (junto al selector de versión: la versión elegida dejó de ser válida o es de otro tipo; se recarga la lista de versiones al pulsar «Reintentar»), `person_not_eligible` (se muestra su mensaje tal cual, que no distingue la causa), `already_exists`, `channel_requires_puntual`. Sin `texto_legal.leer` el asistente no se abre (§23.4.2, `OPEN-FAM-UNIT-55` A). **Sin `autorizado_recogida.actualizar`** (rol personalizado con `.crear` solo; los roles sembrados tienen ambos), el paso 2 muestra antes de enviar el aviso `photo.noUpdatePermission` [DERIVADA: el servidor permite crear la autorización, pero quedará no vigente hasta que alguien con `.actualizar` suba la foto, `RN-FAM-UNIT-84`; la interfaz informa y no bloquea lo que el servidor admite].
3. **Fotografía.** Tras el `201` de la autorización. **Sin `.actualizar`**, el paso 3 no ofrece subida: muestra `photo.pendingByOther` y «Terminar». `<input type="file" accept="image/jpeg,image/png,image/webp">` con comprobación previa de tamaño (≤ 5 MB) y tipo declarado (UI-7); `413`/`415`/`422 fam_unit.photo.type_mismatch`/`422 fam_unit.photo.dimensions` del servidor se muestran junto al campo con su mensaje (las dimensiones no se comprueban en cliente: el límite de píxeles de entrada es del servidor, `D-57`), sin cambiar el estado de la autorización. Texto fijo del paso: «Hasta que subas la fotografía, esta autorización no es vigente» (`RN-FAM-UNIT-84`). Se puede **cerrar sin subirla**: la autorización queda con `ineffective_reason = sin_foto` (o `no_vigente`, `D-68`) y la tabla ofrece «Subir fotografía» en su fila. Si la persona ya tenía fotografía, el paso la muestra (con la URL que devuelva el servidor, si la devuelve) y ofrece conservarla o sustituirla.

Cada paso envía su petición al pulsar «Siguiente»; volver atrás tras un éxito no deshace nada (la persona y la autorización ya existen). Al cerrar el asistente se recarga la tabla de autorizaciones (no la lista vigente, UI-2).

#### 23.4.4 Contenido de la lista y de la tabla

- **`PickupPersonCard`**: fotografía (UI-4) o «Sin fotografía» + «Verifica con el documento»; `display_name`; una etiqueta por base (`tutor` con su relación, `tercero` con relación y «hasta {fecha}» o «sin fecha de fin», `puntual` «solo hoy»), con texto, no solo color; documento enmascarado tal como llega (`•••••123X`, `D-63`) con tipo traducido; teléfono. El orden es el del servidor (`api.md §8.5`). Pie de la lista: «Lista calculada el {as_of}» con `meta.as_of`.
- **`PickupAuthorizationsTable`** (columnas): persona, relación, tipo, vigencia (`valid_from`–`valid_until`), estado (**«Vigente»** con icono `CircleCheck` o **«No vigente: {causa}»** con icono `CircleX`, causa traducida de `ineffective_reason`, incluido `no_vigente`), canal, registrada (`authorized_at`), retirada (`withdrawn_at`), motivo (columna presente solo si alguna fila trae `reason`, es decir, con ámbito `todos`) y acciones. Nombre accesible único por botón de fila («Retirar la autorización de {persona} para {alumno}»).
- **Con ámbito `unidad_familiar`** (tutor que llegara a esta ficha): el servidor ya omite fotos y documento de terceros (`D-53`); la tarjeta pinta lo que llega y no ofrece acciones de escritura (el tutor no tiene `.crear`/`.actualizar`/`.eliminar` en `1.14b`). Las pantallas propias de la familia son de `1.22`.

#### 23.4.5 Estados de la sección

| Estado | Lista vigente | Tabla de autorizaciones | Asistente y diálogos |
|--------|---------------|-------------------------|----------------------|
| Inicial | Texto «Elige un alumno y pulsa "Ver lista de recogida"» y botón; ninguna petición | Se carga al elegir alumno | — |
| Carga | `LoadingState` con `aria-busy` y anuncio *polite* | Esqueleto o `LoadingState` del `DataTable` | Botón de envío deshabilitado con indicador; foco no se pierde |
| Vacío | «Nadie puede recoger a este alumno en este momento» (posible: alumno sin tutores activos ni terceros vigentes) | «Este alumno no tiene autorizaciones de terceros» + botón de alta si `.crear` | — |
| Error | `ErrorState` con «Reintentar» (acción explícita) | `ErrorState` del `DataTable` | Error junto al campo o la acción (UI-6) |
| `404` | «No se encuentra este alumno» | Ídem | «Esta persona no está disponible» |
| `403` | «No tienes permiso para ver esta información» | Ídem | Se oculta la acción tras el `403` |
| `429` | Mensaje del servidor con su tiempo de espera; sin reintento automático | Ídem | Ídem |
| Sin permiso (`/me`) | La sección no se monta | — | El botón no se muestra |
| Sin tutor principal | — | — | Botón de alta deshabilitado con explicación |
| Con `.crear` sin `texto_legal.leer` | — | — | Botón de alta deshabilitado con `actions.newDisabledNoTermsRead` (`OPEN-FAM-UNIT-55` A) |
| Con `.crear` sin `.actualizar` | — | Filas `sin_foto`/`no_vigente` sin acción de fotografía | Aviso `photo.noUpdatePermission` en el paso 2 y `photo.pendingByOther` en el paso 3 (§23.4.3) |

### 23.5 Módulo `prl`: conserjería (`entrega_menor`, `alerta_entrega`)

Pensado para **tableta en la puerta**: objetivos táctiles de 44 px, *reflow* a 320 px, fotografía grande (lado mayor ≥ 160 px CSS en la tarjeta [DERIVADA: la verificación visual es el fin del requisito]), un paso por pantalla, sin tablas para la lista de puerta (tarjetas), tabla (`@/data-table`) solo en el listado de alertas.

#### 23.5.1 Búsqueda de alumno (`/conserjeria`)

- Campo de búsqueda con etiqueta visible «Buscar alumno por nombre o apellidos». Petición `GET /door/students?q=` solo con **2 a 100 caracteres** (por debajo, ninguna petición y el texto de ayuda «Escribe al menos 2 letras»), con espera de 300 ms tras dejar de teclear [DERIVADA] y cancelación de la petición anterior. Resultado: hasta 20 alumnos (`display_name` y `family_unit_code`), cada uno un enlace a `prl-door-student`. Anuncio *polite* del número de resultados.
- El término no se guarda en la URL ni en el historial (UI-3).
- Estados: inicial (ayuda), carga, vacío («No hay ningún alumno con ese nombre»), error, `422` (mensaje del servidor), `403`.
- Enlace a «Alertas de entrega» si `can('alerta_entrega.leer')`.

#### 23.5.2 Lista de puerta (`/conserjeria/alumnos/:studentPersonPublicId`)

- Al entrar, **una** petición `GET /door/students/{…}/pickup-list` (es la acción explícita de abrir la lista: UI-2; finalidad `puerta`, auditada). Sin refresco automático. Botón «Volver a cargar la lista» (nueva lectura). Si la URL de una fotografía caduca o falla, UI-4.
- Cabecera (`OPEN-FAM-UNIT-58` A, enmienda M7): nombre del alumno y código de unidad recibidos al buscar, guardados **solo en un estado reactivo en memoria del módulo `prl`** (p. ej. un `ref` de módulo en `composables/`, indexado por `public_id`), **nunca** en `history.state`, en la URL, en `document.title` ni en almacenamiento del navegador (UI-3). Por URL directa, recarga o navegación atrás tras recargar, la cabecera dice solo «Lista de recogida». Línea «Lista calculada a las {hora}» (`meta.as_of`).
- Tarjeta por persona (como `PickupPersonCard`, §23.4.4, en `prl/components/DoorPersonCard.vue`), con el botón **«Entregar a {persona}»** si `can('entrega_menor.crear')`.
- Debajo de la lista, siempre visible si `can('alerta_entrega.crear')`: botón **«Quien se presenta no está en la lista»** → alerta (§23.5.3). Texto fijo: «No entregues al alumno a nadie que no esté en esta lista» (`RN-PRL-03`). **Enmienda 2026-11-03 (`1.14b-c2`)**: el texto (`door.onlyListed`) se muestra **siempre que la lista está cargada**, con independencia de los permisos del usuario; solo el botón de alerta depende de `can('alerta_entrega.crear')`.
- Si `can('entrega_menor.crear')`: botón secundario «Registrar entrada fuera de horario» (§23.5.3, `RN-PRL-07`).
- Estados: carga, vacío («Nadie puede recoger a este alumno en este momento. No lo entregues y avisa a dirección»), error, `404` («No se encuentra este alumno»), `403`, `429` (mensaje del servidor, sin reintento).

#### 23.5.3 Registro de salida, entrada y alerta

| Acción | *Endpoint* | Permiso | Formulario y comportamiento |
|--------|------------|---------|------------------------------|
| Entregar (salida) | `POST /student-movements` con `direction = salida`, `picked_up_by` = persona de la tarjeta | `entrega_menor.crear` | `Dialog` con la fotografía de nuevo, método de verificación (`RadioGroup`: «Por la fotografía», «Por el documento», «Por la fotografía y el documento»; con `has_photo = false` solo «Por el documento» está habilitado y preseleccionado, con la explicación visible, `RN-PRL-06`; **con `has_photo = true` y la imagen fallida** al cargar en la tarjeta o en el diálogo (evento `error`: URL caducada o almacenamiento caído), igual: «Por la fotografía» y «Por la fotografía y el documento» deshabilitados, «Por el documento» preseleccionado y la explicación `verification.photoUnavailable` visible — `OPEN-FAM-UNIT-47`, resuelta 2026-11-02; solo cliente, el servidor acepta `documento` siempre; «Volver a cargar la lista» restablece los tres métodos si la imagen carga); «Fuera de horario» (`Checkbox`) que despliega motivo (`medico`, `familiar`, `actividad`, `retraso`, `otro`) y nota (obligatoria con `otro`, ≤ 500); `delivered_by` no se ofrece y se envía `null` (= quien registra; `OPEN-FAM-UNIT-57`). Éxito `201`: el diálogo se cierra y un aviso *polite* persistente dice «Salida registrada: {alumno} con {persona} a las {hora}» (de `occurred_at`) |
| Entrada fuera de horario | `POST /student-movements` con `direction = entrada`, `off_schedule = true` | `entrega_menor.crear` | Motivo y nota; sin persona ni método (`DP-3`) |
| Abrir alerta | `POST /pickup-alerts` (`student_person`, `presenter_description`) | `alerta_entrega.crear` | `Textarea` «Nombre que dice tener y, si lo enseña, su documento» (≤ 500, contador visible). Éxito `201`: pantalla de alerta abierta con **protocolo** (texto `protocol` del servidor, tal cual, en un bloque destacado con `role="region"` y título «Qué hacer ahora») y **teléfonos** `contacts.principal_phone` y `contacts.emergency_phone` como enlaces `tel:`; un teléfono `null` se pinta «No disponible» (sin explicar por qué: puede ser una revocación, `DP-5`). Si además `can('alerta_entrega.actualizar')`, se ofrece registrar la llamada y cerrar (§23.5.4); si no, texto «Avisa a dirección para que registre la llamada y cierre la alerta» (`OPEN-FAM-UNIT-54` A). El alta escribe `read` y gasta el cupo de `prl` (`DP-11`); un `429` se muestra sin reintento, y la alerta ya creada no se pierde (se ofrece abrirla desde «Alertas de entrega») |

**Idempotencia** (`RN-PRL-09`, `DP-4`) [DERIVADA en cliente]: cada apertura de un diálogo de salida, entrada o alerta genera **una** `Idempotency-Key` (`crypto.randomUUID()`, 36 caracteres ASCII visibles) que se reutiliza en todos los reintentos de **ese** envío (doble toque, error de red) y se descarta al cerrar el diálogo o al cambiar el cuerpo. El botón de envío se deshabilita mientras la petición está en curso. Una respuesta con `Idempotency-Replayed: true` se trata como éxito normal. `409 prl.idempotency_mismatch` se muestra y obliga a cerrar y reabrir el diálogo.

**Errores de la salida**: `422 prl.movement.person_not_authorized` ⇒ el diálogo muestra el mensaje del servidor (igual para todas las causas, `OPEN-FAM-UNIT-34`), **no** registra nada y ofrece dos acciones: «Volver a cargar la lista» y, si `alerta_entrega.crear`, «Abrir una alerta». `422 verification_requires_document` ⇒ mensaje junto al método. `422 reason_required` ⇒ junto al motivo.

#### 23.5.4 Alertas (`/conserjeria/alertas`, `/conserjeria/alertas/:publicId`)

- **Listado** `GET /pickup-alerts` (página de 25, `raised_at` desc; filtros `status`, `date`): `DataTable` con alumno, estado (**«Abierta»** con icono `TriangleAlert` / **«Cerrada»** con icono `CircleCheck`, texto siempre), abierta por, fecha, resolución. El listado no lleva teléfonos ni protocolo (`DP-5`), pero devuelve nombres de alumno y de quien abre o cierra: según `DP-11` (enmienda 2026-11-04), si hay resultados escribe una fila `read` (`puerta_alerta`) y gasta el cupo de `prl`; se carga al entrar, sin sondeo ni *prefetch*.
- **Detalle** `GET /pickup-alerts/{publicId}` (bajo demanda: al abrirlo). Abierta: protocolo y teléfonos como en §23.5.3; esta lectura escribe `read` y gasta cupo (`DP-11`). Cerrada: resolución, notas, quién y cuándo; sin teléfonos.
- **Registrar la llamada / cerrar** `PATCH /pickup-alerts/{publicId}` (`alerta_entrega.actualizar`; dirección y administrador por defecto): `principal_contacted_at` (fecha y hora, por defecto ahora; ni futura ni anterior a la apertura, el servidor lo comprueba) que se puede guardar con la alerta abierta; cierre con `resolution` (`no_entregado`, `recogido_por_autorizado`, `autorizacion_puntual_registrada`, `otro`) y `resolution_notes` (≤ 1000). Cerrar pide confirmación («Una alerta cerrada no se puede reabrir», `CA-PRL-008`). **Cada `PATCH` sobre una alerta abierta escribe `read` y gasta el cupo de `prl`** (devuelve los teléfonos, `DP-11`): la interfaz envía uno por acción del usuario (guardar la llamada, cerrar), nunca uno por cambio de campo ni de guardado automático; un `429` se muestra sin reintento. `409 prl.alert.closed` ⇒ mensaje y recarga del detalle (acción explícita).
- Estados de ambas: carga, vacío («No hay alertas»), error, `404`, `403`, `429`.

### 23.6 Datos de menores, de terceros y auditoría visibles en la interfaz

| Dato | Dónde aparece | Regla |
|------|---------------|-------|
| Nombre del alumno | Ficha de familia, búsqueda y lista de puerta, alertas | Nunca en la URL (solo `public_id`), en `history.state`, en `document.title` ni en almacenamiento; entre la búsqueda y la lista de puerta pasa solo por memoria del módulo `prl` (§23.5.2, UI-3); nunca su fotografía (no existe en estos *endpoints*) |
| Fotografía de quien recoge | Lista vigente, lista de puerta, diálogo de salida, asistente | UI-3, UI-4; nunca fuera de estos contextos (limitación de finalidad, §21.4) |
| Documento | Lista y tarjetas: enmascarado; completo solo en `PickupPersonDialog` | `RN-FAM-UNIT-90`; el completo no se copia a avisos, títulos ni `document.title` |
| Teléfonos | Tarjetas, alerta abierta | Enlace `tel:`; nunca en avisos persistentes ni en la URL |
| Descripción de quien se presenta | Alerta | Texto libre acotado; no se repite en avisos |
| Revocación judicial | En ninguna pantalla | UI-5 |
| **Aviso de registro de la consulta** | Encima de la lista vigente, de la lista de puerta, de la ficha de la persona y del detalle de una alerta abierta | Texto fijo «Esta consulta queda registrada con tu usuario, la fecha y la hora» [DERIVADA: informa al personal del efecto de su acción, `RN-FAM-UNIT-92`, `DP-11`]. **Texto de privacidad [NT]**: en es-ES en los cuatro ficheros hasta la revisión humana (§23.8, `OPEN-FAM-UNIT-59` B) |

`document.title` y las migas de pan de las rutas de `prl` usan títulos fijos («Conserjería», «Lista de recogida», «Alerta»), nunca el nombre del alumno ni de una persona [DERIVADA: el título de la pestaña queda en el historial del navegador de un dispositivo compartido].

### 23.7 Accesibilidad (WCAG 2.2 AA, `RNF-UX-002`)

| Criterio | Aplicación |
|----------|------------|
| 1.1.1 Contenido no textual | Toda fotografía de persona lleva `alt` traducido «Fotografía de {persona}»; los iconos de estado acompañan a un texto y llevan `aria-hidden="true"` (`design-system §22` regla 6) |
| 1.3.1 Información y relaciones | Secciones con `<h2>`/`<h3>`; lista de tarjetas como `<ul>`/`<li>`; campos con `<label>` asociada; grupos de radio con `fieldset`/`legend` (o el equivalente de `RadioGroup` con `aria-labelledby`) |
| 1.4.1 Uso del color | Vigente/no vigente, abierta/cerrada, con/sin fotografía y cada base se distinguen por **texto e icono**, no solo por color (`CA-PRL-012`) |
| 1.4.3 / 1.4.11 Contraste | Solo tokens semánticos (`ADR-052`); estados con `success`/`warning`/`destructive` y su `-foreground` |
| 1.4.10 *Reflow* | Usable a 320 px sin desplazamiento horizontal; la tabla de autorizaciones usa el comportamiento responsivo de `@/data-table` |
| 2.1.1 Teclado / 2.4.3 Orden del foco | Todo operable con teclado; el foco entra en el diálogo al abrirlo, queda atrapado y vuelve al botón que lo abrió; en el asistente, el foco va al encabezado de cada paso |
| 2.4.6 / 4.1.2 Nombre accesible | Cada botón de tarjeta o fila incluye el nombre de la persona («Entregar a {persona}», «Retirar la autorización de {persona}») |
| 2.5.8 Tamaño del objetivo (AA 2.2) | ≥ 24 × 24 px como mínimo normativo; en conserjería, 44 × 44 px (`design-system §22` regla 1) |
| 3.3.1 / 3.3.3 Errores | Error de servidor junto al campo con `aria-describedby` y `aria-invalid`; resumen anunciado con `role="alert"` solo para errores bloqueantes |
| 3.3.7 Entrada redundante (AA 2.2) | El asistente conserva lo escrito entre pasos; el documento del paso 1 no se vuelve a pedir |
| 3.1.2 Idioma de las partes | El texto del protocolo de la alerta (`alert.protocol`, es-ES) lleva `lang="es-ES"` cuando la interfaz no esté en español (`OPEN-FAM-UNIT-40`, `-59` B). La marca se calcula comparando el idioma activo con `es`. Los textos **[NT]** ya están traducidos (propuesta de §23.8 aplicada por orden del usuario el 2026-11-06) y no llevan marca |
| 4.1.3 Mensajes de estado | Resultado de búsqueda, carga, salida registrada y alerta abierta anunciados con región *live* `polite`; la alerta abierta, con `assertive` |
| 2.3.3 / movimiento | Sin animaciones propias; respeta `prefers-reduced-motion` (`design-system §4.6`) |

### 23.8 Claves de traducción

Prefijos: `famUnit.pickup.*` en `apps/web/src/modules/fam-unit/locales/*.json` y `prl.*` en `apps/web/src/modules/prl/locales/*.json`. Español con tuteo (como el resto de `fam-unit`); alemán con «Sie»; francés con «vous». Placeholders con la sintaxis de `vue-i18n` (`{persona}` se escribe `{person}` en la clave). Paridad comprobada por `AR-12`/`TranslationParityTest` y `lint:i18n` (`CA-PRL-013`, `CA-FAM-UNIT-143`). **Claves [NT]** (`OPEN-FAM-UNIT-59` **B**, decisión del usuario M6, 2026-11-02): textos de **seguridad o privacidad** que no se traducen automáticamente (`CLAUDE.md §2` punto 9). En `1.14b-c` el implementador las escribe **con el texto es-ES en los cuatro ficheros** (`es`, `en`, `de`, `fr`): paridad de claves sin traducción, como `prl.protocol.minimal`; ni `traductor` ni la sesión las traducen. Las columnas en/de/fr de esas filas son **solo propuesta para el revisor humano**, que las lleva a los ficheros en un **commit aparte, fuera de los tramos del implementador**; `CA-FAM-UNIT-143` se cierra con ese commit (condición del revisor, no del implementador). Las **no [NT]**: es-ES vinculante y propuesta para el resto; con ~110 claves se supera el umbral de ~15, así que en T2 de cada entrega las traduce `traductor` a partir de es-ES (la tabla le sirve de guía). Los enumerados ya traducidos en `fam-unit` (p. ej. tipos de documento, si existen) se reutilizan; el implementador no duplica claves existentes.

#### 23.8.1 `famUnit.pickup.*` (T1-T2 de `1.14b-c1`)

| Clave | es-ES | en | de | fr |
|-------|-------|----|----|----|
| `section.title` | Personas autorizadas a recoger | People authorised to collect | Abholberechtigte Personen | Personnes autorisées à récupérer l'élève |
| `section.chooseStudent` | Alumno | Student | Schüler/in | Élève |
| `list.show` | Ver lista de recogida | Show pickup list | Abholliste anzeigen | Afficher la liste de récupération |
| `list.reload` | Volver a cargar la lista | Reload the list | Liste neu laden | Recharger la liste |
| `list.initial` | Elige un alumno y pulsa «Ver lista de recogida». | Choose a student and press "Show pickup list". | Wählen Sie eine/n Schüler/in und klicken Sie auf „Abholliste anzeigen“. | Choisissez un élève et cliquez sur « Afficher la liste de récupération ». |
| `list.empty` **[NT]** | Nadie puede recoger a este alumno en este momento. | Nobody can collect this student at the moment. | Derzeit darf niemand diese/n Schüler/in abholen. | Personne ne peut récupérer cet élève pour le moment. |
| `list.asOf` | Lista calculada el {date} | List calculated on {date} | Liste berechnet am {date} | Liste calculée le {date} |
| `list.auditNotice` **[NT]** | Esta consulta queda registrada con tu usuario, la fecha y la hora. | This lookup is recorded with your user, the date and the time. | Diese Abfrage wird mit Ihrem Benutzer, Datum und Uhrzeit protokolliert. | Cette consultation est enregistrée avec votre utilisateur, la date et l'heure. |
| `photo.alt` | Fotografía de {person} | Photograph of {person} | Foto von {person} | Photo de {person} |
| `photo.none` | Sin fotografía | No photograph | Kein Foto | Pas de photo |
| `photo.verifyDocument` **[NT]** | Verifica con el documento. | Verify with the identity document. | Prüfen Sie den Ausweis. | Vérifiez avec la pièce d'identité. |
| `photo.unavailable` | Fotografía no disponible | Photograph not available | Foto nicht verfügbar | Photo indisponible |
| `photo.noUpdatePermission` **[NT]** | No tienes permiso para subir la fotografía: la autorización quedará no vigente hasta que alguien con permiso la suba. | You cannot upload the photograph: the authorisation will not be in force until someone with permission uploads it. | Sie dürfen das Foto nicht hochladen: Die Vollmacht ist erst gültig, wenn eine berechtigte Person es hochlädt. | Vous ne pouvez pas téléverser la photo : l'autorisation ne sera pas en vigueur tant qu'une personne habilitée ne l'aura pas fait. |
| `photo.pendingByOther` **[NT]** | Autorización registrada sin fotografía. No es vigente: pide a secretaría que suba la fotografía. | Authorisation recorded without a photograph. It is not in force: ask the office to upload the photograph. | Vollmacht ohne Foto erfasst. Sie ist nicht gültig: Bitten Sie das Sekretariat, das Foto hochzuladen. | Autorisation enregistrée sans photo. Elle n'est pas en vigueur : demandez au secrétariat de téléverser la photo. |
| `basis.tutor` | Tutor/a ({relationship}) | Guardian ({relationship}) | Erziehungsberechtigte/r ({relationship}) | Responsable légal ({relationship}) |
| `basis.tercero` | Autorizado/a | Authorised person | Bevollmächtigte Person | Personne autorisée |
| `basis.puntual` | Solo hoy | Today only | Nur heute | Aujourd'hui seulement |
| `basis.until` | Hasta el {date} | Until {date} | Bis {date} | Jusqu'au {date} |
| `basis.noEnd` | Sin fecha de fin | No end date | Ohne Enddatum | Sans date de fin |
| `relationship.abuelo` | Abuelo/a | Grandparent | Großelternteil | Grand-parent |
| `relationship.personal_apoyo` | Personal de apoyo | Support staff | Betreuungsperson | Personnel d'accompagnement |
| `relationship.otra_familia` | Otra familia | Another family | Andere Familie | Autre famille |
| `relationship.otro` | Otro | Other | Andere | Autre |
| `kind.permanente` | Permanente | Permanent | Dauerhaft | Permanente |
| `kind.puntual` | Puntual (un día) | One-off (one day) | Einmalig (ein Tag) | Ponctuelle (un jour) |
| `channel.presencial` | En persona (papel firmado) | In person (signed form) | Persönlich (unterschriebenes Formular) | En personne (formulaire signé) |
| `channel.telefono` | Por teléfono (con devolución de llamada) | By phone (with call-back) | Telefonisch (mit Rückruf) | Par téléphone (avec rappel) |
| `status.effective` | Vigente | In force | Gültig | En vigueur |
| `status.ineffective` | No vigente: {reason} | Not in force: {reason} | Nicht gültig: {reason} | Pas en vigueur : {reason} |
| `ineffective.sin_foto` | falta la fotografía | photograph missing | Foto fehlt | photo manquante |
| `ineffective.fuera_de_vigencia` | fuera de las fechas | outside its dates | außerhalb des Zeitraums | hors période |
| `ineffective.retirada` | retirada | withdrawn | widerrufen | retirée |
| `ineffective.persona_excluida` | persona excluida | person excluded | Person ausgeschlossen | personne exclue |
| `ineffective.no_vigente` | no vigente | not in force | nicht gültig | pas en vigueur |
| `table.empty` | Este alumno no tiene autorizaciones de terceros. | This student has no third-party authorisations. | Für diese/n Schüler/in gibt es keine Vollmachten für Dritte. | Cet élève n'a aucune autorisation de tiers. |
| `table.columns.person` / `.relationship` / `.kind` / `.validity` / `.status` / `.channel` / `.authorizedAt` / `.withdrawnAt` / `.reason` / `.actions` | Persona / Relación / Tipo / Vigencia / Estado / Canal / Autorizada el / Retirada el / Motivo / Acciones | Person / Relationship / Type / Validity / Status / Channel / Authorised on / Withdrawn on / Reason / Actions | Person / Beziehung / Art / Gültigkeit / Status / Kanal / Bevollmächtigt am / Widerrufen am / Grund / Aktionen | Personne / Lien / Type / Validité / Statut / Canal / Autorisée le / Retirée le / Motif / Actions |
| `actions.new` | Nueva autorización | New authorisation | Neue Vollmacht | Nouvelle autorisation |
| `actions.newDisabledNoPrincipal` | Para autorizar a terceros, la unidad necesita un tutor principal. | To authorise third parties, the family unit needs a main guardian. | Um Dritte zu bevollmächtigen, braucht die Familieneinheit eine/n Haupterziehungsberechtigte/n. | Pour autoriser des tiers, l'unité familiale doit avoir un responsable principal. |
| `actions.newDisabledNoTermsRead` | Para registrar autorizaciones necesitas además permiso para consultar los textos legales (la versión firmada). | To record authorisations you also need permission to view the legal texts (the signed version). | Um Vollmachten zu erfassen, benötigen Sie zusätzlich die Berechtigung, die Rechtstexte (unterzeichnete Version) einzusehen. | Pour enregistrer des autorisations, vous devez aussi pouvoir consulter les textes juridiques (la version signée). |
| `actions.withdraw` | Retirar la autorización de {person} para {student} | Withdraw {person}'s authorisation for {student} | Vollmacht von {person} für {student} widerrufen | Retirer l'autorisation de {person} pour {student} |
| `actions.editValidity` | Cambiar la fecha de fin de {person} | Change {person}'s end date | Enddatum von {person} ändern | Modifier la date de fin de {person} |
| `actions.uploadPhoto` | Subir fotografía de {person} | Upload {person}'s photograph | Foto von {person} hochladen | Téléverser la photo de {person} |
| `actions.removePhoto` | Quitar la fotografía de {person} | Remove {person}'s photograph | Foto von {person} entfernen | Supprimer la photo de {person} |
| `actions.viewPerson` | Ver los datos de {person} | View {person}'s details | Daten von {person} anzeigen | Voir les données de {person} |
| `confirmWithdraw.title` | ¿Retirar la autorización de {person}? | Withdraw {person}'s authorisation? | Vollmacht von {person} widerrufen? | Retirer l'autorisation de {person} ? |
| `confirmWithdraw.description` **[NT]** | Desde ahora no podrá recoger a {student}. La retirada no se puede deshacer: para volver a autorizarle, crea una autorización nueva. | From now on they cannot collect {student}. This cannot be undone: to authorise them again, create a new authorisation. | Ab sofort darf diese Person {student} nicht mehr abholen. Dies kann nicht rückgängig gemacht werden: Legen Sie für eine erneute Berechtigung eine neue Vollmacht an. | Dès maintenant, cette personne ne pourra plus récupérer {student}. Ce retrait est définitif : pour l'autoriser à nouveau, créez une nouvelle autorisation. |
| `confirmRemovePhoto.description` **[NT]** | Sin fotografía, las autorizaciones de un tercero dejan de ser vigentes. | Without a photograph, a third party's authorisations stop being in force. | Ohne Foto sind die Vollmachten einer dritten Person nicht mehr gültig. | Sans photo, les autorisations d'un tiers ne sont plus en vigueur. |
| `wizard.title` | Nueva persona autorizada | New authorised person | Neue bevollmächtigte Person | Nouvelle personne autorisée |
| `wizard.steps.person` / `.authorization` / `.photo` | 1. Persona / 2. Autorización / 3. Fotografía | 1. Person / 2. Authorisation / 3. Photograph | 1. Person / 2. Vollmacht / 3. Foto | 1. Personne / 2. Autorisation / 3. Photo |
| `wizard.next` / `.back` / `.finish` / `.skipPhoto` | Siguiente / Atrás / Terminar / Cerrar sin fotografía | Next / Back / Finish / Close without photograph | Weiter / Zurück / Fertig / Ohne Foto schließen | Suivant / Retour / Terminer / Fermer sans photo |
| `person.documentType` / `.documentNumber` / `.search` / `.useExisting` / `.givenName` / `.familyName1` / `.familyName2` / `.phone` | Tipo de documento / Número de documento / Buscar / Usar esta persona / Nombre / Primer apellido / Segundo apellido / Teléfono | Document type / Document number / Search / Use this person / First name / First surname / Second surname / Phone | Ausweisart / Ausweisnummer / Suchen / Diese Person verwenden / Vorname / Erster Nachname / Zweiter Nachname / Telefon | Type de pièce / Numéro de pièce / Rechercher / Utiliser cette personne / Prénom / Premier nom / Second nom / Téléphone |
| `person.notFound` | No hay ninguna persona con ese documento. Completa sus datos. | No person has that document. Fill in their details. | Keine Person mit diesem Ausweis. Bitte Daten ergänzen. | Aucune personne avec cette pièce. Complétez ses données. |
| `person.reused` | Ya existía una persona con ese documento; se usará la existente sin cambiar sus datos. | A person with that document already existed; the existing one will be used without changing their details. | Eine Person mit diesem Ausweis existierte bereits; sie wird ohne Änderung ihrer Daten verwendet. | Une personne avec cette pièce existait déjà ; elle sera utilisée sans modifier ses données. |
| `person.dataMismatch` | Los datos que has escrito no coinciden con los registrados; revísalos después en la ficha de la persona. | The details you entered do not match those on record; review them later in the person's record. | Die eingegebenen Daten stimmen nicht mit den gespeicherten überein; prüfen Sie sie später in den Personendaten. | Les données saisies ne correspondent pas à celles enregistrées ; vérifiez-les ensuite dans la fiche de la personne. |
| `person.documentReadOnly` | El documento no se puede cambiar. | The document cannot be changed. | Der Ausweis kann nicht geändert werden. | La pièce d'identité ne peut pas être modifiée. |
| `person.notCorrectable` | Esta persona no se puede corregir desde aquí; si tiene cuenta de usuario, se corrige en Usuarios. | This person cannot be corrected here; if they have a user account, correct it in Users. | Diese Person kann hier nicht korrigiert werden; hat sie ein Benutzerkonto, korrigieren Sie sie unter Benutzer. | Cette personne ne peut pas être corrigée ici ; si elle a un compte utilisateur, corrigez-la dans Utilisateurs. |
| `authorization.student` / `.relationship` / `.kind` / `.validFrom` / `.validUntil` / `.reason` / `.channel` / `.termsVersion` / `.authorizedAt` / `.authorizedBy` | Alumno / Relación / Tipo / Desde / Hasta (opcional) / Motivo / Canal / Texto firmado (versión) / Fecha y hora de la firma o la llamada / Autoriza | Student / Relationship / Type / From / Until (optional) / Reason / Channel / Signed text (version) / Date and time of signature or call / Authorised by | Schüler/in / Beziehung / Art / Ab / Bis (optional) / Grund / Kanal / Unterzeichneter Text (Version) / Datum und Uhrzeit der Unterschrift oder des Anrufs / Bevollmächtigt durch | Élève / Lien / Type / Du / Au (facultatif) / Motif / Canal / Texte signé (version) / Date et heure de la signature ou de l'appel / Autorisé par |
| `authorization.termsVersionLabel` | Versión {number} ({state}) | Version {number} ({state}) | Version {number} ({state}) | Version {number} ({state}) |
| `authorization.noPublishedText` | No hay ningún texto de autorización de recogida publicado. Pide a administración que lo publique. | No pickup authorisation text is published. Ask the administration to publish it. | Es ist kein Text für Abholvollmachten veröffentlicht. Bitten Sie die Verwaltung, ihn zu veröffentlichen. | Aucun texte d'autorisation de récupération n'est publié. Demandez à l'administration de le publier. |
| `authorization.telefonoOnlyPuntual` | Por teléfono solo se registran autorizaciones de un día. | Phone authorisations can only be for a single day. | Telefonisch sind nur eintägige Vollmachten möglich. | Par téléphone, seules les autorisations d'un jour sont possibles. |
| `photo.stepNotice` **[NT]** | Hasta que subas la fotografía, esta autorización no es vigente. | Until you upload the photograph, this authorisation is not in force. | Bis Sie das Foto hochladen, ist diese Vollmacht nicht gültig. | Tant que vous n'avez pas téléversé la photo, cette autorisation n'est pas en vigueur. |
| `photo.file` / `.hint` / `.tooLarge` / `.wrongType` / `.keep` / `.replace` | Fotografía / JPEG, PNG o WebP; hasta 5 MB. / El fichero supera 5 MB. / Solo se admiten JPEG, PNG o WebP. / Conservar la actual / Sustituir | Photograph / JPEG, PNG or WebP; up to 5 MB. / The file exceeds 5 MB. / Only JPEG, PNG or WebP are accepted. / Keep current / Replace | Foto / JPEG, PNG oder WebP; bis 5 MB. / Die Datei ist größer als 5 MB. / Nur JPEG, PNG oder WebP. / Aktuelles behalten / Ersetzen | Photo / JPEG, PNG ou WebP ; 5 Mo maximum. / Le fichier dépasse 5 Mo. / Seuls JPEG, PNG ou WebP sont acceptés. / Conserver l'actuelle / Remplacer |
| `states.notFound` / `.forbidden` | No se encuentra esta información. / No tienes permiso para ver esta información. | This information cannot be found. / You do not have permission to view this information. | Diese Information wurde nicht gefunden. / Sie haben keine Berechtigung, diese Information anzuzeigen. | Information introuvable. / Vous n'avez pas l'autorisation de consulter cette information. |

(`photo.hint` y `photo.tooLarge` escriben fijos los 5 MB de `D-57` como ayuda; el servidor manda, `OPEN-FAM-UNIT-60` A, resuelta 2026-11-02.)

#### 23.8.2 `prl.*` (T1-T2 de `1.14b-c2`)

| Clave | es-ES | en | de | fr |
|-------|-------|----|----|----|
| `nav.door` / `nav.alerts` | Conserjería / Alertas de entrega | Front desk / Release alerts | Empfang / Übergabe-Warnungen | Accueil / Alertes de remise |
| `door.title` / `door.studentTitle` / `alert.title` | Conserjería / Lista de recogida / Alerta | Front desk / Pickup list / Alert | Empfang / Abholliste / Warnung | Accueil / Liste de récupération / Alerte |
| `search.label` | Buscar alumno por nombre o apellidos | Search student by name or surname | Schüler/in nach Vor- oder Nachname suchen | Rechercher un élève par prénom ou nom |
| `search.minChars` | Escribe al menos 2 letras. | Type at least 2 letters. | Geben Sie mindestens 2 Buchstaben ein. | Saisissez au moins 2 lettres. |
| `search.results` | {count} alumno \| {count} alumnos | {count} student \| {count} students | {count} Schüler/in \| {count} Schüler/innen | {count} élève \| {count} élèves |
| `search.empty` | No hay ningún alumno con ese nombre. | No student with that name. | Kein/e Schüler/in mit diesem Namen. | Aucun élève portant ce nom. |
| `door.asOf` | Lista calculada a las {time} | List calculated at {time} | Liste berechnet um {time} | Liste calculée à {time} |
| `door.empty` **[NT]** | Nadie puede recoger a este alumno en este momento. No lo entregues y avisa a dirección. | Nobody can collect this student at the moment. Do not release them and inform the management. | Derzeit darf niemand diese/n Schüler/in abholen. Nicht übergeben und die Schulleitung informieren. | Personne ne peut récupérer cet élève pour le moment. Ne le remettez pas et prévenez la direction. |
| `door.onlyListed` **[NT]** | No entregues al alumno a nadie que no esté en esta lista. | Do not release the student to anyone who is not on this list. | Übergeben Sie das Kind niemandem, der nicht auf dieser Liste steht. | Ne remettez l'élève à personne qui ne figure pas sur cette liste. |
| `door.auditNotice` **[NT]** | (igual que `famUnit.pickup.list.auditNotice`) | … | … | … |
| `door.notListed` | Quien se presenta no está en la lista | The person is not on the list | Die Person steht nicht auf der Liste | La personne ne figure pas sur la liste |
| `door.deliver` | Entregar a {person} | Release to {person} | An {person} übergeben | Remettre à {person} |
| `door.entryOffSchedule` | Registrar entrada fuera de horario | Record off-schedule entry | Eintritt außerhalb der Zeiten erfassen | Enregistrer une entrée hors horaire |
| `verification.legend` | Cómo has comprobado su identidad | How you verified their identity | Wie Sie die Identität geprüft haben | Comment vous avez vérifié son identité |
| `verification.foto` / `.documento` / `.foto_y_documento` | Por la fotografía / Por el documento / Por la fotografía y el documento | By photograph / By identity document / By photograph and document | Anhand des Fotos / Anhand des Ausweises / Anhand von Foto und Ausweis | Par la photo / Par la pièce d'identité / Par la photo et la pièce |
| `verification.documentOnly` **[NT]** | Esta persona no tiene fotografía: solo puedes verificar con el documento. | This person has no photograph: you can only verify with the document. | Diese Person hat kein Foto: Prüfen Sie nur anhand des Ausweises. | Cette personne n'a pas de photo : vérifiez uniquement avec la pièce d'identité. |
| `movement.offSchedule` / `.reason` / `.notes` | Fuera de horario / Motivo / Nota | Off schedule / Reason / Note | Außerhalb der Zeiten / Grund / Notiz | Hors horaire / Motif / Note |
| `reason.medico` / `.familiar` / `.actividad` / `.retraso` / `.otro` | Médico / Familiar / Actividad / Retraso / Otro | Medical / Family / Activity / Late arrival / Other | Arzt / Familie / Aktivität / Verspätung / Sonstiges | Médical / Familial / Activité / Retard / Autre |
| `direction.salida` / `.entrada` | Salida / Entrada | Exit / Entry | Ausgang / Eingang | Sortie / Entrée |
| `basis.tutor` / `.tercero` / `.puntual` | Tutor/a / Autorizado/a / Solo hoy | Guardian / Authorised person / Today only | Erziehungsberechtigte/r / Bevollmächtigte Person / Nur heute | Responsable légal / Personne autorisée / Aujourd'hui seulement |
| `verification.photoUnavailable` **[NT]** | No se puede mostrar la fotografía: verifica solo con el documento. | The photograph cannot be shown: verify with the document only. | Das Foto kann nicht angezeigt werden: Prüfen Sie nur anhand des Ausweises. | La photo ne peut pas être affichée : vérifiez uniquement avec la pièce d'identité. |
| `movement.recorded` | Salida registrada: {student} con {person} a las {time}. | Exit recorded: {student} with {person} at {time}. | Ausgang erfasst: {student} mit {person} um {time}. | Sortie enregistrée : {student} avec {person} à {time}. |
| `movement.recordedNoStudent` | Salida registrada con {person} a las {time}. | Exit recorded with {person} at {time}. | Ausgang mit {person} um {time} erfasst. | Sortie enregistrée avec {person} à {time}. |
| `movement.entryRecorded` | Entrada registrada a las {time}. | Entry recorded at {time}. | Eingang erfasst um {time}. | Entrée enregistrée à {time}. |
| `movement.submit` / `.cancel` | Registrar / Cancelar | Record / Cancel | Erfassen / Abbrechen | Enregistrer / Annuler |
| `movement.rejectedActions` | Volver a cargar la lista / Abrir una alerta | Reload the list / Open an alert | Liste neu laden / Warnung öffnen | Recharger la liste / Ouvrir une alerte |
| `alert.presenterLabel` | Nombre que dice tener y, si lo enseña, su documento | Name they give and, if shown, their document | Angegebener Name und, falls vorgezeigt, Ausweis | Nom déclaré et, si elle la présente, sa pièce d'identité |
| `alert.open` | Abrir alerta | Open alert | Warnung öffnen | Ouvrir l'alerte |
| `alert.protocolTitle` **[NT]** | Qué hacer ahora | What to do now | Was jetzt zu tun ist | Que faire maintenant |
| `alert.phones.principal` / `.emergency` / `.unavailable` | Tutor principal / Contacto de emergencia / No disponible | Main guardian / Emergency contact / Not available | Haupterziehungsberechtigte/r / Notfallkontakt / Nicht verfügbar | Responsable principal / Contact d'urgence / Indisponible |
| `alert.callManagement` **[NT]** | Avisa a dirección para que registre la llamada y cierre la alerta. | Inform the management so they record the call and close the alert. | Informieren Sie die Schulleitung, damit sie den Anruf erfasst und die Warnung schließt. | Prévenez la direction pour qu'elle enregistre l'appel et clôture l'alerte. |
| `alert.status.abierta` / `.cerrada` | Abierta / Cerrada | Open / Closed | Offen / Geschlossen | Ouverte / Clôturée |
| `alert.principalContactedAt` / `.saveCall` | Hora de la llamada al tutor principal / Guardar la llamada | Time of call to main guardian / Save call | Uhrzeit des Anrufs bei der/dem Haupterziehungsberechtigten / Anruf speichern | Heure de l'appel au responsable principal / Enregistrer l'appel |
| `alert.resolution` / `.resolutionNotes` / `.close` | Resolución / Notas de la resolución / Cerrar la alerta | Resolution / Resolution notes / Close alert | Lösung / Notizen zur Lösung / Warnung schließen | Résolution / Notes de résolution / Clôturer l'alerte |
| `resolution.no_entregado` / `.recogido_por_autorizado` / `.autorizacion_puntual_registrada` / `.otro` | No entregado / Recogido por una persona autorizada / Autorización puntual registrada / Otro | Not released / Collected by an authorised person / One-off authorisation recorded / Other | Nicht übergeben / Von bevollmächtigter Person abgeholt / Einmalige Vollmacht erfasst / Sonstiges | Non remis / Récupéré par une personne autorisée / Autorisation ponctuelle enregistrée / Autre |
| `alert.confirmClose` | Una alerta cerrada no se puede reabrir. | A closed alert cannot be reopened. | Eine geschlossene Warnung kann nicht wieder geöffnet werden. | Une alerte clôturée ne peut pas être rouverte. |
| `alerts.empty` | No hay alertas. | There are no alerts. | Keine Warnungen. | Aucune alerte. |
| `alerts.columns.student` / `.status` / `.raisedBy` / `.raisedAt` / `.resolution` | Alumno / Estado / Abierta por / Fecha / Resolución | Student / Status / Opened by / Date / Resolution | Schüler/in / Status / Geöffnet von / Datum / Lösung | Élève / Statut / Ouverte par / Date / Résolution |
| `photo.alt` / `.none` / `.unavailable` | (como `famUnit.pickup.photo.*`) | … | … | … |
| `states.notFound` / `.forbidden` / `.studentNotFound` | No se encuentra esta información. / No tienes permiso para ver esta información. / No se encuentra este alumno. | … / … / This student cannot be found. | … / … / Diese/r Schüler/in wurde nicht gefunden. | … / … / Élève introuvable. |

«…» = mismo texto que la clave homónima de `famUnit.pickup.*` en ese idioma (se duplica, no se importa: `AR-11`). El texto del **protocolo** no es una clave de la SPA: lo devuelve el servidor (`prl.protocol.minimal`, `DP-5`) y la SPA lo pinta tal cual (`OPEN-FAM-UNIT-40`, `-59`).

### 23.9 Criterios de aceptación de la interfaz

Vitest salvo los marcados **[E2E real]** (Playwright contra la API real en ejecución, cookie de sesión y CSRF, datos de `REQ-SEED`, `CLAUDE.md §3`). Cada test cita su ID.

**Personas autorizadas (`fam-unit`, `REQ-FAM-UNIT-005`)**

- **CA-FAM-UNIT-132** [`INV-002`, `RN-CORE-61`] — *Dado* un usuario sin `autorizado_recogida.leer` en `/me.permissions`, *cuando* abre `/familias/:publicId`, *entonces* la sección «Personas autorizadas» no existe en el DOM y no se ha hecho ninguna petición a `/pickup-*`; *y dado* `.leer` sin `.crear`/`.actualizar`/`.eliminar`, *entonces* no hay botón de alta ni acciones de fila.
- **CA-FAM-UNIT-133** [`RN-FAM-UNIT-92`, `-93`, UI-2] — *Dado* la ficha de una unidad con tres alumnos, *cuando* se monta la sección, *entonces* no hay ninguna petición a `/pickup-lists/*` ni a `/pickup-persons*`; *y cuando* se pulsa «Ver lista de recogida» para un alumno, *entonces* hay **exactamente una** petición a `GET /pickup-lists/{ese alumno}` y ninguna más pasados 6 minutos (temporizadores simulados).
- **CA-FAM-UNIT-134** [`RN-FAM-UNIT-84`, `-90`, `D-63`, UI-4, UI-5] — *Dado* una lista con un tutor sin foto, un tercero con foto y una puntual, *entonces* el tercero muestra `<img alt="Fotografía de {nombre}">`, el tutor muestra «Sin fotografía» y «Verifica con el documento» en texto, cada base tiene etiqueta de texto, el documento se pinta tal como llega enmascarado, y no aparece ninguna palabra relativa a revocación; *y cuando* el `<img>` emite `error`, *entonces* se sustituye por «Fotografía no disponible» con el botón «Volver a cargar la lista», sin petición automática.
- **CA-FAM-UNIT-135** [`D-68`, `D-53`] — *Dado* autorizaciones con `ineffective_reason` `sin_foto`, `no_vigente` y `persona_excluida`, *entonces* el estado se pinta «No vigente: {causa}» con icono y texto para cada una; *y dado* respuestas sin `reason`, *entonces* la columna «Motivo» no se pinta.
- **CA-FAM-UNIT-136** [`OPEN-FAM-UNIT-48`, `D-52`, `RN-FAM-UNIT-85`, `-89`] — *Dado* el asistente, *cuando* se completa, *entonces* las peticiones salen en el orden `POST /pickup-persons` → `POST /pickup-authorizations` (con `authorized_by` = el tutor principal de la unidad, mostrado sin selector) → `PUT …/photo`; *y dado* `200 reused = true, data_mismatch = true`, *entonces* se muestran los dos avisos y el paso 2 continúa con esa persona; *y dado* una unidad sin tutor principal, *entonces* el botón de alta está deshabilitado con su explicación visible y asociada por `aria-describedby`; *y dado* un `422 pickup.text_version_invalid` en el paso 2, *entonces* su mensaje aparece junto al selector de versión y el asistente no avanza.
- **CA-FAM-UNIT-137** [`RN-FAM-UNIT-84`, `RN-FAM-UNIT-83`] — *Dado* el paso de fotografía, *cuando* se cierra sin subirla, *entonces* la autorización aparece en la tabla como no vigente con la acción «Subir fotografía de {persona}»; *y dado* un fichero de 6 MB o un `.gif`, *entonces* no se envía y se muestra el aviso en cliente; *y dado* un `413`, `415`, `422 fam_unit.photo.type_mismatch` o `422 fam_unit.photo.dimensions` del servidor, *entonces* su mensaje aparece junto al campo y la autorización no cambia en pantalla.
- **CA-FAM-UNIT-138** [`OPEN-FAM-UNIT-35`, `D-60`] — *Dado* el paso de autorización, *cuando* el tipo es `permanente`, *entonces* el canal `telefono` está deshabilitado con su explicación; *y cuando* es `puntual`, *entonces* `valid_until` no se pide, el motivo es obligatorio y `telefono` se puede elegir; *y dado* un `422 channel_requires_puntual` o `text_not_published` del servidor, *entonces* se muestra junto al campo correspondiente.
- **CA-FAM-UNIT-139** [`RN-FAM-UNIT-87`, `D-61`, `RN-CORE-64`] — *Dado* una autorización vigente, *cuando* se pulsa «Retirar…», *entonces* aparece la confirmación con el texto de irreversibilidad y solo tras confirmar sale `POST …/withdrawal`; *y dado* un `409 invalid_transition`, *entonces* se muestra y la fila no cambia; *y dado* una `puntual` o una retirada, *entonces* no se ofrece «Cambiar la fecha de fin»; *y dado* un `409 pickup.withdrawn` al guardar la fecha de fin, *entonces* el diálogo muestra el mensaje del servidor, no aplica el cambio en la fila y ofrece recargar la tabla sin hacerlo solo.
- **CA-FAM-UNIT-140** [`RN-FAM-UNIT-89`, `-90`, `D-66`, `CA-FAM-UNIT-130`] — *Dado* la ficha de una persona, *entonces* se abre solo al pulsar «Ver los datos de {persona}» (una petición `GET /pickup-persons/{p}`), el documento completo es de solo lectura y no aparece en avisos ni en `document.title`; *y dado* un `404` al corregir, *entonces* se muestra `person.notCorrectable` sin distinguir la causa.
- **CA-FAM-UNIT-141** [UI-3, §21.10] (c1·T1) — *Dado* la sección tras cargar la lista vigente y la tabla, *entonces* `localStorage`, `sessionStorage`, `route.fullPath`, `history.state` y `document.title` no contienen nombres, documentos, teléfonos ni URL firmadas (test que inspecciona los cinco).
- **CA-FAM-UNIT-144** [UI-3, §21.10, `D-66`] (c1·T2) — *Dado* la ficha de una persona abierta (documento completo), una corrección de datos y una subida de fotografía con vista previa, *entonces* las mismas cinco fuentes de `CA-FAM-UNIT-141` no contienen el documento completo, el teléfono ni la URL firmada o de objeto, y la URL de vista previa (`blob:`) se ha liberado al cerrar el diálogo.
- **CA-FAM-UNIT-145** [`OPEN-FAM-UNIT-55`, `INV-002`] (c1·T2) — *Dado* un usuario con `autorizado_recogida.crear` y sin `texto_legal.leer`, *entonces* «Nueva autorización» está deshabilitado con `actions.newDisabledNoTermsRead` asociado por `aria-describedby` y no se hace ninguna petición a `/terms-versions`; *y dado* ambos permisos, *cuando* se abre el asistente, *entonces* sale una petición `GET /terms-versions?kind=autorizacion_recogida&status=publicada,retirada` y la publicada vigente queda preseleccionada.
- **CA-FAM-UNIT-146** [`RN-FAM-UNIT-84`, `INV-002`] (c1·T2) — *Dado* un usuario con `autorizado_recogida.crear`, `texto_legal.leer` y sin `.actualizar`, *cuando* completa el asistente, *entonces* el paso 2 muestra `photo.noUpdatePermission` antes de enviar, no se ofrece búsqueda por documento, el paso 3 no ofrece subida y muestra `photo.pendingByOther`, no sale ninguna petición `PUT …/photo`, y la fila resultante de la tabla no tiene acción de fotografía.
- **CA-FAM-UNIT-147** [`REQ-FAM-UNIT-002`, `REQ-PRL-004`, `INV-012`, issue #537] (Concurrency) — *Dado* una baja de tutor en curso (tutor y unidad bloqueados, vínculos aún no) y una revocación de vínculo de ese tutor lanzada por un segundo proceso, *cuando* la baja toma después los vínculos, *entonces* ninguna de las dos operaciones falla con `40P01`: la revocación espera, se completa con `status = revocado` y `principal_cleared` coherente, o responde `404`/`409 invalid_transition` si la baja la precede. Orden canónico de bloqueo de `fam_unit`: tutor → unidad → vínculo (`REQ-PRL/operacion.md §12.6b`).
- **CA-FAM-UNIT-142** [E2E real] [`REQ-FAM-UNIT-005`, `CA-FAM-UNIT-111`, `-117`, `-120`] — *Dado* un usuario de secretaría de `REQ-SEED` en navegador real contra la API real, *cuando* da de alta un tercero (persona → autorización → foto sintética sin rostro), *entonces* tras subir la foto la autorización pasa a «Vigente» y la persona figura en la lista vigente con su `alt`; *y cuando* la retira, *entonces* deja de figurar en la siguiente lectura; *y* todos los controles usados son alcanzables con teclado, tienen nombre accesible y los estados no dependen solo del color. Se registra si el almacenamiento fue Garage (S3 de desarrollo, `ADR-076`) o disco local (`D-67`).
- **CA-FAM-UNIT-143** [`INV-009`, `AR-12`] — *Dado* las claves `famUnit.pickup.*` en `es`, *entonces* existen en `en`, `de` y `fr` y `lint:i18n` no encuentra literales en los componentes nuevos (comprobable al final de c1·T2, con las **[NT]** en es-ES en los cuatro ficheros, `OPEN-FAM-UNIT-59` B); *y* las claves **[NT]** de en/de/fr contienen el texto revisado por una persona. **Condición de cierre, no del implementador**: esta última parte la cumple el commit aparte del revisor humano (§23.8); hasta entonces el criterio queda abierto y se anota en el informe del paso.

**Conserjería (`prl`, `REQ-PRL-004`)**

- **CA-PRL-014** [`RMOD-008`, `INV-002`, `CA-PRL-009`] — *Dado* un usuario sin `entrega_menor.leer`, *entonces* no ve «Conserjería» en el menú y al navegar a `/conserjeria` obtiene la pantalla de sin permiso sin peticiones a `/door/*`; *y dado* `prl` descontratado (sin sus permisos en `/me`), *entonces* las entradas desaparecen; *y dado* `.leer` sin `entrega_menor.crear`, *entonces* no hay botones «Entregar a…» ni de entrada fuera de horario; *y* sin `alerta_entrega.crear`, no hay «Quien se presenta no está en la lista».
- **CA-PRL-015** [UI-3, `REQ-PRL/api.md §8.7`] — *Dado* la búsqueda, *cuando* se escribe 1 carácter, *entonces* no hay petición y se ve la ayuda; *cuando* se escriben 2 o más y se espera, *entonces* hay una petición `GET /door/students?q=` y la anterior en vuelo se cancela; *y* el término y el nombre del alumno elegido no aparecen en `route.fullPath`, `history.state`, `document.title`, `localStorage` ni `sessionStorage`, ni antes ni después de navegar a su lista; *y* un resultado vacío muestra su estado.
- **CA-PRL-016** [`RN-PRL-10`, `CA-PRL-010`, UI-2] — *Dado* la entrada en `/conserjeria/alumnos/:id`, *entonces* hay exactamente una petición a la lista de puerta y ninguna más sin acción del usuario; `document.title` no contiene el nombre del alumno.
- **CA-PRL-017** [`RN-PRL-06`, `CA-PRL-006`] — *Dado* una persona con `has_photo = false`, *cuando* se abre «Entregar a…», *entonces* solo «Por el documento» está habilitado y preseleccionado y la explicación es visible; *y dado* `has_photo = true` con la imagen cargada, los tres métodos están habilitados.
- **CA-PRL-018** [`RN-PRL-09`, `DP-4`, `CA-PRL-005`] — *Dado* el diálogo de salida, *cuando* el primer envío falla por red y se reintenta, *entonces* ambas peticiones llevan la **misma** `Idempotency-Key`; *y cuando* se cierra y se reabre, *entonces* la clave es distinta; *y* el botón está deshabilitado mientras hay petición en curso; *y* una respuesta con `Idempotency-Replayed: true` se muestra como éxito.
- **CA-PRL-019** [`RN-PRL-02`, `OPEN-FAM-UNIT-34`, `CA-PRL-002`] — *Dado* un `422 prl.movement.person_not_authorized`, *entonces* se muestra el mensaje del servidor, no se anuncia ninguna salida, y se ofrecen «Volver a cargar la lista» y (con permiso) «Abrir una alerta»; la interfaz no muestra ningún texto distinto según la causa.
- **CA-PRL-020** [`RN-PRL-07`, `DP-3`, `CA-PRL-007`] — *Dado* «Fuera de horario» marcado sin motivo, o con `otro` sin nota, *entonces* el envío no sale (ayuda en cliente) y el `422 reason_required` del servidor, si llega, se pinta junto al campo; *y* la entrada fuera de horario envía `direction = entrada` sin `picked_up_by` ni `verification_method`.
- **CA-PRL-021** [`RN-PRL-08`, `DP-5`, `OPEN-FAM-UNIT-33`] — *Dado* un `201` de `POST /pickup-alerts` con `protocol` y `contacts` (uno `null`), *entonces* se pinta el protocolo tal cual en una región con título, el teléfono presente como enlace `tel:` y el ausente como «No disponible», con anuncio `assertive`; *y dado* un usuario sin `alerta_entrega.actualizar`, *entonces* no se ofrecen la llamada ni el cierre y aparece `alert.callManagement`.
- **CA-PRL-022** [`CA-PRL-008`, `DP-6`] — *Dado* una alerta abierta y un usuario con `alerta_entrega.actualizar`, *cuando* guarda la hora de la llamada, *entonces* sale `PATCH` con solo `principal_contacted_at`; *cuando* cierra con resolución, *entonces* se pide confirmación y, tras el `200`, el detalle se muestra cerrado sin teléfonos ni protocolo; *y dado* un `409 prl.alert.closed`, *entonces* se muestra y se ofrece recargar; *y* cada acción del usuario produce exactamente un `PATCH` (ninguno por cambio de campo), porque cada uno sobre alerta abierta escribe `read` y gasta cupo (`DP-11`); un `429` se muestra sin reintento.
- **CA-PRL-024** [`OPEN-FAM-UNIT-47`, `RN-PRL-06`] — *Dado* una persona con `has_photo = true` cuya imagen emite `error` (URL caducada o almacenamiento caído), *cuando* se abre «Entregar a…», *entonces* «Por la fotografía» y «Por la fotografía y el documento» están deshabilitados, «Por el documento» preseleccionado y `verification.photoUnavailable` visible; el envío lleva `verification_method = documento`; *y cuando* tras «Volver a cargar la lista» la imagen carga, *entonces* los tres métodos vuelven a estar habilitados.
- **CA-PRL-025** [`OPEN-FAM-UNIT-58`, UI-3] — *Dado* que se llega a `/conserjeria/alumnos/:id` desde la búsqueda, *entonces* la cabecera muestra el nombre y el código de unidad; *y dado* que se llega por URL directa o tras recargar, *entonces* la cabecera dice solo «Lista de recogida», el aviso de salida usa `movement.recordedNoStudent` y `history.state` no contiene el nombre en ningún caso.
- **CA-PRL-023** [`WCAG 1.4.1`, `1.1.1`] — *Dado* el listado de alertas y la lista de puerta, *entonces* «Abierta»/«Cerrada», «Vigente», las bases y «Sin fotografía» llevan texto además de icono y color, y toda fotografía tiene `alt` no vacío.
- **CA-PRL-012** (existente, [E2E real]) — se implementa en `apps/web/e2e/` contra la API real con un conserje de `REQ-SEED` (`conserjeria_pas`): busca, abre la lista, verifica por foto y registra la salida (comprobando el `201` y el aviso), intenta registrar a alguien que no figura (por la API dentro del mismo *spec*, ya que la interfaz no lo permite: `RN-PRL-03`) y abre la alerta; comprueba `alt`, nombres accesibles, foco del diálogo y que los estados no dependen solo del color. Después, un segundo usuario con `alerta_entrega.actualizar` registra la llamada y cierra la alerta (`CA-PRL-022` de extremo a extremo). **Ese segundo usuario es el administrador del centro** de la siembra que ya crea `apps/web/scripts/e2e-real-prl.sh` (administrador, conserje y secretaría; secretaría no tiene `alerta_entrega.actualizar`, `REQ-PRL/permisos.md §8.4`) [DERIVADA, B9]: no hace falta ampliar el *seed* en c2·T3. Dirección queda cubierta por el criterio de permisos (`CA-PRL-009`, `CA-PRL-014`), no por este E2E.
- **CA-PRL-013** (existente) — se extiende a `apps/web/src/modules/prl/locales/*.json` (paridad y `lint:i18n`) y a `AR-11` (el módulo web `prl` no importa internos de `fam-unit`).

### 23.10 Partición en tramos y entregas

> `1.14b-c1` ya está implementada (tramos T1 a T3 hechos); el estado y las decisiones de detalle están en §24. Los tramos de `1.14b-c2` siguen siendo los previstos.

**Dimensionado.** Con la referencia de `CLAUDE.md §2` («≤ 3 tramos de ~60-100 llamadas por entrega») y la estimación de esta especificación, los cuatro tramos previstos **no caben bien**: T1 de la propuesta original (sección completa con asistente de tres pasos, cuatro diálogos, cliente, tipos, ~60 claves en cuatro idiomas y sus tests) se estima en 120-150 llamadas, y las dos mitades (`fam-unit` y `prl`) necesitan **cada una** su E2E real (`CLAUDE.md §3`). `1.14b-c` se parte en dos entregas de tres tramos, `1.14b-c1` y `1.14b-c2` (`OPEN-FAM-UNIT-61` A, resuelta 2026-11-02). Cada criterio está en el tramo que construye lo que prueba. **Traducciones**: en el T2 de cada entrega, `traductor` completa en/de/fr **solo de las claves no [NT]**; las **[NT]** se escriben con el texto es-ES en los cuatro ficheros (`OPEN-FAM-UNIT-59` B) y su traducción la incorpora el revisor humano en un commit aparte, fuera de estos tramos.

| Entrega · tramo | Contenido | Lee (y nada más) | Cierra con |
|-----------------|-----------|------------------|------------|
| **`1.14b-c1` · T1** lectura | `fam-unit/api/pickup.ts` (los 13 *endpoints* tipados, `apiFetch`, multipart para `PUT …/photo`), tipos en `types/index.ts`, `PickupPersonsSection`, `PickupListPanel`, `PickupPersonCard`, `PickupAuthorizationsTable` (sin acciones), estados de §23.4.5, claves `famUnit.pickup.*` de lectura en es-ES | §23.1, §23.2, §23.4.1, §23.4.2 (filas de lectura), §23.4.4, §23.4.5, §23.6, §23.7, §23.8.1 (claves de lectura); `api.md §8.1`-`§8.3`; `openapi/paths/fam-unit.yaml` (rutas `pickup-*`) | Vitest `CA-FAM-UNIT-132` (sección no montada sin `.leer`), `-133`..`-135`, `-141`; commit `Verificado` |
| **`1.14b-c1` · T2** escritura | Asistente (§23.4.3, con los estados sin `texto_legal.leer` y sin `.actualizar`), `PickupValidityDialog`, `PickupPhotoDialog`, `PickupPersonDialog`, retirada; resto de claves es-ES; **[NT]** en es-ES en los cuatro ficheros; en/de/fr de las no **[NT]** con `traductor` | §23.4.2 (filas de escritura), §23.4.3, §23.4.5, §23.8 (introducción y §23.8.1); `D-52`, `D-57`, `D-60`, `D-61`, `D-66`; `api.md §2.8` y `§3` (filtros de `/terms-versions`) | Vitest `CA-FAM-UNIT-132` (acciones según permiso), `-136`..`-140`, `-144`..`-146`, `-143` (paridad y `lint:i18n`; la revisión humana de las **[NT]** queda fuera); `lint`, `lint:i18n`, `vue-tsc` |
| **`1.14b-c1` · T3** E2E real | `CA-FAM-UNIT-142` en `apps/web/e2e/`, reutilizando `scripts/e2e-real-api.sh` y el demo de `REQ-SEED` (recrear el demo está permitido) | §23.9 (`CA-FAM-UNIT-142`), `REQ-PRL/operacion.md §12.7` si aplica, `D-67` | Informe de qué se probó y qué no (almacenamiento) |
| **`1.14b-c2` · T1** módulo `prl` y lectura | Módulo web `prl` (siete piezas de `AR-11` + registros en `modules.ts` e `i18n/index.ts`), `shell.ts` (rutas y menú de §23.3), `api/door.ts` (búsqueda, lista, movimientos, alertas), tipos, `DoorSearchView`, `DoorStudentView` (solo lectura), `DoorPersonCard`, `AlertsView` y `AlertDetailView` en lectura; claves `prl.*` de lectura | §23.1-§23.3, §23.5.1, §23.5.2, §23.5.4 (lectura), §23.6-§23.8.2; `REQ-PRL/api.md §8.4`-`§8.7`; `openapi/paths/prl.yaml`; skill `modulo-nuevo` (estructura del frontend) | Vitest `CA-PRL-015`, `-016`, `-023`; `AR-11` en verde |
| **`1.14b-c2` · T2** salida, entrada y alerta | Botones y diálogos de salida y entrada (`Idempotency-Key`, foto caída ⇒ solo documento), alta de alerta, `PATCH` de alerta (llamada y cierre), aviso de salida con o sin nombre; resto de claves es-ES; **[NT]** en es-ES en los cuatro ficheros; en/de/fr de las no **[NT]** con `traductor` | §23.2 (UI-2, UI-4), §23.5.2, §23.5.3, §23.5.4 (escritura), §23.8.2; `RN-PRL-02`..`-09`, `DP-3`..`DP-6`, `DP-11` | Vitest `CA-PRL-014`, `-017`..`-022`, `-024`, `-025`; `lint`, `lint:i18n`, `vue-tsc` |
| **`1.14b-c2` · T3** E2E real | `CA-PRL-012` en navegador sobre `scripts/e2e-real-prl.sh` (conserje y administrador de su *seed*, sin ampliarlo) y `CA-PRL-013` ampliado | §23.9 (`CA-PRL-012`, `-013`), `REQ-PRL/funcional.md DP-10`, `operacion.md §12.7` | Informe del paso; registro en `memory.md` (lo hace la sesión) |

Las enmiendas M4, B6 y B7 añaden a c1·T2 dos estados del asistente y tres criterios (`-144`..`-146`); M5 y M7 añaden a c2·T2 dos criterios (`CA-PRL-024`, `-025`). Se estima que c1·T2 se acerca al límite superior de ~100 llamadas; si el implementador lo supera, corta en la costura «asistente» / «diálogos de fila» y lo reporta. Accesibilidad: sin `@axe-core/playwright`; las comprobaciones de los E2E son aserciones explícitas (roles, nombres, `alt`, foco) (`OPEN-FAM-UNIT-62` A).

### 23.11 Preguntas de `1.14b-c` y su resolución

Todas **resueltas por el usuario el 2026-11-02** salvo `-40`, que sigue abierta (no la decide esta entrega). La última columna dice la decisión.

**Heredadas, con impacto en la interfaz:**

| ID | Pregunta | Impacto en UI | Estado y decisión |
|----|----------|---------------|-------------------|
| `OPEN-FAM-UNIT-40` | Protocolo ante persona no autorizada: texto del centro o mínimo del producto | La SPA pinta el `protocol` del servidor sin transformarlo; no tiene clave propia. Hoy `prl.protocol.minimal` existe en los cuatro ficheros de `apps/api/lang` **con el texto en español** (paridad de `AR-12` sin traducción, por ser texto de seguridad). El texto se muestra en español también con la interfaz en en/de/fr | **Abierta.** Recomendación vigente: mantener el texto solo en español hasta que una persona lo traduzca y lo valide el centro (no traducción automática). En `1.14b-c` la interfaz lo pinta tal cual con `lang="es-ES"` (§23.7). La traducción humana y el texto propio del centro siguen siendo decisión del usuario |
| `OPEN-FAM-UNIT-47` | Almacenamiento caído en la puerta: ¿se entrega sin ver la foto? | Con la foto no disponible (UI-4), ¿se deja habilitado «Por la fotografía»? | **Resuelta 2026-11-02: sí a quien figura, exigiendo el documento.** Si la imagen de una persona con `has_photo = true` falla al cargar, el diálogo de salida deshabilita «Por la fotografía» y «Por la fotografía y el documento» y preselecciona «Por el documento», con `verification.photoUnavailable` visible (§23.5.3, UI-4, `CA-PRL-024`). Solo cliente: el servidor acepta `documento` siempre y no se bloquea la salida del resto del alumnado |

**Nuevas de esta especificación:**

| ID | Pregunta | Opciones | Estado y decisión |
|----|----------|----------|-------------------|
| `OPEN-FAM-UNIT-54` | Conserjería (`conserjeria_pas`) puede abrir una alerta pero **no** registrar la llamada al tutor principal (`PATCH` exige `alerta_entrega.actualizar`, que su siembra no tiene), mientras el flujo 21.5.5 (5) dice que el conserje «llama al tutor principal … dejando constancia de la llamada». ¿Quién registra la llamada? | A dirección (siembra actual; la UI dice «Avisa a dirección»); B conceder `alerta_entrega.actualizar` a conserjería (también podría cerrar); C separar «registrar la llamada» de «cerrar» (cambio de API y permisos: otra entrega) | **Resuelta 2026-11-02: A.** La registra dirección (o quien tenga `alerta_entrega.actualizar`); conserjería ve `alert.callManagement`. Si el centro quisiera C, sería otra entrega con especificación y ajuste de `permisos.md §8` |
| `OPEN-FAM-UNIT-55` | Elegir la versión del texto `autorizacion_recogida` exige `texto_legal.leer` (secretaría y administrador lo tienen por siembra). Un rol personalizado con `autorizado_recogida.crear` y sin `texto_legal.leer` no puede completar el alta | A la UI exige ambos para ofrecer «Nueva autorización» y lo explica; B la UI envía siempre la versión publicada vigente sin listarla (no sirve para una versión `retirada` firmada en papel) | **Resuelta 2026-11-02: A** (§23.4.2, §23.4.5, `CA-FAM-UNIT-145`) |
| `OPEN-FAM-UNIT-56` | Sección del menú y acceso directo de «Conserjería» y «Alertas de entrega»: el catálogo de `ADR-053 §4.2` es cerrado (`inicio`, `cuenta`, `administracion`) | A `administracion`; B `inicio`; C sección nueva «operación» (enmienda `ADR-053`, requiere `architect`) | **Resuelta 2026-11-02: A**, con `shortcut: true` en «Conserjería»; sin enmienda de `ADR-053` |
| `OPEN-FAM-UNIT-57` | `delivered_by` (quién entrega, si no es quien registra): ¿se ofrece en la interfaz? Elegir a otro usuario exige un buscador de usuarios (`Core`, con su permiso) y tiene el hallazgo abierto `OPEN-FAM-UNIT-53` (1) | A no se ofrece en `1.14b-c` (`null` = quien registra); B selector de usuarios | **Resuelta 2026-11-02: A** (`delivered_by = null`) hasta que se cierre `OPEN-FAM-UNIT-53` (1) |
| `OPEN-FAM-UNIT-58` | Cabecera de la lista de puerta al entrar por URL directa: `GET /door/students/{…}/pickup-list` no devuelve el nombre del alumno | A el nombre pasa de la búsqueda a la lista solo en memoria y, por URL directa o recarga, la cabecera dice solo «Lista de recogida»; B ampliar la respuesta de la API (otra entrega) | **Resuelta 2026-11-02: A, enmendada (M7)**: el nombre va en un estado reactivo en memoria del módulo `prl`, **nunca** en `history.state` (el navegador lo persiste en el historial), en la URL, en `document.title` ni en almacenamiento (UI-3, §23.5.2, `CA-PRL-025`) |
| `OPEN-FAM-UNIT-59` | Textos de seguridad y privacidad de la interfaz (marcados **[NT]**) y el idioma del protocolo | A borradores en/de/fr de §23.8 revisados por una persona antes de mezclar; B dejar en/de/fr con el texto español hasta revisión (paridad sin traducción, como `prl.protocol.minimal`) | **Resuelta 2026-11-02: B** (decisión del usuario M6): en `1.14b-c` las **[NT]** van en es-ES en los cuatro ficheros; los borradores en/de/fr de §23.8 son propuesta para el revisor humano, que los incorpora en un commit aparte fuera de los tramos; `CA-FAM-UNIT-143` se cierra con ese commit. `lang="es-ES"` en el protocolo y en las **[NT]** cuando la interfaz no esté en español (WCAG 3.1.2, §23.7). Que la API declare el idioma del `protocol` sería otra entrega |
| `OPEN-FAM-UNIT-60` | El límite de 5 MB y los tipos admitidos de la fotografía son configurables en servidor (`D-57`); la interfaz los escribe fijos en la ayuda y en la comprobación previa | A fijos en cliente como ayuda (el servidor manda, UI-7); B exponerlos por API (otra entrega) | **Resuelta 2026-11-02: A** |
| `OPEN-FAM-UNIT-61` | Partición de `1.14b-c` en dos entregas de tres tramos (§23.10) y su nombre | A `1.14b-c1` (`fam-unit`) y `1.14b-c2` (`prl`); B una sola entrega de cuatro tramos con T1 sobredimensionado | **Resuelta 2026-11-02: A** (§23.10) |
| `OPEN-FAM-UNIT-62` | Comprobación automática de accesibilidad en los E2E | A aserciones explícitas sin dependencia nueva; B añadir `@axe-core/playwright` (dependencia nueva: justificar mantenimiento, licencia MPL-2.0 y frecuencia de *releases*, `CLAUDE.md §1`) | **Resuelta 2026-11-02: A** en `1.14b-c`; B, si se quiere, como mejora propia con su justificación |
| `OPEN-FAM-UNIT-63` | Historial de movimientos (`GET /student-movements`) y **correcciones** (`corrects`, `RN-PRL-04`): la API existe, §21.12 no los nombra entre las pantallas | A fuera de `1.14b-c` (solo el aviso de salida registrada); B pantalla de historial del día y corrección en `1.14b-c2` (un tramo más) | **Resuelta 2026-11-02: A**: historial y corrección fuera de `1.14b-c`; se especifican cuando el usuario los pida |

### 23.12 Fuera de esta especificación (se reporta, no se hace)

- No hace falta **ADR** para `1.14b-c` (`OPEN-FAM-UNIT-56` A).
- `OPEN-FAM-UNIT-54` opción C y `OPEN-FAM-UNIT-58` opción B serían cambios de API: no caben en una entrega «solo frontend».
- La traducción humana de los textos **[NT]** necesita un responsable (usuario o centro piloto) y un commit aparte; sin él queda abierta la última parte de `CA-FAM-UNIT-143`.

---

## 24. Decisiones de implementación de `1.14b-c1` (2026-11-03)

Implementada y revisada (`feature/REQ-FAM-UNIT-1-14bc1-pantallas-autorizados`): sección «Personas autorizadas» de `fam-unit` (§23.4), tramos T1 a T3 de §23.10 (lectura; escritura y traducciones; E2E real). `1.14b-c2` (conserjería de `prl`) implementada, revisada y mezclada (2026-11-04, PR #519).

- **Verificado**: suite web completa 139 ficheros / 1910 tests, `lint`, `lint:i18n`, `vue-tsc` y *build* en verde; E2E real `CA-FAM-UNIT-142` 1/1 contra la API real con el servidor S3 falso (`apps/api/tests/Support/e2e-fake-s3.php`). **No probado**: S3/MinIO real (histórico; desde `S-1b`, Garage, `ADR-076`) (firma y caducidad de la URL), el flujo sin `autorizado_recogida.actualizar` en navegador real (solo Vitest) y los textos [NT] en otros idiomas.
- **Revisión**: Codex en tres rondas (alto de búsqueda obsoleta tras editar el documento; alto de respuesta tardía de una búsqueda anterior, introducido por la primera corrección; medios de reinicio de la fotografía y de `E2E_ONLY`) y `security-reviewer` (0 críticos ni altos; #510, #511 y #512). Corregidos: búsqueda ligada a la clave tipo+número con número de petición y descarte de respuestas obsoletas (también en `PickupPersonDialog`), `imageFailed` reiniciado al cambiar `photo_url`, `E2E_ONLY` validado contra lista cerrada (`exit 2`) y `cache: 'no-store'` en las cuatro lecturas.
- **`409 pickup.withdrawn`** en el `PATCH` de vigencia: el diálogo se cierra y la tabla se recarga con el mensaje del servidor en el aviso de la sección (§23.4.2).
- **Excepción a `CA-CORE-192`** (aprobada por el usuario): `URL.createObjectURL` para la vista previa de la fotografía en `PickupPhotoUpload.vue` (nominal, en `apps/web/src/data-table/architecture.spec.ts`); la URL de objeto se revoca al cambiar de fichero, al reiniciar, al subir y al desmontar. Registrada también en `REQ-CORE/funcional.md`.
- **`Card` y `Alert`** de `src/components/ui` escritos a mano (`shadcn-vue add` falló sin red, sin tocar `package.json`); regenerarlos con red y comparar.
- **Nombre dividido**: `GET /pickup-persons/{p}` solo devuelve `display_name`; en `PickupPersonDialog` los campos de nombre empiezan vacíos y solo se envía lo que se rellena. Issue #509.
- **Traducciones** (`OPEN-FAM-UNIT-59` B): 120 claves traducidas a en/de/fr; las 7 [NT] **y `list.empty`** (texto de seguridad parecido a `prl.door.empty`) quedan en es-ES en los cuatro ficheros hasta la revisión humana. `CA-FAM-UNIT-143` se cierra con esa revisión. **Actualización 2026-11-06**: las 15 claves [NT] (8 de `fam-unit` y 8 de `prl`, con `verifyDocument` compartida, y `door.auditNotice` copiada de `list.auditNotice`) llevan ya las propuestas en/de/fr de §23.8, aplicadas verbatim por orden del usuario (no son traducción automática de la sesión); `CA-FAM-UNIT-143` queda cerrado en ese commit. Se retira `useNtLang` de `fam-unit` y en `prl` solo marca el texto del protocolo.
- **Pendientes registrados**: #510 (`Cache-Control: no-store` en el servidor), #511 (documento de un tercero en la query de `GET /pickup-persons`), #512 (lista de recogida obsoleta tras retirar).

## 25. Decisiones de implementación de la evidencia del consentimiento de imagen (2026-11-05, PR #539)

Bajos de `1.14-b` aprobados por el usuario el 2026-11-05; sus tests citan `REQ-FAM-UNIT-004` y el número de issue (no se han creado `CA-` nuevos).

| ID | Decisión | Motivo |
|----|----------|--------|
| D-73 | **Precisión de microsegundos (#483)**: `image_consent_decisions.occurred_at` y `guardian_student_links.legal_guardian_verified_at` pasan a `timestamptz(6)` con el cast `MicrosecondDateTime`; el cursor del histórico y la consulta de idempotencia no truncan la fracción. La comparación sigue siendo **estricta** (`OPEN-066-04`): una decisión del instante exacto de la verificación no cuenta. Sustituye la precisión de segundos de D-15 | El test confirmó que una decisión 400 ms posterior, en el mismo segundo, quedaba `pendiente` (columna a segundos y `datetime` de Eloquent truncando) |
| D-74 | **Inmutabilidad en el motor (#482)**: disparadores que impiden cambiar título y cuerpo de una versión no borrador, volverla a borrador y borrarla físicamente. La purga de `1.23b` tendrá que desactivarlos como propietario (no decidido) | Es evidencia legal; la garantía estaba solo en `assertDraft` |
| D-75 | **`CHECK (char_length(user_agent) <= 512)` (#480, punto 1)**. El procedimiento de supresión de `ip_address` y `user_agent` (punto 2) se difiere a `1.23b` (#371) | REQ-PRIV-006 |
| D-76 | **`trustProxies` (#484)**: `TRUSTED_PROXIES` (por defecto `10.89.10.0/24`, rechaza `*` fuera de `local`/`testing`), solo `X-Forwarded-For`. Limitación aceptada y a decidir: confiar en la subred permite que otro contenedor de la red falsee la IP; propuesta, confiar solo en la IP de Traefik | `operacion.md §13.3` |

## 26. Texto legal en texto plano (`ADR-070`, issue #481, 2026-11-05)

Decisión del usuario del 2026-11-05 (`OPEN-070-01`: no se rechazan las referencias de carácter; `whitespace-pre-line` confirmado). `title` y `body` de `terms_versions` son texto plano: `TermsVersionService` rechaza el marcado en `create`, `update` y `publish` (`422 fam_unit.terms.markup_not_allowed`) y el frontend lo pinta solo como texto (`whitespace-pre-line`, sin `v-html`). Tests: `CA-070-01` a `-06` (`apps/api/tests/Feature/FamUnit/TermsPlainTextTest.php`, `apps/web/src/modules/fam-unit/views/TermsPlainText.spec.ts`).

**Matices de implementación respecto al texto del `ADR-070`** (inmutable): el error sale por `ApiException::validation` con un error por idioma (no por `FamUnitErrors::invalid`); en `update` se comprueba el payload entrante y `publish` revisa lo almacenado; los esquemas OpenAPI están en `components.yaml` y en `paths/fam-unit.yaml` solo se amplió la `description` de las respuestas `422`; `CA-070-06` cubre `TermsWallView` y `TermsTextDialog`, no la gestión de versiones ni el asistente de recogida (sin test).

**`CA-070-08`** (formato declarado en `api.md` y OpenAPI, y mensaje de error en los cuatro idiomas): verificado por revisión documental y por `TranslationParityTest` (paridad de claves); sin test propio.

**Obligación heredada por `1.22` (`REQ-FAM-PORTAL`) — `CA-070-07`, sin implementar en esta entrega**: toda vista o plantilla de PDF que muestre `title` o `body` de una versión de texto legal entra en el test de `CA-070-06` (sin `v-html` ni `innerHTML`) o en uno equivalente para Blade (sin `{!!` sobre estos campos), y el HTML generado para un `body` con `<` contiene `&lt;`. Los saltos de línea se resuelven con `white-space: pre-line` o `nl2br(e($body))`, nunca `nl2br` sobre el texto sin escapar (`ADR-070 §4.4`).
