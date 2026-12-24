# REQ-CALIF · Interfaz de `1.16-d` (pantallas del personal y E2E real)

> **Estado: APROBADA** (2026-12-23, el usuario): `OPEN-CALIF-50`, `-51` y `-52` resueltas con la opción A. Desarrolla `funcional.md §10`. Se implementa en `1.16-d1` (API H1-H5, configuración y evaluaciones de grupo, con su E2E) y `1.16-d2` (rejilla e historial, con su E2E).
>
> **Clasificación del paso: crítico** (`ADR-069 §4.2`): pinta y escribe calificaciones y comentarios de menores, añade rutas con `meta.permissions` y, si se aprueba `OPEN-CALIF-51`, modifica respuestas de *endpoints* existentes.
>
> **Dependencias**: `1.16-a` y `1.16-b`, implementadas. No depende de `1.16-c`.
>
> **Método**: lectura estática de especificación y código; no se ha ejecutado nada. **[DERIVADA]** = decisión de esta especificación, revisable. **[HUECO]** = la API actual no lo da (§3).

## 1. Alcance

Entran las cuatro rutas de `funcional.md §10.1`, el enlace al historial desde la ficha del alumno y su E2E real. Quedan fuera los boletines (`1.17`), las competencias (`1.16-c`; `competencias-1.16-c.md` cuenta con llevar sus pantallas en `1.16-d`: al estar excluidas por este encargo, **necesitan una entrega propia**), la vista de familias (`1.22`) y los bloques de panel (`1.21`).

| Ruta | Nombre | `meta.permissions` | Menú |
|---|---|---|---|
| `/evaluacion/configuracion` | `calif-config` | `configuracion_evaluacion.leer` | «Configuración de evaluación», sección `administracion` |
| `/evaluacion/grupos` | `calif-group-evaluations` | `evaluacion.leer` | «Evaluaciones», sección `inicio`, `shortcut: true` |
| `/evaluacion/grupos/:id` | `calif-grading` | `calificacion.leer` (o lo que resulte de `OPEN-CALIF-52`) | No; `breadcrumbParent` a la anterior |
| `/evaluacion/alumnos/:id` | `calif-academic-record` | Ídem | No; se llega desde la ficha |

Todas llevan `academicYearScoped: true`.

**Menú** [DERIVADA]: `OPEN-CALIF-29` recomienda la «sección académica existente», pero **esa sección no existe**: el catálogo cerrado es `inicio`, `cuenta` y `administracion` (`ADR-053 §4.2`, `navigation/sections.ts`). Se usa el reparto que ya siguen `asistencia` (uso diario en `inicio`) y `acad` (configuración en `administracion`), sin ampliar el catálogo.

**Clics** (`RNF-UX-006`): panel → «Evaluaciones» (1) → evaluación (2) → asignatura, solo si hay varias (3). Historial: Alumnado (1) → alumno (2) → «Historial académico» (3). Configuración: 1.

**Módulo web**: `apps/web/src/modules/calif/` con las piezas de `AR-11`, más el registro en `navigation/modules.ts` (detrás de `asistencia`) y en `i18n/index.ts`.

## 2. Reglas comunes

| # | Regla |
|---|---|
| IU-1 | Cada acción se muestra solo si `/me.permissions` contiene su permiso (`RN-CORE-61`) **y** el recurso dice que alcanza ese objeto (H2, H3). No se pide un *endpoint* sin su permiso (`RN-CORE-62`). Nunca se mira el código de rol. |
| IU-2 | Rejilla, elementos e historial dejan fila de auditoría `read` en cada consulta: se piden por acción del usuario, sin sondeo, precarga ni recarga al recuperar el foco. |
| IU-3 | Notas, comentarios y nombres no se guardan en el navegador ni van en la URL, en `history.state` ni en el título de página. No hay borradores locales. |
| IU-4 | Curso académico `cerrado` o `archivado`: aviso de solo lectura y ninguna acción de escritura. |
| IU-5 | Estados: carga (`LoadingState`), vacío con texto propio, error con «Reintentar», `404` «no encontrado», `403` según el tratamiento común (recarga `/me`). |
| IU-6 | Los errores muestran el texto traducido que envía el servidor: `422` junto a su campo, `409` y `429` en un aviso `role="alert"`. Un `429` indica la espera de `Retry-After` y no reintenta. Lo escrito no se pierde. |
| IU-7 | Listados con `src/data-table` en modo `page` (`RN-CORE-53`), 25 por página y estado en la URL. Sin búsqueda ni exportación: la API no las ofrece (`api.md §6`, `§7`). |
| IU-8 | Todo texto en es, en, de y fr. Decimales con el separador del idioma; llegan como cadena y **no se redondean**. |

