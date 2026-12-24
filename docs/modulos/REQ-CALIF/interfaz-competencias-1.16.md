# REQ-CALIF · Interfaz de competencias LOMLOE (`1.16-e`)

> **Estado: APROBADA** (2026-12-24, el usuario), con `OPEN-CALIF-60` = **B** (botón para rellenar las casillas vacías de una competencia). Es la entrega propia que `competencias-1.16-c.md §12` deja para las pantallas. No reabre nada aprobado. Se parte en `1.16-e1` (catálogo) y `1.16-e2` (rejilla).
>
> **Clasificación del paso: crítico** (`ADR-069 §4.2`). `1.16-e2` pinta y escribe valoraciones de menores y añade una ruta con `meta.permissions`; `1.16-e1` no toca datos personales, pero añade una ruta con permisos: en la duda, crítico.
>
> **Dependencias**: `1.16-e1`, solo de lo que ya está en `develop` (`1.16-c1` T1 y T2). **No depende de los textos del BOE** (`-c1` T3, mezclados después, PR 1053). `1.16-e2` depende de `1.16-c2` (mezclada en el PR 1078): lo marcado **[-c2]** se diseña contra `competencias-1.16-c.md §6.3` y `§7` y se contrasta al empezar.
>
> **Método**: lectura estática; no se ha ejecutado nada. **[DERIVADA]** = decisión de este documento, revisable.

## 1. Alcance

| Ruta | Nombre | `meta.permissions` | Menú | Entrega |
|---|---|---|---|---|
| `/evaluacion/configuracion` (existente) | `calif-config` | `configuracion_evaluacion.leer` | El actual | `e1`: bloque nuevo «Competencias» |
| `/evaluacion/configuracion/competencias/:id` | `calif-competency-catalog` | `configuracion_evaluacion.leer` | No; `breadcrumbParent: 'calif-config'` | `e1` |
| `/evaluacion/grupos/:id/competencias` | `calif-competency-results` | `evaluacion.leer` | No; `breadcrumbParent: 'calif-group-evaluations'` | `e2` |

- Las dos nuevas llevan `academicYearScoped: true` y fijan el curso académico del recurso, como `GradingView`. **Sin entradas de menú** [DERIVADA]: el catálogo es configuración de la evaluación y la rejilla cuelga de una evaluación concreta.
- **La rejilla exige `evaluacion.leer`**, no `evaluacion_competencias.leer`: `tutor_legal` tendrá este último y entraría en una pantalla del personal. Mismo criterio que `OPEN-CALIF-52` = A. Los datos se piden solo si además hay `evaluacion_competencias.leer`.
- **Clics**: catálogo, 2 (Configuración → etapa); rejilla, 2 (Evaluaciones → «Competencias» de la fila).
- **No entra**: vista de familias (`1.22`), boletín (`OPEN-CALIF-40`), historial, copia al curso siguiente (`OPEN-CALIF-44`), comentario por competencia y cálculo desde las notas.

**Reglas comunes**: `IU-1` a `IU-8` de `interfaz-1.16-d.md §2`. `IU-2` e `IU-3` solo afectan a la rejilla: el catálogo no tiene datos personales ni auditoría de lectura.

## 2. Huecos de API

### 2.1 Catálogo (`-c1`, comprobado en `CompetencyCatalogResource`, `CompetencyResource` y los controladores)

**Ninguno que obligue a cambiar la API.** Límites que la pantalla asume:

| Límite | Tratamiento |
|---|---|
| El catálogo da etapa y escala solo como identificador | Se resuelven con `/education-levels` y `/grading-scales`, como en `calif-config`, con sus «selectores degradados» (`interfaz-1.16-d.md §4`) |
| El listado no trae el número de competencias | No se muestra; se ve al abrir |
| `PUT …/descriptors` es el conjunto completo y no hay control de versión: lo que otra persona añada mientras se edita se borra | Se relee el catálogo al abrir el editor y se dice en el manual. Riesgo bajo: lo edita muy poca gente |

### 2.2 Rejilla **[-c2]**: precisiones para su API, antes de implementarla

