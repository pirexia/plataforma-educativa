# REQ-CALIF · API

> **Estado**: los *endpoints* de `1.16-a` están **implementados** (2026-12-22; §2 y §2.1-§2.2 son la especificación y sus precisiones de implementación). `1.16-b` (§3, con sus precisiones §3.1 y §3.2) está **implementada** (2026-12-23; 9 operaciones más). Los de `1.16-c1` (catálogo de competencias) están implementados (2026-12-24, §3.3); los de `-c2` (evaluación) también (2026-12-24, §3.4). `1.17-a` (§4) está **implementada** (2026-12-24). `1.17-b1` (§5: validación, campos de lectura y freno a publicar) está **implementada** (2026-12-28); el aviso de `1.17-b2` no tiene *endpoints*. `1.16-a` tiene **15** operaciones en `routes.php` (recontadas el 2026-12-23; antes se decía 16, y 15 en OpenAPI).

Prefijo: `/api/v1/...`. Todo se ajusta a `ADR-038`: envoltura (§3), paginación (§4), filtrado y orden (§5), errores RFC 9457 con `type` como URN (§6), versionado (§7).

Cadena de *middleware* de toda ruta: `RequireAuthenticatedUser` → `module-enabled:calif` → `permission:<código>` (`AR-07a`, `AR-07b`). Ninguna ruta es de autoservicio: la lista de excepciones de `AR-07a` no cambia.

## 1. Convenciones del módulo

- **Curso académico** (`REQ-CURSO/funcional.md §3.2`): los listados aceptan `academic_year` (`public_id`); omitido ⇒ el activo; sin activo ⇒ `404 curso.no_active_year`. Ningún alta lo admite en el cuerpo (`RN-CALIF-02`).
- **Lectura de curso cerrado**: `404` sin `curso_historico.leer`, en listado y detalle (`RN-CALIF-01`).
- **Decimales**: cadena en la respuesta; cadena o número en la entrada (`RN-CALIF-06`).
- **Textos traducibles**: `name_translations` en la escritura (fusión por idioma en `PATCH`) y `name` resuelto, de solo lectura, en la respuesta (`ADR-062`).
- **Fuera de ámbito** = `404` idéntico al de inexistente (`RN-CALIF-05`).
- **Auditoría de lectura**: marcada con (L) en cada *endpoint* (`RN-CALIF-08`).
- Errores comunes a todos: `401`, `403` (sin el permiso, o `module-disabled`), `404`, `422`, `429`; `409 urn:pge:error:academic-year-closed` en toda escritura.

## 2. Endpoints de `1.16-a`

### Períodos de evaluación

| Verbo y ruta | Permiso | Notas |
|--------------|---------|-------|
| `GET /evaluation-periods` | `configuracion_evaluacion.leer` · `todos` | Filtros `academic_year`, `education_level`. Orden por defecto `position` |
| `POST /evaluation-periods` | `configuracion_evaluacion.crear` · `todos` | Cuerpo: `education_level`, `kind`, `academic_period` (solo `parcial`), `name_translations`, `position?`. `201`. Errores `422` de `RN-CALIF-10` a `-12`. Reintento ⇒ `422 evaluation_period_exists` (unicidad natural; sin `Idempotency-Key`, criterio de `ADR-038 §8.1`) |
| `GET /evaluation-periods/{public_id}` | `…leer` | |
| `PATCH /evaluation-periods/{public_id}` | `…actualizar` | `name_translations`, `position`. `kind`, `education_level`, `academic_period` ⇒ `422 parent_immutable` |
| `DELETE /evaluation-periods/{public_id}` | `…eliminar` | `204`; `409 calif.conflict.has_dependents` (`RN-CALIF-13`) |

### Asignación de escalas