## 3. Huecos de API

Comprobados en los *Resources* y controladores. Las propuestas son **aditivas, de solo lectura, sin migración, permiso ni *endpoint* nuevos**; se aplican si se aprueba `OPEN-CALIF-51`. Cada una exige OpenAPI y Pest, y se resuelve por lotes, sin una consulta por fila.

| # | Qué falta | Consecuencia | Propuesta mínima |
|---|---|---|---|
| **H1** | `GET /group-evaluations` y `/{id}` dan período y grupo solo como identificador | `tutor_grupo` no tiene `configuracion_evaluacion.leer`: no puede saber qué evaluación está abriendo | `evaluation_period_name`, `evaluation_period_kind` y `group_name`, junto a los campos actuales |
| **H2** | `subjects[]` de `GET /group-evaluations/{id}` son **todas** las del grupo, sin decir cuáles puede leer o escribir el usuario; `/me.permissions` no lleva ámbito | El docente vería asignaturas ajenas (rejilla vacía), y quien es docente y tutor vería campos editables cuyo guardado da `404`. Sin esto, la única forma de saberlas es pedir la rejilla entera, con más datos de los necesarios y tope de 2.000 celdas | `readable` y `writable` (booleanos) en cada elemento de `subjects[]`, con la misma regla que ya aplican la lectura y el `PUT` |
| **H3** | Nada indica si el usuario puede cerrar o reabrir **esa** evaluación (`RN-CALIF-09`) | El tutor ve también grupos donde solo imparte: el botón daría `404` | `can_approve` (booleano) en listado y detalle |
| **H4** | El historial (`GET /students/{id}/academic-record`) solo trae identificadores de curso académico, período, grupo y asignatura | Ilegible. Resolverlos en cliente pide varias llamadas por curso y falla para el tutor | `academic_year_code`, `evaluation_period_name`, `evaluation_period_kind`, `group_name`, `subject_code` y `subject_name` |
| **H5** | La rejilla no distingue la matrícula que ya no está activa, aunque muestra su fila si tiene notas (`RN-CALIF-37`) | Se ofrece editar una fila que da `422 enrollment_not_in_group`, y ese error tumba el guardado de toda la clase | `enrollment_active` (booleano) en cada fila de la rejilla y de los elementos |

**Límites que no se piden cubrir**: la rejilla no trae la ficha del alumno, así que no enlaza al historial (se llega desde la ficha) [DERIVADA]; y no hay control de versión: si dos personas editan la misma celda gana la última escritura. Se reduce enviando solo filas modificadas, y se dice en el manual.

## 4. `calif-config`: configuración

Dos bloques en una página: **Períodos de evaluación** y **Escalas por etapa**.

| Dato o acción | *Endpoint* | Permiso |
|---|---|---|
| Listar períodos | `GET /evaluation-periods` (`academic_year`, `education_level`) | `configuracion_evaluacion.leer` |
| Crear, editar, borrar período | `POST`, `PATCH`, `DELETE /evaluation-periods` | `….crear`, `.actualizar`, `.eliminar` |
| Listar asignaciones | `GET /grading-scale-assignments` | `….leer` |
| Asignar, cambiar escala, quitar | `POST`, `PATCH`, `DELETE /grading-scale-assignments` | `….crear`, `.actualizar`, `.eliminar` |
| Abrir evaluaciones de un período | `POST /evaluation-periods/{id}/group-evaluations` | `evaluacion.crear` |
| Publicar en bloque un período | `POST /evaluation-periods/{id}/publication` | `evaluacion.publicar` |
| Etapas, asignaturas, grupos | `GET /education-levels`, `/subjects`, `/groups` | `estructura_academica.leer` |
| Períodos lectivos, escalas | `GET /academic-periods`, `/grading-scales` | `configuracion_academica.leer` |