`competencias-1.16-c.md §7` no detalla la respuesta. Son campos de lectura, sin migración ni permiso nuevos; se incluyen en `-c2` T2 con OpenAPI y Pest.

| # | Qué hace falta | Por qué |
|---|---|---|
| **C1** | `GET …/competency-results`: `writable`; `grading_scale` (forma de `GradingScaleInfo`); `competencies[]` con `public_id`, `code`, `name`, `name_locale` y `descriptors[]` (`code`, `description`, `description_locale`); `enrollments[]` con `enrollment`, `student_name`, `enrollment_active` y `results[]` (`competency`, `scale_value`, `label`) | `writable` aplica `RN-CALIF-94`: sin él, el tutor de A que da clase en B vería campos cuyo guardado da `404`. `enrollment_active` evita que una baja tumbe el guardado entero (precedentes H2 y H5) |
| **C2** | `competencies_available` (booleano) en listado y detalle de `/group-evaluations`: el usuario las alcanza **como personal** y la etapa tiene catálogo con escala, o la evaluación ya tiene resultados | Sin él, un centro que no usa competencias vería un enlace inútil en cada evaluación, y un docente que además es tutor legal, uno que acaba en `404` |
| **C3** | `409 missing_competencies` lleva `params.missing_competencies`, la misma clave que se añade a `missing_grades` | `RN-CALIF-96` no la nombra para el primer caso |
| **C4** | Confirmar que el `GET` sin catálogo o sin escala da `409 competencies_not_configured`, como la escritura | `RN-CALIF-90` no distingue lectura de escritura |

**Aviso para `-c2`: puede dejar el cierre bloqueado en pantalla.** `useEvaluationActions.close()` solo reconoce `missing_grades`. Con `-c2` desplegada y sin tocar la web, cerrar una evaluación final a la que solo le falten competencias daría un error **sin forma de confirmar**. El cambio de §5 va **en la misma entrega que `-c2` T2**, no en `1.16-e2`.

## 3. `calif-config`: bloque «Competencias» (`e1`)

Tercer bloque, detrás de «Escalas por etapa» y con su misma forma: una tarjeta por etapa del curso académico.

| Etapa | Se ve | Acciones |
|---|---|---|
| Sin catálogo | «Sin catálogo de competencias. Es opcional» | «Crear catálogo» |
| Con catálogo y sin escala | «Sin escala: todavía no se pueden valorar competencias» | «Abrir» |
| Con catálogo y escala | Nombre de la escala | «Abrir» |

| Dato o acción | *Endpoint* | Permiso |
|---|---|---|
| Listar | `GET /competency-catalogs?academic_year=` (todas las páginas) | `configuracion_evaluacion.leer` |
| Crear | `POST /competency-catalogs` | `….crear` |

- **Crear** (diálogo): etapa fija y escala opcional. El selector ofrece **solo escalas cualitativas** del curso; si no hay, lo dice y permite crear sin ella. Al terminar abre el catálogo.
- `422 catalog_exists` (otra persona se adelantó): mensaje y recarga del bloque. Si falla solo este listado, el error sale en su bloque; los otros dos siguen funcionando.

## 4. `calif-competency-catalog`: catálogo de una etapa (`e1`)

### 4.1 Contenido

1. **Cabecera**: etapa, escala con «Cambiar escala», «Importar plantilla» y «Borrar catálogo».
2. **Competencias**, en el orden del servidor: una sección desplegable por competencia con código, nombre, origen («De la plantilla, versión N» o «Creada por el centro») y sus descriptores en lista. No es una tabla: dos niveles anidados y 30 elementos como máximo [DERIVADA].

| Acción | *Endpoint* | Permiso |
|---|---|---|
| Ver | `GET /competency-catalogs/{id}` | `configuracion_evaluacion.leer` |
| Cambiar o quitar escala; borrar catálogo | `PATCH`, `DELETE /competency-catalogs/{id}` | `….actualizar`, `.eliminar` |
| Consultar plantilla; importar | `GET /competency-templates?stage=`; `POST …/template-import` | `….leer`; `….crear` |
| Añadir competencia | `POST …/competencies` | `….crear` |
| Editar o borrar competencia | `PATCH`, `DELETE /competencies/{id}` | `….actualizar`, `.eliminar` |
| Guardar descriptores | `PUT /competencies/{id}/descriptors` | `….actualizar` |

