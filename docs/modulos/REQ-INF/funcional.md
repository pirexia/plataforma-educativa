# REQ-INF · Primer ciclo de Educación Infantil 0-3 · Funcional

| Campo | Valor |
|-------|-------|
| Código | `REQ-INF` (sección 5.50 del documento de requisitos: `REQ-INF-001` a `-008`) |
| Prioridad | MUST |
| Fase | 1 · paso **1.18** del plan (bloque E, Evaluación) |
| Depende de | Documento (3.2.30): `ACAD, CALIF, ALUM, FIN, SALUD`. **Propuesta** (`OPEN-INF-02`): `depends_on: ['curso', 'acad', 'alum', 'fam_unit']`. `CALIF` (pasos `1.16`/`1.17`), `FIN` y `SALUD` (fase 2) **no están implementados**: ver §0.2 C1 |
| Esencial | `essential: false` (depende de módulos no esenciales, `ADR-045`) |
| Estado | **APROBADO** (2026-11-14, el usuario): `1.18` acotado a `§1.1` (`OPEN-INF-01` = A), con `OPEN-INF-01` a `-11` y `-22` decididas. **`1.18-a1` implementada** (2026-12-22) y **`1.18-a2` implementada** (2026-12-23) y **`1.18-b` implementada** (2026-12-28, API sin pantallas), **`1.18-c`** y **`1.18-d`** implementadas (2026-12-28, API sin pantallas), **`1.18-e1a`** y **`1.18-e1b`** y **`1.18-e2a`** y **`1.18-e2b`** implementadas (2026-12-28, pantallas); las demás entregas, pendientes. Siguen abiertas `OPEN-INF-12` (solo bloquea `-f`) y `ADR-085` (sin escribir; solo bloquea `-h`). **Condición antes de datos reales**: validación jurídica de `OPEN-INF-04`, `-11` y `-16`. **Revisión de vigencia de `1.18-a1`** (2026-12-22): §13.1 y §14.4, **aprobada** (usuario, 2026-12-22, opción A en `OPEN-INF-27` a `-32`). **Revisión de vigencia de `1.18-a2`** (2026-12-23): §13.2 y §14.5, **aprobada** (usuario, 2026-12-23, opción A en `OPEN-INF-33` a `-35`). **Revisión de vigencia de `1.18-b`** (2026-12-28): §13.3 y §14.6, **aprobada** (usuario, 2026-12-28, opción A en `OPEN-INF-36`). **Revisión de vigencia de `1.18-c`** (2026-12-28): §13.4 y §14.7, **aprobada** (usuario, 2026-12-28, opción A en `OPEN-INF-37` y en `OPEN-INF-21`). **Revisión de vigencia de `1.18-d`** (2026-12-28): §13.5, **aprobada** (usuario, 2026-12-28). **Revisión de vigencia de `1.18-e1`** (2026-12-28): §13.6, **aprobada** (usuario, 2026-12-28). **Revisión de vigencia de `1.18-e2`** (2026-12-28): §13.7 y §14.8, **aprobada** (usuario, 2026-12-28; `OPEN-INF-38` = A) |
| Clasificación del paso: crítico | Todas las entregas. Ver §2 |
| Decisiones vinculantes de partida | `ADR-004`, `ADR-013`, `ADR-015`, `ADR-016` (excepción del 0-3 privado), `ADR-020`, `ADR-021`, `ADR-029`, `ADR-032`, `ADR-033`, `ADR-034`, `ADR-035`, `ADR-038`, `ADR-044` (enmendado por `ADR-063`), `ADR-045`, `ADR-048`, `ADR-053`, `ADR-054`, `ADR-056`, `ADR-057`, `ADR-062`, `ADR-063 §5.4`, `ADR-066`, `ADR-068`, `ADR-069 §4.2`, `ADR-076`. En estado **PROPUESTA**, no vinculantes todavía: `ADR-078` (PDF), `ADR-079` (notificaciones), `ADR-082` (firma) |

> Donde esta especificación añade algo que ni los requisitos ni un ADR fijan, se marca **[DERIVADA]** con su motivo. Donde falta información o hay contradicción, hay una pregunta abierta (§14) con opciones y recomendación; ninguna se da por resuelta. Las recomendaciones se aplican en el texto como **propuesta**, y cambian si el usuario decide otra cosa.

---

## 0. Terminología, contradicciones y huecos

### 0.1 Terminología (se usa igual en los cinco ficheros)

| Término | Entidad / tabla | Qué es |
|---------|-----------------|--------|
| **Primer ciclo** | `InfantCycleLevel` / `infant_cycle_levels` | Marca, por curso académico, de qué etapa de `acad` (`education_levels`, `stage = 'infantil'`) es el primer ciclo 0-3, con su fecha de corte de edad. `acad` no distingue ciclos (`REQ-ALUM/funcional.md §7.3`) |
| **Tramo de edad** | enumerado `0-1`, `1-2`, `2-3` | Los tres tramos de `REQ-INF-001` |
| **Grupo infantil** | `InfantGroup` / `infant_groups` | Extensión 1:1 de un grupo de `acad` (`groups`) del primer ciclo, con su tramo. El grupo sigue siendo de `acad`; `inf` no lo duplica |
| **Regla de ratio** | `InfantRatioRule` / `infant_ratio_rules` | Máximo de alumnos por grupo para un tramo y curso (`InfantRatio` del documento) |
| **Excepción de ratio** | `InfantRatioException` / `infant_ratio_exceptions` | Autorización justificada de una plaza por encima del máximo |
| **Registro diario de ratio** | `InfantRatioRecord` / `infant_ratio_records` | Foto diaria, de solo anexar, de la ratio real de cada grupo |
| **Autorización administrativa** | `InfantCycleAuthorization` / `infant_cycle_authorizations` | Autorización del centro para impartir el ciclo, con vigencia |
| **Parte diario** (agenda diaria) | `DailyLog` / `infant_daily_logs` y `DailyLogEntry` / `infant_daily_log_entries` | El registro de un alumno en un día (`REQ-INF-003`): cabecera con ánimo y observaciones, y anotaciones de comida, descanso, higiene, hitos y reposición |
| **Indicador de desarrollo** | `DevelopmentIndicator` / `infant_development_indicators` | Descriptor evaluable de un área de desarrollo para un tramo (`REQ-INF-002`; lectura sujeta a `OPEN-INF-08`) |
| **Informe de desarrollo** | `DevelopmentReport` / `infant_development_reports` (+ valoraciones y observaciones por área) | Evaluación cualitativa de un alumno en un período, con su flujo de validación y publicación |
| **Plan de adaptación** | `AdaptationPlan` / `infant_adaptation_plans` y `infant_adaptation_plan_days` | Calendario progresivo de incorporación de un alumno (`REQ-INF-004`) |

Términos heredados sin cambio: curso académico, etapa, curso de etapa, grupo (`REQ-ACAD`); alumno, matrícula (`REQ-ALUM`); unidad familiar, tutor legal, vínculo (`REQ-FAM-UNIT`). «Educador» es la persona del centro que atiende el aula: no es un rol nuevo (`OPEN-INF-10`).

Reglas de nombre [DERIVADA]: código de módulo `inf`, prefijo de traducciones y errores `inf.`, tablas con prefijo `infant_`. `CareSession` (entidad del documento) no se crea en `1.18`: pertenece a `REQ-INF-005`, diferido (§1.3).

### 0.2 Contradicciones y huecos detectados

| # | Hallazgo | Fuentes | Cómo queda (propuesta) |
|---|----------|---------|------------------------|
| C1 | **Un MUST de fase 1 depende de módulos sin implementar o de fases posteriores.** La cabecera de §5.50 declara `CALIF` (pasos `1.16`/`1.17`, sin hacer), `FIN` y `SALUD` (fase 2); el cuerpo cita además `REQ-BEC` (fase 2), `REQ-ACOG` y `REQ-COMED` (fase 3), `REQ-COM` (`1.19`) y `REQ-PRIV-006`. Mismo patrón que `REQ-ALUM` C1 | §5.50, §5.22, §5.37, `PLAN` | `OPEN-INF-01` (alcance) y `OPEN-INF-02` (`depends_on`). Nada de `REQ-INF` está marcado `FUTURO`: diferir no es descartar |
| C2 | **Categoría especial sin mecanismo.** `REQ-INF-006` (alergias, medicación, fiebre, incidencias sanitarias) es salud. `CLAUDE.md §8` exige tabla separada, cifrado, permiso propio y auditoría de lectura; no existe ADR de cifrado a nivel de campo (`REQ-ALUM` C3) y `AR-09` falla en cuanto un permiso declare `is_special_category = true` (`ADR-044 §4.4`) | `CLAUDE.md §8`, `RPERM-012`, `RPERM-015`, `AR-09` | `REQ-INF-006` no se implementa hasta que exista ese ADR (`ADR-085`, número asignado por la orquestadora; `OPEN-INF-03`). Ningún permiso de las entregas especificadas es de categoría especial |
| C3 | **El parte diario roza la salud.** Deposiciones, sueño, apetito y observaciones libres no son un diagnóstico, pero pueden revelar el estado de salud de un menor de 0 a 3 años, y el texto libre admite cualquier cosa («tiene fiebre») | `REQ-INF-003`, RGPD art. 9 | `OPEN-INF-04` (bloqueante, **pendiente de validación jurídica**). Propuesta: cuidados rutinarios con vocabularios cerrados como dato ordinario delicado de menor (auditoría de lectura incluida); todo lo sanitario, a la tabla cifrada de `REQ-INF-006` |
| C4 | **`acad` no distingue el primer ciclo.** `education_levels.stage` admite `infantil`, sin ciclo; `REQ-ALUM §7.3` ya lo dejó pendiente | `REQ-ACAD/datos.md §1.1` | `OPEN-INF-05`: la marca la pone `inf` en tabla propia |
| C5 | **El bloqueo por ratio ocurre en otro módulo.** El criterio de aceptación del documento exige impedir la matrícula al alcanzar la ratio; matricular es de `alum`, que no puede depender de `inf` (`INV-007`, `depends_on`) | §5.50 criterios, `REQ-ALUM §7.2` | `OPEN-INF-06` (bloqueante de `1.18-a`): veto de alta y de cambio de grupo en `Alum\Domain`. Con la recomendación, no es un registro aparte: es el **registro único de vetos de `alum`** (anulación, alta y cambio de grupo) que construye `1.13` (`docs/modulos/REQ-ACAD/asistencia.md §8.2.1`, fuente; revisión de coherencia H5) |
| C6 | **«Ratio legal» sin cifras ni definición.** El documento no dice las cifras ni si la ratio es alumnos por grupo o por educador, ni qué es la «ratio real» diaria | `REQ-INF-001` | `OPEN-INF-07`. No se fija ninguna cifra de memoria: las introduce el centro con su referencia normativa |
| C7 | **«Descriptores por tramo de edad» es ambiguo**: descriptores de cada valor de la escala, o indicadores evaluables por área | `REQ-INF-002` | `OPEN-INF-08` (bloqueante de `1.18-c`) |
| C8 | **Escalas duplicadas.** `acad` ya tiene `grading_scales` (`1.11d`); `REQ-INF-002` pide «escalas configurables por el centro» y `REQ-CALIF` (B5, en paralelo) decide su uso | `REQ-ACAD/datos.md §1.8-§1.9`, `OPEN-ACAD-18/19` | `OPEN-INF-09`: reutilizar las de `acad` por interfaz pública |
| C9 | **Firma y PDF del informe sin motor ni decisión.** «Firma digital del tutor», PDF y emisión en el idioma del destinatario dependen de `ADR-078` y `ADR-082` (ACEPTADA el 2026-11-14) y del motor de boletines de `1.17` | `REQ-INF-002`, `ADR-078`, `ADR-082` | Entrega `1.18-g`, bloqueada; `OPEN-INF-11` decide si se publica en pantalla antes de tener firma |
| C10 | **Sin conexión, *push*, canal directo.** `REQ-INF-003` pide funcionamiento sin conexión (`RMOB-COM-001`) y notificación *push*; `REQ-INF-008`, canal educador-familia. Lo primero lo decide la arquitectura de `1.13` (B2), lo segundo `ADR-079` y `1.19` | `REQ-INF-003`, `REQ-INF-008` | Diferido (§1.3); la API de `1.18-b` nace preparada para reintentos (`client_ref`, `RN-INF-27`) |
| C11 | **Nivel de consentimiento de la galería.** `ADR-066` fija dos niveles de imagen (`web`, `redes_sociales`); la galería del aula y las fotos del parte se ven solo por familias autenticadas del grupo, que no es ninguno de los dos | `ADR-066 §5.3`, `INV-014`, `REQ-INF-003`, `-008` | `OPEN-INF-12` (bloqueante de `1.18-f`) |
| C12 | **`INV-008` no lo cumple este módulo solo.** El catálogo de bases legales (`OPEN-13`, `REQ-PRIV-006`) no existe | `INV-008`, `REQ-ALUM` C6 | Cobertura parcial; condición previa a datos reales (`OPEN-INF-16`) |
| C13 | **Entradas y salidas ya tienen dueño.** `REQ-INF-005` pide hora real de entrada y salida y verificar a quien recoge; `prl` ya registra la entrega (`student_movements`, `1.14b`) y la asistencia es `1.13` | `REQ-INF-005`, `ADR-032`, `ADR-068` | Diferido a `1.18-i` para no crear un segundo registro (`OPEN-INF-13`) |

---

## 1. Alcance (`OPEN-INF-01`, propuesta)

### 1.1 Qué entra en `1.18` (entregas especificadas aquí)

| Entrega | Qué se entrega | Requisito |
|---------|----------------|-----------|
| `1.18-a1` | Módulo `inf`; marca del primer ciclo y fecha de corte; tramo de cada grupo; reglas de ratio y veto de matrícula al superarla, registrado en el registro único de vetos de `alum` que construye `1.13` (§7.1), y los cambios en `acad` de §7.5 (etapa en `StructureEntity`, `EducationLevelDirectory`, bloqueo por grupo). Solo API | `REQ-INF-001` |
| `1.18-a2` | Excepción justificada de ratio (y su consumo en el veto), registro diario de ratio, autorización administrativa con vigencia. Solo API | `REQ-INF-001` |
| `1.18-b` | Parte diario: alta, anotaciones, registro masivo por grupo con excepciones, publicación a la familia, lectura por la familia e histórico. Solo API | `REQ-INF-003` (sin fotos, sin conexión, *push* ni PDF) |
| `1.18-c` | Indicadores por área y tramo; informe de desarrollo por período con observaciones, comentario global, validación de dirección, publicación controlada e histórico inmutable; informe final de ciclo. Solo API | `REQ-INF-002` (sin PDF ni firma digital) |
| `1.18-d` | Plan de adaptación por alumno y evolución diaria. Solo API | `REQ-INF-004` (sin facturación) |
| `1.18-e1`, `-e2` | Pantallas de personal y E2E contra la API real | `INV-006` |

### 1.2 Qué queda diferido, con su bloqueo (no se especifica en detalle)

| Entrega | Contenido | Bloqueada por |
|---------|-----------|---------------|
| `1.18-f` | Fotografías del parte y galería del aula con comprobación de consentimiento (`INV-014`, cuarto criterio del documento) | `OPEN-INF-12`; `S-2` de `ADR-076` (`TenantObjectStore`) |
| `1.18-g` | Informe en PDF con marca del centro, firma del tutor, emisión en el idioma del destinatario (tercer criterio del documento); exportación en PDF del histórico del parte | `ADR-078`, `ADR-082`, paso `1.17` |
| `1.18-h` | Salud y cuidados (`REQ-INF-006`): ficha reforzada, incidencias sanitarias del día | `ADR-085` (categoría especial, `OPEN-INF-03`), `REQ-SALUD` (fase 2); menús, `REQ-COMED` (fase 3) |
| `1.18-i` | Entradas, salidas y horario ampliado (`REQ-INF-005`) | `OPEN-INF-13`; `1.13`, `1.14b-d`, `REQ-ACOG` (fase 3) |
| `1.18-j` | Sin conexión del parte; aviso a la familia al publicar | `ADR-084` (sin conexión, de `1.13`); `ADR-079` y `1.19` |

### 1.3 Qué NO entra, explícitamente

| Fuera de alcance | Requisito | Dónde se retoma |
|------------------|-----------|-----------------|
| Cuotas, becas, facturación, facturación proporcional de la adaptación | `REQ-INF-007`, `-004` | `REQ-FIN`, `REQ-BEC` (fase 2) |
| Marcado de plazas con fondos públicos | `REQ-INF-001` | Con su primer consumidor, `REQ-BEC-001` (`OPEN-INF-14`) |
| Promoción automática de tramo y copia de la configuración al curso siguiente | `REQ-INF-001` | `1.17b` (`OPEN-INF-15`) |
| Canal directo educador-familia | `REQ-INF-008` | `REQ-COM` (`1.19`) |
| Traspaso de información al segundo ciclo | `REQ-INF-002` | `OPEN-INF-18` |
| Pantallas de familias | — | `1.22` (`REQ-FAM-PORTAL`); la **API** sí admite `unidad_familiar` (`INV-006`) |
| Documento adjunto de la autorización administrativa o de la excepción de ratio | `REQ-INF-001` | Tras `S-2` (`OPEN-INF-19`) |
| Retención y purga efectivas | `REQ-INF-002`, `REQ-PRIV-006` | `REQ-PRIV` (`OPEN-INF-16`) |
| Datos de demostración del 0-3 | `REQ-SEED` | Bloque de `REQ-SEED` en el **propio paso `1.18`** (criterio de `REQ-SEED §14`, revisión de coherencia H4); `1.15b` no se amplía. La entrega de `1.18` que lo lleva la fija el plan |

---

## 2. Clasificación del paso: **crítico** (`ADR-069 §4.2`)

**Clasificación del paso: crítico**, en todas las entregas (`1.18-a` a `-e2`). Basta cualquiera de estas:

- Migraciones que **crean tablas** con RLS (todas las de `datos.md`), dos de ellas de solo anexar (`REVOKE`).
- *Endpoints*, permisos y **resolutores de ámbito nuevos**, y entradas nuevas en el mapa cerrado de `AR-10`.
- *Endpoints* que **leen y escriben datos personales de menores** de 0 a 3 años, con contenido cercano a la salud (C3).
- Ampliación de una interfaz pública de otro módulo que condiciona una escritura (veto en `alum`, C5).
- `1.18-e1`/`-e2` son pantallas sobre esos datos y rutas con `meta.permissions`: la duda es crítico.

Revisión: Codex primero; `security-reviewer` con su columna; `db-reviewer` (hay migraciones en `-a` a `-d`); `doc-precheck` y `doc-reviewer`. La sesión comprueba la clasificación contra el diff.

---

## 3. Actores y roles implicados

| Actor (`§11.1`) | Qué hace en este módulo |
|-----------------|-------------------------|
| Administrador de Centro | Todo |
| Dirección | Configura el ciclo, aprueba excepciones de ratio, **valida** y **publica** informes, consulta todo |
| Secretaría | Consulta la configuración y el estado de ratio (matricula en `alum`) |
| Docente / Tutor de grupo (educador del aula) | Parte diario, informes y adaptación de **sus grupos** (ámbito `grupo`; nunca `todos`, `ADR-063 §5.4`) |
| Tutor legal / Familia | Por API, lee el parte **publicado**, los informes **publicados** y el plan de adaptación publicado de los alumnos con vínculo **activo** (ámbito `unidad_familiar`); pantallas en `1.22` |
| Estudiante | Nada (0 a 3 años) |

Ninguna regla compara roles (`AR-08`): se comprueban permisos, y todo funciona con roles personalizados. Cómo se vincula un educador (y un educador de apoyo) a un grupo infantil es `OPEN-INF-10`.

---

## 4. Flujos principales

### 4.1 Configurar el ciclo (`1.18-a`)

1. Dirección marca una etapa de `acad` del curso académico como primer ciclo e indica la fecha de corte de edad. El servidor comprueba, por la interfaz pública de `acad`, que la etapa está viva, es `infantil` y de régimen `privado` (`RN-INF-01`).
2. Asigna a cada grupo de esa etapa su tramo (`0-1`, `1-2`, `2-3`).
3. Introduce, por tramo, el máximo de alumnos por grupo y la referencia normativa de la que sale.
4. Registra la autorización administrativa del centro con sus fechas de vigencia.

### 4.2 Matrícula con control de ratio (`1.18-a`, en `alum`)

1. Secretaría matricula en `alum` (flujo de `REQ-ALUM §4.2`) o se aprueba un cambio de grupo.
2. `alum` consulta su registro de vetos; el veto de `inf`, dentro de la misma transacción, **toma primero un bloqueo exclusivo por grupo** (propuesta de `OPEN-INF-06`: `pg_advisory_xact_lock` sobre una clave derivada de `(tenant_id, group_id)`, §7.5) y solo después cuenta las plazas ocupadas del grupo destino (`CA-INF-018`) y las compara con el máximo de su tramo más las excepciones sin consumir y, desde `-a2`, las consumidas por matrículas que ocupan plaza en él. El bloqueo compartido que `alum` ya toma sobre el grupo (`GroupDirectory::lockAliveForShare`, `FOR SHARE`) **no basta**: dos altas simultáneas lo obtienen a la vez, cuentan lo mismo y ambas caben.
3. Si no cabe: `409` con el código de `inf` y sin efecto. Si cabe gracias a una excepción, la excepción queda consumida por esa matrícula.
4. Para una excepción, quien tiene `ciclo_infantil.aprobar` la registra antes, con justificación obligatoria.

### 4.3 Registro diario de ratio (`1.18-a`)

Una tarea diaria en cola anota, por cada grupo infantil con tramo del curso activo, los alumnos con matrícula iniciada que ocupan plaza, el máximo vigente, las plazas de excepción y si se supera (§13.2.2, punto 7). Solo anexa.

### 4.4 Parte diario (`1.18-b`)

1. El educador abre el día de su grupo: el servidor devuelve un parte por alumno con matrícula activa en el grupo ese día (existente o vacío).
2. Añade anotaciones a un alumno, o **en bloque** a todo el grupo indicando a quién excluir.
3. Publica el parte de un alumno o el de todo el grupo. Desde ese instante la familia lo ve.
4. Puede seguir anotando tras publicar (la merienda llega después de la siesta): lo nuevo es visible al momento.
5. La familia consulta el parte del día y el histórico de sus hijos.

### 4.5 Informe de desarrollo (`1.18-c`)

1. Dirección mantiene los indicadores por área y tramo.
2. El educador crea el informe de un alumno para un período, valora cada indicador con un valor de la escala, escribe la observación de cada área y el comentario global. Estado `borrador`.
3. Lo envía a validación (`pendiente_validacion`). Dirección lo **valida** (`validado`) o lo **devuelve** con motivo (`borrador`).
4. Quien tiene `informe_desarrollo.publicar` lo publica (`publicado`). Solo entonces lo ve la familia.
5. Un informe publicado no se edita: una **rectificación** crea una versión nueva que repite el flujo y, al publicarse, sustituye a la anterior, que se conserva.