- **Selectores degradados**: si un rol personalizado no tiene los permisos de las dos últimas filas, no se piden; la columna muestra «Nombre no disponible» y el alta queda deshabilitada con el texto del permiso que falta. Los roles sembrados sí los tienen.
- **Alta de período** (diálogo): etapa, tipo, período lectivo (solo si el tipo es `parcial`), nombre por idioma y posición opcional. En edición solo cambian nombre y posición; el resto se ve como texto.
- **Escala por etapa**: cada etapa muestra su escala y, debajo, sus excepciones por asignatura. Una etapa sin escala lleva el aviso «Sin escala no se pueden abrir evaluaciones».
- **Abrir evaluaciones** (diálogo): «Todos los grupos de la etapa» (`all: true`) o casillas por grupo. Avisa antes de confirmar: «**Una evaluación abierta no se puede borrar**: si te equivocas, tendrás que cerrarla y publicarla para poder cerrar el curso». Al terminar dice cuántas se han creado; las que ya existían no cuentan.
- **Publicar en bloque**: `ConfirmDialog` con «Las familias podrán ver estas calificaciones»; el resultado muestra `published`, `already_published` y `still_open`.
- **Borrar**: siempre con confirmación.

**Vacíos**: «Aún no hay períodos de evaluación en este curso» y «Ninguna etapa tiene escala asignada», con su acción si hay permiso.

**Errores propios**: `409 has_dependents` (período en uso), `scale_in_use`, `scale_not_assigned` (con enlace al bloque de escalas); `422 evaluation_period_exists`, `academic_period_required`, `assignment_exists`, `subject_not_in_level`, `group_not_in_level` (este en su casilla, por `groups.<n>`; no se abre ninguno).

## 5. `calif-group-evaluations`: evaluaciones de grupo

**Datos**: `GET /group-evaluations` (`evaluacion.leer`). El servidor ya limita las filas al ámbito.

| Columna | Contenido |
|---|---|
| Evaluación | Período y tipo **[HUECO H1]**; cabecera de fila y enlace a `calif-grading` |
| Grupo | `group_name` **[HUECO H1]** |
| Estado | «Abierta» o «Cerrada», con texto |
| Publicación | «Publicada el …» o «Sin publicar» |
| Acciones | Cerrar, reabrir, publicar, ver registro |

**Filtros**: estado, publicada, grupo (`GET /groups`, con `estructura_academica.leer`) y período (`GET /evaluation-periods`, solo con `configuracion_evaluacion.leer`; sin él, el filtro no aparece). Sin columnas ordenables salvo la fecha de creación, única que admite la API.

| Acción | Visible si | Flujo |
|---|---|---|
| **Cerrar** | `evaluacion.aprobar`, `can_approve` **[H3]**, abierta | Confirmación y `POST …/closure`. Si responde `409 missing_grades`, segunda confirmación con «Faltan N calificaciones» y reenvío con `confirm_missing: true`. **Nunca** se envía `confirm_missing` en el primer intento |
| **Reabrir** | Ídem, cerrada | Diálogo con motivo obligatorio (1-500). Si estaba publicada: «Se retirará la publicación: las familias dejarán de verla». `POST …/reopening` |
| **Publicar** | `evaluacion.publicar`, cerrada, sin publicar | Confirmación con «Las familias podrán ver las calificaciones». `POST …/publication` |
| **Registro** | `evaluacion.leer` | Panel lateral con `GET …/transitions`; motivo y autor solo si el servidor los envía |

Las cuatro están también en la cabecera de `calif-grading`. Tras una acción se actualiza la fila con la respuesta, sin recargar la lista. `409 already_closed` o `not_closed` (otra persona se adelantó): mensaje y recarga de esa evaluación.

**Vacíos**: sin filtros, «No hay evaluaciones abiertas en los grupos que puedes ver», y con `evaluacion.crear` y `configuracion_evaluacion.leer`, enlace a configuración; con filtros, el texto común con «Quitar filtros».

## 6. `calif-grading`: rejilla de calificación

### 6.1 Carga

