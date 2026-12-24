# REQ-CALIF · Detalle de `1.16-c` (competencias LOMLOE)

> **APROBADO** · 2026-12-23 (el usuario): «A en todo», es decir, la opción A en `OPEN-CALIF-36` a `-40` y `-42` a `-45` (`-41` ya resuelta). `1.16-c1` y `-c2` implementadas (2026-12-24); la rejilla en pantalla es `1.16-e2`.
> Es el «detalle propio» que `OPEN-CALIF-12` exigía (`funcional.md §12.3`). Cubre `REQ-CALIF-001` («evaluación por competencias (LOMLOE) con descriptores») y el soporte de `REQ-ACAD-001` punto 6. De `REQ-CALIF-004` («competencias clave») solo aporta el dato, no el informe. No reabre nada decidido.
> El texto aplica la opción decidida de cada pregunta y la cita. **[DERIVADA]** marca lo que no fija ningún requisito ni ADR. La especificación se redactó por lectura estática.

**Clasificación del paso: crítico** (`ADR-069 §4.2`): crea tablas con RLS, declara permisos y resolutores de ámbito y lee y escribe datos de menores. Revisión: Codex, `security-reviewer`, `db-reviewer`, `doc-precheck` y `doc-reviewer`.

## 1. Decisiones de partida

- **`OPEN-CALIF-12` = A** (usuario, 2026-11-14): catálogo del centro por curso académico y etapa (código, nombre y descriptores traducibles), evaluado por evaluación de grupo y matrícula con una escala cualitativa del centro.
- **Precisión de `OPEN-CALIF-12` = A** (usuario, 2026-12-23): la plataforma extrae **una vez** las competencias clave y sus descriptores del BOE y los ofrece como **plantilla** que el centro importa y adapta. Se revisa contra el BOE y advierte de que las comunidades autónomas pueden añadir contenido. **No** se siembra como catálogo obligatorio (la opción B sigue descartada).

Consecuencia que conviene conocer: el argumento contra B (mantener textos normativos) vale en parte para la plantilla. Si cambia la norma, alguien tiene que publicar una versión nueva; nada lo detecta solo.

## 2. Alcance

| Entra | No entra |
|---|---|
| Catálogo de competencias y descriptores por curso académico y etapa | Competencias **específicas** y **criterios de evaluación** por materia: el currículo LOMLOE también los evalúa, pero `OPEN-CALIF-12` descartó la opción C (competencia y asignatura) |
| Escala cualitativa por etapa | Calcular competencias a partir de las notas, o al revés: ningún requisito lo pide |
| Plantillas de Primaria, ESO y Bachillerato e importación | Infantil (`1.18`, `REQ-INF`; está por verificar si el RD 95/2022 tiene descriptores). FP y universidad: sin plantilla; el centro puede crear su catálogo a mano |
| Evaluación de cada matrícula por competencia | Contenido autonómico: lo añade el centro |
| Lectura por familias tras la publicación | Comentario por competencia [DERIVADA: no está en lo decidido, y evita otro texto libre sobre un menor] |
| Solo API | Pantallas: con `1.16-d` (§12). Boletín: `OPEN-CALIF-40`. Historial (`GET …/academic-record`): no muestra competencias; ver `RN-CALIF-95` |

## 3. Fuente de la plantilla

Comprobado por la sesión el 2026-12-23:

| Hecho | Valor |
|---|---|
| Catálogo oficial estatal descargable en formato estructurado | **No se ha encontrado** en búsqueda web. No demuestra que no exista |
| `https://huggingface.co/datasets/noeliarico/lomloe` | De un tercero. Texto estatal de Primaria y ESO, licencia «other»; según su ficha, sin Bachillerato |
| `https://github.com/ateeducacion/curriculo_lomloe_canarias` | Currículo **autonómico** de Canarias, JSON/CSV, CC BY 4.0 |
| `www.boe.es` | Permitido en el entorno el 2026-12-23, tras redactar la propuesta. Se ha comprobado la **estructura** (abajo); los textos no estaban aún extraídos. Los textos se extrajeron y compararon el 2026-12-24 (`-c1` T3; `CompetencyTemplates/README.md`) |

**La única fuente válida es el BOE**: RD 157/2022 (Primaria), RD 217/2022 (ESO) y RD 243/2022 (Bachillerato). Los conjuntos de terceros no se copian ni se usan como fuente.

**Comprobado en el BOE** (texto consolidado, 2026-12-23; recuento automático de códigos en las tablas del anexo I):