Quien solo tiene `.leer` (docentes y secretaría, según la siembra actual) ve el catálogo entero sin botones de escritura.

### 4.2 Edición

- **Competencia** (diálogo): código (hasta 20), nombre por idioma activo (hasta 200) y posición. En edición viaja solo lo que cambia. Aviso fijo: «El cambio también se verá en las evaluaciones ya publicadas de este curso» (`RN-CALIF-74`).
- **Descriptores** (editor de una competencia): código y texto por idioma (hasta 1.000), añadir, quitar, «Subir» y «Bajar». Envía siempre el **conjunto completo** en el orden mostrado; los existentes, con su `public_id`. Quitar los guardados pide confirmación con su recuento. Salir con cambios pide confirmación.
- **Borrar** una competencia o un descriptor que vino de la plantilla: «**Volver a importar no lo recuperará**; tendrías que crearlo a mano» (`RN-CALIF-82`). Borrar el catálogo avisa de cuántas competencias se pierden.

**Errores propios**: `422 code_taken`, `too_many_items`, `scale_not_qualitative` y los de traducción, junto a su campo; `descriptors.<n>.<campo>` se asocia al elemento enviado en la posición `n`. `409 has_results` y `scale_in_use` **[-c2]**, en un aviso.

### 4.3 Importar plantilla

«Importar plantilla» consulta la plantilla de la etapa y abre un diálogo.

- **Hay plantilla**: norma y anexo, fecha de la versión, enlace al texto, los avisos del servidor (contenido autonómico, traducción no oficial), la lista de competencias desplegable y «Solo se añade lo que falta. No cambia lo que ya hayas editado». Se confirma con «Importar».
- **No hay plantilla** (FP y universidad; Primaria, ESO y Bachillerato tienen plantilla del BOE desde `-c1` T3): «Todavía no hay plantilla para esta etapa. Puedes crear las competencias a mano», con el botón de añadir. **No es un error y nada más se bloquea.**
- **Sin `estructura_academica.leer`** no se conoce la etapa: el botón queda deshabilitado con el permiso que falta.

**Resultado**, visible hasta cerrarlo: elementos añadidos y sin cambios y, si los hay, los códigos de «No se han vuelto a añadir porque los borraste» (`skipped_deleted`), «Se mantiene el tuyo, con el mismo código» (`code_conflicts`) y «Cambian en la versión nueva; revísalos a mano» (`changed_in_template`). `409 template_not_available` y `template_locale_missing`: mensaje del servidor, y nada cambia.

### 4.4 Estados y accesibilidad

- **Vacío**: «Este catálogo no tiene competencias», con «Importar plantilla» y «Añadir competencia».
- Títulos jerárquicos (`h2` catálogo, `h3` competencia); desplegables con `aria-expanded`; cada botón nombra su elemento («Editar CCL»). Al borrar, el foco pasa al siguiente elemento o al título.
- Un texto que sale de la reserva lleva `lang` con `name_locale` o `description_locale` (3.1.2).
- «Subir» y «Bajar» son botones, sin arrastrar (2.5.7), y anuncian la nueva posición. A 320 px todo pasa a una columna; objetivos de 44 px con puntero grueso.

## 5. Evaluaciones de grupo: cambios **[-c2]**

| Cambio | Entrega |
|---|---|
| **Cerrar**: `409 missing_competencies` abre la misma segunda confirmación que `missing_grades`: «Faltan N valoraciones de competencias». Si faltan las dos cosas, un solo diálogo con ambos recuentos. `confirm_missing` sigue sin viajar en el primer intento | Con `-c2` T2 |
| **Publicar** (una y en bloque): el texto dice que las familias podrán ver las calificaciones **y las competencias valoradas** | Con `-c2` T3 |
| Enlace «Competencias» en cada fila y en la cabecera de `calif-grading`, si `competencies_available` **[C2]** y hay `evaluacion_competencias.leer` | `e2` |