1. `GET /group-evaluations/{id}` (`evaluacion.leer`): cabecera, estado y asignaturas con `readable` y `writable` **[H2]**.
2. Selector de asignatura con las legibles. Va en `?subject=`. Por defecto, la primera escribible; si no hay, la primera legible. Con una sola, se muestra como texto.
3. `GET …/grades?subject=` (`calificacion.leer`): **una clase cada vez** [DERIVADA: minimiza lo leído y no llega al tope de celdas].

Los elementos ponderados no se piden hasta desplegar su sección (IU-2).

**Vacíos**: «Este grupo no tiene alumnado matriculado» · «No tienes ninguna asignatura en este grupo». Con la escala sin asignar (`grading_scale: null`), solo lectura y el aviso de que falta configurarla.

### 6.2 Modo

Es **editable** si se dan todas: `calificacion.actualizar`, `writable`, evaluación abierta, curso escribible y escala asignada. Si no, se pinta como texto con el motivo encima («La evaluación está cerrada», «Solo puedes consultar esta asignatura»…). Dirección, secretaría y tutoría ven siempre el modo texto. Una fila con `enrollment_active: false` **[H5]** se muestra en texto con «Baja en el grupo», y nunca se envía.

### 6.3 Columnas y edición

| Columna | Edición |
|---|---|
| Alumno | Cabecera de fila |
| Calificación | Escala numérica: campo de texto con `inputmode="decimal"`, admite coma y punto y envía punto. Escala cualitativa: `select` con los valores de la escala y «Sin calificar» |
| Resultado | Etiqueta y «Superada» / «No superada», con texto. Con cambios sin guardar muestra «Pendiente de guardar»: lo decide el servidor |
| Propuesta | `calculated_value`, solo si existe, con «Usar propuesta» |
| Comentario | Botón «Añadir» o «Editar comentario» que abre un panel, con el aviso «**No incluyas datos de salud ni de necesidades educativas: el comentario lo verán las familias**» (`OPEN-CALIF-27`) |
| Estado | «Guardada», «Sin guardar», «Error», y «Provisional» o «Definitiva» |

**Teclado** [DERIVADA]: es una tabla de controles de formulario, no un `role="grid"` (precedente `REQ-PERM §20.8.1`). `Tab` recorre los controles en orden de lectura. En el campo numérico, `Enter` y flecha abajo pasan a la fila siguiente, y `Mayús+Enter` y flecha arriba a la anterior; no envían nada. En el `select`, las flechas conservan su función. `Esc` restaura el valor guardado de esa celda. El atajo se explica con un texto visible sobre la tabla.

**Validación en cliente**, solo como ayuda: formato, rango y decimales de la escala. El servidor decide.

### 6.4 Guardado

[DERIVADA: el `PUT` es todo o nada y hay límite de 300 escrituras por hora, de modo que el autoguardado por celda gastaría el cupo y dejaría la clase a medias sin que se note.]

- **Explícito**, con el botón «Guardar» de un pie fijo que muestra «N cambios sin guardar» (`aria-live="polite"`). Deshabilitado sin cambios y mientras guarda, para no enviar dos veces.
- `PUT …/subjects/{s}/grades` con **solo las filas modificadas** y, en cada una, **la fila completa** (nota y comentario): enviar solo lo que cambió borraría lo demás. Tope de 100 filas; si hay más modificadas, se envían en lotes seguidos y se dice cuáles se guardaron.
- **Borrar**: vaciar nota y comentario borra la calificación. Si el envío borra alguna, pide confirmación con el recuento.
- **200**: las filas pasan a «Guardada» con la respuesta; el foco no se mueve. La respuesta no trae `calculated_value`: se conserva el que había.
- **422**: `grades.<n>.<campo>` se asocia a la fila enviada en la posición `n`. Nada se guardó: todos los cambios siguen en pantalla, resumen `role="alert"` con enlaces, `aria-invalid` y `aria-describedby` en cada celda, y foco en el resumen.
- **409 `evaluation_closed`** (se cerró mientras se editaba): la rejilla pasa a solo lectura y lo no guardado **sigue visible**, marcado «No guardado», para poder copiarlo.
- **Red, `5xx`, `429`**: aviso y botón activo; se conserva todo.

**Salir con cambios**: confirmación al navegar, al cambiar de asignatura o de curso académico y antes de cerrar o reabrir la evaluación; `beforeunload` solo mientras haya cambios (precedente `RN-PERM-38`). Al caducar la sesión, los cambios se pierden: consecuencia aceptada de IU-3.