| Plantilla | Norma y columna | Descriptores |
|---|---|---|
| Primaria | RD 157/2022, «Al completar la Educación Primaria» | 34 |
| ESO | RD 217/2022, «Al completar la enseñanza básica» | 34 |
| Bachillerato | RD 243/2022, «Al completar el Bachillerato» | 38, con subcódigos `CPSAA1.1`, `1.2`, `3.1`, `3.2` y `CCEC3.1`, `3.2`, `4.1`, `4.2` |

- Cada tabla del anexo trae **dos columnas** (el nivel anterior y el de la etapa): la extracción toma solo la de la etapa.
- Ocho competencias: CCL, CP, STEM, CD, CPSAA, CC, CE y CCEC. El código es texto libre, no un patrón.
- Los descriptores se formulan «al completar» la etapa, no por curso: un alumno de 1.º se valora contra el nivel final, y la plantilla lo advierte.
- El RD 243/2022 tiene modificaciones posteriores (la última consta del 02/07/2026, RD 535/2026, sobre el art. 23.4; no se ha encontrado que toque el anexo I). La extracción anota la versión consultada.

**Extracción y verificación** (dentro de `1.16-c1`):

1. Se extrae de la versión consolidada y se anota norma, anexo, dirección, fecha de consulta y fecha de la versión.
2. Una segunda pasada independiente compara **todo** el texto en español, elemento a elemento, contra el BOE. El recuento sale de ahí, no de memoria.
3. El usuario recibe el resultado antes de que la plantilla se pueda importar. Una etapa sin verificar **no se publica**; las demás sí pueden.

## 4. Dónde vive la plantilla (`OPEN-CALIF-39`)

| | **A · Fichero versionado en el módulo** (recomendada) | **B · Tabla global de plataforma** | **C · Copia sembrada en cada centro** |
|---|---|---|---|
| Aislamiento (`INV-001`) | Sin excepción: no hay tabla | **Exige una excepción**: `TenantMigration::platformTable()` crea la tabla sin RLS y retira todo permiso a `plataforma_app`; habría que conceder lectura y justificarlo en un ADR | Sin excepción |
| Revisión del texto | En el PR, línea a línea | Fuera del código; necesita edición en el *backoffice* | Como A |
| Cambio de versión | Despliegue | En caliente | Migrar datos de cada centro |
| Encaje con lo decidido | Sí | Sí | **No**: es la siembra descartada |

Con A: un fichero de datos **inmutable** por etapa y versión en `Calif\Infrastructure` (p. ej. `CompetencyTemplates/primaria.v1.json`), leído solo a través de una interfaz propia. Una versión nueva es un fichero nuevo y las anteriores se conservan para poder comparar. Cada elemento lleva una **clave estable** (`template_key`) que no cambia entre versiones.

## 5. Modelo de datos

Convenciones de `datos.md §1`: `TenantMigration::tenantTable()` (RLS), `public_id`, `tenantForeignId()` para `academic_year_id` (disparador de `ADR-057`), FK compuestas con `tenant_id` y `academic_year_id`, solo `NO ACTION`. Las cuatro tablas son nuevas; ninguna existente cambia.

**`competency_catalogs`** (`-c1`): uno vivo por etapa.

| Campo | Tipo | Nulo | Descripción |
|---|---|---|---|
| `academic_year_id`, `education_level_id` | `bigint` | No | La etapa ya es de un curso académico |
| `grading_scale_id` | `bigint` | Sí | Escala de `acad` del mismo curso. Sin ella se edita el catálogo, pero no se evalúa |

**`competencies`** (`-c1`)

| Campo | Tipo | Nulo | Descripción |
|---|---|---|---|
| `academic_year_id`, `competency_catalog_id` | `bigint` | No | |
| `code` | `text` | No | 1-20, no traducible |
| `name_translations` | `jsonb` | No | `translatableColumn('name')`; hasta 200 por idioma |
| `position` | `integer` | No | ≥ 1 |
| `template_key`, `template_version` | `text`, `integer` | Sí | Origen. `CHECK`: ambos nulos (creada por el centro) o ninguno. Inmutables |

**`competency_descriptors`** (`-c1`): como la anterior, con `competency_id` en lugar del catálogo y `description_translations` (hasta 1.000 por idioma) en lugar del nombre.

**`competency_results`** (`-c2`): `academic_year_id`, `group_evaluation_id`, `enrollment_id`, `competency_id`, `grading_scale_id` y `scale_value_id`, todos `NOT NULL`. La FK del valor incluye la escala, como en `grades`. Sin fila = sin evaluar.