## 6. `calif-competency-results`: rejilla de competencias (`e2`, **[-c2]**)

1. **Carga**: `GET /group-evaluations/{id}` (cabecera y estado) y `GET …/competency-results`. Alumnos en filas, competencias en columnas (código en la cabecera) y en cada celda un desplegable con los valores de la escala y «Sin valorar».
2. **Guía**: sección plegada sobre la tabla con código, nombre y descriptores de cada competencia (`OPEN-CALIF-37` = A: orientan, no se valoran).
3. **Componente**: `GradingGrid.vue`, **sin ampliar la lista cerrada de `RN-CORE-53`**: ya está aprobado (`OPEN-CALIF-50`) y `competencias-1.16-c.md §12` incluye esta rejilla en esa aprobación.
4. **Modo**: editable si se dan `evaluacion_competencias.actualizar`, `writable` **[C1]**, evaluación abierta y curso escribible. Si no, texto con el motivo. Una matrícula con `enrollment_active: false` se ve en texto («Baja en el grupo») y nunca se envía.
5. **Guardado**: como `interfaz-1.16-d.md §6.4` (explícito, pie fijo con recuento, guardas de salida, errores por celda, nada escrito se pierde), con dos diferencias: `PUT …/competency-results` lleva **solo las celdas cambiadas** (`scale_value: null` borra, con confirmación y recuento) y el lote es de 1.000.
6. **`409 evaluation_closed`**: pasa a lectura y lo no guardado sigue visible, marcado «No guardado».
7. **Cerrada**: aparecen solo las competencias con algún resultado (`RN-CALIF-97`), según las envía el servidor.
8. **Rellenar la clase** (`OPEN-CALIF-60` = B): en modo editable, cada competencia ofrece «Poner un valor a quien falta». El usuario elige el valor de la escala; solo cambia las celdas **sin valorar** de matrículas activas, las deja como cambios sin guardar (nada viaja hasta «Guardar») y anuncia cuántas ha rellenado.
9. **Vacíos**: sin configurar, «Esta etapa no tiene competencias con escala», con enlace al catálogo si hay permiso; sin alumnado, el texto de la rejilla de notas.

**Accesibilidad y móvil**: rige `interfaz-1.16-d.md §6.6`. Cada desplegable se llama «alumno, código y nombre de la competencia». En escritorio la tabla se desplaza dentro de su marco, con la columna de alumno fija y sin tapar el foco (2.4.11). Por debajo de `md`, **una competencia cada vez** con selector (`activeColumn`). `Esc` restaura la celda; las flechas conservan su función en el desplegable.

## 7. Criterios de aceptación

Numeración desde `140`: `competencias-1.16-c.md` e `interfaz-1.16-d.md` **usan los dos `CA-CALIF-100` a `-105`** para cosas distintas (§10).

**`1.16-e1`**

- **CA-CALIF-140** — *Dada* una etapa sin catálogo, *cuando* un administrador lo crea, *entonces* solo puede elegir escalas cualitativas o ninguna, y llega al catálogo vacío.
- **CA-CALIF-141** — *Dada* una etapa **sin plantilla**, *cuando* abre «Importar plantilla», *entonces* lee que no hay y puede crear a mano una competencia con dos descriptores que persisten al recargar.
- **CA-CALIF-142** — *Dada* una etapa con plantilla (de prueba), *cuando* importa, *entonces* antes ve norma, versión y avisos, y después los recuentos y las competencias, sin recargar la página.
- **CA-CALIF-143** — *Dado* un catálogo importado con un nombre editado y una competencia borrada, *cuando* vuelve a importar, *entonces* el nombre sigue editado y el resultado cita el código borrado; al borrar se le había avisado de que no se recuperaría.
- **CA-CALIF-144** — *Dada* una competencia con tres descriptores, *cuando* edita uno y guarda, *entonces* los otros dos siguen igual; con un código repetido, el error sale en ese descriptor y lo escrito se conserva.
- **CA-CALIF-145** — *Dado* un usuario con solo `configuracion_evaluacion.leer`, *entonces* ve el catálogo sin acciones de escritura; sin ese permiso, la URL directa da «sin permiso» y no sale ninguna petición a `/competency-catalogs`.
- **CA-CALIF-146** — *Dado* un curso cerrado, *entonces* hay aviso de solo lectura y ninguna acción de escritura.
- **CA-CALIF-147** — *Dado* solo el teclado y 320 px de ancho, *entonces* se crea, ordena y borra sin desplazamiento horizontal de página y sin perder el foco.
- **CA-CALIF-148** — *Dado* un nombre que solo existe en español y la interfaz en alemán, *entonces* se muestra con `lang="es-ES"`.