### 6.5 Elementos ponderados y propuesta

Sección plegada «Elementos ponderados», solo con escala numérica. `GET …/components` al desplegarla.

1. **Definir elementos**: lista de nombre y peso con suma en vivo («Suman 80 de 100»). «Guardar elementos» envía siempre el **conjunto completo** por `PUT …/components`. Quitar un elemento con notas pide confirmación: «Se borrarán sus N notas». La lista vacía se admite.
2. **Notas por elemento**: segunda tabla, alumno por elemento, con el teclado y el guardado de §6.3 y §6.4 y su propio botón (`PUT …/component-grades`; vaciar envía `value: null`). No se puede editar con cambios pendientes en la definición.
3. **Propuesta**: la calcula **solo el servidor** (`calculated_value`); el cliente no la recalcula. Al guardar las notas de elemento se actualiza en la rejilla principal sin otra lectura.
4. **«Usar propuesta»** (por fila) y **«Usar propuestas en las vacías»** copian el valor al campo como cambio sin guardar. Nunca sobrescriben en bloque una nota puesta. La propuesta no es la nota hasta que se guarda, y el texto lo dice.

Errores: `422 weights_must_sum_100` (junto a la suma), `name_invalid`, `weight_invalid`, `components_not_applicable`; `409 scale_in_use` y `evaluation_closed`. Sin `calificacion.actualizar` o sin `writable`, solo lectura.

### 6.6 Móvil y accesibilidad (WCAG 2.2 AA)

- Tabla con `caption`, `th scope="col"` y `th scope="row"`. Cada control lleva alumno y columna en su nombre accesible (4.1.2).
- Por debajo de `md`, tarjetas por alumno con los mismos controles. Solo hay una presentación en el DOM, y girar el dispositivo no pierde lo escrito.
- A 320 px, sin desplazamiento horizontal de página (1.4.10). La tabla de notas por elemento pasa a «un elemento cada vez», con selector.
- Objetivos de 44 px con puntero grueso. El pie fijo no tapa el control enfocado (2.4.11).
- Ningún estado se distingue solo por color (1.4.1). Contraste de 4,5:1 en texto y 3:1 en bordes de campo. Diálogos con foco atrapado y devuelto (2.4.3).

### 6.7 Componente

`calif/components/GradingGrid.vue`, sobre `@/components/ui/table`, para la rejilla **y** las notas por elemento (mismo componente, distintas columnas). Necesita entrar en la lista cerrada de rejillas de edición (`OPEN-CALIF-50`).

## 7. `calif-academic-record`: historial académico

- **Entrada**: enlace «Historial académico» en la ficha (`alum-student-detail`), por nombre de ruta, sin importar código de `calif` en `alum`. Visible con los permisos de la ruta destino y solo si `calif` está contratado.
- **Datos**: `GET /students/{id}/academic-record` (`calificacion.leer`), una petición por apertura. El nombre sale de `GET /students/{id}` si hay `alumno.leer`; si no, título genérico. Los demás nombres, de **[H4]**.
- **Presentación**: el curso más reciente primero; por curso, cada evaluación con grupo, publicación (si llega el campo) y una tabla de solo lectura (asignatura, calificación, resultado, comentario, provisional o definitiva) con `src/data-table` en modo `local`.
- **Filtro de curso** [DERIVADA]: por defecto, **todos los cursos**, que es lo que define un historial; el selector del curso académico de la barra no lo filtra. Con `422 view_too_large` se pide elegir un curso y se reenvía con `academic_year`.
- Los cursos cerrados aparecen solo con `curso_historico.leer`; el servidor los omite sin decirlo, así que la pantalla muestra «Pueden faltar cursos cerrados que no tienes permiso para consultar» a quien no lo tenga.
- **Sin acciones de escritura**, impresión ni exportación. **Vacío**: «No hay calificaciones que puedas consultar». `404`: «no encontrado», igual para inexistente y fuera de ámbito.

## 8. Criterios de aceptación