| Tabla | Índices (además del de curso académico) |
|---|---|
| `competency_catalogs` | Único parcial `(tenant_id, education_level_id)` vivo; `(tenant_id, grading_scale_id)` |
| `competencies` | Único parcial `(tenant_id, competency_catalog_id, code)` vivo |
| `competency_descriptors` | Único parcial `(tenant_id, competency_id, code)` vivo |
| `competency_results` | Único parcial `(tenant_id, group_evaluation_id, enrollment_id, competency_id)` vivo; `(tenant_id, enrollment_id)`; `(tenant_id, competency_id)`; `(tenant_id, grading_scale_id)` |

Cada FK compuesta lleva además su índice **no parcial** (`datos.md §3`) y cada padre, su único `(tenant_id, academic_year_id, id)`.

**Auditoría** (`INV-003`): los cuatro modelos son `Auditable`, política `Full` (el valor se registra, como en `Grade`; no hay texto libre sobre el alumno). Un descriptor de más de 256 caracteres queda en el rastro como `oversized` (`ADR-035`): consta el cambio, no el texto.

## 6. Reglas de negocio

### 6.1 Catálogo y escala (`-c1`)

| ID | Regla |
|---|---|
| `RN-CALIF-70` | Un catálogo vivo por etapa (`422 catalog_exists`). `RN-CALIF-01` a `-05` se aplican sin cambios: curso cerrado, padres, ámbito |
| `RN-CALIF-71` | La escala es `cualitativa`, viva y del mismo curso (`422 scale_not_qualitative`, `parent_not_found`). **Es independiente** de la escala de notas de la etapa. No se cambia ni se quita con resultados vivos (`409 scale_in_use`) |
| `RN-CALIF-72` | Código único entre los vivos de su padre (`422 code_taken`). Nombre y descripción según `ADR-062`. Topes: 30 competencias por catálogo y 30 descriptores por competencia [DERIVADA] (`422 too_many_items`) |
| `RN-CALIF-73` | Una competencia o un catálogo con resultados vivos no se borran (`409 has_results`). Sin ellos, el borrado lógico arrastra a los hijos, por instancia. Los descriptores se pueden cambiar siempre: no se evalúan (`OPEN-CALIF-37`) |
| `RN-CALIF-74` | Editar código, nombre o descriptores con resultados está permitido y auditado; cambia el texto con el que se leen también los ya publicados de ese curso [DERIVADA, mismo criterio que `RN-CALIF-17`] |
| `RN-CALIF-75` | Vetos nuevos en `acad`: no se borra una etapa con catálogo vivo, ni se borra o altera una escala asignada a un catálogo o usada en resultados. En `alum`: no se anula una matrícula con resultados vivos. Cada veto usa una clave propia (`competency_catalogs` o `competency_results`), para que el error no hable de «calificaciones» |

### 6.2 Plantilla (`-c1`)

| ID | Regla |
|---|---|
| `RN-CALIF-80` | Importar es una acción **explícita** sobre un catálogo existente y usa la última versión publicada de **su** etapa. Etapa sin plantilla ⇒ `409 template_not_available`. Nunca ocurre sola: ni al contratar, ni al desplegar, ni al crear el curso |
| `RN-CALIF-81` | Importar **solo añade**. Lo que ya existe con esa `template_key` no se toca, editado o no. Repetirlo no escribe ni audita |
| `RN-CALIF-82` | Lo que el centro **borró** no reaparece; la respuesta lo cuenta. Para recuperarlo, se crea a mano o se parte de un catálogo nuevo |
| `RN-CALIF-83` | Si el centro ya tiene un elemento propio con el mismo código, gana el suyo: no se añade el de la plantilla ni sus descriptores, y se informa |
| `RN-CALIF-84` | **Versión nueva**: nada cambia en ningún centro. Al importar, se añaden las claves nuevas y se **informa** de las que cambian de texto o desaparecen respecto a la versión importada. Actualizarlas es decisión del centro, a mano |
| `RN-CALIF-85` | Se copian solo los idiomas **activos** del centro. Si la plantilla no trae el idioma por defecto del centro, `409 template_locale_missing` y no se importa nada: `ADR-062` lo exige en todo texto (`OPEN-CALIF-38`). Un idioma activado después se traduce a mano |
| `RN-CALIF-86` | Todo o nada, en una transacción con el catálogo bloqueado `FOR UPDATE`. Escribe por instancia (`AR-15`) |
| `RN-CALIF-87` | La consulta de la plantilla incluye norma, fecha de la versión y dos avisos traducidos: «las comunidades autónomas pueden añadir o concretar contenido; revísalo» y, en en/de/fr, «traducción no oficial» |