| Verbo y ruta | Permiso | Notas |
|--------------|---------|-------|
| `GET /grading-scale-assignments` | `configuracion_evaluacion.leer` | Filtros `academic_year`, `education_level`, `subject` |
| `POST /grading-scale-assignments` | `…crear` | `education_level`, `subject?`, `grading_scale`. `422 calif.validation.assignment_exists`, `subject_not_in_level`, `parent_not_found` |
| `PATCH /grading-scale-assignments/{public_id}` | `…actualizar` | Solo `grading_scale`; `409 scale_in_use` |
| `DELETE /grading-scale-assignments/{public_id}` | `…eliminar` | `409 scale_in_use` |

### Evaluaciones de grupo

| Verbo y ruta | Permiso | Notas |
|--------------|---------|-------|
| `POST /evaluation-periods/{public_id}/group-evaluations` | `evaluacion.crear` · `todos` | Cuerpo: `groups` (lista de `public_id`) o `all: true`. `200` con las evaluaciones de grupo resultantes y `created` (recuento). **Idempotente** (`RN-CALIF-21`). `409 scale_not_assigned`, `422 group_not_in_level` |
| `GET /group-evaluations` | `evaluacion.leer` · `todos`, `grupo`, `clase` | Filtros `academic_year`, `evaluation_period`, `group`, `status`, `published`. Con `grupo`, solo las de `groupIdsFor`; con `clase`, solo las de los grupos con asignación docente viva del usuario |
| `GET /group-evaluations/{public_id}` | `evaluacion.leer` · `todos`, `grupo`, `clase` | Incluye período, grupo, estado, publicación y las asignaturas que cursa el grupo con su escala resuelta |

### Calificaciones

| Verbo y ruta | Permiso | Notas |
|--------------|---------|-------|
| `GET /group-evaluations/{public_id}/grades` (L) | `calificacion.leer` · `todos`, `grupo`, `clase`, `unidad_familiar` | Filtro `subject` (obligatorio con ámbito solo `clase` si se quiere una sola; sin él, todas las clases alcanzables). Devuelve matrículas (nombre del alumno por `PersonDirectory`) × asignaturas con `value`, `scale_value`, `label`, `is_passing`, `comment`, `status` (`provisional`/`definitiva`) y, desde `1.16-b`, `calculated_value`. Sin paginar, tope 2.000 celdas (`422 calif.validation.view_too_large`) [DERIVADA, precedente `RN-ACAD-127`] |
| `PUT /group-evaluations/{public_id}/subjects/{subject_public_id}/grades` | `calificacion.actualizar` · `todos`, `clase` | Cuerpo: `grades`: lista de `{enrollment, value? \| scale_value?, comment?}`. Conjunto de la clase, todo o nada (`RN-CALIF-33`). `200` con el estado resultante. `409 evaluation_closed`, `scale_not_assigned`; `422` de `RN-CALIF-30`, `-31`, `-32` en `grades.<n>.<campo>`. **Idempotente**. Concurrencia: `FOR SHARE` de curso, grupo, evaluación y matrículas y bloqueo de aviso por clase (orden en `RN-CALIF-33`); dos `PUT` simultáneos nunca dan `500` (`CA-CALIF-028`) |
| `GET /grades/{public_id}` (L) | `calificacion.leer` · los cuatro ámbitos | Detalle; para `unidad_familiar`, solo publicada (`RN-CALIF-26`) |

No hay `POST` ni `DELETE` de una calificación suelta: se escribe por conjunto [DERIVADA: una sola vía sancionada para `AR-10`]. Un cliente que quiere cambiar una sola envía una lista de un elemento.

### 2.1 Precisiones de implementación (`1.16-a`, T3a)

Huecos que la especificación no cerraba, resueltos por la sesión al implementar los *endpoints* de configuración y la apertura:

- **Códigos de error** siempre con prefijo `calif.`; donde las tablas de arriba lo omiten, se sobreentiende.
- **Sin cabecera `Idempotency-Key`** en ninguno: la idempotencia es natural (unicidad en los altas; la apertura devuelve lo existente).
- **Paginación** por página (`page`, `per_page` 25 por defecto y 100 como máximo), como los listados de `acad`. Orden: períodos por `position` (o `-position`); asignaciones por `created_at` (o `-created_at`); desempate por `id`.
- **Límite de tasa** en las escrituras: 300 por hora, por centro y usuario (`config/calif.php`), contando todos los intentos; `429` con `Retry-After` y `calif.errors.write_rate_limited` (patrón de Asistencia).
- **Apertura**: responde `{data: [...], meta: {created}}`. Un `groups` con un elemento desconocido o de otra etapa no abre ninguno (`422` en `groups.<n>`). La falta de escala de etapa es `409` también en un reintento.
- **Período lectivo de otra etapa**: `422 calif.validation.academic_period_required` en `academic_period` (`CA-CALIF-002`).
- **Bloqueos**: curso → etapa → período lectivo, el orden de `acad`; el alta de una asignación bloquea además la escala, y la apertura, los grupos. Quien escriba calificaciones debe bloquear `FOR SHARE` la asignación que aplica: su cambio y su borrado la bloquean `FOR UPDATE` antes de contar notas (`RN-CALIF-16`).

### 2.2 Precisiones de implementación (`1.16-a`, T3b)

