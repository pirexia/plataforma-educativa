# REQ-CALIF · Permisos

> **Estado**: los permisos de `1.16-a` están declarados en `CalifServiceProvider::declaredPermissions()` (`ADR-034 §2`) y su siembra en `ProvisionTenantDefaults` y `calif:grant-permissions` (§4), implementados (2026-12-22). `evaluacion.aprobar` y `.publicar` (`1.16-b`, T2) se declaran y se siembran desde el 2026-12-23; el historial (T3) usa `calificacion.leer`, sin permisos nuevos. Ámbitos y siembra son `OPEN-CALIF-05` = A; la fuente de verdad es el código. Las precisiones de `1.16-b` (§3.2) están **aprobadas** (2026-12-23). `boletin.firmar` se declara y se siembra desde `1.17-b1` (2026-12-28).

## 1. Recursos que aporta el módulo

| Recurso | Qué representa | Por qué así |
|---------|----------------|-------------|
| `configuracion_evaluacion` | Períodos de evaluación, asignación de escalas, ajustes del boletín (y el catálogo de competencias, desde `1.16-c1`) | Configuración del centro entero, sin datos personales; análoga a `configuracion_academica` |
| `evaluacion` | Evaluaciones de grupo: abrir, cerrar, reabrir, publicar | Decidir cuándo se califica y cuándo lo ve la familia es distinto de poner notas (`REQ-CALIF-001`: «hasta que… las publique») |
| `calificacion` | Calificaciones, comentarios, elementos ponderados, notas de elemento, historial | `RPERM-002` cita «calificaciones» |
| `evaluacion_competencias` | Valoración por competencias de cada matrícula (`1.16-c2`) | Quien valora (el tutor) no es quien pone las notas |
| `boletin` | Emisiones y boletines; su validación | Documento con vida propia (`REQ-CALIF-002`) |

Acciones solo de `RPERM-003`; ninguna inventada. `aprobar` = cerrar y reabrir; `publicar` = publicar; `firmar` = validación del tutor de grupo (`ADR-082`, nivel N1). `resource_label_key = calif.permissions.resources.<recurso>` en los cuatro idiomas (`CA-PERM-134`). Ningún recurso se llama como un ámbito ni como un rol.

## 2. Catálogo

`module_code = 'calif'`. `applicable_scopes` explícito en cada entrada (`ADR-044 §4.1`). **Ninguno es de categoría especial** (`is_special_category = false`; `AR-09` no se dispara).

| `code` | `applicable_scopes` | *Endpoints* (`api.md`) | Entrega |
|--------|---------------------|------------------------|---------|
| `configuracion_evaluacion.leer` | `['todos']` | `GET` de períodos, asignaciones y ajustes; `GET /competency-templates`, `/competency-catalogs` y su detalle (`1.16-c1`) | `1.16-a` / `1.16-c1` |
| `configuracion_evaluacion.crear` | `['todos']` | `POST` de períodos y asignaciones; `POST` de catálogos, `…/template-import` y `…/competencies` (`1.16-c1`) | `1.16-a` / `1.16-c1` |
| `configuracion_evaluacion.actualizar` | `['todos']` | `PATCH` de períodos, asignaciones y ajustes; `PATCH` de catálogos y competencias, `PUT …/descriptors` (`1.16-c1`) | `1.16-a` / `1.16-c1` |
| `configuracion_evaluacion.eliminar` | `['todos']` | `DELETE` de períodos y asignaciones; `DELETE` de catálogos y competencias (`1.16-c1`) | `1.16-a` / `1.16-c1` |
| `evaluacion.leer` | `['todos','grupo','clase']` | `GET /group-evaluations…` (`1.16-a`), `…/transitions` (`1.16-b`) | `1.16-a` / `1.16-b` |
| `evaluacion.crear` | `['todos']` | `POST /evaluation-periods/{id}/group-evaluations` | `1.16-a` |
| `evaluacion.aprobar` | `['todos','grupo']` | `…/closure`, `…/reopening` | `1.16-b` |
| `evaluacion.publicar` | `['todos']` | `…/publication` (una y en bloque) | `1.16-b` |
| `calificacion.leer` | `['todos','grupo','clase','unidad_familiar']` | Rejilla, detalle, elementos (sin `unidad_familiar`), historial | `1.16-a` |
| `calificacion.actualizar` | `['todos','clase']` | `PUT` de calificaciones, elementos y notas de elemento | `1.16-a` |
| `evaluacion_competencias.leer` | `['todos','grupo','unidad_familiar']` | `GET …/competency-results` | `1.16-c2` |
| `evaluacion_competencias.actualizar` | `['todos','grupo']` | `PUT …/competency-results` | `1.16-c2` |
| `boletin.leer` | `['todos','grupo','unidad_familiar']` | Emisiones (sin `unidad_familiar`), boletines, descarga | `1.17-a` |
| `boletin.crear` | `['todos','grupo']` | `POST /report-card-runs` | `1.17-a` |
| `boletin.firmar` | `['todos','grupo']` | `…/validation`, `…/report-card-validations` | `1.17-b1` |