### 6.3 Evaluación (`-c2`)

| ID | Regla |
|---|---|
| `RN-CALIF-90` | Un resultado es (evaluación de grupo, matrícula, competencia), con un valor vivo de la escala del catálogo de la etapa. Matrícula activa en el grupo (`422 enrollment_not_in_group`); competencia viva de ese catálogo (`422 competency_not_in_catalog`); valor de la escala (`422 value_not_in_scale`). Sin catálogo o sin escala ⇒ `409 competencies_not_configured` |
| `RN-CALIF-91` | Solo con la evaluación `abierta` (`409 evaluation_closed`). Al cerrar, los resultados son definitivos; al reabrir, vuelven a editarse. No hay estado propio |
| `RN-CALIF-92` | Escritura por conjunto, todo o nada, idempotente. `scale_value: null` borra; lo no enviado no se toca. Tope de 1.000 elementos |
| `RN-CALIF-93` | **Bloqueos**, en el orden de `RN-CALIF-33`: curso y grupo `FOR SHARE` → evaluación `FOR SHARE` → bloqueo de aviso por evaluación, con espacio de clave propio → catálogo `FOR SHARE` → escala → matrículas `FOR SHARE`. Toda escritura del catálogo lo toma `FOR UPDATE`. No frena a quien pone notas |
| `RN-CALIF-94` | **Quién escribe** (`OPEN-CALIF-36`): con `todos`, cualquiera; con solo `grupo`, el grupo debe estar en `tutoredGroupIdsFor()` (extiende `RN-CALIF-09`). Si no, `404`, antes de leer el cuerpo |
| `RN-CALIF-95` | **Familias**: solo de alumnos con vínculo activo y con la evaluación `cerrada` y publicada (`RN-CALIF-26`). Se comprueba **dentro** del resolutor. Lo no publicado responde como inexistente. La reapertura lo retira. La familia obtiene el identificador de la evaluación por el historial, que en `-c2` T3 lista también las evaluaciones publicadas en las que el alumno solo tiene competencias, sin asignaturas [DERIVADA] |
| `RN-CALIF-96` | **Cierre** (`OPEN-CALIF-42`): si la evaluación tiene algún resultado, o es `final`, y hay catálogo con escala, faltar alguno exige el mismo `confirm_missing`. Si faltan notas: `409 missing_grades`, como hoy, con `missing_competencies` añadido a `params`. Si solo faltan competencias: `409 missing_competencies`. Solo recuentos. El registro de transiciones sigue guardando solo `missing_grades`: las competencias pendientes al confirmar no quedan anotadas [DERIVADA: no se altera la tabla] |
| `RN-CALIF-97` | Una evaluación `cerrada` muestra solo las competencias con algún resultado en ella: las añadidas después no aparecen como «sin evaluar» |
| `RN-CALIF-98` | Lectura con una fila `read` por consulta, antes de responder y sin valores (`RN-CALIF-08`; finalidades de `api.md §2.2`). El `PUT` devuelve solo lo enviado y no deja fila `read` |
| `RN-CALIF-99` | Cambio de grupo o baja: los resultados se quedan en la evaluación de origen (como `RN-CALIF-37`) |

La validación de cierre del curso académico (`RN-CALIF-28`) no cambia.

## 7. API

Convenciones de `api.md §1` y límite de escrituras existente. Códigos con prefijo `calif.`. OpenAPI en la misma entrega.

| Verbo y ruta | Permiso | Notas |
|---|---|---|
| `GET /competency-templates` | `configuracion_evaluacion.leer` | Filtro `stage`. Contenido, versión, norma y avisos |
| `GET`, `POST /competency-catalogs` | `….leer`, `….crear` | Filtros `academic_year`, `education_level`. Alta: `education_level`, `grading_scale?` |
| `GET`, `PATCH`, `DELETE /competency-catalogs/{id}` | `….leer`, `.actualizar`, `.eliminar` | Detalle con competencias y descriptores. `PATCH`: solo `grading_scale` |
| `POST /competency-catalogs/{id}/template-import` | `….crear` | `200` con `added`, `unchanged`, `skipped_deleted`, `code_conflicts` y `changed_in_template` (códigos) |
| `POST /competency-catalogs/{id}/competencies` | `….crear` | `201` |
| `PATCH`, `DELETE /competencies/{id}` | `….actualizar`, `.eliminar` | `code`, `name_translations`, `position` |
| `PUT /competencies/{id}/descriptors` | `….actualizar` | Conjunto completo por `public_id`, como los elementos ponderados |
| `GET /group-evaluations/{id}/competency-results` (L) | `evaluacion_competencias.leer` | Matrículas × competencias, con textos y escala: quien evalúa no necesita permiso de configuración. Tope 2.000 celdas |
| `PUT /group-evaluations/{id}/competency-results` | `evaluacion_competencias.actualizar` | `results`: lista de `{enrollment, competency, scale_value \| null}` |