### 4.6 Plan de adaptación (`1.18-d`)

1. El educador crea el plan de un alumno con sus días (fecha, hora de entrada y de salida previstas).
2. Lo publica: la familia lo ve.
3. Cada día anota la evolución.

---

## 5. Reglas de negocio

Todas se validan en servidor (`INV-010`).

### 5.1 Ciclo, grupos y ratio (`1.18-a`)

- **RN-INF-01** Solo se marca como primer ciclo una etapa viva del curso con `stage = 'infantil'` y `regime = 'privado'` (`REQ-INF-001`, `ADR-016`, `ADR-020`); otra cosa, `422`. Un centro puede marcar más de una etapa por curso [DERIVADA: no hay motivo para prohibirlo].
- **RN-INF-02** La fecha de corte es obligatoria y pertenece al curso académico.
- **RN-INF-03** Solo un grupo de una etapa marcada admite tramo; un grupo tiene un tramo como mucho.
- **RN-INF-04** Regla de ratio: una por tramo y curso; `max_students_per_group` entero ≥ 1; referencia normativa obligatoria. No hay valores por defecto (`OPEN-INF-07`).
- **RN-INF-05** Un grupo infantil sin tramo o un tramo sin regla **no** bloquean la matrícula; el estado de ratio lo señala como «sin control» [DERIVADA: fallar en cerrado aquí impediría matricular antes de configurar].
- **RN-INF-06** Con regla vigente, ninguna alta de matrícula con grupo, asignación de grupo ni cambio de grupo deja al grupo con más plazas ocupadas (`CA-INF-018`) que `max + excepciones vigentes + excepciones consumidas por matrículas que ocupan plaza en el grupo` (`OPEN-INF-32` = A, 2026-12-22; aplica desde `-a2`; criterio 1 del documento). La comprobación es transaccional y **serializada por grupo con un bloqueo exclusivo** tomado antes de contar y retenido hasta el final de la transacción de `alum` (mecanismo en §7.5, decisión en `OPEN-INF-06`). El `FOR SHARE` de `GroupDirectory::lockAliveForShare` no serializa: es compatible consigo mismo. El recuento se lee **después** de obtener el bloqueo, en una sentencia nueva (en `READ COMMITTED` ve la matrícula que confirmó la transacción anterior).
- **RN-INF-07** Una excepción de ratio exige justificación no vacía, autoriza **una** plaza en **un** grupo, es de solo anexar y se consume con la matrícula que la usa. No se edita ni se borra; se **anula** con otro registro si no se ha consumido.
- **RN-INF-08** Bajar el máximo por debajo de la ocupación real se admite, no expulsa a nadie y deja el grupo «excedido» en el estado de ratio.
- **RN-INF-09** El registro diario de ratio es de solo anexar, uno por grupo y fecha; la tarea es idempotente.
- **RN-INF-10** Autorización administrativa: referencia, organismo, fecha de inicio y fecha de fin opcional. Estado **calculado**, no guardado: `no_iniciada` (antes de la fecha de inicio, `OPEN-INF-35`), `vigente`, `proxima_a_caducar` (umbral configurable por despliegue, `operacion.md`) o `caducada`. El aviso activo espera a `1.19`; hasta entonces el estado se ve en la API y en el bloque del panel.
- **RN-INF-11** Una autorización caducada **no bloquea** ninguna operación: avisa [DERIVADA; el documento dice «alertas»].
- **RN-INF-12** Un grupo con partes, informes o planes no cambia de tramo ni lo pierde, y una etapa con grupos con tramo no se desmarca: `409` [DERIVADA de la recomendación de `OPEN-INF-15`, «tramo fijo durante el curso»: los indicadores valorados dependen del tramo].

### 5.2 Parte diario (`1.18-b`)

- **RN-INF-20** Un parte por alumno (matrícula) y fecha. Solo para alumnos con matrícula activa ese día en un grupo infantil.
- **RN-INF-21** La fecha no puede ser futura. El día se calcula en la zona horaria del centro.
- **RN-INF-22** Anotaciones con **vocabulario cerrado** por tipo (`datos.md §1.7`): comida (servicio, cantidad, detalle), descanso (minutos, calidad), higiene (clase, hora), hito, reposición (artículo). El ánimo, en la cabecera. Los valores se muestran por el sistema de traducción (`INV-009`).
- **RN-INF-23** Los textos libres (detalle, observaciones del día) son contenido del educador: no se traducen automáticamente, tienen longitud máxima y la interfaz advierte que **no deben contener información sanitaria** (C3, `OPEN-INF-04`). Esa advertencia es texto de privacidad: se traduce a los cuatro idiomas con aviso al usuario (`ADR-097`, §11.4).
- **RN-INF-24** Estados `borrador` y `publicado`. La familia nunca ve un parte en `borrador`, ni en listado ni en detalle (`404`).
- **RN-INF-25** Publicar exige `agenda_infantil.publicar`. Publicar el grupo publica todos los partes en borrador del grupo y día en una operación.
- **RN-INF-26** Registro masivo: aplica las mismas anotaciones a todos los alumnos del grupo en la fecha salvo los excluidos; crea el parte donde no exista; todo o nada.
- **RN-INF-27** Toda anotación admite `client_ref` (identificador generado por el cliente), único por centro: un reenvío no duplica. El registro masivo exige `Idempotency-Key`.
- **RN-INF-28** Un parte publicado sigue admitiendo anotaciones y correcciones; cada cambio se audita (`INV-003`). No hay ventana de cierre en `1.18` (`OPEN-INF-20`).
- **RN-INF-29** Despublicar no existe. Un parte creado por error se elimina con `agenda_infantil.eliminar` (borrado lógico) y deja de verlo la familia al momento.
- **RN-INF-30** Toda lectura de detalle, de listado y de histórico escribe una fila `read` **antes** de devolver, sin valores, con cupo (`RPERM-015` por analogía, skill `auditoria`); si la fila falla, no sale ningún dato.
- **RN-INF-31** El parte conserva el grupo que el alumno tenía ese día: un cambio de grupo posterior no mueve partes.

### 5.3 Informe de desarrollo (`1.18-c`)

- **RN-INF-40** La evaluación es cualitativa: ningún campo numérico de calificación (`REQ-INF-002`).
- **RN-INF-41** Áreas: las tres de `REQ-INF-002`, como enumerado fijo (`armonia`, `entorno`, `comunicacion`), con nombre por el sistema de traducción.
- **RN-INF-42** Indicador: área, tramo, texto traducible (`ADR-062`) y posición; por curso académico (`OPEN-INF-08`).
- **RN-INF-43** Las valoraciones usan valores de **una** escala de `acad` elegida para el ciclo en ese curso (`OPEN-INF-09`); un valor de otra escala, `422`.
- **RN-INF-44** Un informe por matrícula, período y clase (`periodo` o `final_ciclo`), más sus versiones. Solo valora indicadores del tramo del grupo del alumno.
- **RN-INF-45** Transiciones: `borrador → pendiente_validacion → validado → publicado`; `pendiente_validacion → borrador` y `validado → borrador` (devolución con motivo, `OPEN-INF-37` = A). Cualquier otra, `409`.
- **RN-INF-46** Solo se edita en `borrador`. Enviar a validación exige observación en las tres áreas [DERIVADA: «observaciones cualitativas del tutor por área»].
- **RN-INF-47** Quien valida no puede ser quien lo redactó ni quien lo envió (`OPEN-INF-21` = A; precedente `RN-ALUM-44`), ni quien haya editado el contenido de la versión o del que copia (§13.4.2, punto 14; confirmada por el usuario el 2026-12-28).
- **RN-INF-48** La familia solo alcanza informes `publicado` vigentes (no sustituidos): un informe no publicado no aparece ni en listado ni en detalle ni en recuentos (criterio 2 del documento).
- **RN-INF-49** Un informe `publicado` es inmutable: ni edición ni borrado, por ningún permiso. La rectificación crea la versión `n+1` enlazada; al publicarse, la anterior queda `sustituido` y se conserva (`REQ-INF-002`, «histórico íntegro e inmutable»).
- **RN-INF-50** Los textos libres del informe son contenido del educador: no se traducen automáticamente (la emisión en el idioma del destinatario de `ADR-021` alcanza a la plantilla, las áreas, los indicadores traducibles y los valores de escala; `1.18-g`).
- **RN-INF-51** Lectura auditada como `RN-INF-30`.
- **RN-INF-52** Sin firma digital en `1.18-c`: el informe registra quién lo redactó, quién lo validó y quién lo publicó, y cuándo (`OPEN-INF-11`).

### 5.4 Adaptación (`1.18-d`)

- **RN-INF-60** Un plan vivo por matrícula. Días dentro del curso académico, sin fechas repetidas, con hora de salida posterior a la de entrada.
- **RN-INF-61** Estados `borrador` y `publicado`; la familia solo ve el publicado, con la evolución diaria ya anotada.
- **RN-INF-62** La evolución de un día solo se anota en fecha no futura. Texto libre con la advertencia de `RN-INF-23`.
- **RN-INF-63** Lectura auditada como `RN-INF-30`.

### 5.5 Transversales

- **RN-INF-70** Curso cerrado: toda lectura invoca `AcademicYearReadAccess` (`RN-CURSO-33`); la escritura la bloquea el disparador (`ADR-057`). Qué ocurre con la familia y el histórico de cursos cerrados es `OPEN-INF-17`.
- **RN-INF-71** El alcance de la familia se resuelve por vínculos **activos** (`FamilyMembership`): un tutor con el acceso revocado a un alumno no alcanza nada de él (`REQ-FAM-UNIT-002`). Para el parte y la adaptación, además, el vínculo no debe restringir la categoría `salud` (propuesta, `OPEN-INF-04`, `permisos.md §3.1`).
- **RN-INF-72** Ningún módulo de `inf` da `todos` a `docente` como sustituto de la asignación (`ADR-063 §5.4`).
- **RN-INF-73** Ningún aviso que se construya después (`1.18-j`, `ADR-079`) lleva datos del parte ni del informe en el cuerpo ni como adjunto: solo un enlace que exige sesión.
- **RN-INF-74** Escrituras por instancia sobre modelos `Auditable` (`AR-15`).

---

## 6. Casos límite y errores

| Caso | Comportamiento |
|------|----------------|
| Dos matrículas simultáneas a la última plaza | Una `201`, otra `409 inf.conflict.ratio_exceeded` (test de `Concurrency`, `CA-INF-009`). Solo puede pasar con el bloqueo exclusivo por grupo de `RN-INF-06`/§7.5: con el `FOR SHARE` actual de `GroupDirectory` las dos responderían `201` |
| Excepción registrada y nunca consumida | Sigue vigente hasta que se anula; se ve en el estado de ratio |
| Etapa marcada que `acad` quiere borrar | `409` por veto de borrado de estructura (`RN-ACAD-21`). **Exige ampliar `acad`**: `StructureEntity` hoy solo tiene `Group` y `Course` (comprobado en el código, 2026-11-13); hay que añadir la etapa (§7.5) |
| Grupo infantil que `acad` quiere borrar con partes, informes o planes | `409` por el mismo registro de vetos |
| Matrícula que `alum` quiere anular con partes, informes o planes | `409` por el registro de vetos de borrado de matrícula (`REQ-ALUM §7.2`) |
| Alumno dado de baja a mitad de curso | Sus partes e informes se conservan; no se crean partes posteriores a la fecha de baja |
| Educador sin asignación al grupo | Conjunto vacío: listado vacío, detalle `404` |
| Docente que además es tutor legal de un alumno de otro grupo | Unión de ámbitos (`ADR-044`): como familia ve lo publicado de su hijo, nada más |
| Tutor con vínculo revocado | `404` |
| Parte duplicado (mismo alumno y fecha) | `422 inf.validation.daily_log_exists` |
| Reenvío de una anotación con el mismo `client_ref` | Devuelve la ya creada, sin duplicar |
| Informe: valorar un indicador de otro tramo | `422` |
| Informe: publicar sin validar | `409 inf.conflict.report_invalid_transition` |
| Rectificar un informe ya sustituido | `409` |
| Período de `acad` borrado con informes | `409` por veto. **Depende del registro de vetos sobre períodos** que construye `REQ-CALIF` en `1.16-a` (§7.5): sin él, `acad` no consulta a nadie al borrar un período |
| Curso cerrado | Escritura `409 academic-year-closed`; lectura `404` sin `curso_historico.leer` |
| Módulo `inf` no contratado | `403 urn:pge:error:module-disabled` (`RMOD-009`) |
| Cupo de lecturas agotado | `429` con `Retry-After` |

---

## 7. Interacción con otros módulos

Toda interfaz vive en `Domain` (nunca `Domain\Models`); `inf` no lee tablas de otro módulo (`INV-007`, `AR-01`, `AR-02`). Las claves foráneas en base de datos hacia `groups`, `education_levels`, `enrollments`, `academic_periods` y `people` se permiten; la lectura va por interfaz.

### 7.1 Lo que consume

| De | Qué | Estado |
|----|-----|--------|
| `curso` | `AcademicYearContext`, `AcademicYearDirectory`, `AcademicYearReadAccess` | Existen |
| `acad` | `GroupDirectory` (`findById`, `findManyById`, `lockAliveForShare`); `TeachingMembership::groupIdsFor()` | Construidas en `1.15-b`. `GroupDirectory` solo ofrece bloqueo **compartido**: no sirve para serializar la ratio (§7.5) |
| `acad` | Lectura de etapa (`stage`, `regime`) | **Existe en parte** desde `1.14c-a` (2026-12-08): `Acad\Domain\EducationLevelDirectory` (`REQ-ACAD/funcional.md §7.5`) solo ofrece `findManyById(ids internos)`, sin nombre ni bloqueo; a `inf` no le basta (`OPEN-INF-28`) |
| `acad` | Lectura de períodos y de escalas con sus valores | No verificado en esta corrección; si falta, se especifica y construye en `acad` con `inf` como primer consumidor (`ADR-048`) y aprobación del usuario (`OPEN-INF-09`). `REQ-CALIF` (B5) consume las mismas: coordinar |
| `acad` | Registro de vetos de borrado de estructura (`RN-ACAD-21`) | Creado en `1.15-b`, pero `StructureEntity` solo cubre `Group` y `Course` (comprobado): la etapa necesita ampliarlo y el período depende del registro de `1.16-a` (§7.5) |
| `alum` | `EnrollmentRoster`, operación «matrículas por persona» y **registro único de vetos** (anulación de matrícula, alta y cambio de grupo) (`REQ-ALUM §7.2`) | **Construidos** por `1.13` (comprobado, 2026-12-22); `1.18-a1` y `1.18-b` **solo los consumen** y no construyen nada en `alum`, salvo lo que decida `OPEN-INF-27` (código de error del veto). Fuente: tabla de dueños de `docs/modulos/REQ-ACAD/asistencia.md §8.2.1` (revisión de coherencia H5, 2026-11-13). `StudentEnrollmentDirectory`, si hace falta además, sigue la misma tabla |
| `alum` | **Veto de alta, asignación y cambio de grupo** por ratio | Con `OPEN-INF-06` (a) = A, `inf` registra su veto en ese registro único; no hay registro aparte. `1.13` está mezclada: ya no bloquea. Un veto declara **un solo** caso (`appliesTo()`), así que `inf` registra dos: `Creation` y `GroupChange` (este cubre también la asignación del primer grupo) |
| `fam_unit` | `FamilyMembership` (alumnos alcanzados por vínculos activos) | Existe |
| `fam_unit` | `ImageConsentPolicy`, `ImageConsentLevel` | Existen; se usan en `1.18-f`, no antes |
| `Core` | `PersonDirectory` (nombre y fecha de nacimiento para la vista del día) | Existe |
| núcleo | `TenantModel`, `Auditable`, `AuditRecorder::recordRead`, `ScopedQuery`, `RequireIdempotencyKey` | Existen |

### 7.2 Lo que expone (`Inf\Domain`)

Se especifica; se construye con su primer consumidor (`ADR-048`). Falla en cerrado.

| Interfaz | Operación | Primer consumidor |
|----------|-----------|-------------------|
| `InfantCycleDirectory` | `isFirstCycleLevel(int educationLevelId)`, `ageBandOfGroup(int groupId)` | `prl` (salida autónoma, que necesita reconocer el primer ciclo, `REQ-ALUM §7.3`), `REQ-BEC` |

### 7.3 Eventos

Ni emite ni consume en `1.18` (`ADR-048`). Candidatos para `1.19`/`1.18-j`: `DailyLogPublished`, `DevelopmentReportPublished`, `AdaptationPlanPublished`, `InfantCycleAuthorizationExpiring`. El aviso sale por el motor de `ADR-079` (PROPUESTA) con enlace autenticado (`RN-INF-73`).

### 7.4 Apertura del curso siguiente

`inf` **no** participa en el *rollover* en `1.18` (`OPEN-INF-15`): la marca de ciclo, los tramos, las reglas de ratio y los indicadores se configuran en cada curso hasta `1.17b`.

### 7.5 Cambios que `inf` exige en otros módulos (revisión C4, 2026-11-13)

Todos son **aditivos** sobre interfaces aprobadas y necesitan aprobación expresa del usuario (`ADR-048`). Entran en `1.18-a1` (§13).

| Módulo | Cambio | Por qué | Comprobado |
|--------|--------|---------|------------|
| `acad` | `StructureEntity` gana el caso de la **etapa** (`EducationLevel`) | Vetar el borrado de una etapa marcada como primer ciclo (`CA-INF-015`, §6) | Hoy `StructureEntity` solo tiene `Group` y `Course` (código, 2026-11-13) |
| `acad` | Interfaz **`EducationLevelDirectory`**: resumen de una etapa viva del centro con su `stage` y su `regime` (forma de `CourseDirectory`) | `RN-INF-01` y el veto de §4.1 | Construida en `1.14c-a` solo con `findManyById`: `1.18-a1` la reutiliza y necesita ampliarla (`OPEN-INF-28`) |
| `acad` | **Registro de vetos de borrado de períodos** | Vetar el borrado de un período con informes (`CA-INF-054`) | Lo construye `REQ-CALIF` en `1.16-a`, que además amplía `StructureEntity` con la asignatura (`subject`), según la revisión C4; no se ha leído en la especificación de B5 |
| `alum` | Registro del veto de `inf` (alta, asignación y cambio de grupo) en el registro único de vetos de `alum` | `RN-INF-06` | El registro lo construye `1.13` (`REQ-ACAD/asistencia.md §8.2.1`); `inf` solo registra su veto (`OPEN-INF-06`) |
| `alum`/`acad` | **Bloqueo exclusivo por grupo** para la ratio | `RN-INF-06`, `CA-INF-009` | `GroupDirectory` solo tiene `lockAliveForShare` (código, 2026-11-13) |

`-a2` añade además a `alum` el contrato posterior a guardar la matrícula y un método de lectura en `EnrollmentRoster` (§13.2.2, puntos 1 y 3).

**Coordinación con `REQ-CALIF`.** `StructureEntity` lo amplían las dos especificaciones (etapa aquí, asignatura en `1.16-a`). Para no tocar el mismo enumerado dos veces con dos revisiones, la propuesta es **fijar el orden `1.16-a` → `1.18-a1`** y que `1.18-a1` añada solo la etapa sobre lo que deje `1.16-a`; si el usuario prefiere otro orden, las dos ampliaciones se hacen como un único cambio en la primera entrega que llegue. Sin el registro de períodos de `1.16-a`, `CA-INF-054` no puede cumplirse.

**Mecanismo del bloqueo por grupo** (`OPEN-INF-06`, parte b). Opciones:

| Opción | Cómo | Ventajas | Riesgos |
|--------|------|----------|---------|
| **A (Recomendada)**: bloqueo de aviso | El veto de `inf`, dentro de la transacción de `alum`, llama a `pg_advisory_xact_lock` con una clave de 64 bits derivada de `(tenant_id, group_id)` y con un espacio de nombres propio de `inf`, **antes** de contar. Se libera solo al confirmar o revertir | No toca `acad` ni el orden de bloqueos existente: es independiente de los bloqueos de fila, así que convive con el `FOR SHARE` de `alum` y con el `FOR UPDATE` del borrado de `acad` sin crear ciclos de espera. Solo serializa las altas al mismo grupo infantil | Corregido el 2026-12-22: **no** es el primero del proyecto; hay precedentes (§13.1.2, punto 4). La clave sigue la forma de `AttendanceRollService` (`hashtextextended` de 64 bits sobre un texto con prefijo de módulo), no la de dos argumentos `int4`. Una colisión de clave solo añade espera, nunca un recuento erróneo. Lo revisa `db-reviewer` |
| B: método aditivo `GroupDirectory::lockAliveForUpdate()` en `acad` | `SELECT … FOR UPDATE` sobre la fila del grupo | Bloqueo de fila, patrón ya usado en `acad` | Si `alum` ya retiene el `FOR SHARE` del grupo y el veto lo **sube** a `FOR UPDATE`, dos altas simultáneas que tengan ambas el `FOR SHARE` se esperan mutuamente: interbloqueo (`40P01`), una acaba en `500` salvo reintento. Para evitarlo, `alum` tendría que tomar el `FOR UPDATE` en lugar del `FOR SHARE` en los grupos infantiles, lo que cambia un flujo aprobado de `alum`. Además bloquea toda escritura de `acad` sobre la fila mientras dura la matrícula |
| C: contador con `UPDATE` atómico | Fila de ocupación por grupo en `inf` actualizada con `UPDATE … WHERE ocupación < máximo` | Sin bloqueos explícitos | Segunda fuente de verdad de la ocupación que hay que mantener en altas, bajas y cambios de grupo hechos por `alum`; se desincroniza ante cualquier camino que no pase por el veto |

El test de concurrencia (`CA-INF-009`) se escribe con dos procesos reales en el grupo `Concurrency` y debe fallar si se quita el bloqueo.

---

## 8. Descriptor del módulo (`ADR-045`, `ADR-034 §5`)

| Campo | Valor |
|-------|-------|
| `code` | `inf` |
| `name_key` | `modules.inf` (cuatro idiomas) |
| `phase` | `1` |
| `depends_on` | `['curso', 'acad', 'alum', 'fam_unit']` (`OPEN-INF-02`) |
| `essential` | `false` |
| `feature_flags` | Ninguno |

Todas las rutas con `module-enabled:inf` antes de `permission:` (`AR-07b`).

## 9. Comportamiento con el módulo desactivado

- API: `403 urn:pge:error:module-disabled` en todas las rutas (`RMOD-009`).
- Interfaz: desaparecen las entradas de navegación, las rutas y el bloque del panel (`RMOD-008`).
- El veto de ratio **no actúa** con `inf` desactivado: `alum` matricula sin control de ratio (el registro de vetos ignora módulos no contratados; falla en abierto a propósito, porque un módulo no contratado no puede bloquear a otro) [DERIVADA].
- La tarea diaria de ratio no se ejecuta para ese centro. Los datos se conservan.

## 10. Interfaz: *shell* del frontend (`ADR-053`) — `1.18-e1`/`-e2`

Módulo web `apps/web/src/modules/inf/` (`AR-11`). Composición según `docs/design-system.md §22`; tablas con `src/data-table`.