### 2.1 Permisos que **no** se declaran

| No se declara | Motivo |
|---------------|--------|
| `calificacion.crear`, `.eliminar` | Una calificación se escribe por conjunto (`RN-CALIF-33`): poner, cambiar y quitar son la misma operación y la misma responsabilidad [DERIVADA, precedente `RN-ACAD-50`] |
| `*.exportar`, `*.importar` | Ningún requisito pide exportar notas; importación en `REQ-ONB` |
| `boletin.eliminar`, `.actualizar` | Un boletín es inmutable; se sustituye al reemitir |
| `boletin.publicar` | La publicación es un solo acto sobre la evaluación (`OPEN-CALIF-22`) |
| `propios` | `OPEN-CALIF-05`: llega con `1.23` (ampliar `applicable_scopes` es compatible) |
| `departamento` | Sin dueño ni resolutor (`ADR-063 §5.5`) |
| `grupo` en `calificacion.actualizar` | Un tutor de grupo no califica asignaturas que no imparte (`RN-CALIF-34`) |
| `clase` en `evaluacion.*` (salvo `evaluacion.leer`) y `boletin.*` | El cierre y el boletín son del grupo entero. `evaluacion.leer` sí lo admite para que el docente encuentre las evaluaciones de sus clases (decisión del usuario, 2026-12-22) |

## 3. Matriz recurso × acción × ámbito

| Recurso | crear | leer | actualizar | eliminar | exportar | importar | aprobar | firmar | publicar |
|---------|-------|------|------------|----------|----------|----------|---------|--------|----------|
| `configuracion_evaluacion` | `todos` | `todos` | `todos` | `todos` | — | — | — | — | — |
| `evaluacion` | `todos` | `todos`, `grupo`, `clase` | — | — | — | — | `todos`, `grupo` | — | `todos` |
| `calificacion` | — | `todos`, `grupo`, `clase`, `unidad_familiar` | `todos`, `clase` | — | — | — | — | — | — |
| `evaluacion_competencias` | — | `todos`, `grupo`, `unidad_familiar` | `todos`, `grupo` | — | — | — | — | — | — |
| `boletin` | `todos`, `grupo` | `todos`, `grupo`, `unidad_familiar` | — | — | — | — | — | `todos`, `grupo` | — |

### 3.1 Ámbito restringido: resolutores (`ADR-044 §4.2`, `ADR-063 §5.2`)

`calif` es el **dueño** de `evaluacion`, `calificacion` y `boletin` y registra sus resolutores, en `Calif\Infrastructure`, con la pertenencia que aportan `acad` y `fam_unit`. Cada resolutor devuelve una **restricción de consulta**, no un booleano.