**Códigos nuevos**: `409` `has_results`, `template_not_available`, `template_locale_missing`, `competencies_not_configured`, `missing_competencies`; `422` `catalog_exists`, `scale_not_qualitative`, `code_taken`, `competency_not_in_catalog`, `duplicate_result`, `results_required`. El mensaje actual de `scale_in_use` habla de calificaciones: se revisa para que valga también aquí.

Con el módulo desactivado, `403 module-disabled` en todas.

## 8. Permisos

El **catálogo** reutiliza `configuracion_evaluacion` (`permisos.md §1` ya lo preveía).

La **evaluación** estrena el recurso `evaluacion_competencias`. No sirve `calificacion.actualizar`: excluye `grupo` a propósito (un tutor de grupo no pone notas de asignaturas ajenas, `RN-CALIF-34`), y añadírselo abriría justo eso.

| Permiso | Ámbitos | Siembra |
|---|---|---|
| `evaluacion_competencias.leer` | `todos`, `grupo`, `unidad_familiar` | `todos`: `administrador_centro`, `direccion`, `secretaria`. `grupo`: `tutor_grupo`. `unidad_familiar`: `tutor_legal` |
| `evaluacion_competencias.actualizar` | `todos`, `grupo` | `todos`: `administrador_centro`. `grupo`: `tutor_grupo` |

- Ninguno es de categoría especial. `docente` no recibe nada (`OPEN-CALIF-43`). Ninguna regla compara roles (`AR-08`).
- **Resolutores**: `CalifGrupoScopeResolver` ya se instancia por recurso; se amplía a este (lectura con `groupIdsFor`). `CalifUnidadFamiliarScopeResolver` tiene fijo el recurso `calificacion`: hay que parametrizarlo o crear otro, con la misma condición de publicación.
- **`AR-10`**: entrada nueva `evaluacion_competencias` → `CompetencyResult`, con su servicio (usa `ScopedQuery`) y los recuentos sin actor (vetos, cierre, uso de escala). Exige aprobación expresa (`OPEN-CALIF-45`).
- Tras cada entrega, `platform:sync-registry`; tras `-c2`, también `calif:grant-permissions`.

## 9. Cambios en otros módulos (`OPEN-CALIF-45`)

| Módulo | Cambio | Motivo |
|---|---|---|
| `acad` | Añadir `competency_catalogs` y `competency_results` a la lista de dependientes de `StructureErrors`, con su texto en cuatro idiomas | `orderedDependents()` descarta las claves que no conoce: sin esto, el `409` saldría sin decir por qué |
| `alum` | Texto en cuatro idiomas del veto `competency_results`, si su lista de claves es cerrada (se confirma en el briefing de `-c1` T1) | Anulación de matrícula |
| `Core` | Siembra (`ProvisionTenantDefaults`) | Permisos nuevos |

Se consumen sin cambios `EducationLevelDirectory` (ya da `stage`), `GradingScaleDirectory`, `EnrollmentRoster`, `TeachingMembership`, `FamilyMembership` y `PersonDirectory`.

## 10. Otros aspectos

- **Protección de datos**: son datos personales de menores, no de categoría especial (afirmación de trabajo, **pendiente de validación jurídica** como `permisos.md §5`). Base legal: `OPEN-CALIF-27`. Retención y supresión: las de `grades` (`datos.md §5`). La plantilla y el catálogo no contienen datos personales. En desarrollo, solo datos sintéticos.
- **Curso siguiente**: el catálogo **no se copia solo**. `calif` no participa todavía en la apertura de curso (`OPEN-CALIF-16`). Hasta entonces, cada curso hay que volver a importar y **repetir las adaptaciones** (`OPEN-CALIF-44`).
- **Idiomas**: los textos propios van por `lang/*` en cuatro idiomas (`INV-009`). El contenido del catálogo es contenido del centro (`ADR-062`) y se muestra con su cadena de reserva.
- **Accesibilidad**: la API envía código, nombre y etiqueta de cada valor, para que la pantalla no dependa del color, y el idioma real del texto cuando sale de la reserva. Los criterios WCAG 2.2 AA son de la pantalla (`1.16-d`).
- **Reversión**: desplegar la imagen anterior y dejar las tablas. Las migraciones solo crean tablas vacías. Sin variables de entorno, colas ni tareas nuevas.