| Ruta | Pantalla | `meta.permissions` (anyOf) | Entrega |
|------|----------|----------------------------|---------|
| `/infantil/ciclo` | Configuración: etapas, tramos, ratio, excepciones, autorización | `ciclo_infantil.leer` | `-e1` |
| `/infantil/agenda` | Día del grupo: rejilla alumno × anotación, registro masivo, publicar | `agenda_infantil.leer` | `-e1` |
| `/infantil/agenda/:id` | Parte de un alumno e histórico | `agenda_infantil.leer` | `-e1` |
| `/infantil/adaptacion` | Planes de adaptación | `adaptacion_infantil.leer` | `-e1` |
| `/infantil/indicadores` | Indicadores por área y tramo | `informe_desarrollo.leer` | `-e2` |
| `/infantil/informes` | Informes por grupo y período, bandeja de validación | `informe_desarrollo.leer` | `-e2` |
| `/infantil/informes/:id` | Redacción, validación, publicación, versiones | `informe_desarrollo.leer` | `-e2` |

- Navegación: una entrada «Infantil 0-3» con sus hijas; visibles si el *guard* dejaría montar la ruta.
- Bloque del panel: estado de ratio y de la autorización (`ciclo_infantil.leer`). Depende del mecanismo de bloques (#261): si no existe al llegar a `-e1`, se omite y se anota.
- La pantalla del día está pensada para tableta y móvil «en pocos toques» (`REQ-INF-003`, `RUX-RESP-001`): valores cerrados como botones, sin teclado salvo el detalle. Si la rejilla alumno × anotación no cabe en `src/data-table`, es una rejilla de edición nueva y exige aprobar la ampliación de la lista cerrada de `RN-CORE-53` (`OPEN-INF-22`).
- Ninguna lectura auditada se dispara sola por montaje o sondeo: el histórico se pide por acción del usuario (skill `frontend-spa`).
- Las pantallas de familia no entran (`1.22`).

---

## 11. Datos personales, menores e idiomas

### 11.1 Menores de 0 a 3 años (`INV-008`)

- Todos los interesados son menores sin capacidad alguna de actuar: todo acceso de familia pasa por un **vínculo de tutela activo** comprobado en cada petición (`RN-INF-71`), no por ser «una familia».
- Base legal de cada tratamiento (parte diario, informe, adaptación): **pendiente de validación jurídica**; depende del catálogo de `OPEN-13`/`REQ-PRIV-006`. La especificación no la fija (`OPEN-INF-16`). Es condición previa a datos reales, no a implementar.
- Fotografías: nunca sin consentimiento de imagen vigente de **todos** los identificables (`INV-014`); no entran hasta `1.18-f`.
- Minimización: `inf` no copia nombre, fecha de nacimiento ni documento; referencia a la persona y a la matrícula.

### 11.2 Salud (categoría especial)

- **Ninguna tabla de `1.18-a` a `-d` es de salud** según la propuesta de `OPEN-INF-04`; si el usuario o el asesor jurídico deciden que el parte entero es categoría especial, `1.18-b` y `-d` quedan bloqueadas hasta `ADR-085` (`OPEN-INF-03`).
- `REQ-INF-006` (`1.18-h`) exige, sin excepción: tabla separada, cifrado a nivel de campo, permiso propio `is_special_category = true` no incluido en ningún rol por defecto (`RPERM-012`), auditoría de lectura (`RPERM-015`) y valores fuera de `audit_logs` (`ADR-035`). Su diseño es de `ADR-085` (pendiente de escribir) y de `REQ-SALUD`: aquí no se adelanta.
- Las incidencias sanitarias del día «vinculadas a la agenda» irán en esa tabla cifrada con referencia al parte, nunca como un tipo más de anotación.

### 11.3 Auditoría

- Escritura: automática por `Auditable` en todos los modelos; política de valores en `datos.md §5` (textos libres y referencias a personas, sin valor).
- Lectura: `recordRead` antes de devolver, con `purpose` y recuentos, sin nombres (`RN-INF-30`, `-51`, `-63`).
- Excepciones de ratio y registro diario: tablas de solo anexar.

### 11.4 Idiomas (`INV-009`, `ADR-021`)

- Interfaz, vocabularios cerrados, áreas, estados y errores: es-ES, en, de, fr, con paridad (`AR-12`, `TranslationParityTest`).
- Contenido del centro traducible: texto de los indicadores (`ADR-062`).
- Texto libre del educador: en el idioma en que se escribe (`RN-INF-23`, `-50`).
- Documentos en el idioma del destinatario: `1.18-g`.
- La advertencia de `RN-INF-23` es un texto de privacidad: se traduce con aviso al usuario (`ADR-097`); la valida el usuario en los cuatro idiomas.

---

## 12. Criterios de aceptación

Cada uno tiene test que cita su ID (`INV-015`). «Familia» es un usuario con el permiso de lectura en ámbito `unidad_familiar` y vínculo activo con el alumno; «educador», uno con ámbito `grupo` asignado al grupo.

### 12.1 `1.18-a` Ciclo, tramos y ratio

- **CA-INF-001** *Dado* un centro con `inf` contratado, *cuando* se ejecuta `platform:sync-registry`, *entonces* existen el módulo `inf` y sus permisos con `applicable_scopes` explícito y ninguno con `is_special_category = true`.
- **CA-INF-002** *Dada* una etapa `infantil` y `privado`, *cuando* dirección la marca como primer ciclo con fecha de corte, *entonces* `201` y queda auditado. *Dada* una etapa `primaria` o `concertado`, *entonces* `422` (`RN-INF-01`).
- **CA-INF-003** *Dado* un grupo de una etapa no marcada, *cuando* se le asigna tramo, *entonces* `422` (`RN-INF-03`).
- **CA-INF-004** *Dada* una regla de ratio sin referencia normativa o con máximo 0, *cuando* se guarda, *entonces* `422` (`RN-INF-04`).
- **CA-INF-005** (criterio 1 del documento) *Dado* un grupo de 1-2 años con tantas matrículas activas como su máximo, *cuando* secretaría matricula a otro alumno en ese grupo, *entonces* `409 inf.conflict.ratio_exceeded` y no se crea la matrícula.
- **CA-INF-006** *Dado* ese mismo grupo, *cuando* se aprueba un cambio de grupo hacia él o se asigna ese grupo a una matrícula sin grupo, *entonces* `409 inf.conflict.ratio_exceeded` (`RN-INF-06`).
- **CA-INF-007** *Dado* ese grupo y una excepción registrada con justificación, *cuando* se matricula un alumno, *entonces* `201`, la excepción queda consumida por esa matrícula y la siguiente matrícula vuelve a recibir `409`.
- **CA-INF-008** *Dada* una excepción sin justificación, *cuando* se registra, *entonces* `422`; *dado* un usuario sin `ciclo_infantil.aprobar`, *entonces* `403`.
- **CA-INF-009** *Dadas* dos altas simultáneas a la última plaza, *cuando* se resuelven, *entonces* una `201` y otra `409` (test de `Concurrency`).
- **CA-INF-010** *Dada* una excepción o un registro diario de ratio, *cuando* se intenta `UPDATE` o `DELETE` con el rol de aplicación, *entonces* el motor lo rechaza.
- **CA-INF-011** *Dado* un grupo infantil sin tramo o sin regla, *cuando* se matricula, *entonces* `201` y el estado de ratio lo muestra «sin control» (`RN-INF-05`).
- **CA-INF-012** *Dada* la tarea diaria ejecutada dos veces el mismo día, *entonces* hay un registro por grupo y fecha, con ocupación, máximo y marca de excedido (`RN-INF-09`), y solo de centros con `inf` contratado.
- **CA-INF-013** *Dada* una autorización con fecha de fin dentro del umbral, *cuando* se consulta, *entonces* su estado es `proxima_a_caducar`; pasada la fecha, `caducada`; ninguna operación queda bloqueada (`RN-INF-10`, `-11`).
- **CA-INF-014** *Dado* `inf` no contratado, *cuando* se matricula en un grupo lleno, *entonces* `alum` responde `201` (§9) y toda ruta de `inf` responde `403 module-disabled`.
- **CA-INF-015** *Dada* una etapa marcada o un grupo con tramo, *cuando* `acad` intenta borrarlos, *entonces* `409`.
- **CA-INF-016**, **CA-INF-017** y los criterios de E2E real **CA-INF-085** a **-089**: en §13.1 (2026-12-22, aprobada). **CA-INF-019**, **-100** a **-103** y los de E2E real **CA-INF-090** a **-095** (`1.18-a2`): en §13.2 (2026-12-23, aprobada).

### 12.2 `1.18-b` Parte diario

- **CA-INF-020** *Dado* un educador de un grupo, *cuando* pide el día de su grupo, *entonces* recibe un parte (existente o vacío) por cada alumno con matrícula activa ese día y ninguno de otro grupo.
- **CA-INF-021** *Dado* ese educador, *cuando* pide por `public_id` un parte de otro grupo, *entonces* `404`, igual que si no existiera; *cuando* intenta crear o anotar en otro grupo, *entonces* `404`.
- **CA-INF-022** *Dado* un parte en `borrador`, *cuando* la familia pide el listado o el detalle, *entonces* no aparece (`404` en detalle) (`RN-INF-24`).
- **CA-INF-023** *Dado* un parte publicado, *cuando* la familia lo pide, *entonces* lo recibe; *cuando* lo pide un tutor con el vínculo revocado u otra familia, *entonces* `404`.
- **CA-INF-024** *Dada* una familia, *cuando* intenta crear, anotar, publicar o eliminar, *entonces* `403`.
- **CA-INF-025** *Dado* un registro masivo con dos alumnos excluidos, *cuando* se envía, *entonces* todos los demás alumnos del grupo tienen la anotación y los excluidos no; si una anotación es inválida, no se crea ninguna (`RN-INF-26`).
- **CA-INF-026** *Dado* un registro masivo repetido con la misma `Idempotency-Key`, o una anotación repetida con el mismo `client_ref`, *entonces* no hay duplicados (`RN-INF-27`).
- **CA-INF-027** *Dada* una anotación con un valor fuera de su vocabulario, con fecha futura, o de un alumno sin matrícula activa ese día, *entonces* `422` (`RN-INF-20` a `-22`).
- **CA-INF-028** *Dado* un parte publicado, *cuando* el educador añade una anotación, *entonces* la familia la ve en la siguiente lectura y el cambio queda auditado sin el texto libre (`RN-INF-28`).
- **CA-INF-029** *Dada* cualquier lectura de parte (detalle, día de grupo, histórico), *entonces* existe una fila `read` con actor y finalidad y sin nombres ni textos; *si* la escritura de esa fila falla, *entonces* la respuesta no lleva datos; superado el cupo, `429` (`RN-INF-30`).
- **CA-INF-030** *Dado* un alumno que cambia de grupo, *entonces* sus partes anteriores siguen en el grupo antiguo: el educador nuevo no los alcanza y el antiguo sí (`RN-INF-31`).
- **CA-INF-031** *Dado* un parte eliminado, *cuando* la familia lo pide, *entonces* `404` (`RN-INF-29`).
- **CA-INF-032** *Dada* una matrícula con partes, *cuando* `alum` intenta anularla, *entonces* `409`.
- **CA-INF-033** a **-039** y los criterios de E2E real **CA-INF-096** a **-099** y **-104** a **-109**: en §13.3 (2026-12-28, aprobada).

### 12.3 `1.18-c` Informe de desarrollo

- **CA-INF-040** *Dado* un informe, *entonces* ninguna respuesta de la API contiene una calificación numérica (`RN-INF-40`).
- **CA-INF-041** *Dado* un indicador con texto en es-ES y de, *cuando* lo pide un usuario en alemán, *entonces* lo recibe en alemán; en francés, con el idioma de respaldo (`ADR-062`).
- **CA-INF-042** *Dado* un informe en `borrador`, *cuando* se valora un indicador de otro tramo o con un valor de otra escala, *entonces* `422` (`RN-INF-43`, `-44`).
- **CA-INF-043** *Dado* un informe sin observación en alguna de las tres áreas, *cuando* se envía a validación, *entonces* `422` (`RN-INF-46`).
- **CA-INF-044** *Dado* un informe en `pendiente_validacion`, *cuando* dirección lo valida, *entonces* pasa a `validado`; *cuando* lo devuelve sin motivo, `422`; con motivo, vuelve a `borrador`.
- **CA-INF-045** *Dado* quien redactó el informe, *cuando* intenta validarlo, *entonces* `403` (`RN-INF-47`).
- **CA-INF-046** *Dado* un informe en `borrador` o `pendiente_validacion`, *cuando* se intenta publicar, *entonces* `409 inf.conflict.report_invalid_transition` (`RN-INF-45`).
- **CA-INF-047** (criterio 2 del documento) *Dado* un informe sin publicar, *cuando* la familia pide el listado, el detalle o cualquier recuento, *entonces* no ve ningún dato de evaluación de ese período.
- **CA-INF-048** *Dado* un informe publicado, *cuando* la familia del alumno lo pide, *entonces* lo recibe; otra familia o un tutor revocado, `404`.
- **CA-INF-049** *Dado* un informe publicado, *cuando* cualquier usuario, incluido el administrador del centro, intenta editarlo o borrarlo, *entonces* `409` y no cambia (`RN-INF-49`).
- **CA-INF-050** *Dada* una rectificación publicada, *entonces* la familia ve la versión nueva, la anterior queda `sustituido` y el personal con permiso ve ambas.
- **CA-INF-051** *Dado* un educador, *cuando* pide el listado de informes, *entonces* solo ve los de sus grupos; por `public_id` uno de otro grupo, `404`.
- **CA-INF-052** *Dada* cualquier lectura de informe, *entonces* fila `read` antes de devolver y sin valores (`RN-INF-51`).
- **CA-INF-053** *Dado* un informe publicado, *entonces* la respuesta identifica quién lo redactó, validó y publicó, y cuándo (`RN-INF-52`).
- **CA-INF-054** *Dado* un período con informes, *cuando* `acad` intenta borrarlo, *entonces* `409`.
- **CA-INF-055** a **-059**, **-110**, **-111** y los de E2E real **CA-INF-113** a **-123**: en §13.4 (2026-12-28, aprobada).

### 12.4 `1.18-d` Adaptación

- **CA-INF-060** *Dado* un plan con dos días en la misma fecha, con salida anterior a la entrada o fuera del curso, *cuando* se guarda, *entonces* `422` (`RN-INF-60`).
- **CA-INF-061** *Dado* un plan en `borrador`, *cuando* la familia lo pide, *entonces* `404`; publicado, lo recibe con la evolución anotada (`RN-INF-61`).
- **CA-INF-062** *Dado* un día futuro, *cuando* se anota su evolución, *entonces* `422` (`RN-INF-62`).
- **CA-INF-063** *Dado* un educador, *entonces* solo alcanza planes de sus grupos, en listado y en detalle (`404` fuera).
- **CA-INF-064** *Dada* una segunda alta de plan vivo para la misma matrícula, *entonces* `422`.
- **CA-INF-065** a **-069**, **-134** y los de E2E real **CA-INF-124** a **-133**: en §13.5 (2026-12-28, aprobada).

### 12.5 Transversales (todas las entregas)

- **CA-INF-070** **Aislamiento entre tenants** (`INV-001`): con dos centros con datos equivalentes, ningún *endpoint* de `inf` devuelve, modifica ni cuenta datos del otro, en listado y en detalle; el veto de ratio y la tarea diaria solo cuentan matrículas del propio centro.
- **CA-INF-071** **Curso cerrado** (`RN-CURSO-33`): sin `curso_historico.leer`, `404` en listado **y** en detalle de partes, informes, planes y configuración de un curso `cerrado`/`archivado`; con él, los datos. La escritura, `409 academic-year-closed`.
- **CA-INF-072** Todo *endpoint* sin el permiso responde `403`; sin sesión, `401`; ninguna ruta carece de `permission:` ni de `module-enabled:inf` (`AR-07a`, `AR-07b`).
- **CA-INF-073** `docente` y `tutor_grupo` no reciben ningún permiso de `inf` con ámbito `todos` en la siembra (`RN-INF-72`).
- **CA-INF-074** Toda creación, cambio y borrado deja fila de auditoría sin textos libres ni identificadores personales (`INV-003`, `ADR-035`).
- **CA-INF-075** Paridad de claves en los cuatro idiomas (`AR-12`) y ningún literal en la interfaz (`lint:i18n`).
- **CA-INF-076** `pest --group=arch` en verde, con `inf` en el mapa de `AR-10` y sin ampliar ninguna otra lista de excepciones.

### 12.6 `1.18-e1`/`-e2` Pantallas

- **CA-INF-080** *Dado* un usuario sin ningún permiso de `inf`, *entonces* no ve la entrada «Infantil 0-3» ni puede montar sus rutas.
- **CA-INF-081** *Dado* un educador en una tableta (768 px), *cuando* registra una comida para todo el grupo menos un alumno y publica, *entonces* lo consigue sin teclado y la API real lo refleja (E2E real).
- **CA-INF-082** *Dado* un informe, *cuando* el educador lo redacta y envía, dirección lo valida y publica, *entonces* la familia lo obtiene por la API real y antes no (E2E real, criterio 2 del documento).
- **CA-INF-083** *Dado* un grupo lleno, *cuando* secretaría matricula desde la pantalla de `alum`, *entonces* ve el motivo traducido del rechazo por ratio (E2E real, criterio 1).
- **CA-INF-084** Las pantallas cumplen WCAG 2.2 AA (foco, nombres accesibles de los botones de valor, contraste) y no disparan lecturas auditadas por montaje.
- La revisión de vigencia de `-e1` (§13.6, aprobada) añade `CA-INF-135` a `-150`; la de `-e2` (§13.7, aprobada), `CA-INF-151` a `-167`.

Criterios 3 (PDF en alemán) y 4 (bloqueo de foto sin consentimiento) del documento: pertenecen a `1.18-g` y `1.18-f`; **no** se dan por cubiertos en estas entregas.

---

## 13. Entregas y tramos (`CLAUDE.md §2.7`)

Cada entrega cabe en ≤3 tramos secuenciales de `implementer`; cada una con su revisión y cierre. Orden forzado: `1.13` (registro único de vetos y contratos de `alum`, §7.1) y `1.16-a` (registro de vetos de períodos y ampliación de `StructureEntity` de `REQ-CALIF`, §7.5) antes que `-a1`; `-a1` antes que `-a2`; `-a2` antes que todas las demás; `-b`, `-c`, `-d` independientes entre sí; `-e1` tras `-b` y `-d`; `-e2` tras `-c`.

`1.18-a` se parte en `-a1` y `-a2` (revisión C4, 2026-11-13): con el veto en `alum`, los cambios en `acad` y el bloqueo por grupo no cabía en tres tramos. El alcance no cambia. Donde `datos.md`, `api.md`, `permisos.md` u `operacion.md` dicen `1.18-a`, se entiende `-a1` + `-a2` con el reparto de esta tabla.

| Entrega | Tramo 1 | Tramo 2 | Tramo 3 |
|---------|---------|---------|---------|
| `1.18-a1` | Cambios en `acad` (§7.5: etapa en `StructureEntity`; `EducationLevelDirectory` ya existe desde `1.14c-a`) y registro del veto de `inf` en el registro único de vetos de `alum`, ya construido por `1.13` (`OPEN-INF-06`, §7.1) | Módulo (`make:module`), tablas `infant_cycle_levels`, `infant_groups`, `infant_ratio_rules`; permisos `ciclo_infantil.leer` y `.actualizar`, siembra; *endpoints* de configuración y estado de ratio | Veto de `inf` con el bloqueo por grupo (§7.5) contando solo el máximo; test de `Concurrency` (`CA-INF-009`); `CA-INF-001` a `-006`, `-011`, `-014`, `-015` |
| `1.18-a2` | Tablas `infant_ratio_exceptions` (solo anexar), `infant_ratio_records` (solo anexar), `infant_cycle_authorizations`; permiso `ciclo_infantil.aprobar`, siembra | Excepciones (alta, anulación, consumo dentro del veto); autorización y su estado calculado | Tarea diaria de ratio (`OPEN-INF-26`); `CA-INF-007`, `-008`, `-010`, `-012`, `-013` |
| `1.18-b` | Dos tablas, permisos `agenda_infantil.*`, resolutores `grupo` y `unidad_familiar` (consumen los contratos de `alum` construidos por `1.13`) | *Endpoints* de personal: día del grupo, parte, anotaciones, masivo, publicación | Lectura de familia, histórico, auditoría de lectura con cupo, vetos de borrado |
| `1.18-c` | Cuatro tablas, permisos `informe_desarrollo.*`, resolutores, interfaces de `acad` si faltan | Indicadores; informe en borrador y valoraciones | Flujo (envío, validación, devolución, publicación, rectificación), familia, auditoría de lectura |
| `1.18-d` | Dos tablas, permisos, resolutores | *Endpoints*, publicación, evolución, familia | — |
| `1.18-e1` | Módulo web, configuración del ciclo y ratio | Día del grupo, parte, masivo | Adaptación; *specs* de E2E real (`CA-INF-081`, `-083`) |
| `1.18-e2` | Indicadores | Informes: redacción, bandeja, validación, publicación, versiones | *Specs* de E2E real (`CA-INF-082`) |

La ejecución final del E2E real la lanza la sesión con la skill `espera-e2e` (`CLAUDE.md §3`). Cada entrega lleva su propio E2E real, también las que son solo API (§13.1.3 y §13.1.4): `-e1` y `-e2` añaden los de pantalla, no los sustituyen.

### 13.1 Revisión de vigencia de `1.18-a1` (2026-12-22)

> **Aprobada por el usuario el 2026-12-22.** Contrastada con el código de `develop` (`c415293`). No cambia el alcance ni ninguna `OPEN-INF` decidida. Lo que exigía decidir está en §14.4, todo decidido con la opción A.

#### 13.1.1 Precondiciones

| Precondición | Estado |
|--------------|--------|
| `1.13`: registro único de vetos y `EnrollmentRoster` en `alum` | **Cumplida**. El veto corre dentro de la transacción, tras el `FOR SHARE` de curso y grupo |
| `1.16-a` mezclada (amplía `StructureEntity` con `Subject`) | **Cumplida** (#915, 2026-12-22). Bloqueaba `-a1` (orden fijado en §7.5 y §13: `-a1` añade la etapa sobre lo que deje `1.16-a`); el registro de vetos de períodos lo usa además `-c` |
| `OPEN-INF-27` (código de error del veto) y `OPEN-INF-28` (`EducationLevelDirectory`) | **Decididas** (A, 2026-12-22): se implementan en el tramo 1 |
| Códigos `inf`, `ciclo_infantil` e `infant_*` libres | **Cumplida** |
| Planificador (#453) | No afecta a `-a1`; sí a `-a2` (`OPEN-INF-26`) |
| `REQ-SEED` en código | **No existe** (`apps/api/tests/Support/Seed/`, la ruta de `RN-SEED-04`, no está). Sustituto en §13.1.3. No bloquea |

#### 13.1.2 Correcciones de detalle

1. **Error del veto.** `EnrollmentVetoes::assertAllowed()` responde siempre `409 alum.conflict.has_dependents` («tiene datos dependientes») con el nombre del dependiente. El `409 inf.conflict.ratio_exceeded` con grupo, capacidad y ocupación de `CA-INF-005` y `api.md §1.8` **no se puede emitir hoy**: se amplía el contrato (`OPEN-INF-27` = A).
2. **Borrado de etapa.** `EducationLevelService::delete()` ya toma `FOR UPDATE`, pero **no consulta los vetos**. Además del caso nuevo de `StructureEntity`, el tramo 1 añade esa llamada con la forma de `GroupService::delete()`, y las claves de dependiente de `inf` en `acad.dependents.*` (cuatro idiomas) y en `StructureErrors`.
3. **Qué cuenta el veto.** `EnrollmentRoster::activeEnrollmentsOfGroup()` solo devuelve matrículas con `enrolled_on` hasta la fecha pedida. Con la fecha de hoy, varias matrículas a futuro (lo normal antes de septiembre) rebasarían el máximo sin que el veto las viera. `RN-INF-06` habla de matrículas activas sin fecha: el veto pide la lista **a la fecha de fin del curso académico**, que las incluye todas (`RN-ALUM-29` impide fechas posteriores) [DERIVADA]. **Sustituido el 2026-12-23 por `CA-INF-018`**: el código cuenta con `EnrollmentRoster::occupancyOfGroup()` a fecha de hoy, que incluye las matrículas a futuro y las bajas aún no efectivas. El estado de ratio es otra cosa: `OPEN-INF-29`.
4. **Bloqueo (`OPEN-INF-06` (b), decisión sin cambios).** El motivo se refuerza: el patrón ya está en uso en `AttendanceRollService` (`hashtextextended`), `FamUnit` y `AdministrationCapacityGuard` (dos argumentos). Se sigue el primero, con un texto del tipo `inf-ratio:{tenant}:{grupo}`; el tercero trunca el centro a `int4` y no se copia. Orden: el bloqueo es el **último** que toma la transacción antes de contar, y uno solo por operación, así que no crea ciclos. Es compatible con el contrato de `EnrollmentVeto`, que prohíbe bloquear filas de otros módulos, no bloqueos de aviso.
5. **Trampa de `CA-INF-015`.** `acad` ya responde `409` si la etapa tiene cursos o el grupo tiene asignaturas o tutores. La prueba usa una etapa marcada **sin cursos** y un grupo con tramo **sin otros dependientes**, y comprueba la clave de `inf` en `params.dependents`; si no, pasaría sin el veto.
6. **Siembra de permisos.** Constante propia en `ProvisionTenantDefaults` y comando `inf:grant-permissions`, forma de `ASISTENCIA_PERMISSION_GRANTS`; en `-a1`, `ciclo_infantil.leer` y `.actualizar`. Sin entrada en el mapa de `AR-10` (solo ámbito `todos`).

Criterios añadidos (Pest):

- **CA-INF-016** *Dado* un grupo con máximo 1 y una matrícula activa con `enrolled_on` futuro, *cuando* se matricula a otro alumno, *entonces* `409` por ratio.
- **CA-INF-017** *Dado* el borrado de una etapa en curso en otra transacción, *cuando* se marca como primer ciclo, *entonces* o la marca se crea y el borrado recibe `409`, o el borrado gana y la marca recibe `422`; nunca queda marcada una etapa borrada (depende de `OPEN-INF-28`).
- **CA-INF-018** (decisión del usuario, 2026-12-23) *Dado* un grupo lleno y una baja fechada a futuro, *cuando* se matricula a otro alumno, *entonces* `409` por ratio; con la baja fechada hoy o antes, `201`. Cuenta las plazas `EnrollmentRoster::occupancyOfGroup()` (matrículas activas y bajas con `withdrawn_on` posterior a hoy).

#### 13.1.3 E2E real de `-a1`

Prueba HTTP real con cookie de sesión y CSRF, sin navegador: `apps/web/e2e/inf-ratio-http-real.spec.ts`, con el cliente `fixtures/realSession.ts`.

- **Registro**: guion propio `npm run test:e2e:real:inf` (`operacion.md §8`), que se adelanta de `-e1` a `-a1`; clave `inf-http` en `e2e/e2e-real-esperados.json` con su número de tests; y la orden y la clave añadidas a un grupo de la matriz de `ci-e2e-real.yml` (propuesta: `resto`). Sin esto último el CI no la ejecutaría.
- **Datos**: sin `REQ-SEED` en código, el sustituto es `apps/api/tests/Support/e2e-real-tenant.php` con un modo nuevo `inf`: el modo `alum` (administrador, secretaría, dirección, docentes) más `inf` contratado, en dos centros, con la convención de `REQ-SEED-005`. El propio *spec* crea por la API el curso activo, una etapa `infantil`/`privado` y otra `primaria`, un curso con dos grupos y los alumnos ficticios; para `CA-INF-089`, además, una segunda etapa `infantil` marcada y sin cursos y un grupo con tramo sin matrículas. Los modos de E2E existentes siembran sus etapas como `concertado`: no valen.

| CA | *Dado / cuando / entonces* | Sabotaje que debe hacerlo fallar |
|----|----------------------------|----------------------------------|
| **CA-INF-085** (`REQ-INF-001`, criterio 1) | *Dado* dirección que marca la etapa (`201`; la de primaria, `422`), asigna tramo y fija máximo 1, *cuando* secretaría matricula a dos alumnos en el grupo, *entonces* `201` y `409 inf.conflict.ratio_exceeded`, sin nombres en el error y con una sola matrícula al releer la lista; en un grupo sin tramo, `201` | No registrar el veto en `InfServiceProvider`; y, aparte, comparar con una plaza de más |
| **CA-INF-086** (`RN-INF-06`) | *Dado* el grupo lleno, *cuando* se le asigna una matrícula sin grupo o dirección aprueba un cambio pedido por secretaría, *entonces* `409`, la matrícula no cambia y la solicitud sigue pendiente; al subir el máximo a 2, la aprobación funciona y el estado de ratio lo refleja | Registrar solo el veto de `Creation` |
| **CA-INF-087** (`INV-002`) | *Dado* secretaría, *entonces* lee el estado de ratio y recibe `403` al crear una regla; docente, `403` al leer; sin sesión, `401` | Cambiar en la ruta de alta de reglas `.actualizar` por `.leer` |
| **CA-INF-088** (`INV-001`) | *Dado* el centro B, *cuando* lee por `public_id`, modifica o borra (`PATCH`/`DELETE`) la marca, el tramo o la regla de A, *entonces* `404`, en listado no aparecen, y usar una etapa o un grupo de A es `422`; A no cambia | Doble no basta: hay que quitar **a la vez** el ámbito de centro y la RLS de las tablas de `inf` **y** del curso académico, que es una tercera barrera (comprobado en `-a1`); solo en local y sin commitear |
| **CA-INF-089** (`CA-INF-015`) | *Dada* una etapa marcada sin cursos y un grupo con tramo sin otros dependientes, *cuando* se borran por `acad`, *entonces* `409` con la clave de `inf`; quitados el tramo y la marca, `204` | Quitar la consulta de vetos de `EducationLevelService::delete()` |

Fuera de este E2E, y dicho en el informe: la **simultaneidad** (`CA-INF-009`: la API de E2E se sirve con `php artisan serve` y no garantiza dos peticiones a la vez; la cubre el grupo `Concurrency`), el centro **sin `inf` contratado** (`CA-INF-014`) y el curso cerrado (`CA-INF-071`), que cubre Pest.

#### 13.1.4 E2E real de las demás entregas de solo API

Mismo guion y mismos centros; cada una detalla sus CA en su propia revisión de vigencia.

| Entrega | E2E real mínimo | Sabotaje |
|---------|-----------------|----------|
| `-a2` | Excepción concedida → matrícula `201` → la siguiente `409`; anulada, no da plaza | No consumir la excepción (detalle y corrección en §13.2.4) |
| `-b` | Registro masivo con un excluido; la familia recibe `404` antes de publicar y `200` después; tutor revocado, `404` | Quitar la condición `publicado` del resolutor de familia |
| `-c` | Borrador → validación por otra persona → publicación; la familia no ve nada antes, tampoco en el total | Quitar `publicado` del resolutor; permitir autovalidación |
| `-d` | Plan en borrador `404` para la familia; publicado, `200` con la evolución | Quitar la condición `publicado` |

#### 13.1.5 Reparto de tramos de `-a1` (sustituye a su fila de §13)

| Tramo | Contenido |
|-------|-----------|
| 1 · Contratos | `acad`: etapa en `StructureEntity`, vetos en el borrado de etapa, `EducationLevelDirectory` (`OPEN-INF-28`). `alum`: error propio del veto (`OPEN-INF-27`). Con sus tests y sin cambiar el comportamiento de `asistencia` |
| 2 · Módulo | `make:module`, tres tablas, permisos y siembra, *endpoints* de configuración y estado de ratio, vetos de borrado de etapa y grupo, OpenAPI, traducciones. `CA-INF-001` a `-004`, `-015`, `-017` y transversales |
| 3 · Ratio y E2E | Dos vetos con el bloqueo; `CA-INF-005`, `-006`, `-009` (`Concurrency`), `-011`, `-014`, `-016`; modo `inf` de siembra, guion, *spec*, registro en el CI y sabotajes |

Estimación sin medir. El tramo 3 es el que más crece con el E2E: si no cabe, el E2E no se aplaza a otra entrega; se para y se propone partir `-a1`.

### 13.2 Revisión de vigencia de `1.18-a2` (2026-12-23)

> **APROBADA** (usuario, 2026-12-23, opción A en `OPEN-INF-33` a `-35`). No cambia el alcance ni ninguna `OPEN-INF` decidida. Lo que exigía decidir está en §14.5. Su aprobación incluye el contrato y el método nuevos de `alum` (§13.2.2, puntos 1 y 3; `ADR-048`). **Clasificación del paso: crítico** (tablas con RLS y `REVOKE`, permiso y *endpoints* nuevos).

#### 13.2.1 Precondiciones

| Precondición | Estado |
|--------------|--------|
| `1.18-a1` mezclada en `develop` | **Cumplida** (#944, 2026-12-23). `-a2` parte de ella |
| Gancho de `alum` posterior a guardar la matrícula (`OPEN-INF-31` = A) | **No existe**: lo construye el tramo 1 |
| `config/inf.php`, `ciclo_infantil.aprobar` y las tres tablas | **No existen**: tramo 1. La configuración nace solo con las claves de `-a2`: `authorization_expiry_warning_days`, `text.justification_max`, `text.notes_max` |
| Planificador (#453) | **Sin desplegar**. No bloquea (`OPEN-INF-26` = A): comando y programación con test; no corre sola en servidores |
| `OPEN-INF-33` a `-35` | **Decididas** (A, 2026-12-23). `-34` y `-35` se aplican en el tramo 1; `-33`, en el 3 |

#### 13.2.2 Correcciones de detalle (todas [DERIVADA])

1. **Contrato posterior a guardar** (`Alum\Domain\EnrollmentPlacementContribution`, nombre orientativo). Extiende `ModuleScopedContribution`, con un registro propio de la forma de `EnrollmentVetoRegistry`. Una sola operación, sin valor de retorno, que recibe solo ids internos: matrícula, alumno, curso académico, curso de etapa, grupo de origen (o nulo) y grupo de destino. `alum` la ejecuta justo después de `save()` y en la misma transacción, en los tres sitios donde una matrícula entra en un grupo: alta con grupo, primer grupo (`update`) y `moveToGroup`. Solo módulos contratados; si lanza, se revierte todo. No se llama en alta sin grupo, baja ni anulación.
2. **Cuándo se consume.** La contribución toma el mismo bloqueo por grupo que el veto (reentrante) y vuelve a contar: si la ocupación, ya con la matrícula nueva, supera `max + consumidas por otras matrículas que ocupan plaza`, anexa un `consumo` de la concesión abierta más antigua. No rechaza: eso es del veto. Trampa: `create()` traduce cualquier `23505` a `already_enrolled`; un choque en el único de `grant_id` no debe salir con ese error.
3. **Qué excepción consumida suma** (`OPEN-INF-32`). La misma vara que la ocupación (`CA-INF-018`): suma mientras su matrícula **ocupa plaza en ese grupo**, incluida una baja con fecha futura hasta ese día. Con otra vara, el grupo saldría «excedido» sin estarlo. `inf` no puede saberlo hoy: `RosterEntry` no lleva estado ni grupo. Se añade a `EnrollmentRoster` un método de lectura que devuelve las matrículas que ocupan plaza en un grupo, con la opción de limitarlas a las ya iniciadas en la fecha (punto 7). El aforo se calcula en **una sola clase**, que usan el veto, la contribución, el estado y el registro diario.
4. **Cambio de grupo, baja y anulación.** La excepción consumida no se recupera ni se traslada: al salir la matrícula del grupo deja de sumar, sin escribir nada. Si vuelve y no cabe, hace falta otra concesión. **Anular** una matrícula que consumió una excepción es `409 alum.conflict.has_dependents` (`api.md §1.8`): tercer veto de `inf` (`Annulment`, clave `infant_ratio_exception` en `alum.dependents.*`, cuatro idiomas), también si después cambió de grupo. Una matrícula creada por error se cierra con la baja.
5. **Anular una excepción** toma el mismo bloqueo por grupo antes de mirar si sigue abierta: sin él, compite con un consumo y acaba en `500`.
6. **Base de datos.** Único parcial `(tenant_id, grant_id) WHERE grant_id IS NOT NULL`. La FK de `grant_id` incluye el grupo y el curso, para que un consumo no apunte a la concesión de otro grupo. Faltaban longitudes: `justification` 1.000 y `notes` 2.000 (`operacion.md §1`); `reference` e `issuing_body`, 500, como `legal_reference`. Con `CHECK` y validación. Alias de auditoría sin prefijo `inf.`, como los de `-a1`.
7. **Registro diario.** Un registro por grupo **con tramo** del curso activo, todos los días naturales. Cuenta alumnos con matrícula iniciada que ocupan plaza ese día: `activeEnrollmentsOfGroup()` no vale, porque omite a quien tiene la baja fechada a futuro y sigue asistiendo. Se inserta por instancia, no con `insertOrIgnore`, que saltaría la auditoría (`INV-003`); el duplicado se absorbe fila a fila con un punto de guardado. El comando filtra con `ModuleAvailability::isEnabled('inf')` (`RunsPerTenant` solo mira que el centro esté activo). La fecha se calcula en la zona del centro y viaja en el *job*; una sola hora de madrugada, válida para la península y Canarias.
8. **Autorización.** Caduca al día siguiente de `valid_until`; ese día aún es `proxima_a_caducar`. Con varias, `authorization_state` da la mejor de las ya iniciadas (`vigente`, `proxima_a_caducar`, `caducada`); si todas empiezan más adelante, `no_iniciada` (`OPEN-INF-35`), y `null` si no hay ninguna. La fecha de `date` no le afecta, ni a las excepciones: son siempre el estado actual.
9. **Justificación.** Es texto libre que puede acabar citando a un menor o su salud. No entra en `audit_logs`; el manual y la pantalla de `-e1` advierten de no incluir nombres ni datos sanitarios (texto de privacidad, `ADR-097`).
10. **Condición de #940**: sigue cumpliéndose que cada transacción coloca una matrícula en **un** grupo, así que no hay que ordenar bloqueos. Los demás Bajos de #940 no entran.

#### 13.2.3 Criterios añadidos (Pest)

- **CA-INF-019** (`OPEN-INF-32`) *Dado* un grupo con máximo 1, una matrícula y dos concesiones, *cuando* se matricula a tres alumnos más, *entonces* `201`, `201` y `409`, con aforo 3. *Cuando* una de las matrículas con excepción se da de baja a futuro, *entonces* el aforo sigue en 3; con la baja efectiva o un cambio de grupo, baja a 2 y otra alta es `409`.
- **CA-INF-100** *Dado* un fallo al anotar el consumo, *cuando* se matricula, se asigna o se cambia de grupo, *entonces* se revierte la operación entera; con `inf` no contratado, la contribución no se ejecuta.
- **CA-INF-101** *Dada* una matrícula que consumió una excepción, *cuando* se anula, *entonces* `409` con `infant_ratio_exception`; la baja, `200`.
- **CA-INF-102** (`Concurrency`) *Dada* una única excepción, *cuando* coinciden dos altas, o un alta y su anulación, *entonces* solo una operación la obtiene, la otra recibe `409` y ninguna un `500`.
- **CA-INF-103** *Dado* un grupo con una matrícula a futuro y una baja a futuro, *cuando* corre la tarea, *entonces* cuenta la segunda y no la primera, deja su fila de auditoría y, repetida, no duplica; un fallo en un centro no impide los demás.

#### 13.2.4 E2E real de `-a2`

Se amplía `apps/web/e2e/inf-ratio-http-real.spec.ts` con el guion, los centros y el grupo del CI que ya existen; `inf-http` pasa de 5 a 11 en `e2e-real-esperados.json`. La limpieza borra ya toda tabla con `tenant_id`, también las de solo anexar (con el usuario propietario): se comprueba que no quedan filas.

**Corrección a §13.1.4**: «la siguiente matrícula, `409`» **no** detecta que falte el consumo, porque una excepción sin consumir da el mismo aforo que una consumida. La prueba comprueba además su estado y que ya no se puede anular.

| CA | *Dado / cuando / entonces* | Sabotaje que debe hacerlo fallar |
|----|----------------------------|----------------------------------|
| **CA-INF-090** (`CA-INF-007`) | *Dado* un grupo con máximo 1 y lleno, *cuando* dirección concede una excepción (repetida con la misma `Idempotency-Key`, una sola), *entonces* la matrícula es `201` y la siguiente `409` con aforo 2; la excepción figura `consumida` por esa matrícula, anularla es `409` y el estado queda `completo` | Contribución que no anota el consumo |
| **CA-INF-091** (`RN-INF-07`) | *Dada* una excepción concedida y anulada con motivo, *cuando* se matricula, *entonces* `409`; figura `anulada` y anularla otra vez es `409`; sin justificación, `422` | No descontar las anuladas del aforo |
| **CA-INF-092** (`OPEN-INF-31`, `-32`) | *Dado* un grupo lleno con dos excepciones, *cuando* una matrícula entra por asignación y otra por cambio aprobado, *entonces* cada una consume la suya y el aforo es 3; anular una de ellas es `409`; al pasarla a otro grupo, el aforo baja a 2 y otra alta es `409` | Llamar a la contribución solo en el alta; y, aparte, no sumar las consumidas |
| **CA-INF-093** (`INV-002`) | *Dada* secretaría, *entonces* lee excepciones, registros y autorizaciones, y recibe `403` al conceder, anular o crear una autorización; docente, `403` al leer; sin sesión, `401` | Cambiar en la ruta de concesión `.aprobar` por `.leer` |
| **CA-INF-094** (`INV-001`) | *Dado* el centro B, *cuando* lee o anula una excepción de A, o lee, cambia o borra su autorización, *entonces* `404`; no aparecen en sus listados; conceder sobre un grupo de A es `422`; A no cambia | El de `CA-INF-088`: quitar a la vez ámbito de centro, RLS y barrera del curso; solo en local |
| **CA-INF-095** (`RN-INF-10`, `-11`) | *Dadas* tres autorizaciones (caducada ayer, con fin en 30 días y con fin en un año), *entonces* cada una da su estado; con solo la caducada, `authorization_state` es `caducada` y se sigue matriculando (`201`); un fin anterior al inicio, `422`; en el centro B, una con inicio futuro es `no_iniciada` | Umbral de aviso a 0 |

Fuera de este E2E, y dicho en el informe: la simultaneidad (`CA-INF-102`, `Concurrency`) y la **tarea diaria**, que no se lanza por HTTP ni tiene planificador (#453): la cubre Pest ejecutando el comando y el *job* reales y leyendo `GET /infant-ratio-records`; se anota en #453 su E2E pendiente.

#### 13.2.5 Reparto de tramos de `-a2` (sustituye a su fila de §13)

| Tramo | Contenido |
|-------|-----------|
| 1 · Datos, contratos y autorización | Tres tablas y modelos, `config/inf.php`, permiso `ciclo_infantil.aprobar`, siembra y `inf:grant-permissions`. `alum`: contribución posterior a guardar y método de `EnrollmentRoster`, sin cambiar el comportamiento actual. *Endpoints* de autorización. `CA-INF-010`, `-013`, `-100` |
| 2 · Excepciones | Cálculo único del aforo; concesión, consulta, anulación y consumo; veto de anulación; estado de ratio con excepciones y autorización; OpenAPI y traducciones. `CA-INF-007`, `-008`, `-019`, `-101`, `-102` y transversales |
| 3 · Registro y E2E | Comando, *job*, programación y `GET /infant-ratio-records`; `CA-INF-012`, `-103`; E2E `CA-INF-090` a `-095` con sus sabotajes |

Estimación sin medir. Si el tramo 3 no cabe, no se aplaza el E2E: se para y se propone partir `-a2`.

### 13.3 Revisión de vigencia de `1.18-b` (2026-12-28)

> **APROBADA** (usuario, 2026-12-28, opción A en `OPEN-INF-36`). No cambia el alcance ni ninguna `OPEN-INF` decidida; lo que exigía decidir está en §14.6. Donde difiere de los otros cuatro ficheros, prevalece esta sección al aprobarse. Aprobarla incluye el método nuevo de `alum` (§13.3.2, punto 1; `ADR-048`) y la entrada `agenda_infantil` en el mapa cerrado de `AR-10`. **Clasificación del paso: crítico** (tablas con RLS, permisos, *endpoints* y resolutores nuevos, datos de menores). Contraste por lectura del código, sin ejecutar nada.

#### 13.3.1 Precondiciones

| Precondición | Estado |
|--------------|--------|
| `1.18-a1` y `-a2` | **Cumplida**: tablas, permisos `ciclo_infantil.*`, vetos y `config/inf.php` existen |
| Resolutores: `TeachingMembership::groupIdsFor`, `FamilyMembership::studentPersonIdsReachedBy(…, 'salud')` | **Existen**. Patrón: `AttendanceScopeService` y los resolutores de `asistencia` |
| Datos de la matrícula (`EnrollmentRoster`) | **Insuficiente**: no da curso, grupo ni ficha del alumno (punto 1) |
| `recordRead`, cupo (`PrlReadGuard`), `Idempotency-Key` con reproductor propio, registros de vetos de `alum` y `acad` | **Existen**; se consumen |
| `agenda_infantil.*`, las dos tablas y las claves `read_rate_limit`, `text.detail_max`, `text.day_notes_max`, `bulk.max_entries` | **No existen**: tramo 1 |
| `409 inf.conflict.age_band_in_use` | **No se emite todavía**: tramo 1 |
| `OPEN-INF-20`, `-23`, `-24` y `-25` (§14.3) | **Decididas: A**, con la aprobación de esta sección (2026-12-28) |
| Vocabularios del parte (`OPEN-INF-24`, `datos.md §1.7`) | **Decididos** (`OPEN-INF-36` = A); revisables con el centro piloto |

#### 13.3.2 Correcciones de detalle (todas [DERIVADA])

1. **Método aditivo en `EnrollmentRoster`.** El alta y las anotaciones reciben solo `enrollment`, e `inf` no puede saber hoy de qué curso y grupo es. Se añade una lectura por lote que devuelve, para unas matrículas y una fecha: curso, grupo actual, si ocupa plaza ese día, persona y `public_id` de la ficha. Sin nombres.
2. **Quién sale en el día.** `activeEnrollmentsOfGroup()` omite a quien tiene la baja fechada a futuro y sigue asistiendo: se usa `occupyingEnrollmentsOfGroup(…, startedOnly: true)`. El día de la baja ya no cuenta. La lista es la unión de los partes ya escritos en ese grupo y fecha y los alumnos actuales sin parte ese día en otro grupo. La misma lista sirve al registro masivo.
3. **Límite conocido.** El sistema solo sabe el grupo de **hoy**. Un parte de una fecha pasada creado después de un cambio de grupo queda en el grupo nuevo. Los ya escritos no se mueven (`RN-INF-31`); si el parte de ese día es de un grupo que el educador no alcanza, crear o anotar es `404`.
4. **Orden de bloqueo** en toda escritura: curso, grupo y matrículas en `FOR SHARE`, y después lectura. Así no compite con una anulación, un borrado de grupo o un cambio de tramo. Dos primeras anotaciones simultáneas crean un solo parte: el choque de unicidad se absorbe, nunca sale un `500`.
5. **`student`** es el `public_id` de la **ficha de alumno**, en el filtro y en la respuesta, como en `GET /students`; no el de la persona. Uno inexistente o no alcanzado da lista vacía, sin distinguirlos.
6. **Cupo.** `api.md` dice que un `404` no lo consume. El patrón vigente cuenta **todos** los intentos, para impedir el sondeo: se sigue ese. El `404` sigue sin escribir fila `read`.
7. **Fila `read`.** Una por petición y antes de devolver. Sujeto: el grupo infantil en el día y en el histórico por grupo, el alumno en el histórico por alumno y el parte en el detalle. En `context`, recuento y fechas, y los `public_id` solo si caben en `audit.max_value_length`. También la escriben las respuestas de escritura que devuelven contenido ya guardado (`PATCH`, publicación, reenvío por `client_ref`).
8. **`client_ref`.** Es único en el centro, también frente a anotaciones borradas: reenviar una borrada es `409 client_ref_reused`, no la recrea. Si pertenece a un parte fuera de ámbito, el mismo `409`, sin contenido.
9. **Masivo.** Su reproductor guarda solo recuentos y `public_id`, y vuelve a comprobar el ámbito al repetir. Escribe por instancia (`AR-15`).
10. **Vetos.** Anular una matrícula con partes: `409 alum.conflict.has_dependents`, clave `infant_daily_logs`. Borrar un grupo con partes: `409` de `acad`, misma clave. Cambiar o quitar el tramo: `409 age_band_in_use`. Cuentan solo partes vivos, y del centro entero.
11. **Curso cerrado.** Con `group`, el curso se deduce del grupo (`404` si no es legible); con solo `student`, los partes de cursos no legibles se omiten.
12. **Base de datos.** Alias `infant_daily_log` e `infant_daily_log_entry`, sin prefijo `inf.`, como los de `-a1` y `-a2`. Las claves foráneas a grupo, matrícula y parte incluyen el curso; el único que hace falta en `enrollments` **existe** (`enrollments_tenant_year_id_unique`, migración `2026_11_11_100100`).
13. **Fuera.** Ningún tipo de aviso (`1.18-j`). La advertencia de `RN-INF-23` se muestra en `-e1`; en `-b` entra solo en el manual del docente, con aviso al usuario (`ADR-097`).

#### 13.3.3 Criterios añadidos (Pest)

- **CA-INF-033** *Dado* un grupo con una baja a futuro, una baja efectiva, una matrícula sin iniciar y un alumno llegado hoy con parte en su grupo anterior, *cuando* se pide el día, *entonces* solo sale el primero; el grupo anterior conserva el parte del último.
- **CA-INF-034** *Dado* un `client_ref` de una anotación borrada o de un grupo ajeno, *cuando* se reenvía, *entonces* `409` sin contenido y no se crea nada.
- **CA-INF-035** (`Concurrency`) *Dadas* dos primeras anotaciones simultáneas del mismo alumno, *entonces* un parte y dos anotaciones; *dada* una anotación a la vez que la anulación de la matrícula, *entonces* solo una prospera. Ningún `500`.
- **CA-INF-036** *Dado* un masivo repetido por quien ya no alcanza el grupo, *entonces* `404`; lo guardado para repetir no contiene nombres ni textos.
- **CA-INF-037** *Dado* un tutor con la categoría `salud` restringida, *entonces* no ve ningún parte de ese alumno; *dado* un docente que además es tutor legal, *entonces* ve los de su grupo y solo lo publicado de su hijo.
- **CA-INF-038** *Dadas* lecturas con `404`, *entonces* consumen cupo y no dejan fila `read`; un `PATCH` sí la deja.
- **CA-INF-039** *Dado* un grupo con partes, *entonces* cambiar o quitar su tramo es `409`, y su veto de borrado actúa por sí solo; con los partes eliminados, no veta.

#### 13.3.4 E2E real de `-b`

Fichero nuevo `apps/web/e2e/inf-daily-log-http-real.spec.ts` (HTTP real, cookie y CSRF), en la misma invocación `inf-http` de `e2e-real-inf.sh`. El guion debe exportar además las cuentas de docente, segundo docente y tutor legal, que el preparador ya crea. `inf-http` pasa de 11 a 20 y `demo-http` de 15 a 16. Solo hay un tutor legal por centro: la revocación va al final.

| CA | *Dado / cuando / entonces* | Sabotaje que debe hacerlo fallar |
|----|----------------------------|----------------------------------|
| **CA-INF-096** (`CA-INF-020`, `-025`) | *Dado* un grupo de tres alumnos, *cuando* el educador hace un masivo con uno excluido, *entonces* el día muestra dos partes con la anotación y uno vacío; con un valor inválido, `422` y nada nuevo | Ignorar los excluidos; y, aparte, quitar la transacción |
| **CA-INF-097** (`CA-INF-022`, `-023`, `-028`) | *Dado* un parte en borrador, *entonces* la familia recibe `404` y lista vacía; publicado, `200`; una anotación posterior le aparece | Quitar `publicado` del resolutor de familia |
| **CA-INF-098** (`CA-INF-021`) | *Dado* el docente de otro grupo, *entonces* `404` al pedir el día o el detalle, anotar, publicar y hacer el masivo | Resolutor `grupo` sin restricción |
| **CA-INF-099** (`CA-INF-026`) | *Dada* una anotación reenviada con su `client_ref` y un masivo con su clave, *entonces* no hay duplicados; con otro cuerpo, `409` | No buscar el `client_ref`; y, aparte, quitar el *middleware* |
| **CA-INF-104** (`INV-002`) | *Dada* la familia, *entonces* `403` en toda escritura; dirección lee y recibe `403` al anotar; secretaría, `403` al leer; sin sesión, `401` | Cambiar en la ruta de anotar `.crear` por `.leer` |
| **CA-INF-105** (`INV-001`) | *Dado* el centro B, *entonces* `404` al leer, cambiar, publicar o borrar un parte de A, y A no cambia | El de `CA-INF-088`, solo en local |
| **CA-INF-106** (`CA-INF-029`) | *Dada* una lectura del día y otra de la familia, *entonces* la auditoría que consulta el administrador tiene su fila `read`, sin nombres ni textos | Quitar `recordRead` del día |
| **CA-INF-107** (`CA-INF-031`, `-032`) | *Dada* una matrícula con partes, *entonces* anularla es `409` y cambiar el tramo del grupo, `409`; eliminado el parte por el administrador, la familia recibe `404` y la matrícula se anula | Quitar el veto de anulación |
| **CA-INF-108** (`CA-INF-023`, `RN-INF-71`) | *Dado* un parte publicado que la familia ve, *cuando* se restringe `salud` en su vínculo, *entonces* `404`; restaurada, `200`; con el acceso revocado, `404` | Llamar sin `'salud'`; y, aparte, no exigir vínculo activo |
| **CA-INF-109** (demo) | *Dado* el centro de demostración, *entonces* un docente de 0-3 ve un día con partes y una familia, los publicados de su hijo | Generar todos los partes en borrador |

Fuera de este E2E: la simultaneidad (`CA-INF-035`) y el agotamiento del cupo, que cubre Pest.

#### 13.3.5 Demostración y reparto de tramos de `-b` (sustituye a su fila de §13)

**Bloque de `REQ-SEED`** nuevo, `agenda_infantil`, tras `inf`, `alumnado` y `familias`, solo en `demo-concertado`. No se amplía `inf`: va antes que las matrículas y cambiaría su huella. Tres días lectivos del primer trimestre por grupo 0-3, por los servicios y con un docente del grupo como actor; todos los tipos de anotación, partes publicados y alguno en borrador. Textos de catálogo ficticio, sin nada sanitario. Con su verificador.

| Tramo | Contenido |
|-------|-----------|
| 1 · Datos, permisos y vetos | Método de `alum`; dos tablas y modelos; configuración; permisos, siembra e `inf:grant-permissions`; resolutores y `AR-10`; vetos y `age_band_in_use`. `CA-INF-032`, `-039` |
| 2 · Personal | Día, parte, anotaciones, masivo y publicación, **con su auditoría de lectura y cupo**; OpenAPI y traducciones. `CA-INF-020`, `-021`, `-025` a `-028`, `-030`, `-033` a `-036` |
| 3 · Familia, demo y E2E | Detalle e histórico, lectura de familia; `CA-INF-022` a `-024`, `-029`, `-031`, `-037`, `-038` y transversales; bloque de demostración; E2E `CA-INF-096` a `-099` y `-104` a `-109` con sus sabotajes |

Estimación sin medir. El tramo 3 es el más cargado: si no cabe, se para y se propone partir `-b`; el E2E no se aplaza.

### 13.4 Revisión de vigencia de `1.18-c` (2026-12-28)

> **APROBADA** (usuario, 2026-12-28, opción A en `OPEN-INF-37`, y con ella `OPEN-INF-21` = A). No cambia el alcance ni ninguna `OPEN-INF` decidida; lo que exigía decidir está en §14.7. Donde difiere de los otros cuatro ficheros, prevalece esta sección al aprobarse. Aprobarla incluye la ampliación de `acad` (§13.4.2, punto 1; `ADR-048`), la entrada `informe_desarrollo` en el mapa cerrado de `AR-10` y la opción A de `OPEN-INF-21`. **Clasificación del paso: crítico** (tablas con RLS, permisos, *endpoints* y resolutores nuevos, datos de menores). Contraste por lectura del código, sin ejecutar nada.

#### 13.4.1 Precondiciones

| Precondición | Estado |
|--------------|--------|
| `1.18-a1`, `-a2` y `-b` | **Cumplida**: tablas, vetos, `config/inf.php` y `409 age_band_in_use` existen; este último cuenta hoy solo partes |
| Escalas y períodos de `acad` (`GradingScaleDirectory`, `AcademicPeriodDirectory` y sus registros de vetos) | **Existen**, pero sus resúmenes no llevan el **nombre**, que la API del informe devuelve (punto 1) |
| Resolutores | **Existe el patrón** del parte (`DailyLogScopeService`); los de `informe_desarrollo`, tramo 1. Familia **sin** la categoría `salud` (`permisos.md §3.1`) |
| Auditoría de lectura | `recordRead` **existe**; el cupo (`DailyLogReadGuard`) está atado al parte: se generaliza, con el mismo contador |
| Idioma del destinatario | `PersonDirectory::localesByPersonIds()` **existe**, pero lo necesita el PDF (`-g`). En `-c` la API responde en el idioma de quien la llama, con el respaldo de `ADR-062` |
| Cuatro tablas, `development_scale_id`, los seis `informe_desarrollo.*`, `text.observation_max` y `text.global_comment_max` | **No existen**: tramo 1 |
| `OPEN-INF-08` a `-11`, y `-21` (validador distinto del redactor, §14.3) | Las primeras, **decididas: A** (2026-11-14). `-21`, **decidida: A** al aprobarse esta sección |

#### 13.4.2 Correcciones de detalle (todas [DERIVADA])

1. **`acad`, aditivo.** Nombre traducible en `AcademicPeriodSummary` y `GradingScaleSummary`. Además, la clave `infant_development_reports` en la lista cerrada de dependientes de `acad` y en los textos de `acad` y `alum`, en cuatro idiomas: sin ella el `409` no dice el motivo.
2. **Escala y período.** La escala debe ser `cualitativa`, viva y del mismo curso: otra es `422 scale_not_qualitative` (`RN-INF-40`; precedente `RN-CALIF-71`). No se exponen rangos ni si un valor aprueba. Cambiar la escala del ciclo no altera los informes ya creados, que guardan la suya. El período debe ser de la **etapa del grupo**, no solo del curso: `422 period_not_in_level`.
3. **Unicidad.** Matrícula, período, clase y versión son únicos solo **entre filas vivas**; si no, un borrador eliminado impediría crear otro. El choque es `422 report_exists`, nunca `500`.
4. **Publicar una rectificación.** En una transacción y con ambas filas bloqueadas, primero la anterior pasa a `sustituido` y después la nueva a `publicado`: lo exige el índice único del publicado.
5. **Inmutabilidad en base de datos.** El disparador cubre también las valoraciones y observaciones de un informe `publicado` o `sustituido`, y exime al rol propietario (purga y retención), como el de curso cerrado. Lo revisa `db-reviewer`.
6. **Indicadores.** `409 indicator_in_use` al cambiar el texto si está valorado en cualquier informe que no sea `borrador`, incluido el `sustituido`. Fuera de `borrador`, el informe muestra solo los indicadores valorados: uno añadido después no lo altera (precedente `RN-CALIF-97`). **Límite conocido**: `acad` deja corregir las etiquetas de la escala y los nombres de período; un informe publicado mostraría los nuevos (criterio de `calif`).
7. **Redactor.** `authored_by` es quien crea la versión y se guarda también quien la envía (`submitted_by`). Ninguno de los dos valida: dirección puede editar y enviar, y si no se validaría a sí misma.
8. **Fila `read`.** Sujeto: el informe en el detalle, el alumno si se filtra por `student`, el grupo infantil si se filtra por `group` y, sin filtro, una fila por cada grupo presente en la página. Página vacía sin sujeto: ninguna. También la dejan las escrituras que devuelven contenido guardado. El cupo cuenta **todos** los intentos, también los `404`, como en `-b`.
9. **Listado.** `student` es el `public_id` de la ficha de alumno. Un `group` inexistente o no alcanzado es `404` (#1126). El nombre vive en `Core`: se ordena en memoria, sobre el conjunto ya acotado.
10. **Vetos.** Borrar o cambiar de tipo un período, borrar la escala o alterar sus valores, anular la matrícula, borrar el grupo y cambiar su tramo: `409` si hay informes vivos del centro. La escala tampoco se borra si la usa el ciclo. Cambiar las fechas del período se admite.
11. **Alumno de baja o cambiado de grupo.** Se puede crear y terminar el informe de quien estuvo matriculado. El grupo es el que conste al crearlo; la rectificación conserva grupo, tramo y escala. **Orden de bloqueo**: curso, grupo, grupo infantil, matrícula, escala y período en `FOR SHARE`; el informe, en `FOR UPDATE`.
12. **Base de datos.** Alias de auditoría sin prefijo `inf.`, como en `-a` y `-b`. Claves foráneas con el curso; `db-reviewer` confirma que existen los únicos que necesitan en períodos y escalas (no comprobado). Longitud máxima, con `CHECK`, del motivo de devolución (1.000) y del texto de indicador (500 por idioma).
13. **Límite y fuera.** Los informes a medias de un curso que se cierra quedan bloqueados hasta reabrirlo; `inf` no impide el cierre ni avisa, y no se añade regla. Fuera: PDF y firma (`-g`), avisos (`-j`) y pantallas (`-e2`). La advertencia de `RN-INF-23` entra en el manual del docente, con aviso al usuario (`ADR-097`).
14. **Editores del contenido** [DERIVADA, **confirmada por el usuario (2026-12-28)**] (#1149). Tampoco valida quien haya escrito contenido en la versión (`PATCH` de valoraciones, observaciones o comentario), aunque no la creara ni la enviara y aunque después se devolviera. La rectificación hereda los editores y el redactor de la versión que copia. Sin esto, dirección podría escribir el informe y validarlo ella misma.

#### 13.4.3 Criterios añadidos (Pest)

- **CA-INF-055** *Dada* una escala numérica, mixta o de otro curso, o un período de otra etapa, *cuando* se usan, *entonces* `422` y no se guarda nada.
- **CA-INF-056** (`Concurrency`) *Dadas* dos altas simultáneas del mismo informe, *entonces* una `201` y otra `422`; *dadas* dos publicaciones simultáneas, una sola prospera; *dada* un alta a la vez que la anulación de la matrícula, solo una prospera. Ningún `500`. Eliminado un borrador, se puede crear otro.
- **CA-INF-057** *Dado* un informe publicado, *cuando* se añade un indicador a su tramo, *entonces* el informe no cambia; cambiar el texto de uno valorado, `409`, también si solo lo usa un `sustituido`. *Dado* un ciclo que cambia de escala, los informes ya creados conservan la suya y esa escala no se puede borrar.
- **CA-INF-058** *Dado* un informe publicado o sustituido, *cuando* el rol de aplicación modifica o borra el informe, una valoración o una observación, *entonces* el motor lo rechaza, salvo el paso de publicado a sustituido.
- **CA-INF-059** *Dada* dirección que envió un informe redactado por otra persona, *cuando* lo valida, *entonces* `403`.
- **CA-INF-110** *Dada* una página con informes de dos grupos y sin filtros, *entonces* dos filas `read`; un `404` consume cupo y no deja fila; un `PATCH` sí la deja.
- **CA-INF-111** *Dado* un tutor con la categoría `salud` restringida, *entonces* ve el informe publicado; *dado* un docente que además es tutor legal, ve los de su grupo y solo lo publicado de su hijo.

#### 13.4.4 E2E real de `-c`

Fichero nuevo `apps/web/e2e/inf-development-report-http-real.spec.ts` (HTTP real, cookie y CSRF), en la misma invocación `inf-http` de `e2e-real-inf.sh`, que ya exporta las cuentas. Crea por la API la escala, el período y los indicadores. `inf-http` pasa de 20 a 30 y `demo-http` de 16 a 17. El único tutor legal del centro lo usa antes el *spec* de `-b`, que le revoca un acceso: este usa otro alumno, debe funcionar también lanzado solo y revoca al final.

| CA | *Dado / cuando / entonces* | Sabotaje que debe hacerlo fallar |
|----|----------------------------|----------------------------------|
| **CA-INF-113** (`CA-INF-047`, `-048`, `-053`) | *Dado* un informe que redacta el educador, valida dirección y se publica, *entonces* la familia recibe `404`, lista vacía y total 0 hasta publicarlo, y después `200` con los tres autores; con el acceso revocado, `404` | Quitar `publicado` del resolutor de familia; y, aparte, no exigir vínculo activo |
| **CA-INF-114** (`CA-INF-045`, `-059`) | *Dada* dirección que envió el informe, *entonces* validarlo es `403`; otra persona con permiso puede | Quitar la comprobación de quien envía |
| **CA-INF-115** (`CA-INF-043`, `-044`, `-046`) | *Dado* un informe sin una observación, enviarlo es `422`; publicarlo sin validar, `409`; devolverlo sin motivo, `422`, y con motivo vuelve a `borrador` | Admitir publicar desde `pendiente_validacion`; y, aparte, no exigir las tres áreas |
| **CA-INF-116** (`CA-INF-049`, `-050`) | *Dado* un informe publicado, *entonces* el administrador recibe `409` al editarlo y al borrarlo; rectificado y publicado, la familia ve solo la versión 2 y el personal, ambas | No pasar la anterior a `sustituido` (fallará el índice único); y, aparte, quitar la comprobación de estado al editar |
| **CA-INF-117** (`CA-INF-051`) | *Dado* el docente de otro grupo, *entonces* no lo ve en el listado y recibe `404` al leer, crear, editar, enviar y rectificar | Resolutor `grupo` sin restricción |
| **CA-INF-118** (`INV-002`) | *Dada* la familia, `403` en toda escritura; el docente, `403` al validar, publicar y escribir indicadores; secretaría, `403` al leer; sin sesión, `401` | Cambiar en la ruta de validar `.aprobar` por `.leer` |
| **CA-INF-119** (`INV-001`) | *Dado* el centro B, *entonces* `404` al leer, cambiar, publicar o borrar un informe de A, y A no cambia | El de `CA-INF-088`, solo en local |
| **CA-INF-120** (`CA-INF-040` a `-042`, `-055`) | *Dada* una escala numérica, un indicador de otro tramo o un valor de otra escala, *entonces* `422`; un indicador con texto en alemán sale en alemán a quien lo pide así | Quitar la comprobación de tramo; y, aparte, la de tipo de escala |
| **CA-INF-121** (`CA-INF-052`) | *Dada* una lectura del detalle y otra de la familia, *entonces* la auditoría que consulta el administrador tiene su fila `read`, sin nombres ni textos | Quitar `recordRead` del detalle |
| **CA-INF-122** (`CA-INF-054`) | *Dado* un informe, *entonces* borrar su período, anular la matrícula y cambiar el tramo del grupo son `409`; eliminado el borrador, la matrícula se anula | Quitar el veto de período |
| **CA-INF-123** (demo) | *Dado* el centro de demostración, *entonces* un docente de 0-3 ve informes de su grupo y una familia, el publicado de su hijo | Generar todos los informes en borrador |

Fuera de este E2E: la simultaneidad (`CA-INF-056`) y el agotamiento del cupo, que cubre Pest.

#### 13.4.5 Demostración y reparto de tramos de `-c` (sustituye a su fila de §13)

**Bloque de `REQ-SEED`** nuevo, `informes_infantil`, tras `estructura`, `inf`, `alumnado` y `familias`, solo en `demo-concertado`. No se amplían `inf` ni `agenda_infantil`: cambiaría su huella. Escala e indicadores del ciclo y un informe del primer período por alumno, por los servicios, con un docente del grupo y dirección como actores: publicados, con alguno en borrador y alguno pendiente de validar. Textos de catálogo ficticio, sin nada sanitario. Con su verificador.

| Tramo | Contenido |
|-------|-----------|
| 1 · Datos, permisos y vetos | Ampliación de `acad`; cuatro tablas, `development_scale_id`, disparador y modelos; configuración; permisos, siembra e `inf:grant-permissions`; resolutores y `AR-10`; vetos. `CA-INF-054`, `-058` |
| 2 · Redacción | Escala del ciclo, indicadores, informe en borrador y valoraciones, listado y detalle, **con su auditoría de lectura y cupo**; OpenAPI y traducciones. `CA-INF-040` a `-042`, `-051`, `-052`, `-055`, `-057`, `-110` |
| 3 · Flujo, familia, demo y E2E | Envío, validación, devolución, publicación y rectificación; lectura de familia; `CA-INF-043` a `-050`, `-053`, `-056`, `-059`, `-111` y transversales; bloque de demostración; E2E `CA-INF-113` a `-123` con sus sabotajes |

Estimación sin medir. El tramo 3 es el más cargado: si no cabe, se para y se propone partir `-c`; el E2E no se aplaza.

### 13.5 Revisión de vigencia de `1.18-d` (2026-12-28)

> **APROBADA** (usuario, 2026-12-28). No cambia el alcance ni ninguna `OPEN-INF` decidida, y **no abre preguntas**. Donde difiere de los otros cuatro ficheros, prevalece esta sección al aprobarse. Aprobarla incluye la entrada `adaptacion_infantil` en el mapa cerrado de `AR-10`; no amplía ningún contrato de otro módulo. **Clasificación del paso: crítico** (tablas con RLS, permisos, *endpoints* y resolutores nuevos, datos de menores). Contraste por lectura del código, sin ejecutar nada.

#### 13.5.1 Precondiciones

| Precondición | Estado |
|--------------|--------|
| `1.18-a1`, `-a2` y `-b` | **Cumplida**: tramo del grupo, vetos, `409 age_band_in_use` (hoy cuenta solo partes) y patrón de ámbitos, bloqueos y auditoría del parte |
| `1.18-c` | **No hace falta**. Coinciden en tres sitios, y la que llegue segunda se ajusta: el cupo de lectura, el veto del tramo y los recuentos del E2E (puntos 7 y 9, §13.5.4) |
| Contratos de `alum`, `acad`, `fam_unit`, `curso` y `Core` | **Existen y bastan**: `EnrollmentRoster::dayEntriesByPublicIds()` y `lockForShare()`, `TeachingMembership`, `FamilyMembership` con `'salud'`, fechas del curso en `AcademicYearSummary` y registros de vetos |
| Dos tablas, los cinco `adaptacion_infantil.*` y `text.evolution_max` | **No existen**: tramo 1. `text.notes_max` ya existe |
| `OPEN-INF-04`, `-10` y `-23` | **Decididas: A** |

#### 13.5.2 Correcciones de detalle (todas [DERIVADA])

1. **Matrícula aún no iniciada.** El plan se prepara antes del primer día del niño. Con la regla del parte (ocupar plaza hoy), una matrícula a futuro se rechazaría. Se exige que ocupe plaza en el **primer y el último día** del plan, consultando `dayEntriesByPublicIds()` con esas fechas; si no, `422 enrollment_not_active_on_date`. El grupo es el de hoy y debe tener tramo.
2. **Cambiar el calendario.** `days[]` se empareja por fecha: la que sigue conserva su `public_id` y su evolución, y admite otra hora; las que faltan se borran lógicamente. El punto 1 se comprueba solo sobre las fechas nuevas, para poder corregir el plan de quien ya es baja. Lista vacía, `422 days_required`; más de 60 días (`adaptation.max_days`), `422 days_too_many`; hora mal formada, `422 time_invalid`. El error lleva la posición (`days.1.planned_exit`).
3. **Evolución.** Se puede corregir, y `null` la borra (texto anotado en el niño equivocado); entonces el día deja de estar protegido. Todo auditado, sin el texto. No se anota un día posterior a la baja.
4. **Cambio de grupo.** El plan se queda en el grupo en que se creó, como aprueba `permisos.md §3.1`. **Límite conocido**: el educador nuevo no lo alcanza, y si crea otro recibe `422 plan_exists`, sin contenido. Lo continúa el administrador, o lo elimina para que el educador nuevo cree el suyo.
5. **Fechas del curso.** Se comprueban al escribir. Si después se acortan, los días que queden fuera se conservan. No se valida si un día es lectivo.
6. **Lecturas.** El listado no lleva `notes`, días ni evolución: solo alumno, grupo, estado, publicación y primer y último día; se ordena por nombre, en memoria, sobre el conjunto ya acotado. El detalle lleva todo, también a la familia, **incluidas las `notes`**, como `day_notes` en el parte; el manual del docente lo advierte. `student` es el `public_id` de la ficha de alumno; uno no alcanzado da lista vacía. Un `group` inexistente o no alcanzado es `404` (#1126).
7. **Fila `read` y cupo.** `DailyLogReadGuard` está atado al parte: se generaliza, con el **mismo contador**, que cuenta todos los intentos, también los `404`. Sujeto: el plan en el detalle y en las escrituras que devuelven contenido guardado (`PATCH` y publicación), el alumno si se filtra por `student`, el grupo infantil si se filtra por `group` y, sin filtro, una fila por cada grupo de la página. Página vacía sin sujeto: ninguna.
8. **Orden de bloqueo**, el de `-b`: curso, grupo, grupo infantil y matrícula en `FOR SHARE`; el plan, en `FOR UPDATE`, también al anotar un día. Dos altas simultáneas: el choque de unicidad es `422 plan_exists`, nunca `500`.
9. **Vetos.** Anular la matrícula, borrar el grupo y cambiar o quitar su tramo: `409` si hay planes vivos del centro. Clave `infant_adaptation_plans` en los textos de dependientes de `alum` y `acad`, en cuatro idiomas.
10. **Eliminar** el plan borra lógicamente sus días y su evolución; la familia deja de verlo al momento.
11. **Base de datos.** Alias `infant_adaptation_plan` e `infant_adaptation_plan_day`, sin prefijo `inf.`. Claves foráneas con el curso, incluida la del día a su plan. `CHECK` de longitud (2.000) y de coherencia: publicado con su fecha, y evolución con su fecha y autor.
12. **Fuera.** Avisos (`-j`), pantallas (`-e1`) y facturación. La advertencia de `RN-INF-23` entra en el manual del docente, con aviso al usuario (`ADR-097`).

#### 13.5.3 Criterios añadidos (Pest)

- **CA-INF-065** *Dada* una matrícula que empieza la semana próxima, *cuando* se crea su plan desde ese día, *entonces* `201`; con un día anterior a la matrícula o posterior a la baja, `422`.
- **CA-INF-066** *Dado* un día con evolución, *cuando* se quita o se cambia de fecha, *entonces* `409` y nada cambia; cambiar su hora conserva `public_id` y evolución; borrada la evolución, se puede quitar.
- **CA-INF-067** (`Concurrency`) *Dadas* dos altas simultáneas, *entonces* una `201` y otra `422`; un alta a la vez que la anulación de la matrícula, o una evolución a la vez que se quita su día: solo una prospera. Ningún `500`.
- **CA-INF-068** *Dado* un alumno que cambia de grupo, *entonces* se cumple el punto 4; eliminado el plan, el educador nuevo puede crear otro.
- **CA-INF-069** *Dada* una página con planes de dos grupos y sin filtros, *entonces* dos filas `read`, sin nombres ni textos; un `404` consume cupo y no deja fila; un `PATCH` sí la deja; si la fila falla, no salen datos. *Dado* un docente que además es tutor legal, ve los de su grupo y solo lo publicado de su hijo.
- **CA-INF-134** *Dado* un grupo con planes y sin partes, *entonces* cambiar o quitar su tramo es `409` y su veto de borrado actúa por sí solo; eliminados los planes, no veta.

#### 13.5.4 E2E real de `-d`

Fichero nuevo `apps/web/e2e/inf-adaptation-plan-http-real.spec.ts` (HTTP real, cookie y CSRF), añadido a la invocación `inf-http` de `e2e-real-inf.sh`, que ya exporta las cuentas. `inf-http` suma 9 tests (de 20 a 29) y `demo-http`, 1 (de 16 a 17); si `-c` se mezcla antes, se suman a los suyos. Cada test usa su propio alumno.

| CA | *Dado / cuando / entonces* | Sabotaje que debe hacerlo fallar |
|----|----------------------------|----------------------------------|
| **CA-INF-124** (`CA-INF-061`) | *Dado* un plan en borrador, *entonces* la familia recibe `404`, lista vacía y total 0; publicado, `200`; la evolución anotada después le aparece | Quitar `publicado` del resolutor de familia |
| **CA-INF-125** (`CA-INF-063`) | *Dado* el docente de otro grupo, *entonces* no lo ve en el listado y recibe `404` al leer, crear, cambiar, anotar y publicar | Resolutor `grupo` sin restricción |
| **CA-INF-126** (`CA-INF-060`, `-062`, `-064`) | *Dados* días repetidos, salida anterior a la entrada, un día fuera del curso, evolución en un día futuro o un segundo plan, *entonces* `422` y nada nuevo | Quitar la comprobación de fecha futura; y, aparte, la de fechas del curso |
| **CA-INF-127** (`INV-002`) | *Dada* la familia, `403` en toda escritura; dirección lee y recibe `403` al crear; el docente, `403` al eliminar; secretaría, `403` al leer; sin sesión, `401` | Cambiar en la ruta de alta `.crear` por `.leer` |
| **CA-INF-128** (`INV-001`) | *Dado* el centro B, *entonces* `404` al leer, cambiar, anotar, publicar o borrar un plan de A; no aparece en su listado y A no cambia | El de `CA-INF-088`, solo en local |
| **CA-INF-129** (`RN-INF-63`) | *Dada* una lectura del detalle y otra de la familia, *entonces* la auditoría que consulta el administrador tiene sus filas `read`, sin nombres ni textos | Quitar `recordRead` del detalle |
| **CA-INF-130** (`CA-INF-134`) | *Dada* una matrícula con plan, *entonces* anularla y cambiar el tramo del grupo son `409`; eliminado el plan por el administrador, la familia recibe `404` y la matrícula se anula | Quitar el veto de anulación |
| **CA-INF-131** (`RN-INF-71`) | *Dado* un plan publicado que la familia ve, *cuando* se restringe `salud` en su vínculo, *entonces* `404`; restaurada, `200`; revocado el acceso, `404` | Llamar sin `'salud'`; y, aparte, no exigir vínculo activo |
| **CA-INF-132** (`CA-INF-065`, `-066`) | *Dada* una matrícula que empieza mañana, *entonces* se crea su plan. *Dado* otro plan con un día ya evaluado, quitar ese día es `409` | Comprobar la plaza a fecha de hoy; y, aparte, no proteger el día |
| **CA-INF-133** (demo) | *Dado* el centro de demostración, *entonces* un docente de 0-3 ve planes de su grupo y una familia, el publicado de su hijo | Generar todos los planes en borrador |

Fuera de este E2E: la simultaneidad (`CA-INF-067`) y el agotamiento del cupo, que cubre Pest.

#### 13.5.5 Demostración y reparto de tramos de `-d` (sustituye a su fila de §13)

**Bloque de `REQ-SEED`** nuevo, `adaptacion_infantil`, tras `inf`, `alumnado` y `familias`, solo en `demo-concertado`; no depende de `agenda_infantil` ni amplía otro bloque, para no cambiar su huella. En cada grupo 0-3, planes de los primeros días lectivos del curso para varios alumnos, por los servicios y con un docente del grupo como actor: publicados con evolución y alguno en borrador. Textos de catálogo ficticio, sin nada sanitario. Con su verificador.

| Tramo | Contenido |
|-------|-----------|
| 1 · Datos, permisos y vetos | Dos tablas y modelos; configuración; permisos, siembra e `inf:grant-permissions`; resolutores y `AR-10`; vetos y tramo. `CA-INF-134` |
| 2 · *Endpoints* | Alta, cambio, evolución, publicación, baja, listado y detalle, para personal y familia, **con auditoría de lectura y cupo**; OpenAPI y traducciones. `CA-INF-060` a `-069` y transversales |
| 3 · Demo y E2E | Bloque de demostración; E2E `CA-INF-124` a `-133` con sus sabotajes; manual del docente |

Estimación sin medir. Si el tramo 2 no cabe, se para y se propone partir `-d`; el E2E no se aplaza.

### 13.6 Revisión de vigencia de `1.18-e1` (2026-12-28)

> **APROBADA** (usuario, 2026-12-28). No cambia el alcance ni ninguna `OPEN-INF` decidida, y **no abre preguntas**. Donde difiere de §10 o de su fila de §13, prevalece esta sección al aprobarse. Aprobarla incluye **partir la entrega** en `1.18-e1a` y `1.18-e1b` (§13.6.5) y nombrar la rejilla en la lista cerrada de `RN-CORE-53`. **Clasificación del paso: crítico** (pantallas que leen y escriben datos personales de menores). Contraste por lectura del código, sin ejecutar nada.

> **Implementado `1.18-e1a`** (2026-12-28): pantalla `/infantil/ciclo` y rechazo por ratio en el alta de `alum` (sin cambios en `alum`). El bloque del panel se omite: la portada no pinta los `dashboardBlocks` de ningún módulo (#261). La tabla de estado de ratio lleva búsqueda por nombre de grupo. Pendiente `-e1b` (agenda y adaptación).

> **Implementado `1.18-e1b`** (2026-12-28): `/infantil/agenda`, `/infantil/agenda/:id` y `/infantil/adaptacion` (el detalle del plan va en la misma ruta), rejilla `DailyLogGrid.vue` y E2E `CA-INF-144` a `-150`. El alta de un plan ofrece las matrículas activas del grupo (requiere `matricula.leer`).

#### 13.6.1 Precondiciones

| Precondición | Estado |
|--------------|--------|
| API de ciclo, ratio, parte y adaptación | **Existe y basta**: `-e1` no añade ni cambia *endpoints*, permisos ni tablas |
| Módulo web `inf`, sus rutas y sus textos | **No existen** |
| Tablas, diálogos, curso académico, `ApiError`, axe | **Existen**. Ni dependencia ni componente base nuevos |
| Rejilla de edición (`OPEN-INF-22` = A) | **Aprobada, sin nombrar**: `architecture.spec.ts` admite hoy dos ficheros |
| Bloques del panel (#261) | **El tipo existe** (`dashboardBlocks`) y ningún módulo leído lo usa. No se ha comprobado que la portada los pinte: lo hace el tramo 1; si no, se omite y se anota (§10) |
| Rechazo por ratio en `alum` | **Sin cambios previstos**: el alta de matrícula ya muestra bajo «Grupo» el mensaje traducido del servidor. Falta su E2E |
| E2E de navegador de `inf` | **No existe**: `e2e-real-inf.sh` solo lanza `inf-http` |

#### 13.6.2 Correcciones de detalle (todas [DERIVADA])

1. **Menú.** El registro de navegación es plano, sin entradas hijas, y sus secciones están cerradas. En vez de una entrada con hijas hay tres: agenda (con acceso directo) y adaptación en `inicio`, y ciclo en `administracion`. Las tres nombran «Infantil 0-3».
2. **Familias.** `tutor_legal` tiene `agenda_infantil.leer` y `adaptacion_infantil.leer`, y el menú no distingue ámbitos: verá esas dos entradas antes de `1.22`. Se mantiene el permiso aprobado en §10. Sin `estructura_academica.leer` ni `ciclo_infantil.leer` no se puede elegir grupo, y las pantallas de agenda y adaptación muestran un aviso, sin pedir nada a la API. **Límite conocido** hasta `1.22`.
3. **Elegir grupo.** Con `ciclo_infantil.leer`, por los grupos con tramo. El docente no lo tiene: grupos de las etapas de Infantil de régimen privado, por la API de `acad`. **Límite conocido**: puede ver grupos que no son suyos o sin tramo; al consultarlos, el `404` se explica con un texto que cubre ambos casos, sin distinguirlos.
4. **Lecturas auditadas.** Nada se pide al montar, al cambiar fecha o grupo, al recuperar el foco ni por sondeo: hay un botón para consultar, también al abrir `/infantil/agenda/:id` por su dirección, y otro para el histórico. Tras escribir se pinta la respuesta. El masivo y la publicación del grupo no devuelven los partes: releen el día **una vez**, como parte de la acción. `429`: aviso con la espera de `Retry-After`, sin reintento automático.
5. **Rejilla**: `modules/inf/components/DailyLogGrid.vue`, con el patrón de `GradingGrid.vue`: tabla de controles y, por debajo de `md`, tarjetas; una sola presentación en el DOM. `CA-CALIF-175` y `CA-PERM-129` pasan de dos ficheros a tres. La nota en `RN-CORE-53` se escribe fuera de esta carpeta.
6. **Pocos toques.** Fecha de hoy por defecto; la del centro la decide el servidor. El masivo parte de todos los alumnos marcados y se desmarca al excluido. El alumno sin parte se anota desde el día: su parte aún no tiene dirección propia.
7. **Publicar** pide confirmación y dice que la familia lo verá. En un parte ya publicado, un aviso visible recuerda que lo anotado se ve al momento (`RN-INF-28`).
8. **Reintentos.** `client_ref` por anotación e `Idempotency-Key` por masivo y por excepción se conservan al reintentar el mismo contenido, y cambian si cambia el contenido.
9. **Ciclo.** Etapas y fecha de corte, tramos, máximos con su referencia, estado de ratio, registro diario, excepciones y autorización. Incluye la **escala del ciclo** (API desde `-c`, la necesita `-e2`): solo se puede elegir con `configuracion_academica.leer`. Sin permiso de escritura, todo en lectura.
10. **Adaptación.** Lista, detalle, alta desde una matrícula del curso (también futura), calendario, evolución y publicación. Quitar un día con evolución muestra el `409` del servidor. Eliminar parte o plan, solo con su permiso.
11. **Advertencias.** Los textos libres llevan la de `RN-INF-23` y la justificación de la excepción, la de §13.2.2. Son textos de privacidad: se traducen con aviso al usuario (`ADR-097`).
12. **Datos de personas** nunca en la dirección, el título ni el almacenamiento del navegador; solo `public_id`. Al cambiar de grupo, fecha o parte se descarta lo anterior. Curso cerrado: sin acciones de escritura. Salir con cambios sin guardar pide confirmación.
13. **Fuera.** Indicadores e informes (`-e2`), familia (`1.22`), fotos y uso sin conexión.

#### 13.6.3 Criterios añadidos (Vitest)

- **CA-INF-135** *Dada* cualquier pantalla de agenda o adaptación, *cuando* se monta, cambia de grupo o fecha o recupera el foco, *entonces* no hay petición auditada; tras un masivo, una sola relectura.
- **CA-INF-136** *Dado* un fallo de red, *cuando* se reintenta igual, *entonces* viaja la misma clave; con otro contenido, una nueva.
- **CA-INF-137** *Dado* cada permiso de escritura ausente, o un curso cerrado, *entonces* su acción no aparece; sin forma de elegir grupo, solo el aviso y ninguna petición.
- **CA-INF-138** *Dado* un `404`, `409`, `422` o `429`, *entonces* se ve su motivo junto a la acción y no se pierde lo escrito.
- **CA-INF-139** *Dado* un cambio de grupo o de parte, *entonces* no queda en pantalla nada del anterior, aunque su respuesta llegue tarde.

#### 13.6.4 E2E real de `-e1` (Playwright)

Dos ficheros nuevos, `inf-cycle-screens-real.spec.ts` (`-e1a`) e `inf-daily-screens-real.spec.ts` (`-e1b`), en una segunda invocación `inf-browser` de `e2e-real-inf.sh`, tras `inf-http`, como en `alum`. Hay que preparar la dirección de la API para Vite, que el guion hoy no hace, y añadir la clave a `e2e-real-esperados.json` y al grupo `resto` de `ci-e2e-real.yml`. `inf-browser` empieza con 4 tests y llega a 11; `inf-http` y `demo-http` no cambian. Cada test usa su propio grupo y cada actor entra una vez.

| CA | *Dado / cuando / entonces* | Sabotaje que debe hacerlo fallar |
|----|----------------------------|----------------------------------|
| **CA-INF-140** (`-e1a`) | *Dada* dirección, *cuando* marca la etapa, da tramo y máximo a un grupo y registra la autorización, *entonces* la API lo refleja y se ve el estado de ratio | No enviar el máximo al guardar |
| **CA-INF-141** (`CA-INF-080`, `-e1a`) | *Dada* secretaría, *entonces* ve el ciclo sin acciones y no la agenda; el docente no ve el ciclo ni puede montarlo por su dirección | Vaciar `meta.permissions` de `/infantil/ciclo` |
| **CA-INF-142** (`CA-INF-083`, `-e1a`) | *Dado* un grupo lleno, *cuando* secretaría matricula desde `alum`, *entonces* ve el motivo y no hay matrícula; concedida una excepción en pantalla, la matrícula entra | No pintar en `alum` el error de «Grupo» |
| **CA-INF-143** (`CA-INF-084`, `-e1a`) | *Dado* el ciclo, *entonces* axe no da infracciones A/AA, se guarda un máximo solo con teclado, el foco vuelve al botón al cerrar y a 320 px no hay desplazamiento horizontal | Quitar el nombre accesible de un botón; y, aparte, un ancho fijo de 400 px |
| **CA-INF-144** (`CA-INF-081`, `-e1b`) | *Dado* el docente a 768 px y táctil, *cuando* registra la comida de todos menos uno y publica, *entonces* lo logra sin teclado; por la API, el excluido no la tiene | No enviar los excluidos |
| **CA-INF-145** (`-e1b`) | *Dado* un parte, *cuando* se anota, se corrige y se borra una anotación, *entonces* la pantalla y la API coinciden, y el histórico lo muestra al pedirlo | No enviar la corrección |
| **CA-INF-146** (`CA-INF-135`, `-e1b`) | *Dado* un docente que abre agenda, parte y adaptación, *entonces* no sale ninguna lectura auditada hasta pulsar el botón | Pedir el día al montar |
| **CA-INF-147** (`INV-002`, `-e1b`) | *Dado* el docente de otro grupo, *cuando* consulta el día o abre un parte ajeno, *entonces* ve el texto del `404` y ningún nombre de alumno | Conservar en pantalla los datos del grupo anterior tras el `404` |
| **CA-INF-148** (`CA-INF-137`, `-e1b`) | *Dada* dirección, *entonces* ve el día sin acciones de escritura; *dada* la familia, solo el aviso y ninguna petición a `inf` | Mostrar el masivo sin mirar el permiso; y, aparte, quitar el aviso |
| **CA-INF-149** (`-e1b`) | *Dada* una matrícula, *cuando* el docente crea su plan, lo publica y anota la evolución de hoy, *entonces* la API lo refleja y quitar ese día muestra el motivo | No enviar la evolución |
| **CA-INF-150** (`CA-INF-084`, `-e1b`) | *Dadas* agenda con datos, parte y adaptación, *entonces* lo mismo que `CA-INF-143`; con puntero grueso, los botones de valor miden al menos 44 px, y su estado no depende solo del color | Quitar el nombre del alumno del botón; aparte, ancho fijo de 400 px; aparte, botones de 32 px |

Fuera de este E2E, en Vitest: el agotamiento del cupo, los reintentos y los cuatro idiomas (`CA-INF-075`).

#### 13.6.5 Reparto de tramos (sustituye a su fila de §13)

**No cabe en tres tramos**: son cuatro pantallas, una rejilla y once E2E de navegador con sus sabotajes. Se parte, sin cambiar el alcance; `-e1b` va tras `-e1a`, y `-e2` solo necesita `-e1a`.

| Entrega y tramo | Contenido |
|-----------------|-----------|
| `-e1a` · 1 | Módulo, cliente de la API, entrada de ciclo; etapas, tramos, máximos, escala y estado de ratio |
| `-e1a` · 2 | Excepciones, registro diario, autorización y bloque del panel; invocación `inf-browser`; `CA-INF-140` a `-143`; manual de dirección y secretaría |
| `-e1b` · 1 | Entrada de agenda, elección de grupo, día, rejilla y tarjetas, masivo y publicación; `CA-INF-135` a `-139` |
| `-e1b` · 2 | Parte e histórico; adaptación completa, con los mismos criterios |
| `-e1b` · 3 | E2E `CA-INF-144` a `-150` con sus sabotajes; manual del docente |

Estimación sin medir. Si un tramo no cabe, se para y se dice; el E2E no se aplaza.

### 13.7 Revisión de vigencia de `1.18-e2` (2026-12-28)

> **APROBADA** (usuario, 2026-12-28; `OPEN-INF-38` = A). No cambia el alcance ni ninguna `OPEN-INF` decidida; abre una pregunta, `OPEN-INF-38` (§14.8), que se aplica aquí con la opción A. Donde difiere de §10 o de su fila de §13, prevalece esta sección al aprobarse. Aprobarla incluye **partir la entrega** en `1.18-e2a` y `1.18-e2b` (§13.7.5). **Clasificación del paso: crítico**, en las dos (pantallas que leen y escriben datos personales de menores; con la opción A, además, cambia un *endpoint* que los lee). Contraste por lectura del código, sin ejecutar nada.

> **Implementado `1.18-e2a`** (2026-12-28): `/infantil/indicadores`, `/infantil/informes` (filtros y alta) y `/infantil/informes/:id` (lectura, redacción, guardado, envío y eliminación), E2E `CA-INF-157` a `-161`. El informe recién creado pasa al detalle en memoria. Pendiente `-e2b` (bandeja, validar, devolver, publicar, rectificar y versiones).

> **Implementado `1.18-e2b`** (2026-12-28): datos `returned` (lista) y `validation_excluded` (detalle), solo personal (`OPEN-INF-38` = A, `CA-INF-156`); bandeja, validar, devolver, publicar, rectificar y versiones; E2E `CA-INF-162` a `-167`. `1.18-e2` queda completa.

#### 13.7.1 Precondiciones

| Precondición | Estado |
|--------------|--------|
| API de indicadores e informes (`1.18-c`) | **Existe** y cubre todo el flujo, incluida la exclusión de quien haya escrito contenido (§13.4.2, punto 14, confirmada). Faltan dos datos que la pantalla no puede deducir: `OPEN-INF-38` |
| Módulo web `inf`, elección de grupo, avisos, acciones y confirmación al salir (`1.18-e1`) | **Existen**; se reutilizan |
| Escala del ciclo | **Existe** en `/infantil/ciclo`. Sin ella no se crea ningún informe: se muestra el `422` del servidor |
| Campo por idiomas (`TranslatableField`), períodos y matrículas | **Existen**. Ni dependencia ni componente base nuevos |
| Rejilla de `RN-CORE-53` | **No hace falta otra**: se redacta el informe de un alumno, con listas de opciones, no una tabla de alumnos por indicadores |
| E2E de navegador | **Existe** la invocación `inf-browser`, ya en el CI. Solo se añaden ficheros y se sube su recuento |
| Tablas y permisos | **Sin cambios** |

#### 13.7.2 Correcciones de detalle (todas [DERIVADA])

1. **Menú.** Dos entradas que nombran «Infantil 0-3»: informes en `inicio` e indicadores en `administracion`. La bandeja no es otra entrada: está en la pantalla de informes.
2. **Familias.** Como en `-e1`, `tutor_legal` verá la entrada de informes y, dentro, solo el aviso, sin peticiones, hasta `1.22`. Para no enseñarle también los indicadores, esa ruta pide `informe_desarrollo.actualizar` y no `.leer` (cambia §10). Quien solo tenga lectura ve los indicadores dentro de cada informe.
3. **Quién mantiene indicadores.** `GET /me` no dice el ámbito, así que el docente y dirección parecen iguales. La API sí los distingue: con `all_locales=true` solo da el texto en todos los idiomas a quien puede editar. Esa forma decide si hay acciones; con la lista vacía, decide tener `informe_desarrollo.eliminar`, que solo existe con ámbito `todos`. **Límite conocido**: un rol propio con `actualizar` a `todos` y sin `eliminar` no puede crear el primero desde la pantalla.
4. **Indicadores.** Listas por tramo y área; alta, texto por idioma, posición (un número, sin arrastrar) y baja. Un indicador en uso muestra el `409`. No son datos personales: se cargan al entrar.
5. **Lista de informes.** Filtros de grupo, estado y período y opción de incluir los sustituidos; nada se pide hasta pulsar «Consultar». El período se ofrece al elegir grupo, con los de su etapa, si se pueden leer la estructura y los períodos.
6. **Bandeja.** Dos botones en la misma pantalla: «Por validar» (con `.aprobar`) y «Por publicar» (con `.publicar`), sobre todos los grupos. Sin contador en el menú ni en el panel: sería una lectura auditada que nadie ha pedido. Sale por orden de nombre: la API no da la fecha de envío en la lista.
7. **Alta.** Grupo, alumno, clase y período. Se ofrecen también las matrículas de baja, que la API admite. «Final de ciclo» se ofrece en cualquier tramo, porque el servidor no lo restringe. Requiere `matricula.leer`. Dirección no tiene `.crear`: ni crea ni rectifica.
8. **Redacción.** Un bloque por área con sus indicadores, cada uno con los valores de la escala como botones y «Sin valorar», y su observación; al final, el comentario global. Se guarda con un botón, sin autoguardado: cada guardado deja fila `read` y gasta cupo. Solo viaja lo que ha cambiado, para no pisar lo que otra persona haya escrito en otro campo. **Límite conocido**: si dos personas cambian el mismo, gana la última.
9. **Enviar** exige guardar antes. Pide confirmación y dice cuántos indicadores quedan sin valorar, sin impedirlo: solo son obligatorias las tres observaciones, y eso lo decide el servidor. Después solo se ven los indicadores valorados.
10. **Quien corrige no valida.** Dirección puede escribir en un borrador, y con un solo cambio pierde la posibilidad de validarlo, también tras una devolución. Quien tenga `.aprobar` ve el borrador en lectura, con un botón para editarlo que lo advierte; también se le advierte al enviarlo. Si ya está excluido, en lugar de «Validar» ve el motivo. El texto del `403` dice hoy «redactado o enviado»: se corrige a «redactado, enviado o editado», en los cuatro idiomas.
11. **Validar, devolver y publicar.** Devolver pide motivo, desde pendiente o validado; el docente lo ve al abrir el borrador. Publicar pide confirmación y dice que la familia lo verá y que ya no se podrá editar ni borrar. Tras cada acción se pinta la respuesta, sin otra lectura.
12. **Versiones y rectificación.** Lista de versiones con su estado; abrir una es una consulta más. Rectificar solo se ofrece en el publicado vigente sin otra versión por encima. Tras crear o rectificar se abre el informe nuevo con la respuesta recibida, que no se guarda en la dirección ni en el historial del navegador. Un `sustituido` lo dice y enlaza a la versión vigente.
13. **Eliminar**: solo un borrador y con su permiso; avisa de que se pierde lo escrito.
14. **Advertencias.** Observaciones y comentario llevan la de `RN-INF-23`; el motivo de devolución, la de la justificación de excepciones (sin nombres ni datos de salud). Son textos ya existentes.
15. **Lo demás, como en `-e1`** (§13.6.2, puntos 3, 4 y 12): elección de grupo y texto del `404`, lecturas solo por acción, `429` con su espera, ningún dato de personas en la dirección, el título ni el almacenamiento, curso cerrado en lectura y confirmación al salir con cambios. Los estados se distinguen por texto e icono, no solo por color.
16. **Fuera.** PDF y firma (`-g`), avisos (`-j`), familia (`1.22`), y validar o publicar varios informes a la vez, que la API no ofrece y ningún requisito pide.

#### 13.7.3 Criterios añadidos (Vitest, salvo `-156`)

- **CA-INF-151** *Dada* la lista, la bandeja o un informe, *cuando* se monta, se cambia un filtro o se recupera el foco, *entonces* no hay petición auditada; tras una acción sobre el informe, ninguna relectura.
- **CA-INF-152** *Dado* un borrador, *cuando* se guarda, *entonces* solo viaja lo cambiado, y quitar una valoración u observación la envía vacía; con un `409`, `422` o `429` se ve el motivo y no se pierde lo escrito.
- **CA-INF-153** *Dado* cada estado, permiso ausente o curso cerrado, *entonces* solo aparecen las acciones que admite; con cambios sin guardar no se puede enviar; sin forma de elegir grupo, solo el aviso y ninguna petición.
- **CA-INF-154** *Dada* una persona con `.aprobar`, *cuando* va a editar o enviar un borrador, *entonces* se le avisa antes de que no podrá validarlo; si cancela, no se envía nada.
- **CA-INF-155** *Dado* un cambio de informe o de filtro, *entonces* no queda en pantalla nada del anterior, aunque su respuesta llegue tarde.
- **CA-INF-156** (Pest; `OPEN-INF-38` = A, `-e2b`) *Dado* un informe devuelto, *entonces* la lista del personal lo marca hasta que se vuelve a enviar. *Dado* quien lo redactó, envió o editó, *entonces* el detalle le dice que no puede validarlo, y a otra persona, que sí; sin decir quién lo editó. La familia no recibe ninguno de los dos datos.

#### 13.7.4 E2E real de `-e2` (Playwright)

Dos ficheros nuevos, `inf-report-writing-screens-real.spec.ts` (`-e2a`) e `inf-report-review-screens-real.spec.ts` (`-e2b`), en la invocación `inf-browser`, que pasa de 11 a 16 y a 22; `inf-http` y `demo-http` no cambian. Cada test usa su propio grupo, alumno, escala e indicadores (los indicadores son de todo el curso y el tramo: se busca el propio). Cada fichero añade sus inicios de sesión a la misma invocación: el tramo comprueba que no se alcanza el límite de accesos.

| CA | *Dado / cuando / entonces* | Sabotaje que debe hacerlo fallar |
|----|----------------------------|----------------------------------|
| **CA-INF-157** (`-e2a`) | *Dada* dirección, *cuando* crea un indicador, corrige su texto y su posición y borra otro, *entonces* la API lo refleja; borrar uno valorado muestra el motivo; el docente ve la lista sin acciones | No enviar la posición; y, aparte, mostrar las acciones solo por el permiso |
| **CA-INF-158** (`CA-INF-043`, `-e2a`) | *Dado* un alumno, *cuando* el docente crea su informe, valora, escribe dos observaciones, guarda y envía, *entonces* ve qué falta; con la tercera, queda pendiente de validación y la API coincide | No enviar las observaciones al guardar |
| **CA-INF-159** (`CA-INF-151`, `-e2a`) | *Dado* un docente que abre la lista y un informe por su dirección, *entonces* no sale ninguna lectura auditada hasta pulsar el botón | Pedir la lista al montar |
| **CA-INF-160** (`INV-002`, `-e2a`) | *Dado* el docente de otro grupo, *entonces* ve el texto del `404` y ningún nombre de alumno; *dada* la familia, solo el aviso, ninguna petición a `inf` y ninguna entrada de indicadores | Conservar los datos anteriores tras el `404`; y, aparte, quitar el aviso |
| **CA-INF-161** (`CA-INF-084`, `-e2a`) | *Dados* indicadores, lista y borrador, *entonces* axe no da infracciones A/AA, se valora y se guarda solo con teclado, el foco vuelve al cerrar un diálogo, los botones de valor miden al menos 44 px con puntero grueso y a 320 px no hay desplazamiento horizontal | Quitar el nombre del indicador de su grupo de opciones; aparte, botones de 32 px; aparte, ancho fijo de 400 px |
| **CA-INF-162** (`CA-INF-082`, `-e2b`) | *Dado* un informe que el docente redacta y envía, *cuando* dirección lo abre desde «Por validar», lo valida y lo publica desde «Por publicar», *entonces* la familia lo obtiene por la API, y antes de publicarlo recibe `404` y total 0 | Que el botón de publicar no llame a la API |
| **CA-INF-163** (`CA-INF-044`, `CA-INF-156`, `-e2b`) | *Dado* un informe pendiente y otro validado, *cuando* dirección los devuelve con motivo, *entonces* el docente los distingue en la lista, lee el motivo y puede volver a enviarlos | No pintar la marca de devuelto; y, aparte, no ofrecer la devolución de un validado |
| **CA-INF-164** (`RN-INF-47`, `CA-INF-154`, `-e2b`) | *Dada* dirección que acepta el aviso y corrige un borrador, *cuando* el docente lo envía, *entonces* ella ve por qué no puede validarlo y el administrador sí lo valida | Quitar el aviso; y, aparte, no mirar la exclusión |
| **CA-INF-165** (`CA-INF-049`, `-050`, `-e2b`) | *Dado* un informe publicado, *entonces* no hay forma de editarlo; *cuando* el docente lo rectifica y se publica la versión 2, *entonces* la 1 figura como sustituida y enlaza a la 2 | Seguir mostrando la versión 1 tras rectificar |
| **CA-INF-166** (`CA-INF-153`, `-e2b`) | *Dado* el docente, *entonces* no ve validar, devolver, publicar ni eliminar; *dada* dirección, no ve crear ni rectificar, y elimina un borrador pero no otro estado | Mostrar publicar sin mirar el permiso |
| **CA-INF-167** (`CA-INF-084`, `-e2b`) | *Dados* la bandeja, un informe pendiente, el diálogo de devolución y las versiones, *entonces* axe no da infracciones, se devuelve solo con teclado y a 320 px no hay desplazamiento horizontal | Quitar la etiqueta del motivo; y, aparte, ancho fijo de 400 px |

Fuera de este E2E, en Vitest: el agotamiento del cupo, las respuestas tardías y los cuatro idiomas (`CA-INF-075`).

#### 13.7.5 Reparto de tramos (sustituye a su fila de §13)

**No cabe en tres tramos**: son tres pantallas, un flujo de cinco estados y once E2E de navegador con sus sabotajes; `-e1b`, con siete, ya ocupó tres. Se parte por quién trabaja, sin cambiar el alcance; `-e2b` va tras `-e2a`. Entre las dos, el docente ya envía informes, pero dirección solo puede validarlos por la API: `1.18` no se cierra hasta `-e2b`.

| Entrega y tramo | Contenido |
|-----------------|-----------|
| `-e2a` · 1 | Cliente de la API, dos entradas de menú, indicadores, lista con filtros y alta |
| `-e2a` · 2 | Informe: lectura, redacción, guardado, aviso a quien aprueba, envío y eliminación; `CA-INF-151` a `-155` en lo que toca |
| `-e2a` · 3 | E2E `CA-INF-157` a `-161` con sus sabotajes; manual del docente y de dirección (indicadores) |
| `-e2b` · 1 | Los dos datos de la API con OpenAPI y `CA-INF-156` (`OPEN-INF-38` = A) y el texto del `403`; bandeja, validar, devolver, publicar, rectificar y versiones, con el resto de `CA-INF-151` a `-155` |
| `-e2b` · 2 | E2E `CA-INF-162` a `-167` con sus sabotajes; manual de dirección y del docente |

Estimación sin medir. Si un tramo no cabe, se para y se dice; el E2E no se aplaza. Con `OPEN-INF-38` = B, `-e2b` no toca la API, desaparece `CA-INF-156`, y `CA-INF-163` y `-164` comprueban el motivo al abrir el borrador y el `403` al pulsar «Validar».

---

## 14. Preguntas abiertas

Ninguna se resuelve aquí. La opción **A es siempre la recomendada**. «Decide» indica quién.

### 14.1 Bloquean la implementación

| ID | Pregunta | Opciones | Recomendación e impacto | Bloquea | Decide |
|----|----------|----------|-------------------------|---------|--------|
| `OPEN-INF-01` | Alcance de `1.18` con módulos dependientes sin hacer (C1) | **A (Recomendada)**: lo de §1.1, diferir §1.2 y §1.3. B: esperar a `CALIF`, `FIN` y `SALUD` y hacer `REQ-INF` entero en fase 2. C: solo `-a` y `-b` ahora | A entrega el uso diario del aula y el informe sin esperar a fase 2; deja dos criterios del documento (PDF en alemán, foto) sin cubrir hasta `-f`/`-g`. B retrasa un MUST de fase 1 | Todo | Usuario · **DECIDIDA: A (usuario, 2026-11-14)** |
| `OPEN-INF-02` | `depends_on` real | **A (Recomendada)**: `curso, acad, alum, fam_unit`, y corregir §5.50. B: mantener `ACAD, CALIF, ALUM, FIN, SALUD` | Con B el módulo no puede registrarse: `platform:sync-registry` aborta con códigos inexistentes | Todo | Usuario · **DECIDIDA: A (usuario, 2026-11-14)** |
| `OPEN-INF-04` | ¿El parte diario (comida, sueño, pañal, deposiciones, ánimo) es dato de salud? (C3) **Pendiente de validación jurídica** | **A (Recomendada)**: cuidados rutinarios con vocabulario cerrado = dato ordinario delicado de menor, con auditoría de lectura; lo sanitario, solo en la tabla cifrada de `-h`; advertencia en textos libres. B: todo el parte es categoría especial. C: A, pero sin ningún texto libre | A permite `-b` y `-d` ahora con riesgo residual en el texto libre. B bloquea `-b` y `-d` hasta `ADR-085` (`OPEN-INF-03`) y obliga a permiso especial fuera de los roles por defecto (los educadores lo recibirían uno a uno). C reduce riesgo y utilidad. **Pregunta explícita adicional (revisión C4-07)**: un vínculo familiar puede restringir la categoría `salud` (`FamilyMembership::studentPersonIdsReachedBy($personId, 'salud')` excluye esos vínculos). ¿Respeta el parte y la adaptación esa restricción? **Recomendado: sí**: los resolutores `unidad_familiar` de `agenda_infantil` y `adaptacion_infantil` llaman con `'salud'` (`permisos.md §3.1`), que es lo más restrictivo y reversible (quitar el argumento después amplía el acceso sin migrar nada); el tutor con la salud restringida no ve el parte ni el plan de ese alumno | `-b`, `-d` | Asesor jurídico y usuario · **DECIDIDA: A, incluida la restricción de salud del vínculo familiar (validación jurídica antes de datos reales) (usuario, 2026-11-14)** |
| `OPEN-INF-05` | Cómo se reconoce el primer ciclo (C4) | **A (Recomendada)**: tabla propia `infant_cycle_levels` en `inf`. B: columna de ciclo en `education_levels` (cambia `acad`). C: valor nuevo de `stage` | A no toca `acad` ni su `CHECK`; exige `InfantCycleDirectory` para quien pregunte. B y C migran una tabla aprobada y afectan a `prl` y `alum` | `-a` | Usuario · **DECIDIDA: A (usuario, 2026-11-14)** |
| `OPEN-INF-06` | (a) Bloqueo de matrícula por ratio desde `inf` (C5). (b) Cómo se serializa por grupo (revisión C4-03) | (a) **A (Recomendada)**: veto de alta, asignación y cambio de grupo registrado en el registro único de vetos de `Alum\Domain` que construye `1.13` (forma de `RN-CURSO-30`; `REQ-ACAD/asistencia.md §8.2.1`). B: `inf` solo avisa después (no bloquea). C: la ratio se implementa dentro de `alum`. (b) **A (Recomendada)**: `pg_advisory_xact_lock` sobre una clave derivada de `(tenant_id, group_id)` dentro de la transacción de `alum`, antes de contar. B: método aditivo `GroupDirectory::lockAliveForUpdate()` en `acad`. C: contador de ocupación con `UPDATE` atómico (§7.5) | (a) A cumple el criterio 1 del documento y amplía una interfaz aprobada de `alum` (necesita aprobación expresa). B incumple el criterio. C mete conocimiento de Infantil en `alum`. (b) Sin un bloqueo exclusivo, dos altas simultáneas superan la ratio: el `FOR SHARE` actual de `GroupDirectory` no las excluye y `CA-INF-009` no puede pasar. A no toca `acad` ni el orden de bloqueos; B arriesga interbloqueo al subir un `FOR SHARE` ya retenido o cambia el flujo aprobado de `alum`; C duplica la ocupación | `-a1` | Usuario (b: técnico, con `db-reviewer`) · **DECIDIDA: (a) A veto en el registro único de `alum`, aprobación expresa de la ampliación de la interfaz de `alum`; (b) A `pg_advisory_xact_lock`, con `db-reviewer` (usuario, 2026-11-14)** |
| `OPEN-INF-07` | Qué mide la ratio y qué cifras (C6) | **A (Recomendada)**: máximo de alumnos **por grupo y tramo**, sin valor por defecto, con referencia normativa escrita por el centro; «ratio real» = matrículas activas del día. B: además alumnos por educador presente. C: valores por defecto de la norma autonómica | A es comprobable hoy. B necesita asistencia (`1.13`) y presencia de personal (`REQ-JOR`). C exige verificar la norma vigente con fuente primaria: **no se ha hecho** | `-a` | Negocio y asesor jurídico · **DECIDIDA: A (usuario, 2026-11-14)** |
| `OPEN-INF-08` | Qué son los «descriptores por tramo» (C7) | **A (Recomendada)**: indicadores evaluables por área y tramo, cada uno valorado con la escala. B: solo un texto que describe cada valor de la escala por tramo, y una valoración por área. C: ambos | Cambia las tablas de `-c`. A da informes más ricos y más trabajo al educador | `-c` | Negocio (centro piloto) · **DECIDIDA: A (usuario, 2026-11-14)** |
| `OPEN-INF-09` | Escala del informe (C8) e interfaces de `acad` | **A (Recomendada)**: reutilizar `grading_scales` de `acad` por interfaz pública (construirla si falta, con aprobación). B: escala propia en `inf`. C: esperar a lo que decida `REQ-CALIF` (B5) | A evita dos conceptos de escala; depende de que `REQ-CALIF` no cambie su forma. B duplica | `-c` | Usuario, con B5 · **DECIDIDA: A (usuario, 2026-11-14)** |
| `OPEN-INF-10` | Cómo se vincula el educador (y el de apoyo) a un grupo infantil, sin asignaturas | **A (Recomendada)**: por la tutoría de grupo de `acad`, que ya entra en `groupIdsFor` (`RN-ACAD-98`), admitiendo varios por grupo. B: asignación propia en `inf`. C: rol con `todos` | `acad` **ya admite varios tutores por grupo**: el índice único de `group_tutors` es `(tenant_id, group_id, user_id) WHERE deleted_at IS NULL` (`REQ-ACAD/datos.md §9.1`), así que A no necesita enmendar `acad`; el educador de apoyo es un tutor más del grupo. Efecto colateral de A: `groupIdsFor` incluye también los grupos donde el usuario tiene una asignación docente, de modo que el ámbito `grupo` alcanza a quien imparte en el aula sin ser tutor. B crea una segunda fuente de pertenencia. C lo prohíbe `ADR-063 §5.4` | `-b`, `-c`, `-d` | Usuario · **DECIDIDA: A (usuario, 2026-11-14)** |
| `OPEN-INF-11` | ¿Se publica el informe a la familia sin firma digital ni PDF? (C9) | **A (Recomendada)**: sí, en pantalla, con autoría, validación y publicación registradas; firma y PDF en `-g`. B: `-c` llega hasta `validado` y la publicación espera a `-g`. C: firma simple propia ahora | A da valor antes; el documento pide «las mismas garantías que un boletín», que A no alcanza hasta `-g`. B deja `-c` sin su criterio 2 completo. C adelanta `ADR-082` | `-c` (publicación) | Usuario y asesor jurídico · **DECIDIDA: A (validación jurídica antes de datos reales) (usuario, 2026-11-14)** |
| `OPEN-INF-22` | Rejilla del día (alumno × anotación) frente a `RN-CORE-53` | **A (Recomendada)**: aprobar una rejilla de edición nueva en la lista cerrada. B: tarjetas por alumno sin rejilla | A es lo que pide «pocos toques»; amplía una lista que solo debería reducirse | `-e1` | Usuario · **DECIDIDA: A (aprobación expresa de la ampliación de la lista cerrada de `RN-CORE-53`) (usuario, 2026-11-14)** |

### 14.2 Bloquean solo entregas diferidas

| ID | Pregunta | Recomendación e impacto | Bloquea | Decide |
|----|----------|-------------------------|---------|--------|
| `OPEN-INF-03` | No existe ADR del mecanismo de categoría especial (cifrado a nivel de campo, custodia de clave, `AR-09`) (C2) | **A (Recomendada)**: encargar a `architect` un ADR transversal, **`ADR-085`** (número asignado por la orquestadora; no escrito), que sirve también a custodia, `REQ-SALUD` y `REQ-NEAE`. B: resolverlo dentro de `REQ-SALUD`. Sin él, ningún dato de salud entra en el sistema | `-h` (y `-b`/`-d` si `OPEN-INF-04` = B) | Usuario · **DECIDIDA: A: se encargará `ADR-085` al `architect` cuando el usuario lo indique; **el ADR no está escrito** (usuario, 2026-11-14)** |
| `OPEN-INF-12` | Nivel de consentimiento para fotos del parte y galería del aula (C11) | **A (Recomendada)**: exigir el nivel `web` de `ADR-066` (el menos amplio de los existentes) hasta que un ADR decida si hace falta un tercer nivel «interno». B: tercer nivel nuevo (ADR que enmiende `ADR-066`). C: sin consentimiento por ser acceso restringido. C contradice `INV-014` | `-f` | Usuario y asesor jurídico |

### 14.3 No bloquean

| ID | Pregunta | Recomendación e impacto | Decide |
|----|----------|-------------------------|--------|
| `OPEN-INF-13` | Entradas y salidas (`REQ-INF-005`) frente a `prl` y asistencia (C13) | **A (Recomendada)**: no crear registro propio; `-i` consume `prl` y `1.13` y solo añade la alerta fuera de horario. B: `CareSession` propia | Usuario |
| `OPEN-INF-14` | Marcado de plazas con fondos públicos | **A (Recomendada)**: con `REQ-BEC-001`, su primer consumidor. B: columna mínima ya en `-a` | Usuario |
| `OPEN-INF-15` | Promoción automática de tramo y copia de configuración al curso siguiente | **A (Recomendada)**: en `1.17b`, con `inf` como participante del *rollover*; hasta entonces, configuración manual por curso y tramo fijo durante el curso. B: participante ya en `-a` (un tramo más) | Usuario |
| `OPEN-INF-16` | Base legal y plazos de retención de partes, informes y planes (C12) | **A (Recomendada)**: no fijar plazos aquí; decidirlos con `REQ-PRIV-006` y asesor jurídico **antes de datos reales**. El informe no tiene custodia de la administración (`REQ-INF-002`): su plazo es política del centro. No se inventa ninguna cifra | Asesor jurídico |
| `OPEN-INF-17` | Familia e histórico de cursos cerrados (`RN-INF-70`) | **A (Recomendada)**: seguir lo que `REQ-ALUM`/`1.22` decidan para `unidad_familiar`; hasta entonces, regla general (`404` sin `curso_historico.leer`). Impacto: la familia no vería informes de cursos pasados | Usuario, en `1.22` |
| `OPEN-INF-18` | Traspaso al segundo ciclo | **A (Recomendada)**: diferir; cuando exista, lectura del informe final por el tutor del grupo de destino, auditada | Usuario |
| `OPEN-INF-19` | Documento adjunto de la autorización y de la excepción de ratio | **A (Recomendada)**: tras `S-2`; hasta entonces «documentada» = justificación escrita y auditada | Usuario |
| `OPEN-INF-20` | Ventana de cierre del parte | **A (Recomendada)**: sin cierre en `1.18`; revisar con el piloto | Negocio · **DECIDIDA: A (usuario, 2026-12-28)** |
| `OPEN-INF-21` | ¿Quien valida puede ser quien redactó? | **A (Recomendada)**: no (`RN-INF-47`). B: sí, en centros pequeños. **Decidida: A** (usuario, 2026-12-28) | Usuario |
| `OPEN-INF-23` | Siembra en roles predefinidos (`permisos.md §4`) | **A (Recomendada)**: la tabla propuesta; sin rol nuevo de «educador» | Usuario · **DECIDIDA: A (usuario, 2026-12-28)** |
| `OPEN-INF-24` | Vocabularios del parte: fijos o configurables por centro | **A (Recomendada)**: fijos y traducidos en `1.18` (un valor configurable por el centro no se traduce solo a la familia alemana). B: configurables con `ADR-062`. Cambiar después es migración | Usuario · **DECIDIDA: A (usuario, 2026-12-28)** |
| `OPEN-INF-25` | ¿Se audita también la lectura de la familia de su propio hijo? | **A (Recomendada)**: sí, una fila por petición, con cupo. B: solo la del personal | Usuario · **DECIDIDA: A (usuario, 2026-12-28)** |
| `OPEN-INF-26` | El registro diario de ratio (`RN-INF-09`) es la **primera tarea programada** que necesita el planificador, que sigue sin desplegar (#453; `REQ-ALUM/operacion.md §4`) | **A (Recomendada)**: implementar el comando y su entrada en el planificador en `1.18-a` (con test), y que la tarea no corra en servidores hasta que se despliegue #453; el estado de ratio en directo (`GET /infant-ratio-status`) no depende de ella. B: desplegar #453 dentro de `1.18-a` (un tramo más, ámbito ajeno). C: temporizador de systemd que ejecute el comando en el contenedor (`operacion.md §4`) hasta #453. Impacto de A: sin histórico diario de ratio en producción hasta #453 | Usuario (técnico) |

### 14.4 Abiertas por la revisión de vigencia (2026-12-22)

Todas decididas con la opción A (usuario, 2026-12-22). `-27` a `-30` se aplican en `1.18-a1`; `-31` y `-32`, en `-a2`.

| ID | Pregunta | Opciones | Recomendación e impacto | Bloquea | Decide |
|----|----------|----------|-------------------------|---------|--------|
| `OPEN-INF-27` | El registro de vetos de `alum` solo sabe responder `409 alum.conflict.has_dependents`. ¿Cómo sale `inf.conflict.ratio_exceeded`? | **A (Recomendada)**: ampliar de forma aditiva `EnrollmentVetoFailure` con un código de error y unos parámetros opcionales; si vienen, `alum` responde con ellos. B: usar el error actual con un dependiente `infant_ratio` | A cumple `CA-INF-005` tal como se aprobó y no cambia `asistencia`, que no los rellena; amplía un contrato de `alum` más allá de lo aprobado en `OPEN-INF-06` (a). B no toca el contrato, pero cambia un error aprobado y secretaría leería «tiene datos dependientes» en un alta | `-a1`, tramo 1 | Usuario · **DECIDIDA: A (usuario, 2026-12-22)** |
| `OPEN-INF-28` | `EducationLevelDirectory` no resuelve un `public_id`, no da el nombre de la etapa ni la bloquea | **A (Recomendada)**: ampliación aditiva con `findByPublicId`, `lockAliveForShare` y código y nombre en el resumen, con la forma de `CourseDirectory`. B: solo `findByPublicId` y nombre, sin bloqueo | Sin `findByPublicId` no se puede marcar una etapa. Con B, marcar y borrar a la vez puede dejar marcada una etapa borrada (borrado lógico: la clave foránea no lo impide). `ADR-048` pide aprobación expresa | `-a1`, tramo 1 | Usuario · **DECIDIDA: A (usuario, 2026-12-22)** |
| `OPEN-INF-29` | El estado de ratio cuenta las matrículas **de la fecha** (`OPEN-INF-07`) y el veto cuenta **todas** las activas: antes de septiembre, el estado diría «con plazas» y la matrícula se rechazaría | **A (Recomendada)**: añadir a `GET /infant-ratio-status` el total de matrículas activas del curso y calcular `state` con él; `active_enrollments` sigue siendo el de la fecha. B: dejarlo y documentar la diferencia | A añade un campo a la respuesta y hace que el estado y el veto coincidan. B no cuesta nada y confunde a secretaría en plena matrícula | `-a1`, tramo 2 (solo ese *endpoint*) | Usuario · **DECIDIDA: A (usuario, 2026-12-22)** |
| `OPEN-INF-30` | `acad` permite cambiar `stage` y `regime` de una etapa ya marcada, y `RN-INF-01` deja de cumplirse | **A (Recomendada)**: no impedirlo en `-a1`; la regla se comprueba al marcar y el control de ratio sigue activo, porque depende del tramo. B: veto de modificación en `acad` | A no amplía más `acad`; queda una marca incoherente que dirección puede quitar. B es un contrato nuevo para un caso raro | No bloquea | Usuario · **DECIDIDA: A (usuario, 2026-12-22)** |
| `OPEN-INF-31` | El veto de alta corre **antes** de que exista la matrícula, y la tabla de excepciones es de solo anexar y exige `enrollment_id` en el consumo: `-a2` no puede anotarlo | **A (Recomendada)**: contribución síncrona de `alum` tras guardar la matrícula, en la misma transacción, donde `inf` anota el consumo. B: anotar el alumno en vez de la matrícula (cambia `datos.md §1.4`) | A conserva el modelo aprobado y añade otro contrato a `alum`; conviene decidirla junto con `OPEN-INF-27` | `-a2` | Usuario · **DECIDIDA: A (usuario, 2026-12-22)** |
| `OPEN-INF-32` | Con aforo = `max + excepciones vigentes`, una excepción **consumida** deja de sumar: el grupo queda «excedido» y una segunda excepción no da plaza | **A (Recomendada)**: sumar también las consumidas por matrículas que siguen activas en el grupo. B: fórmula actual, una excepción útil por grupo | Ejemplo con máximo 8: ocupación 9 por una excepción consumida; otra concesión da aforo 9 y la décima se rechaza pese a estar autorizada. A precisa `RN-INF-06` | `-a2` | Usuario · **DECIDIDA: A (usuario, 2026-12-22)** |

### 14.5 Abiertas por la revisión de vigencia de `1.18-a2` (2026-12-23)

| ID | Pregunta | Opciones | Recomendación e impacto | Bloquea | Decide |
|----|----------|----------|-------------------------|---------|--------|
| `OPEN-INF-33` | Si un día no se guarda la foto diaria de la ratio, ¿se puede rellenar más tarde? El sistema solo sabe en qué grupo está cada alumno **hoy**, no en cuál estaba entonces, y lo escrito no se puede corregir | **A (Recomendada)**: no. La tarea solo anota el día de hoy y el día perdido queda como hueco (cambia el `--date` de `operacion.md §4`). B: permitirlo, con una marca de «reconstruido» | Con A, todo lo que hay en el registro es cierto, pero hasta que se despliegue el planificador (#453) habrá huecos los días que nadie lance la tarea. Con B no hay huecos, pero algunas cifras pueden ser falsas y quedan para siempre | `-a2`, tramo 3 | Usuario · **DECIDIDA: A (usuario, 2026-12-23)** |
| `OPEN-INF-34` | En el registro diario, ¿un grupo que supera el máximo **con excepciones autorizadas** consta como «superado»? | **A (Recomendada)**: no. Consta como superado solo si pasa del máximo más las plazas autorizadas, y se guarda en una columna más cuántas plazas de excepción había. B: sí, se compara solo con el máximo, sin guardar las excepciones | Ejemplo con máximo 8 y una excepción usada: hay 9 alumnos. A anota «9 de 8, 1 autorizada, no superado», igual que la pantalla de estado. B anota «9 de 8, superado» y no explica por qué. Al no poder corregirse el registro, añadir la columna más tarde dejaría sin ese dato los días anteriores | `-a2`, tramo 1 | Usuario · **DECIDIDA: A (usuario, 2026-12-23)** |
| `OPEN-INF-35` | ¿Qué estado tiene una autorización administrativa que **aún no ha empezado** (por ejemplo, la renovación registrada con antelación)? Solo hay tres: vigente, próxima a caducar y caducada | **A (Recomendada)**: añadir un cuarto estado, «no iniciada» (`no_iniciada`). B: mostrarla como vigente. C: no dejar registrarla hasta que empiece | A dice la verdad y permite registrar la renovación a tiempo; añade un valor a la API y a las traducciones. B diría que el centro está autorizado cuando todavía no lo está. C obliga a esperar al día exacto | `-a2`, tramo 1 | Usuario · **DECIDIDA: A (usuario, 2026-12-23)** |

### 14.6 Abierta por la revisión de vigencia de `1.18-b` (2026-12-28)

| ID | Pregunta | Opciones | Recomendación e impacto | Bloquea | Decide |
|----|----------|----------|-------------------------|---------|--------|
| `OPEN-INF-36` | ¿Se dan por buenos los valores que el educador podrá elegir en el parte? La especificación pedía validarlos antes con el centro piloto. Ánimo: contento, tranquilo, inquieto, triste. Servicio: desayuno, media mañana, comida, merienda. Cantidad: nada, poco, mitad, casi todo, todo. Sueño: bueno, regular, malo. Higiene: pañal, deposición, control de esfínteres. Reposición: pañales, ropa de cambio, otro | **A (Recomendada)**: usar esta lista ahora y ajustarla cuando la vea el centro piloto. B: esperar a que el centro piloto la valide | Con A se empieza ya. Añadir un valor después es sencillo; quitar o cambiar uno ya usado obliga a convertir los partes guardados, pero hasta el piloto solo hay datos de prueba. Con B la lista nace validada y `1.18-b` queda parada hasta entonces | `-b`, tramo 1 | **Decidida: A** (usuario, 2026-12-28) |

### 14.7 Abierta por la revisión de vigencia de `1.18-c` (2026-12-28)

Aprobar §13.4 decide además `OPEN-INF-21` (§14.3) con la opción A: quien redacta o envía un informe no puede validarlo. Consecuencia: un centro necesita al menos dos personas para publicar un informe.

| ID | Pregunta | Opciones | Recomendación e impacto | Bloquea | Decide |
|----|----------|----------|-------------------------|---------|--------|
| `OPEN-INF-37` | Si dirección ya ha validado un informe y, antes de publicarlo, alguien ve un error, ¿se puede devolver al educador para corregirlo? La regla aprobada (`RN-INF-45`) solo permite devolverlo **antes** de validar | **A (Recomendada)**: sí. Quien puede validar puede también devolver un informe validado, con motivo; vuelve a borrador y repite la validación. B: no, se queda la regla actual | Con A se corrige sin que la familia vea el error; añade un paso a `RN-INF-45` y no toca las tablas. Con B, un informe validado no se puede editar, devolver ni borrar: la única salida es publicarlo con el error y rectificarlo después, y la versión errónea queda guardada para siempre | `-c`, tramo 3 | **Decidida: A** (usuario, 2026-12-28) |

### 14.8 Abierta por la revisión de vigencia de `1.18-e2` (2026-12-28)

| ID | Pregunta | Opciones | Recomendación e impacto | Bloquea | Decide |
|----|----------|----------|-------------------------|---------|--------|
| `OPEN-INF-38` | Hay dos cosas que las pantallas no pueden saber hoy: en la lista, qué borradores son informes **devueltos** por dirección; y, en un informe, si quien lo mira **ya no puede validarlo** por haberlo redactado, enviado o editado. ¿Se añaden esos dos datos a la API? | **A (Recomendada)**: sí, dos datos de solo lectura y solo para el personal. B: no; las pantallas se hacen con lo que hay | Con A, el docente ve en la lista qué tiene que corregir y dirección ve de antemano por qué no puede validar. Es un cambio pequeño, sin tablas ni permisos nuevos, dentro de `-e2b`. Con B no se toca la API, pero un informe devuelto parece un borrador cualquiera: el docente solo se entera si lo abre o se lo dicen, porque los avisos no llegan hasta `1.18-j`; y dirección descubre que no puede validar al pulsar el botón | `-e2b`, tramo 1 (`-e2a` no depende) | Usuario · **Decidida: A** (2026-12-28, al aprobar §13.7) |

---

## 15. Cambios propuestos en ficheros compartidos

No se han tocado. Los aplica la sesión orquestadora si el usuario aprueba.

| Fichero | Cambio propuesto |
|---------|------------------|
| `PLAN-IMPLEMENTACION.md` | `1.18`: marcar ⚠️ *paso crítico*, especificación PROPUESTA, y partirlo en `1.18-a1` (veto de `inf` en el registro único de `alum`, cambios en `acad`, ratio; tras `1.13` y `1.16-a`), `1.18-a2` (excepciones, registro diario, autorización), `-b`, `-c`, `-d`, `-e1`, `-e2`; añadir como diferidas `1.18-f` (fotos; `S-2`, `OPEN-INF-12`), `-g` (PDF y firma; `1.17`, `ADR-078`, `ADR-082`), `-h` (salud; `ADR-085`, `REQ-SALUD`), `-i` (entradas y salidas), `-j` (sin conexión y avisos; `1.13`, `ADR-084`, `1.19`). En `1.17b`: obligación heredada de `OPEN-INF-15`. `1.18` incluye su bloque de `REQ-SEED` (0-3 privado en el centro concertado; criterio de `REQ-SEED §14`, sin ampliar `1.15b`). En `1.19`: obligación heredada de los avisos de `inf` (`RN-INF-73`). En `1.22`: pantallas de familia de parte, informe y adaptación, y `OPEN-INF-17` |
| `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` | §5.50, línea «Depende de», y la fila del índice de módulos, según `OPEN-INF-02`; historial de versiones. Si `OPEN-INF-05` = A, nota en §16 de que el ciclo es de `inf` |
| Índice de ADR (§18) | `ADR-085`, «Mecanismo de datos de categoría especial» (`OPEN-INF-03`), cuando se escriba |
| `docs/modulos/REQ-ALUM/` | Si `OPEN-INF-06` = A: recoger en `funcional.md §7.2` el caso de alta, asignación y cambio de grupo del registro único de vetos (dueño: `1.13`, `REQ-ACAD/asistencia.md §8.2.1`) y el error que devuelve `inf`; lo redacta `spec-writer` con aprobación, no esta entrega |
| `docs/modulos/REQ-ACAD/` | `EducationLevelDirectory` (ya documentada en `funcional.md §7.5`), la etapa en `StructureEntity` y, si `OPEN-INF-06` (b) = B, `GroupDirectory::lockAliveForUpdate()` (§7.5); si `OPEN-INF-09` = A y faltan, interfaces de lectura de períodos y escalas. Varios tutores por grupo ya existen (`OPEN-INF-10`) |
| `ARCHITECTURE.md` | Al implementar: módulo `inf` en el mapa de módulos y entradas de `AR-10` |
| `CHANGELOG.md` | Una línea en la entrada de la ola 1: especificación de `REQ-INF` (PROPUESTA) |
| `memory.md` | Nota: `1.18` especificado, 26 `OPEN-INF`, 11 bloquean; `ADR-085` (categoría especial) por escribir; #453 (planificador) condiciona la tarea diaria de ratio (`OPEN-INF-26`) |
| `docs/modulos/REQ-CORE/` | Si `OPEN-INF-22` = A: ampliar la lista cerrada de rejillas de `RN-CORE-53` |

---

## 16. Lo que no se pudo comprobar

Esta sesión no tuvo `Bash`, `Grep` ni `Glob`; se leyó por tramos y con la búsqueda de código de GitHub sobre `develop`.

- `ADR-079` y `ADR-082` (borradores de A3 y A6) no están en este *worktree*; en la continuación del 2026-11-13 se leyeron sus primeras secciones en los *worktrees* de sus agentes: `ADR-079` recomienda el motor de notificaciones en `Core` con tipos de aviso declarados por módulo (afecta a `1.18-j`, `RN-INF-73`); `ADR-082 §4.1` cita `REQ-INF-002` entre sus consumidores (afecta a `1.18-g`). No se ha leído su tabla de niveles ni el resto: ninguna decisión de esta especificación depende de ellos fuera de `-g` y `-j`.
- La especificación de `REQ-CALIF` (B5) y la arquitectura sin conexión de `1.13` (B2), en curso en paralelo, no se han leído.
- No se ha leído el texto de `REQ-SALUD`, `REQ-BEC-001`, `REQ-PRL-004` ni `RMOB-COM-001` del documento de requisitos; su fase se toma de `REQ-ALUM/funcional.md` C1 y del encargo.
- Comprobado en la corrección del 2026-11-13 (revisión C4): `StructureEntity` solo tiene `Group` y `Course`; `Acad\Domain` no tiene interfaz de etapa (`CourseDirectory` y `GroupDirectory` sí); `GroupDirectory` solo bloquea con `FOR SHARE`; `FamilyMembership::studentPersonIdsReachedBy()` admite la categoría `salud`; `group_tutors` es único por `(tenant_id, group_id, user_id)` según `REQ-ACAD/datos.md §9.1` (no se abrió la migración). No se ha leído en la especificación de `REQ-CALIF` el registro de vetos de períodos de `1.16-a` ni su ampliación de `StructureEntity`: se toman de la revisión C4. No se ha comprobado si existe ya algún bloqueo de aviso (`pg_advisory_xact_lock`) en el código.
- No se ha verificado en el código: qué interfaces públicas expone `Acad\Domain` para períodos y escalas; si `StudentEnrollmentDirectory` y `EnrollmentRoster` están ya construidas; la firma exacta del registro de vetos de `RN-CURSO-30`; el estado del mecanismo de bloques del panel (#261).
- Ninguna cifra de ratio ni plazo de retención procede de una fuente verificada: por eso no aparece ninguna.
- No se ha medido si cada entrega cabe en tres tramos: es una estimación por analogía con `1.15-a`..`-d`.

---

**¿Se aprueba esta especificación (y con qué respuestas a §14.1) antes de pasar a implementación?**