| Par (ámbito, recurso) | Restricción |
|-----------------------|-------------|
| (`clase`, `evaluacion`) | `group_evaluations.group_id` en los grupos de `TeachingMembership::classPairsFor(u, academic_year_id)` (asignaciones docentes vivas; las tutorías no cuentan) |
| (`grupo`, `evaluacion`) | `group_evaluations.group_id IN TeachingMembership::groupIdsFor(u, academic_year_id)` |
| (`grupo`, `calificacion`) | Calificaciones (y elementos, notas de elemento) cuya evaluación de grupo cumple lo anterior |
| (`clase`, `calificacion`) | Pares (`group_id` de la evaluación de grupo, `subject_id`) ∈ `TeachingMembership::classPairsFor(u, academic_year_id)`. **Primer uso del ámbito `clase` en el producto** |
| (`unidad_familiar`, `calificacion`) | `enrollment_id IN` matrículas de los alumnos alcanzados por la persona del sujeto (`FamilyMembership`, solo vínculos **activos**; matrículas por `Alum\Domain`), **y** evaluación de grupo `cerrada` y publicada (`RN-CALIF-26`). Sobre elementos y notas de elemento: conjunto vacío |
| (`grupo`, `boletin`) | `report_cards.group_evaluation_id` en evaluaciones de grupo de `groupIdsFor`; igual para `report_card_runs` |
| (`unidad_familiar`, `boletin`) | Como (`unidad_familiar`, `calificacion`), `status = 'generado'` y emitido después del último cierre de la evaluación (`OPEN-CALIF-34` = A) y, desde `1.17-b1`, sin exigir validación (`validation_required = false`) o ya validado (`boletines-1.17-b.md` P1, `RN-CALIF-59`). Sobre `report_card_runs` y `report_card_validations`: conjunto vacío |

Reglas comunes: sujeto sin asignación docente o sin faceta de tutor legal ⇒ conjunto vacío (deniega); unión entre ámbitos de roles distintos; `deny` gana y es ciego al ámbito (`RPERM-007`, `ADR-044`); sin caché entre peticiones (`ADR-044 §4.7`); en el **historial**, el curso académico de cada matrícula se resuelve por separado (la pertenencia docente es por curso, `ADR-063 §5.4`).

**Escritura con ámbito**: `calificacion.actualizar` en `clase` comprueba el par de la **ruta** (evaluación de grupo y asignatura) contra `classPairsFor` antes de leer nada del cuerpo; fuera de ámbito ⇒ `404`.

**Acciones de tutoría con ámbito `grupo`** (`funcional.md RN-CALIF-09`, `OPEN-CALIF-30`): el resolutor (`grupo`, …) usa `groupIdsFor`, que une tutorías **y** asignaciones (`RN-ACAD-98`). Para `evaluacion.aprobar` (cerrar, reabrir), `boletin.crear` (emitir) y `boletin.firmar` (validar, una a una o en bloque), cuando el sujeto tiene la acción solo con `grupo` (sin `todos`), el servicio sancionado exige además que el grupo de la evaluación de grupo de la **ruta** o del cuerpo esté en `TeachingMembership::tutoredGroupIdsFor(u, academic_year_id)` (cambio aditivo en `acad`, `funcional.md §7.3`), antes de leer o escribir nada más; si no, `404`. Sin esta regla, un tutor de A con una asignación en B cerraría, reabriría, emitiría y validaría en B (`CA-CALIF-044`, `-065`, `-073`). La regla depende del ámbito, no del rol: vale igual para un rol personalizado con esas acciones en `grupo` (`AR-08`).

**Regla de negocio que no es permiso y se comprueba además**: evaluación `abierta` para escribir (`RN-CALIF-22`), publicación para familias (`RN-CALIF-26`), curso cerrado (`AcademicYearReadAccess`, disparador). La publicación se evalúa **dentro** del resolutor de `unidad_familiar` para que listado, detalle, historial y descarga no puedan divergir.

**Mapa cerrado de `AR-10`** (ampliación que requiere aprobación **expresa** del usuario, `OPEN-CALIF-05`): `evaluacion` → `GroupEvaluation` (servicio sancionado de evaluaciones de grupo y la validación de cierre del curso, que cuenta del centro entero); `calificacion` → `Grade`, `GradingComponent`, `ComponentGrade` (servicio de calificaciones y los vetos, que cuentan del centro entero sin ámbito de actor); `boletin` → `ReportCard`, `ReportCardRun` y, desde `1.17-b1`, `ReportCardValidation` (servicio de boletines, el trabajo de generación, que corre con el actor que pidió la emisión, y `ReportCardValidationService`; ampliación aprobada con `boletines-1.17-b.md §5`). Desde `1.16-c2`, `evaluacion_competencias` → `CompetencyResult` (servicio de valoraciones; el veto de matrícula y la comprobación de uso, que cuentan del centro entero; `OPEN-CALIF-45`). El test no ve accesos por relación ni `DB::table()`: lo cubren `CA-CALIF-012` a `-015`, `-038`, `-039`, `-043`, `-058`, `-059` (listado **y** detalle).