## 11. Criterios de aceptación

**`1.16-c1`**

- **`CA-CALIF-100`** *Dado* una etapa sin catálogo, *cuando* se crea dos veces, también a la vez, *entonces* una `201` y otra `422 catalog_exists`, nunca `500`; el alta queda auditada.
- **`CA-CALIF-101`** *Dado* una escala numérica, mixta o de otro curso académico, *cuando* se asigna, *entonces* `422` y nada cambia; con una cualitativa del curso, `200`.
- **`CA-CALIF-102`** *Dado* un catálogo vacío, *cuando* se importa la plantilla dos veces, *entonces* la primera añade todos sus elementos, con clave y versión, y la segunda responde `added: 0` sin escribir ni auditar.
- **`CA-CALIF-103`** *Dado* un catálogo importado donde el centro editó un nombre, borró una competencia y creó otra propia, *cuando* se vuelve a importar, *entonces* las tres cosas siguen igual y la borrada aparece en `skipped_deleted`.
- **`CA-CALIF-104`** *Dado* una versión nueva (de prueba) con una clave añadida, otra cambiada y otra retirada, *cuando* se despliega, *entonces* ningún catálogo cambia; *cuando* se importa, *entonces* solo se añade la nueva y se informa de las otras dos.
- **`CA-CALIF-105`** *Dado* un centro con idioma por defecto `de` y una plantilla de prueba sin alemán, *cuando* importa, *entonces* `409 template_locale_missing` y no se escribe nada; con alemán, solo se guardan los idiomas activos.
- **`CA-CALIF-106`** *Dado* un código propio igual a uno de la plantilla, *cuando* se importa, *entonces* se conserva el del centro y consta en `code_conflicts`. *Dado* una etapa de FP, `409 template_not_available`.
- **`CA-CALIF-107`** *Dado* un centro nuevo o recién contratado, *entonces* no tiene ningún catálogo.
- **`CA-CALIF-108`** (integridad) *Dado* cada fichero publicado, *cuando* corre el test, *entonces* tiene norma, dirección, fechas y marca de verificación, claves y códigos sin repetir y los idiomas acordados completos.
- **`CA-CALIF-109`** *Dado* un catálogo vivo, *cuando* se borra su etapa o se altera su escala en `acad`, *entonces* `409` que nombra al dependiente.
- **`CA-CALIF-110`** (acceso, listado **y** detalle) *Dado* un usuario sin `configuracion_evaluacion`, `403`; *dado* un identificador de otro centro, `404`; *dado* un curso cerrado sin `curso_historico.leer`, `404`, y escribir en él, `409`. Las tablas pasan `IsolationBatteryTest`.

**`1.16-c2`**

- **`CA-CALIF-120`** *Dado* el tutor de A que además da clase en B, *cuando* evalúa competencias en A, *entonces* `200`; *cuando* lo intenta en B, `404` como inexistente y nada se escribe; puede leer las dos.
- **`CA-CALIF-121`** *Dado* una matrícula de otro grupo, una competencia de otra etapa o un valor de otra escala, *cuando* se guarda el conjunto, *entonces* `422` en ese elemento y no se escribe **ninguno**.
- **`CA-CALIF-122`** *Dado* un `PUT` igual a lo guardado, *entonces* `200` sin escritura ni auditoría; con `null`, el resultado desaparece y queda auditado.
- **`CA-CALIF-123`** (dos procesos reales) *Dado* dos `PUT` simultáneos, ambos `200` y un solo resultado por celda; *dado* un cierre simultáneo, el `PUT` entra antes o recibe `409`.
- **`CA-CALIF-124`** *Dado* una evaluación sin publicar, *cuando* la familia pide los resultados, *entonces* `404`; publicada, solo ve los de su hijo; reabierta, `404` otra vez; con el vínculo revocado, `404`.
- **`CA-CALIF-125`** *Dado* una evaluación parcial sin ningún resultado, *cuando* se cierra, *entonces* las competencias no intervienen; con alguno, o si es `final`, `409` con el recuento, y `200` con `confirm_missing`.
- **`CA-CALIF-126`** *Dado* resultados vivos, *cuando* se borra la competencia o el catálogo, se cambia la escala o se anula la matrícula, *entonces* `409` y nada cambia.
- **`CA-CALIF-127`** *Dado* una evaluación cerrada, *cuando* se añade una competencia al catálogo, *entonces* su lectura no cambia.
- **`CA-CALIF-128`** *Dado* un `200` de lectura, hay **una** fila `read` sin valores; un `403` o `404` no deja ninguna.
- **`CA-CALIF-129`** *Dado* un `docente` sin tutoría, *cuando* lee o escribe competencias, *entonces* `403`. La siembra es exactamente la de §8 y el comando no toca roles personalizados.
- **`CA-CALIF-130`** (aislamiento, curso cerrado) Como `CA-CALIF-110`, sobre los resultados.