- **Finalidad de la auditoría de lectura**: `gestion` para el personal y `consulta_familiar` cuando solo el ámbito `unidad_familiar` da acceso. Una rejilla con celdas de las dos bases (un docente que además es tutor legal) sigue dejando **una** fila, con `purpose` = `mixta` y `purposes` = `{gestion, consulta_familiar}` (celdas de cada una; una celda alcanzable como personal cuenta como `gestion`).
- **`PUT …/grades`**: la respuesta lleva solo las matrículas enviadas, en su orden, y no es una consulta: no deja fila `read` (`CA-CALIF-018`). Una matrícula no enviada no se toca; un elemento sin `value`, `scale_value` ni `comment` la borra. Cualquier otra clave en un elemento es `422 calif.validation.unknown_field` (issue #978), para que una errata no borre la nota.
- **Códigos añadidos a `§8`**: `calif.validation.grades_required`, `duplicate_enrollment`, `comment_invalid`. Un valor no decimal es `value_out_of_range`.
- **Rejilla**: sin ninguna asignatura alcanzable, `404`; un `subject` no alcanzable devuelve listas vacías. Las filas son las matrículas activas hoy (fecha del centro) más las que tienen notas visibles (`RN-CALIF-37`).
- **`GET /group-evaluations`**: `sort` `created_at` (por defecto) o `-created_at`; `published` es `true` o `false`.

## 3. Endpoints de `1.16-b` y `1.16-c1`

| Verbo y ruta | Permiso | Notas |
|--------------|---------|-------|
| `GET /group-evaluations/{id}/subjects/{subject}/components` | `calificacion.leer` · `todos`, `grupo`, `clase` | Elementos y sus notas por matrícula (L). **No** admite `unidad_familiar`: los elementos son trabajo interno del docente [DERIVADA] |
| `PUT /group-evaluations/{id}/subjects/{subject}/components` | `calificacion.actualizar` · `todos`, `clase` | `components`: conjunto completo `{public_id?, name, weight}` (`RN-CALIF-40`, `-41`, `-45`). `422 weights_must_sum_100`, `components_not_applicable`, `component_not_in_class` |
| `PUT /group-evaluations/{id}/subjects/{subject}/component-grades` | `calificacion.actualizar` · `todos`, `clase` | `grades`: lista de `{component, enrollment, value \| null}`. Todo o nada |
| `POST /group-evaluations/{public_id}/closure` | `evaluacion.aprobar` · `todos`, `grupo` | Cuerpo: `confirm_missing?`. `200`. `409 missing_grades` (`params.missing`), `already_closed`. Con solo `grupo`, el grupo debe estar en `tutoredGroupIdsFor`; si no, `404` (`RN-CALIF-09`) |
| `POST /group-evaluations/{public_id}/reopening` | `evaluacion.aprobar` · `todos`, `grupo` | Cuerpo: `reason` (1-500). `409 calif.conflict.not_closed`. Con solo `grupo`, como `closure` (`RN-CALIF-09`) |
| `POST /group-evaluations/{public_id}/publication` | `evaluacion.publicar` · `todos` | `200`; `409 not_closed`; desde `1.17-b1`, `409 report_cards_not_validated` (`params.count`: boletines vigentes que exigen validación y no la tienen; sin boletines emitidos se publica) |
| `POST /evaluation-periods/{public_id}/publication` | `evaluacion.publicar` · `todos` | En bloque: `200` con `{published, already_published, still_open, not_validated}`; las evaluaciones con boletines vigentes sin validar se omiten y se cuentan en `not_validated` |
| `GET /group-evaluations/{public_id}/transitions` | `evaluacion.leer` · `todos`, `grupo`, `clase` | Registro de cierres, reaperturas y publicaciones; el motivo solo con `evaluacion.aprobar` |
| `GET /students/{public_id}/academic-record` (L) | `calificacion.leer` · los cuatro ámbitos | Historial (`funcional.md §4.6`). El alumno fuera de todo ámbito del sujeto ⇒ `404`. Filtro `academic_year` opcional |

`closure`, `reopening` y `publication` no llevan `Idempotency-Key`: el reintento choca con `409` o es inocuo (criterio de `ADR-038 §8.1`, precedente `RN-ALUM-27`).

### 3.1 Precisiones de vigencia (**APROBADO**, 2026-12-23; `funcional.md §14`)

- **Orden de comprobación** en toda escritura: permiso → ámbito de la **ruta** (`404`) → validación del cuerpo → bloqueos → estado → reglas de negocio.
- **`GET …/components`**: `{data: {…claves de la evaluación (`group_evaluation`, `academic_year`, `group`, `evaluation_status`), subject, scale, components: [{public_id, name, weight, position}], rows: [{enrollment, student, grades: [{component, value}], calculated_value}]}}`. Filas: las matrículas activas hoy más las que tienen notas de elemento, como la rejilla. Sin paginar.
- **`PUT …/components`**: mismos `components` en la respuesta. Lista vacía admitida (P2). `409 evaluation_closed`, `scale_not_assigned`, `scale_in_use` (P1).
- **`PUT …/component-grades`**: `value: null` borra la nota; lo no enviado no se toca. Tope de 1.000 elementos por petición (`too_many_items`; el mensaje usa el parámetro `:max`) [DERIVADA: el de `PUT grades` es 100 por matrícula; aquí cada matrícula lleva varias]. Un par (elemento, matrícula) repetido ⇒ `422 duplicate_enrollment`. Errores en `grades.<n>.<campo>`. La respuesta lleva las filas de las matrículas enviadas con **solo las celdas enviadas** (#996: el `PUT` no deja fila `read`); `calculated_value` se calcula con todos los elementos.
- **`calculated_value`** en la rejilla y el detalle: solo si el acceso viene de `todos`, `grupo` o `clase` (P7); la familia no recibe el campo.
- **`closure`, `reopening`, `publication`**: devuelven la evaluación con la misma forma que `GET /group-evaluations/{id}`. `missing_grades` lleva `params: {missing}`, sin identificar alumnos.
- **`GET …/transitions`**: también con ámbito `clase` (P9). Campos: `kind`, `occurred_at`, `missing_grades` y, solo para quien puede reabrir esa evaluación, `reason` y `actor` (nombre). Orden `-occurred_at`, desempate por `id` descendente.
- **`GET /students/{public_id}/academic-record`**: `public_id` es el de la **ficha del alumno** (el de `/students/{public_id}`), no el de la persona (`OPEN-CALIF-31`). Respuesta: `{student, academic_years: [{academic_year, enrollments: [{enrollment, evaluations: [{group_evaluation, evaluation_period, group, published_at, grades: [celda de la rejilla, sin `calculated_value`]}]}]}]}`, con el curso más reciente primero. `published_at` no se envía a la familia. Sin paginar, con el tope de celdas de la rejilla (`view_too_large`; se acota con `academic_year`). Un `academic_year` cerrado sin `curso_historico.leer` ⇒ `404` (§1); sin el filtro, simplemente no aparece (`CA-CALIF-042`).
- **Auditoría de lectura** de `GET …/components` y del historial: una fila, con las finalidades de §2.2; en el historial, la referencia es el alumno y los recuentos, nunca valores.
- **Límite de tasa**: el de §2.1, compartido con las escrituras de `1.16-a`.
- **Códigos añadidos a §8**: `calif.validation.components_required`, `name_invalid`, `weight_invalid` y `reason_invalid` (más de 500 caracteres o texto no plano; vacío o ausente es `reason_required`).

### 3.2 Precisiones de implementación del historial (`1.16-b`, T3)

- La respuesta va en `data`, como la rejilla. `student` es el `public_id` de la ficha pedida. Solo aparecen cursos, matrículas y evaluaciones con alguna calificación visible.
- Orden: curso por fecha de inicio descendente, matrícula por creación, evaluación por `position` de su período y asignaturas por código.
- `published_at` se envía (puede ser `null`) si el sujeto alcanza como personal alguna celda de esa evaluación; a la familia no se le envía el campo.
- La fila `read` usa la referencia del alumno como persona (`person`, id y `public_id` de la persona; precedente: la lista de recogida), con `purpose`, `purposes` si es mixta y `entries`.
- Sin límite de tasa: es una lectura. `view_too_large` va en `academic_year`.

### 3.3 Catálogo de competencias (`1.16-c1`)

Contrato aprobado: `competencias-1.16-c.md §6.1, §6.2 y §7`; esquema completo en OpenAPI. Permisos `configuracion_evaluacion.*`, con ámbito `todos`.

| Verbo y ruta | Permiso | Notas |
|---|---|---|
| `GET /competency-templates` | `.leer` | Filtro `stage`. Publicadas (`-c1` T3): Primaria, ESO y Bachillerato, versión 1 |
| `GET`, `POST /competency-catalogs` | `.leer`, `.crear` | Uno vivo por etapa (`422 catalog_exists`) |
| `GET`, `PATCH`, `DELETE /competency-catalogs/{publicId}` | `.leer`, `.actualizar`, `.eliminar` | `PATCH`: solo `grading_scale` (cualitativa y del mismo curso) |
| `POST /competency-catalogs/{publicId}/template-import` | `.crear` | Solo añade. `200` con `added`, `unchanged`, `skipped_deleted`, `code_conflicts`, `changed_in_template`; `409 template_not_available`, `template_locale_missing` |
| `POST /competency-catalogs/{publicId}/competencies` | `.crear` | `201` |
| `PATCH`, `DELETE /competencies/{publicId}` | `.actualizar`, `.eliminar` | `code`, `name_translations`, `position` |
| `PUT /competencies/{publicId}/descriptors` | `.actualizar` | Conjunto completo, en el cuerpo JSON |

`GET /competency-catalogs`: paginado por página, filtros `academic_year` y `education_level`, orden `created_at`. `GET /competency-templates`: sin paginar.

Errores propios: alta, `422 catalog_exists`, `scale_not_qualitative`, `parent_not_found`; competencias y descriptores, `422 code_taken`, `too_many_items` (30 y 30), `required`, `unknown_field` (descriptores); importación, además, `422 too_many_items`. Escrituras: límite de tasa de `§2.1`.

Las pantallas del catálogo de competencias (`1.16-e1`) usan los *endpoints* de `competencias-1.16-c.md §7` sin cambios.

### 3.4 Campos añadidos para las pantallas (`1.16-d1`, `interfaz-1.16-d.md §3`, `OPEN-CALIF-51` = A)

Todos de solo lectura y aditivos: ningún campo anterior cambia, sin permisos ni *endpoints* nuevos. Nombres en el idioma resuelto.

| Respuesta | Campos |
|-----------|--------|
| `GET /group-evaluations`, `GET /group-evaluations/{id}`, apertura y transiciones | `evaluation_period_name`, `evaluation_period_kind`, `group_name`, `can_approve`; desde `1.17-b1`, `can_issue_report_cards` (`boletin.crear`) y `can_validate_report_cards` (`boletin.firmar`), con `RN-CALIF-09` y, como `can_approve`, sin mirar estado ni curso |
| `subjects[]` del detalle (y de las transiciones; no de la rejilla) | `readable`, `writable` |
| Filas de la rejilla (`enrollments[]`) y de elementos (`rows[]`, también en la respuesta del `PUT …/component-grades`) | `enrollment_active` |
| `GET /students/{id}/academic-record` | `academic_year_code`; en cada evaluación, `evaluation_period_name`, `evaluation_period_kind` y `group_name`; en cada calificación, `subject_code` y `subject_name` |

- **`readable`**: `calificacion.leer` con la regla de la rejilla (`todos` o `grupo` del grupo, todas; `clase`, sus asignaturas; `unidad_familiar`, todas solo si la rejilla daría la fila de su alumno).
- **`writable`**: `calificacion.actualizar` con la regla del `PUT` (`todos`, o `clase` con el par grupo y asignatura; `grupo` no escribe).
- **`can_approve`**: `evaluacion.aprobar` con `RN-CALIF-09`.
- `writable` y `can_approve` **no miran el estado** de la evaluación **ni el curso** cerrado: el cliente los combina con `status` y con el curso (`interfaz-1.16-d.md §6.2`), y el servidor sigue respondiendo `409`.
- **`enrollment_active`**: la matrícula está activa hoy (fecha del centro) en el grupo; con `false`, el `PUT` da `422 enrollment_not_in_group` (`RN-CALIF-37`).

### 3.4 Valoraciones por competencia (`1.16-c2`)

`GET` y `PUT /group-evaluations/{id}/competency-results`: contrato en `competencias-1.16-c.md §7` y OpenAPI. Además (`interfaz-competencias`, C1 a C4): el `GET` devuelve `writable`, la escala y los textos; listado y detalle de `/group-evaluations` llevan `competencies_available`; el cierre puede responder `409 calif.conflict.missing_competencies` (`params.missing_competencies`) o añadir ese recuento a `missing_grades`; sin catálogo o sin escala, lectura y escritura dan `409 competencies_not_configured`. El historial académico incluye las evaluaciones publicadas en las que el alumno solo tiene competencias, con `grades: []`. Códigos nuevos: `409` `competencies_not_configured`, `missing_competencies`, `has_results`; `422` `competency_not_in_catalog`, `duplicate_result`, `results_required`.

La rejilla de la SPA (`1.16-e2`) usa estos dos *endpoints* sin cambios: el `PUT` lleva solo las celdas cambiadas, en lotes de 1.000 (`scale_value: null` borra).

## 4. Endpoints de `1.17-a`

| Verbo y ruta | Permiso | Notas |
|--------------|---------|-------|
| `GET /report-card-settings` | `configuracion_evaluacion.leer` | |
| `PATCH /report-card-settings` | `configuracion_evaluacion.actualizar` | `footer_translations` (fusión; texto plano); `tutor_validation_required` (`1.17-b1`, booleano; solo afecta a emisiones posteriores) |
| `POST /report-card-runs` | `boletin.crear` · `todos`, `grupo` | Cuerpo: `group_evaluation` **o** `evaluation_period` (este solo con `todos`). **`202`** con la emisión o emisiones en `pendiente`. No genera nada en la petición (`INV-012`). Respuesta `{data: [emisiones]}`. Por período emite las evaluaciones `cerrada` que tengan matrículas activas. `409 not_closed`, `run_in_progress`, `no_enrollments` (ninguna matrícula activa: no se crea emisión). No hay `503`: `api` no alcanza el servicio de PDF y la emisión sigue respondiendo `202` (`boletines-1.17.md` B12). Con `group_evaluation` inexistente: `422 parent_not_found` con `todos`, `404` con solo `grupo`. Con solo `grupo`, la evaluación de grupo debe ser de un grupo de `tutoredGroupIdsFor`; si no, `404` (`RN-CALIF-09`) |
| `GET /report-card-runs` · `GET /report-card-runs/{public_id}` | `boletin.leer` · `todos`, `grupo` | Estado y recuentos para el progreso; la SPA consulta periódicamente |
| `GET /report-cards` | `boletin.leer` · `todos`, `grupo`, `unidad_familiar` | Filtros `academic_year`, `group_evaluation`, `student`, `status`, `locale`. Es el «historial de boletines por alumno y curso» de `REQ-CALIF-002`. Para `unidad_familiar`: solo `generado` de evaluaciones publicadas y emitidos después de su último cierre (`OPEN-CALIF-34` = A) y, desde `1.17-b1`, validados si lo exigían al emitirse (`RN-CALIF-59`) |
| `GET /report-cards/{public_id}` | Ídem | Metadatos: evaluación, alumno, idioma, estado, páginas, tamaño, fecha. Desde `1.17-b1`, **solo para el personal** que llega al grupo: `group_name`, `evaluation_period_name`, `current`, `validation_required`, `validated_at`, `validated_by_name`; a la familia no se le añade ninguno. **Nunca** `object_key` ni la huella |
| `GET /report-cards/{public_id}/download` (L) | Ídem | `200` con `{url, expires_at}`: URL firmada de caducidad corta, misma forma que `GET /students/{id}/photo` (`ADR-013`). Cupo de 300 por hora por centro y usuario, contando todos los intentos (`429` con `Retry-After`, `calif.errors.download_rate_limited`). `409 calif.conflict.report_card_not_ready` si no está `generado` ni `sustituido` (`unidad_familiar` solo alcanza `generado`) |

## 5. Endpoints de `1.17-b`

| Verbo y ruta | Permiso | Notas |
|--------------|---------|-------|
| `POST /report-cards/{public_id}/validation` | `boletin.firmar` · `todos`, `grupo` | Cuerpo `statement_version` (vigente: `"1"`). `201`; `200` si el mismo usuario ya la había hecho. Evidencia N1 (`ADR-082`), sin reautenticación (`boletines-1.17-b.md §1`) |
| `POST /group-evaluations/{public_id}/report-card-validations` | Ídem | Cuerpo `statement_version` y `report_cards[]` (1 a 100, sin repetir, todos de la evaluación). `200` con `validated` y `already_validated`. Todo o nada |

En los dos, con solo ámbito `grupo`, el grupo del boletín o de la ruta debe estar en `tutoredGroupIdsFor`; si no, `404` sin evidencia (`RN-CALIF-09`, `CA-CALIF-073`, `-182`). `409 calif.conflict.report_card_not_validatable`, `reauthentication_required` (la sesión no conserva cómo se inició: hay que volver a iniciarla) y curso cerrado. `422 statement_version_outdated`, `report_cards_invalid`. Límite de escrituras del módulo.

El aviso a familias no tiene *endpoint* propio: lo dispara la publicación (enlace autenticado, nunca adjunto: `OPEN-079-03`, decidida el 2026-11-12).

## 6. Paginación, filtrado y ordenación

- **Por página** (`ADR-038 §4`) en `GET /evaluation-periods`, `/grading-scale-assignments`, `/group-evaluations`, `/report-card-runs`, `/report-cards` y `/transitions`: conjuntos pequeños y acotados por curso académico, con salto a página en la tabla de la interfaz. **A confirmar en implementación contra el criterio objetivo de `ADR-038 §4`**, en particular para `/report-cards` de un centro grande (miles por curso).
- **Sin paginar**, con tope: la rejilla de calificaciones y los elementos (una clase tiene decenas de filas).
- Orden: `sort` con los campos indicados en cada listado; por defecto `position`/`created_at` y desempate por `id` (en `/transitions`, `id` descendente).
- `q` no se admite en ningún listado del módulo en `1.16`/`1.17` [DERIVADA: ningún requisito pide búsqueda de texto sobre notas].

## 7. Exportación de listados (`ADR-054`, `ADR-055`)

**No aplica.** El módulo no declara `exportar`: ningún requisito pide exportar calificaciones a CSV (`funcional.md §1.2`). La descarga de un boletín es `leer` sobre un documento ya emitido, no una exportación. Si más adelante se pide, sigue `ADR-054`/`ADR-055` (cola, paridad de filtros, sin `q`, `CsvWriter`).

## 8. Códigos de error propios

Prefijo `calif.`; mensajes en `lang/{es,en,de,fr}/calif.php` (`INV-009`). Todos los códigos de la tabla existen desde `1.16-a`, `1.16-b`, `1.16-c1`, `1.17-a` o `1.17-b1` (`report_cards_not_validated`, `report_card_not_validatable` y `reauthentication_required`).

| Estado | Códigos |
|--------|---------|
| `409` | `calif.conflict.has_dependents`, `scale_not_assigned`, `scale_in_use`, `evaluation_closed`, `already_closed`, `not_closed`, `missing_grades`, `run_in_progress`, `no_enrollments`, `report_card_not_ready`, `report_cards_not_validated`, `report_card_not_validatable`, `reauthentication_required`, `unpublished_evaluations` (este último solo como entrada de la validación de cierre de `curso`); `template_not_available`, `template_locale_missing` (`1.16-c1`); `competencies_not_configured`, `missing_competencies`, `has_results` (`1.16-c2`) |
| `422` | `calif.validation.unknown_field`, `kind_invalid`, `academic_period_required`, `not_applicable`, `evaluation_period_exists`, `assignment_exists`, `subject_not_in_level`, `group_not_in_level`, `subject_not_in_group`, `enrollment_not_in_group`, `value_out_of_range`, `decimal_precision_exceeded`, `value_not_in_scale`, `not_applicable_to_scale_type`, `too_many_items`, `view_too_large`, `components_not_applicable`, `weights_must_sum_100`, `component_not_in_class`, `parent_not_found`, `parent_immutable`, `academic_year_not_allowed`, `reason_required`, `grades_required`, `duplicate_enrollment`, `comment_invalid`, `components_required`, `name_invalid`, `weight_invalid`, `reason_invalid`; `catalog_exists`, `scale_not_qualitative`, `code_taken`, `required` (`1.16-c1`); `competency_not_in_catalog`, `duplicate_result`, `results_required` (`1.16-c2`); `statement_version_outdated`, `report_cards_invalid`, `boolean_required` (`1.17-b1`) |

Ningún `params` lleva nombres, documentos ni valores de calificaciones (`ADR-035 §5`).

## 9. Eventos de dominio emitidos

`GroupEvaluationPublished`, especificado y emitido con su primer consumidor (`funcional.md §7.4`).

## 10. Webhooks disponibles

Ninguno (`REQ-API` es de fase 2).

## 11. OpenAPI

Cada *endpoint* se documenta en `apps/api/openapi/paths/calif.yaml` en la entrega que lo crea (`INV-006`, definición de terminado).