**`1.16-e2`** y cambios de §5 **[-c2]**

- **CA-CALIF-150** — *Dado* el tutor del grupo, *cuando* valora tres celdas y guarda, *entonces* sale **un** `PUT` con tres elementos y persisten al recargar.
- **CA-CALIF-151** — *Dado* el tutor de A que da clase en B, *entonces* edita en A y en B solo ve texto con el motivo.
- **CA-CALIF-152** — *Dada* una evaluación final sin notas pendientes y con dos competencias sin valorar, *cuando* se cierra, *entonces* la primera petición no lleva `confirm_missing`, aparece «Faltan 2» y solo la segunda confirmación cierra.
- **CA-CALIF-153** — *Dado* un tutor editando, *cuando* otra persona cierra la evaluación y él guarda, *entonces* la rejilla pasa a lectura y lo no guardado sigue visible.
- **CA-CALIF-154** — *Dado* un `docente` sin tutoría, o un tutor legal, *entonces* no ve ningún enlace; para el tutor legal, la URL directa da «sin permiso».
- **CA-CALIF-155** — *Dada* una etapa sin catálogo o sin escala, *entonces* no hay enlace, y la URL directa explica qué falta.
- **CA-CALIF-156** — *Dada* una baja con valoraciones, *entonces* se ve en texto y nunca viaja en el `PUT`.
- **CA-CALIF-157** — *Dados* cambios sin guardar, *cuando* sale, *entonces* se pide confirmación; tras usar la pantalla, ni el almacenamiento del navegador, ni la URL, ni el título contienen nombres o valoraciones.
- **CA-CALIF-159** — *Dada* una competencia con casillas vacías y otras ya valoradas, *cuando* rellena la clase, *entonces* solo cambian las vacías, no sale ninguna petición hasta «Guardar» y se anuncia el recuento.
- **CA-CALIF-158** — *Dado* solo el teclado y 320 px, *entonces* se valora y guarda una clase, una competencia cada vez.

## 8. E2E real

*Spec* nuevo `apps/web/e2e/alum-competencias-pantalla-real.spec.ts`, en `alum-browser` de `apps/web/scripts/e2e-real-alum.sh` y **antes** de `alum-group-change-real.spec.ts`, con la subida de su recuento (hoy 70) en `e2e-real-esperados.json`. Un acceso por actor.

**Sin textos del BOE**: el script ya instala una plantilla **de prueba** de ESO (códigos `PRB-*`) y, mientras está, la API lee solo esas (`JsonCompetencyTemplateSource`). El resultado es el mismo antes y después de `-c1` T3. El caso sin plantilla usa una etapa de FP.