### E2E real (`CLAUDE.md §3`)

*Spec* HTTP nuevo, con cookie y CSRF, `alum-timetable-competencias-http-real.spec.ts`, en la lista `alum-http` de `e2e-real-alum.sh`; su recuento se suma en `apps/web/e2e/e2e-real-esperados.json`. Usa su propia evaluación de grupo y la deja publicada, para no bloquear los *specs* que cierran el curso.

- **`-c1`**: crear catálogo → importar → editar un nombre → reimportar (sigue editado) → denegación a un docente y desde el otro centro.
- **`-c2`**: evaluar como tutor de grupo → `404` en el grupo que no tutoriza → la familia no ve nada → cerrar → escribir (`409`) → publicar → la familia ve solo lo de su hijo → reabrir → deja de verlo → cerrar y publicar.

**Roturas deliberadas; cada una debe ponerlo en rojo:** que la importación sobrescriba lo existente; usar `groupIdsFor()` en lugar de `tutoredGroupIdsFor()`; quitar la condición de publicación familiar; quitar la comprobación de `abierta`. La simultaneidad y las versiones de plantilla se prueban en Pest, no aquí.

## 12. Partición

No cabe en tres tramos: **dos entregas**. `-c2` depende de `-c1` T2, no de los textos del BOE.

| Entrega | Tramo | Contenido |
|---|---|---|
| **`1.16-c1`** Catálogo y plantilla | T1 | Tres tablas, modelos, auditoría, vetos y cambio en `acad` |
| | T2 | *Endpoints* del catálogo, motor de importación con una plantilla **de prueba** y E2E |
| | T3 | Textos reales: extracción, verificación, traducción y avisos. Los cuatro idiomas (`OPEN-CALIF-38` = A), con la lista de textos traducidos para el usuario |
| **`1.16-c2`** Evaluación | T1 | `competency_results`, permisos, resolutores, `AR-10` y siembra |
| | T2 | Lectura y escritura, vetos, cierre y concurrencia |
| | T3 | Visibilidad de familias, E2E y documentación de los cinco ficheros |

**Pantallas**: van con `1.16-d`, que debe ampliarse con dos (catálogo por etapa con importación, y rejilla de competencias). La rejilla es de edición y entra en la misma aprobación que la de notas (`funcional.md §10.2`). `1.16-d` puede no caber entonces en tres tramos: se redimensiona al detallarla. Si se hace antes que `-c`, estas pantallas necesitan entrega propia.

## 13. Preguntas (todas decididas)

**Decididas por el usuario el 2026-12-23: opción A en todas.** Se conservan las alternativas como registro.

### Bloqueaban