- **CA-CALIF-080** — *Dado* un usuario sin `configuracion_evaluacion.leer`, *entonces* no ve la entrada de configuración, la ruta directa da «sin permiso» y no sale ninguna petición a `/evaluation-periods`.
- **CA-CALIF-081** — *Dado* un administrador, *cuando* crea un período `parcial`, asigna escala a la etapa y abre «todos los grupos», *entonces* ve cuántas evaluaciones se crearon y, al repetirlo, «0 nuevas».
- **CA-CALIF-082** — *Dada* una etapa sin escala, *cuando* intenta abrir evaluaciones, *entonces* ve el mensaje de `scale_not_assigned` y el enlace para asignarla.
- **CA-CALIF-083** — *Dado* un rol con `configuracion_evaluacion.*` y sin `configuracion_academica.leer`, *entonces* no se piden escalas ni períodos lectivos y el alta explica qué permiso falta.
- **CA-CALIF-084** — *Dado* un `tutor_grupo`, *cuando* abre el listado, *entonces* ve nombre de evaluación y de grupo sin que salga ninguna petición a `/evaluation-periods`.
- **CA-CALIF-085** — *Dado* un tutor que tutoriza el grupo A y solo imparte en el B, *entonces* ve «Cerrar» en A y no en B.
- **CA-CALIF-086** — *Dada* una evaluación con dos calificaciones ausentes, *cuando* se pulsa «Cerrar» y se confirma, *entonces* la primera petición no lleva `confirm_missing`, aparece «Faltan 2», y solo la segunda confirmación la cierra; cancelar la deja abierta.
- **CA-CALIF-087** — *Dada* una evaluación publicada, *cuando* se reabre, *entonces* exige motivo, avisa de que se retira la publicación y pasa a «Abierta» y «Sin publicar».
- **CA-CALIF-088** — *Dado* un docente con una asignatura de las tres del grupo, *entonces* solo se le ofrece esa y la rejilla se pide con su `subject`.
- **CA-CALIF-089** — *Dado* un usuario docente de una asignatura y tutor del grupo, *entonces* edita la suya y ve las demás en modo texto, sin campos.
- **CA-CALIF-090** — *Dada* una rejilla con 25 alumnos, *cuando* cambia 3 notas y guarda, *entonces* sale **un** `PUT` con 3 elementos y, tras recargar, persisten; el comentario previo de una de ellas también.
- **CA-CALIF-091** — *Dada* una nota fuera de rango en la segunda fila enviada, *cuando* el servidor responde `422`, *entonces* el error aparece en la celda de ese alumno, no en otra, las demás conservan lo escrito y nada se guardó.
- **CA-CALIF-092** — *Dados* cambios sin guardar, *cuando* navega, cambia de asignatura o cierra la pestaña, *entonces* se pide confirmación; cancelar conserva los cambios y, sin cambios, no hay aviso.
- **CA-CALIF-093** — *Dado* un docente editando, *cuando* otra persona cierra la evaluación y él guarda, *entonces* ve el mensaje de evaluación cerrada, la rejilla pasa a lectura y lo no guardado sigue visible y marcado.
- **CA-CALIF-094** — *Dada* una calificación guardada, *cuando* vacía nota y comentario y guarda, *entonces* se confirma el borrado con su recuento.
- **CA-CALIF-095** — *Dados* elementos que suman 90, *cuando* guarda, *entonces* ve el error de suma; con 100 y notas puestas, aparece la propuesta del servidor, «Usar propuesta» la copia como cambio sin guardar y no se persiste hasta «Guardar».
- **CA-CALIF-096** — *Dada* una nota ya puesta, *cuando* pulsa «Usar propuestas en las vacías», *entonces* esa nota no cambia.
- **CA-CALIF-097** — *Dada* una fila de matrícula inactiva con nota, *entonces* se ve en modo texto con «Baja en el grupo» y nunca viaja en el `PUT`.
- **CA-CALIF-098** — *Dado* solo el teclado, *entonces* se califica una clase completa, se guarda y se llega al error; `Tab` nunca queda atrapado.
- **CA-CALIF-099** — *Dado* un ancho de 320 px, *entonces* las cuatro pantallas se usan sin desplazamiento horizontal de página y con objetivos de 44 px.
- **CA-CALIF-100** — *Dado* un alumno con notas en dos cursos, *cuando* secretaría abre su historial desde la ficha, *entonces* ve ambos con nombres legibles y ningún identificador, y se hace una sola petición de historial.
- **CA-CALIF-101** — *Dada* cualquiera de las cuatro pantallas tras usarla, *entonces* `localStorage`, `sessionStorage`, la URL y el título no contienen nombres, notas ni comentarios.
- **CA-CALIF-102** — *Dado* un curso cerrado, *entonces* no hay ninguna acción de escritura y las consultas funcionan.
- **CA-CALIF-103** *(según `OPEN-CALIF-52`)* — *Dado* un tutor legal, *entonces* no ve ningún enlace a estas pantallas y la URL directa da «sin permiso».
- **CA-CALIF-104** *(si `OPEN-CALIF-51`)* — *Dados* los campos de §3, *entonces* `writable` y `can_approve` coinciden con lo que aceptan el `PUT` y el cierre para administrador, docente, tutor, docente y tutor a la vez, y dirección; los campos anteriores no cambian; y el número de consultas del listado no crece con las filas.
- **CA-CALIF-105** *(si `OPEN-CALIF-50`)* — *Dado* el test de arquitectura de `RN-CORE-53`, *entonces* la lista de rejillas es exactamente la matriz de roles y `GradingGrid.vue`, y una tercera no aprobada falla.