| E2E | Flujo | Cubre | Rotura que debe hacerlo fallar |
|---|---|---|---|
| K1 | Crear catálogo, ver plantilla, importar | 140, 142 | No recargar el catálogo tras importar |
| K2 | Editar nombre, borrar, reimportar | 143 | No mostrar `skipped_deleted` |
| K3 | Etapa de FP: sin plantilla, creación a mano | 141 | Deshabilitar «Añadir competencia» si no hay plantilla |
| K4 | Editar un descriptor de tres; código repetido | 144 | Enviar solo el modificado; ignorar el índice `<n>` |
| K5 | Docente: solo lectura | 145 | Pintar los botones sin mirar el permiso |
| K6 | Teclado y 320 px | 147 | Fijar un ancho mínimo; quitar el foco tras borrar |
| R1 **[-c2]** | Tutor: del panel a la rejilla, valora, guarda, recarga | 150 | Enviar solo la primera celda |
| R2 **[-c2]** | Docente y tutor: edita A, lee B | 151 | Ignorar `writable` |
| R3 **[-c2]** | Cierre final con competencias pendientes | 152 | No reconocer `missing_competencies` |
| R4 **[-c2]** | Cierre por API mientras se edita | 153 | Vaciar la rejilla al recibir el `409` |
| R5 **[-c2]** | Docente y tutor legal sin acceso | 154 | Declarar la ruta con `evaluacion_competencias.leer` |
| R7 **[-c2]** | Rellenar la clase con una celda ya valorada, guardar | 159 | Sobrescribir las celdas valoradas |
| R6 **[-c2]** | Teclado y 320 px | 158 | Quitar el selector de competencia |

Cada rotura se ejecuta, se comprueba el fallo y se revierte. Los demás criterios, en Vitest. C1 a C4, en Pest dentro de `-c2`.

## 9. Partición

| Entrega | Tramo | Contenido |
|---|---|---|
| **`1.16-e1`** Catálogo (puede empezar ya) | T1 | Cliente y tipos; bloque en `calif-config`; pantalla del catálogo; escala, competencias y descriptores |
| | T2 | Importación y su resultado; K1 a K6 con sus roturas; manuales de administración, dirección, secretaría y docente |
| Dentro de **`1.16-c2`** | T2 y T3 | C1 a C4 (API) y los cambios de cierre y publicación de §5, con R3 |
| **`1.16-e2`** Rejilla (tras `-c2`) | T1 | Rejilla, guía, guardado, móvil y enlaces |
| | T2 | R1, R2 y R4 a R7 con sus roturas; manuales de tutoría y dirección |

La pasada final del E2E la lanza la sesión. Más de 15 claves nuevas por entrega: las traduce `traductor`. El briefing de `e1` T1 confirma si `TranslatableField` admite texto de varias líneas (los descriptores llegan a 1.000 caracteres). **Al implementar** se actualizan `funcional.md §10`, `api.md` y `permisos.md`.

## 10. Preguntas y avisos

### `OPEN-CALIF-60` (resuelta: **B**) · ¿Ponemos un botón para dar la misma valoración a toda la clase?

Con 25 alumnos y 8 competencias son 200 desplegables por evaluación. **Solo afecta a `1.16-e2`; no bloquea el catálogo.**

- **A · No, de momento** — **recomendada**. Cada valoración la decide una persona, y un botón así invita a poner a todos lo mismo. Ningún requisito lo pide y se puede añadir después sin rehacer nada. A cambio, el tutor tarda más.
- **B · Sí, por competencia y solo en las casillas vacías**: «Poner "Adquirida" a quien falta». Queda sin guardar hasta pulsar «Guardar», para revisar las excepciones. Ahorra mucho tiempo si casi toda la clase coincide.

### Al aprobar este documento se aprueban también

- C1 a C4 y el reparto de §5, que precisan `1.16-c2` sin cambiar lo decidido en ella.

### Para la sesión (fuera del ámbito de este documento)

- **Identificadores repetidos**: `CA-CALIF-100` a `-105` significan cosas distintas en `competencias-1.16-c.md §11` y en `interfaz-1.16-d.md §8`, y hay tests que ya los citan. Hay que decidir cómo se distinguen (`INV-015`).
- Que `OPEN-CALIF-60`, `CA-CALIF-140` a `-159` y el nombre `1.16-e` están libres se ha comprobado leyendo `funcional.md`, `api.md`, `permisos.md`, `competencias-1.16-c.md`, `interfaz-1.16-d.md` y `boletines-1.17.md`, no el resto del repositorio: confirmarlo con `grep`.