**El trabajo en cola no hereda permisos de una petición**: fija el centro, y genera exactamente los boletines creados por la petición ya autorizada; no vuelve a resolver ámbitos ni lee nada fuera de esos identificadores (`CA-CALIF-057`).

### 3.2 Precisiones de `1.16-b` (**APROBADO**, 2026-12-23; `funcional.md §14`)

- **Resolutores**: `CalifGrupoScopeResolver` y `CalifClaseScopeResolver` cubren desde `1.16-b` `GradingComponent` y `ComponentGrade` (`component_grades` hereda el alcance de su elemento). `CalifUnidadFamiliarScopeResolver` no se toca: ya exige `cerrada` y publicada y deniega los elementos.
- **Mapa de `AR-10`**: `evaluacion` añade el modelo `GroupEvaluationTransition`, el servicio de transiciones y la validación de cierre del curso (recuento del centro entero, sin actor); `calificacion` añade `GradingComponent` y `ComponentGrade`, el servicio de elementos y el del historial. Todo servicio con actor usa `ScopedQuery` y lleva su `arch()`.
- **`transitions`** se lee con los tres ámbitos de `evaluacion.leer`; `reason` y el actor exigen además poder reabrir esa evaluación.
- **Siembra**: `evaluacion.aprobar` y `.publicar` en `todos` a `administrador_centro` y `direccion`; `evaluacion.aprobar` en `grupo` a `tutor_grupo` (§4, sin cambios). Se añaden a las listas `CALIF_PERMISSION_*` de `ProvisionTenantDefaults`, que ya lee `calif:grant-permissions`; efecto de reejecutarlo, en `operacion.md §10`.
- **Acceso denegado, en listado y detalle**: `CA-CALIF-038`, `-039`, `-043`, `-044`, `-047` y `-049`.

## 4. Asignación en roles predefinidos (recomendación de `OPEN-CALIF-05`)