## 9. Pruebas y reparto

### 9.1 E2E real

Fichero propuesto: `apps/web/e2e/alum-calificaciones-pantalla-real.spec.ts`, en la invocación **`alum-browser`** de `e2e-real-alum.sh`, con la subida de `alum-browser` (hoy 59) en `e2e-real-esperados.json` según los tests finales. Playwright contra la API real y datos ficticios (`REQ-SEED-005`).

**Preparación**: `e2e-real-tenant.php` (modo `alum`) ya contrata `calif` y crea administración, dos docentes, tutoría, secretaría, dirección y tutor legal. **Falta una cuenta con los roles docente y tutor de grupo a la vez**: se añade al preparador (no se amplían las existentes, que usan otros *specs*). Estructura, matrículas, asignaciones y evaluaciones las crea el *spec* por API. Un solo acceso por actor (límite de 10 por minuto).

**Orden**: va antes de `alum-group-change-real.spec.ts`, que cierra el curso activo y ya liquida evaluaciones abiertas con `settleEvaluations`. No hace falta más limpieza.

| E2E | Flujo | Cubre | Rotura que debe hacerlo fallar |
|---|---|---|---|
| E1 | Administración: período, escala, apertura y repetición | 081, 082 | Enviar `groups: []` en lugar de `all: true` |
| E2 | Docente: del panel a su clase en ≤ 3 clics, califica 3, comenta, guarda y recarga | 088, 090 | Enviar solo el campo cambiado: se pierde el comentario |
| E3 | Docente: `422` en la segunda fila y corrección | 091 | Ignorar el índice `<n>` y pintar el error en la primera |
| E4 | Docente: salir y cambiar de asignatura con cambios | 092 | Quitar la guarda de navegación |
| E5 | Docente: elementos al 90 y al 100, notas, propuesta y guardado | 095, 096 | Que «Usar propuestas» sobrescriba también las puestas |
| E6 | Administración cierra por API mientras el docente edita | 093 | Vaciar la rejilla al recibir el `409` |
| E7 | Docente y tutor: edita la suya, lee las ajenas; «Cerrar» solo en su tutoría | 085, 089 | Ignorar `writable` y `can_approve` |
| E8 | Tutor: cierre con ausencias; dirección publica; tutor reabre con motivo | 084, 086, 087 | Enviar `confirm_missing: true` a la primera |
| E9 | Secretaría: ficha → historial con nombres; tutor legal sin acceso | 100, 103 | Pintar el identificador; quitar el permiso de la ruta |
| E10 | A 320 px y solo con teclado: calificar y guardar | 098, 099 | Fijar un ancho mínimo a la tabla; impedir el `Tab` |

Cada rotura se ejecuta, se comprueba el fallo y se revierte; se anota en el informe. Los demás criterios van en Vitest (080, 083, 094, 097, 101, 102, 105) y Pest (104).

### 9.2 Tramos de `implementer` (tres, secuenciales)