| ID | Pregunta | Opciones | Recomendación e impacto | Bloquea |
|---|---|---|---|---|
| `OPEN-CALIF-36` | ¿Quién pone la valoración de las competencias de cada alumno? | **A** el tutor del grupo, recogiendo lo que acuerda el equipo docente. **B** cada profesor pone la suya. **C** jefatura de estudios | **A**: una valoración por alumno y una persona responsable. B obliga a inventar cómo se combinan opiniones distintas y multiplica el trabajo. C aleja la decisión de quien conoce al alumno. El administrador del centro podrá corregir en todo caso. En el BOE: en Primaria el equipo docente, coordinado por el tutor, valora de forma colegiada el progreso (RD 157/2022); en ESO la evaluación es colegiada (RD 217/2022); en Bachillerato la adquisición de las competencias la decide el profesorado de cada materia (RD 243/2022), así que ahí A es una simplificación | `-c2` |
| `OPEN-CALIF-37` | ¿Se valora cada competencia entera o cada uno de sus descriptores? | **A** la competencia; los descriptores se muestran como guía. **B** cada descriptor | **A**: son pocas valoraciones por alumno. B multiplica las casillas por alumno y obliga a decidir cómo se resumen. Pasar después de A a B es ampliar; al revés se pierden datos | `-c2` |
| `OPEN-CALIF-38` | El BOE está en español. ¿En qué idiomas damos la plantilla? | **A** en los cuatro, avisando de que en, de y fr son traducciones no oficiales nuestras. **B** solo en español; cada centro traduce. **C** nombres en cuatro idiomas y descriptores en español | **A**: las familias reciben la información en su idioma. Con B o C, un centro cuyo idioma principal no sea el español **no podría importarla**. Te avisaríamos con la lista de textos traducidos (`ADR-097`) | `-c1` T3 |
| `OPEN-CALIF-39` | ¿Dónde guardamos la plantilla? | **A** en un fichero dentro del programa. **B** en una tabla común a todos los centros | **A**: el texto se revisa como el código y no abre ninguna excepción en la separación entre centros. A cambio, actualizarla exige publicar una versión. B permite cambiarla al momento, pero necesita esa excepción y una pantalla de administración | `-c1` T2 |
| `OPEN-CALIF-42` | ¿Hay que valorar competencias en todas las evaluaciones? ¿Qué pasa si faltan al cerrar? | **A** es opcional; al cerrar se avisa si es la evaluación final o si se empezó y quedó a medias, y se puede cerrar confirmando. **B** nunca se avisa. **C** se impide cerrar | **A**: hay centros que solo las valoran a final de curso, y así no se olvidan. C bloquearía a quien no las usa | `-c2` T2 |
| `OPEN-CALIF-45` | Hacen falta un permiso nuevo («evaluación de competencias»), su entrada en la lista cerrada de datos con acceso restringido y un cambio menor en el módulo académico para que explique por qué no deja borrar una etapa. ¿Lo apruebas? | **A** sí (§8 y §9). **B** reutilizar el permiso de calificaciones | **A**: con B, dar esta tarea al tutor le permitiría también cambiar notas de asignaturas que no imparte | `-c1` T1, `-c2` T1 |

**`OPEN-CALIF-41`** (cómo obtener el texto del BOE): **resuelta** el 2026-12-23; el usuario permitió `www.boe.es` en el entorno.

### No bloqueaban

| ID | Pregunta | Recomendación e impacto |
|---|---|---|
| `OPEN-CALIF-40` | ¿Salen las competencias en el boletín en PDF? ¿Cuándo? **A** sí, en una entrega pequeña posterior a `1.17-a` y `-c2`. **B** no. **C** ya, dentro de `1.17-a` | **A**: apartado que solo aparece si hay valoraciones. Hoy `RN-CALIF-53` cierra el contenido del boletín, así que requiere tu decisión. C retrasa los boletines. Los ya emitidos no cambian |
| `OPEN-CALIF-43` | ¿Ven las competencias los profesores que dan clase al grupo sin ser su tutor? **A** no por defecto. **B** sí, solo consulta | **A**: mínimo acceso, y el centro puede concederlo por rol (con ámbito `grupo`). Si el equipo docente las decide junto, B también es razonable |
| `OPEN-CALIF-44` | Al abrir el curso siguiente, ¿se copia el catálogo adaptado? **A** sí, en la entrega ya prevista en `OPEN-CALIF-16`. **B** no, se importa cada año | **A**, y antes del primer cambio de curso real: con B, el centro pierde cada año sus adaptaciones. Nunca se copian valoraciones de alumnos |

## 14. No verificado

- Los textos en español se extrajeron y compararon con el BOE el 2026-12-24 (§3). Las traducciones `en`, `de` y `fr` son propias y no se han cotejado con la versión oficial europea.
- El entorno de esta redacción no tenía buscador: los números libres de `OPEN-CALIF`, `RN-CALIF` y `CA-CALIF` se comprobaron leyendo los seis ficheros de esta carpeta (máximos previos: `-35`, `-60` y `-092`), no el resto del repositorio. La sesión lo confirma con `grep`.
- Del código se han leído, entre otros, `CalifServiceProvider`, las rutas, los resolutores, `GradeService`, `TenantMigration`, `StructureErrors` y las interfaces de `Acad\Domain` citadas. La revisión de documentación leyó `GroupEvaluationTransitionService`: `close()` admite el enganche de `RN-CALIF-96`.
- Si la imagen de la API empaqueta ficheros `.json` dentro de `app/`: se comprueba en `-c1` T2.