La columna «Permisos» marca la entrega de cada concesión; **hoy se siembran las de `1.16-a`, `1.16-b`, `1.16-c2` (tabla al final de esta sección), `1.17-a` y `1.17-b1` (`boletin.firmar`: `administrador_centro` en `todos` y `tutor_grupo` en `grupo`)**: las demás se añaden en la entrega que declare su permiso. Denegación por defecto (`RPERM-011`). Siembra en `ProvisionTenantDefaults` para centros nuevos y comando `calif:grant-permissions` para los existentes: idempotente, solo roles predefinidos, sin tocar personalizados, sin conceder nada si falta o está retirado algún permiso (#387). Se vuelve a ejecutar tras cada entrega que declare permisos nuevos. Ninguna regla compara estos códigos (`RN-PERM-46`, `AR-08`).

| Rol (`code`) | Permisos | Ámbito | Motivo (`§11.1`) |
|--------------|----------|--------|------------------|
| `administrador_centro` | Todos: de `1.16-a`, `configuracion_evaluacion.*`, `evaluacion.leer`, `evaluacion.crear`, `calificacion.*`; después, `evaluacion.aprobar` y `.publicar` (`1.16-b`), `boletin.leer` y `.crear` (`1.17-a`), `boletin.firmar` (`1.17-b1`) | `todos` | Gestión completa |
| `direccion` | `1.16-a`: `configuracion_evaluacion.*`, `evaluacion.leer`, `evaluacion.crear`, `calificacion.leer`. `1.16-b`: `evaluacion.aprobar`, `evaluacion.publicar`. `1.17-a`: `boletin.leer`, `boletin.crear` | `todos` | «Informes académicos, aprobaciones»; es quien publica (`REQ-CALIF-001`). Sin `calificacion.actualizar`: no pone notas de clases ajenas |
| `secretaria` | `1.16-a`: `configuracion_evaluacion.leer`, `evaluacion.leer`, `calificacion.leer`. `1.17-a`: `boletin.leer` | `todos` | «Documentación» |
| `docente` | `1.16-a`: `configuracion_evaluacion.leer`, `evaluacion.leer`, `calificacion.leer`, `calificacion.actualizar` | **`clase`** (`configuracion_evaluacion.leer` en `todos`) | «Sus clases, calificaciones». Nunca `todos` (`ADR-063 §5.4`, #471) |
| `tutor_grupo` | `1.16-a`: `evaluacion.leer`, `calificacion.leer`. `1.16-b`: `evaluacion.aprobar`. `1.17-a`: `boletin.leer`, `boletin.crear`. `1.17-b1`: `boletin.firmar` | **`grupo`** | «Acceso ampliado a su grupo: seguimiento, boletines». `evaluacion.aprobar`, `boletin.crear` y `boletin.firmar` quedan acotados a los grupos que tutoriza (`§3.1`, `RN-CALIF-09`), no a todos los de `groupIdsFor` |
| `tutor_legal` | `1.16-a`: `calificacion.leer`. `1.17-a`: `boletin.leer` | **`unidad_familiar`** | «Información de los estudiantes vinculados» (API; pantallas en `1.22`) |
| `orientador`, `estudiante`, `administrativo` y resto | — | — | Sin base suficiente en este paso (`OPEN-CALIF-05`) |

Consecuencia que el usuario debe conocer (`OPEN-CALIF-30`): un usuario con los roles `docente` y `tutor_grupo` lee con `grupo` todas las asignaturas de **todos** los grupos donde tutoriza o imparte (`RN-ACAD-98` une ambos conjuntos). Escribir calificaciones sigue acotado a sus clases, y cerrar, reabrir, emitir y validar, a los grupos que tutoriza (`RN-CALIF-09`).

Desde `1.16-c1`, sin siembra nueva: el catálogo de competencias se gobierna con `configuracion_evaluacion`, con la siembra que ese recurso ya tenía.

Desde `1.16-c2` hay además el recurso `evaluacion_competencias` (`competencias-1.16-c.md §8`, entrada de `AR-10` sobre `CompetencyResult`):

| Permiso | Ámbitos | Siembra |
|---|---|---|
| `evaluacion_competencias.leer` | `todos`, `grupo`, `unidad_familiar` (solo publicado) | `todos`: `administrador_centro`, `direccion`, `secretaria`. `grupo`: `tutor_grupo`. `unidad_familiar`: `tutor_legal` |
| `evaluacion_competencias.actualizar` | `todos`, `grupo` (solo grupos tutorizados) | `todos`: `administrador_centro`. `grupo`: `tutor_grupo` |

Desde `1.16-d2` (`OPEN-CALIF-52` = A), las rutas de la SPA `calif-grading` y `calif-academic-record` exigen `evaluacion.leer`, y los datos se piden solo con `calificacion.leer`. El enlace de la ficha usa el permiso de la ruta, de modo que `tutor_legal` no entra.

Desde `1.16-e1`, sin siembra ni permisos nuevos: la ruta de la SPA `calif-competency-catalog` exige `configuracion_evaluacion.leer`, y cada acción de la pantalla el permiso de su *endpoint*.

Desde `1.16-e2`, sin siembra ni permisos nuevos: la ruta `calif-competency-results` exige `evaluacion.leer` (así `tutor_legal`, que tiene `evaluacion_competencias.leer`, no entra); los datos se piden solo con `evaluacion_competencias.leer`, y se edita con `.actualizar` cuando el `GET` devuelve `writable`, la evaluación está abierta y el curso admite escritura.

## 5. Datos de categoría especial

**Ninguno declarado.** Las calificaciones son datos personales de menores, no categoría especial del art. 9 RGPD (afirmación de trabajo, **pendiente de validación jurídica**). Aun así se aplica auditoría de lectura por consulta (`RN-CALIF-08`), por ser menores. Dos puntos que sí rozan la categoría especial y quedan fuera: la escala adaptada (`REQ-NEAE-003`, fase 2, con permiso propio fuera de todo rol por defecto) y el comentario libre del docente, donde nada impide técnicamente escribir un dato de salud (`OPEN-CALIF-27`).

## 6. MFA

Ningún cambio: `mfa_obligatorio` es atributo del rol (`RPERM-014`) y lo decide el centro. Observación, no decisión: `evaluacion.publicar` y `boletin.firmar` son acciones con efecto hacia las familias; si el centro quiere MFA obligatorio en `direccion` y `tutor_grupo`, lo activa en el editor de roles.