| Tramo | Contenido |
|---|---|
| **T1** | API H1-H5 con OpenAPI y Pest; esqueleto del módulo web y registros; `calif-config`; `calif-group-evaluations` con sus acciones |
| **T2** | `calif-grading`: rejilla, elementos, propuesta, guardas, móvil; lista de `RN-CORE-53` y su test |
| **T3** | `calif-academic-record`, enlace en la ficha, cuenta del preparador, *specs* E1-E10 con sus roturas, manuales de administración, dirección, secretaría y docente |

T1 es el más cargado. Si pasa de unas 100 llamadas, corta tras la API y se parte en `1.16-d1` (API y T1) y `1.16-d2`; lo decide la sesión, no `implementer`. La pasada final del E2E la lanza la sesión con `espera-e2e`. Con más de 15 claves nuevas, traduce `traductor`. El aviso de §6.3 sobre salud es texto de privacidad: su traducción se comunica al usuario (`ADR-097`).

**Al implementar**, quien tenga ese ámbito actualiza `funcional.md §10` (remisión aquí; la entrega deja de ser solo interfaz), `api.md`, `permisos.md` y la nota de `RN-CORE-53` en `REQ-CORE`.

## 10. Preguntas del usuario (resueltas el 2026-12-23: opción A en las tres)

### `OPEN-CALIF-50` · ¿Se admite la rejilla de calificación como rejilla de edición de `RN-CORE-53`?

La regla exige aprobación expresa que nombre el fichero (`REQ-PERM §20.12`); hoy solo está la matriz de roles. **Bloquea T2.**

- **A · Sí, solo `modules/calif/components/GradingGrid.vue`** — **recomendada**. Editar una clase entera compara alumno y dato en dos ejes, que es lo que define la excepción. Las demás tablas siguen en el componente común.
- **B · Un formulario por alumno, sin tabla**. No toca la regla, pero calificar a 25 alumnos es mucho más lento y se pierde la vista de la clase.
- **C · Añadir edición de celdas al componente de tablas**. Ningún requisito lo pide y afecta a todos los listados.

Texto que se aprobaría: «Se añade a la lista cerrada de rejillas de edición `src/modules/calif/components/GradingGrid.vue` (`REQ-CALIF/interfaz-1.16-d.md §6`)».

### `OPEN-CALIF-51` · ¿Se amplían las respuestas de la API (H1-H5) dentro de `1.16-d`?

Cambia el alcance aprobado, que era solo interfaz. **Bloquea T1.**

- **A · Sí, las cinco** — **recomendada**. Son campos añadidos de solo lectura, sin migración ni permisos. Sin ellos el tutor no sabe qué evaluación abre, el historial es ilegible y hay botones que fallan.
- **B · Solo H1 y H4** (los nombres). Menos trabajo; quedan acciones que terminan en `404` y una baja puede impedir guardar la clase.
- **C · Ninguna, resolverlo en el navegador**. Más peticiones, reglas de permisos duplicadas en el cliente y sin solución para el tutor.

### `OPEN-CALIF-52` · ¿Puede entrar una familia en estas pantallas antes de `1.22`?

El tutor legal tiene `calificacion.leer`, así que con la ruta tal como está en `§10.1` vería el enlace en la ficha de su hijo y podría abrir historial y rejilla. **No es una fuga**: el servidor solo le da lo publicado de su hijo. Pero sería una vista para familias sin diseñar. **Bloquea T2 y T3.**

- **A · No: `calif-grading` y `calif-academic-record` exigen `evaluacion.leer`** en la ruta — **recomendada**. El personal sembrado lo tiene y el tutor legal no; no se compara ningún rol. La vista pide los datos solo si además hay `calificacion.leer`. Cambia `§10.1`, y un rol personalizado con `calificacion.leer` pero sin `evaluacion.leer` tampoco entraría.
- **B · Sí, el historial**, y la rejilla no. Adelanta valor a las familias, pero anticipa parte de `1.22` sin su diseño ni sus textos.
- **C · Dejar `§10.1` como está**. Nada que cambiar; las familias verían dos pantallas pensadas para el personal.

---

**¿Se aprueba esta especificación, con la respuesta a `OPEN-CALIF-50`, `-51` y `-52`, antes de pasar a implementación?**
