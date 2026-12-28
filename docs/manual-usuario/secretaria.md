# Manual de secretaría

> Estructura académica (`REQ-ACAD-001`, pasos `1.11-b`, `1.11d-a` y `1.11d-b`), alumnado y matrículas (`REQ-ALUM`, paso `1.15-d`) y familias, consentimientos de imagen y condiciones de uso (`REQ-FAM-UNIT`, paso `1.14-d`). El resto de funciones de este perfil se documentan con cada módulo.

Para activar la cuenta, iniciar sesión, recuperar la contraseña o gestionar tu seguridad y tus sesiones, ver [Acceso a la aplicación y tu cuenta](acceso.md).

## Estructura académica del centro

**Qué ves.** En **Estructura académica** (`/academico/estructura`, en el menú lateral) consultas cómo se organiza el centro en cada curso académico: **etapas**, **cursos de etapa**, **grupos**, **subgrupos** y **asignaturas**, y qué asignaturas cursa cada grupo. Por defecto, la Secretaría tiene el permiso de leer la estructura: la necesita para ver los grupos con los que trabaja la matrícula y los traslados. Es solo consulta: ver la estructura no es ver alumnado; los datos de alumnos tendrán su propio permiso y pantallas.

**Cómo navegar.** La tabla de **etapas** (filtrable por tipo de etapa y por régimen) lleva a la ficha de cada una; la etapa muestra sus cursos, el curso sus grupos y asignaturas, y el grupo sus subgrupos y las asignaturas que cursa. Las migas de pan y los enlaces «Volver a…» te devuelven al nivel anterior.

**El selector de curso académico.** En la barra superior, **«Curso académico»** muestra el curso que estás viendo (por defecto, el activo). Al elegir otro, la dirección de la página incluye `?academic_year=…`, que puedes guardar o compartir. Los cursos **cerrados** solo se pueden consultar si tienes el permiso de leer el histórico de cursos cerrados (la Secretaría lo tiene por defecto, igual que la Dirección y el Administrador de Centro); sin él no aparecen en el selector y, aunque tengas el enlace, la aplicación responde como si no existieran. Un curso cerrado muestra un aviso permanente de solo lectura.

**Nombres en tu idioma.** Los nombres de etapas, cursos y asignaturas se muestran en el idioma de tu perfil; si el centro no los ha traducido a ese idioma, ves el del idioma por defecto del centro.

**Períodos lectivos de una etapa.** En la ficha de una etapa, la sección **«Períodos lectivos»** lista, de solo lectura, los trimestres, cuatrimestres o semestres de esa etapa en el curso que estás viendo (nombre en tu idioma, tipo, inicio, fin y posición). Por defecto, la Secretaría tiene el permiso de leer la configuración académica, que es el que muestra esta sección. No hay «Nuevo período», «Editar» ni «Borrar»: los períodos los gestiona la administración del centro. Si ves la estructura pero no esta sección, te falta el permiso de leer la configuración académica; díselo a quien administra el centro. En un curso cerrado, la sección sigue siendo de consulta.

**Escalas de calificación.** En **Escalas de calificación** (`/academico/escalas`, en el menú lateral) consultas, de solo lectura, las escalas con las que se califica en el curso que estás viendo en el selector: código, nombre en tu idioma, tipo (numérica, cualitativa o mixta), rango y aprobado (en la numérica y la mixta, «Desde 5»; en la cualitativa, los códigos de los valores aprobados). La ficha de cada escala muestra sus valores o tramos en orden, con «Aprobado» o «Suspenso» escrito. Por defecto, la Secretaría tiene el permiso de leer la configuración académica, que es el que muestra esta entrada del menú. No hay «Nueva escala», «Editar» ni «Borrar»: las escalas las gestiona la administración del centro. Si no ves la entrada, te falta el permiso de leer la configuración académica; díselo a quien administra el centro. En un curso cerrado, las escalas siguen siendo de consulta (y solo se ven con el permiso de leer el histórico de cursos cerrados).

**Qué no puedes hacer.** Crear, editar o borrar elementos de la estructura (no hay botones) ni asignar asignaturas a un grupo: lo hace la administración del centro. Si crees que te falta algún permiso, díselo a quien administra el centro.

## Evaluaciones de calificación

Con el módulo de calificaciones contratado, la Secretaría consulta, sin poder cambiar nada, **Configuración de evaluación** (`/evaluacion/configuracion`: períodos y escalas por etapa) y **Evaluaciones** (`/evaluacion/grupos`: estado, publicación y registro de cada evaluación de grupo). En la rejilla de una evaluación (pulsa su nombre) consultas las notas sin poder cambiarlas; con el botón **Competencias**, si aparece, consultas también las valoraciones por competencia. El historial de cada alumno se abre desde su ficha, en **Historial académico**. En cada evaluación, **Boletines** permite consultar y descargar los emitidos, con su vigencia y validación, sin emitir ni validar; los **Ajustes del boletín** (enlace en Configuración de evaluación) son de solo lectura.

### Historial académico de un alumno

En **Alumnado**, abre la ficha del alumno y pulsa **Historial académico**. Verás todos los cursos, del más reciente al más antiguo, y en cada evaluación cerrada la asignatura, la calificación, el resultado, el comentario y si es definitiva. Es de solo lectura, sin impresión ni exportación. Los cursos cerrados solo aparecen si tienes permiso para consultarlos (la pantalla lo avisa). Si hay demasiadas calificaciones para verlas juntas, se te pide elegir un curso.

## Horarios del centro

En **Administración → Horarios** (`/academico/horarios`) consultas la rejilla semanal por grupo, profesor, aula o asignatura, y en la ficha de cada grupo, **«Profesorado»**, quién imparte cada asignatura y quiénes son los tutores. Por defecto la Secretaría solo puede consultar (leer horarios, espacios y asignación docente): no hay botones para añadir, editar ni quitar. Cada sesión muestra como texto la asignatura, el grupo, el profesor y el aula. Las jornadas especiales (jornada intensiva) aparecen en la ficha de la etapa con su vigencia y, en el horario, las sesiones de una jornada especial llevan en texto su nombre y sus fechas; en **Administración → Reservas** (`/academico/reservas`) consultas las reservas de aulas y recursos por fecha y espacio. Por defecto la Secretaría solo consulta las reservas: no hay botón para reservar ni cancelar. Un curso cerrado se ve solo con el permiso de leer el histórico. Si una persona del profesorado ya no existe en el centro (se ha dado de baja), en las asignaciones, tutorías, sesiones y reservas aparece como **«Usuario eliminado»**: el historial se conserva, pero su nombre ya no se muestra.

## Familias, tutores y vínculos

**Qué ves.** En **Familias** (`/familias`, en el menú lateral) consultas las **unidades familiares** del centro: su código, si tienen **tutor principal**, cuántos tutores y cuántos alumnos tienen. Puedes buscar por el comienzo del código y filtrar las que tienen tutor principal; el orden y la página quedan en la dirección de la página.

**Crear una unidad.** Con el permiso de crear familias, **«Nueva unidad»** abre un diálogo: el código es opcional (si lo dejas vacío, el sistema asigna el siguiente). Al crearla llegas a su **ficha**.

**La ficha de una unidad** reúne, en cuatro secciones:

- **Tutores.** **«Añadir tutor»** (permiso de crear familias) te deja buscar a la persona entre los usuarios del centro por nombre o correo; el usuario tiene que estar `pendiente` o `activo`. El tutor principal aparece con el texto «Principal»; **«Marcar como principal»** cambia quién lo es. **«Quitar»** (permiso de eliminar familias) pide confirmación y da de baja también los vínculos de ese tutor; si alguno está **revocado**, la baja no se hace y la pantalla lo explica.
- **Alumnos.** **«Añadir alumno»** (permiso de actualizar familias) pide el **identificador público de la persona** del alumno: todavía no existe el buscador de alumnos (llegará con el módulo de alumnado). **«Quitar»** pide confirmación y da de baja los vínculos de los tutores con ese alumno.
- **Vínculos** (permiso de leer vínculos). Cada fila une un tutor con un alumno: relación, si tiene **representación legal**, nivel de acceso, si es **contacto de emergencia** y su estado, siempre en texto: **«Activo»** o **«Revocado»** (nunca solo un color). **«Nuevo vínculo»** (permiso de crear vínculos) te deja elegir el tutor y el alumno de la propia unidad. Marcar la representación legal significa que el centro afirma haberla verificado.
- **Consentimientos de imagen** (permiso de leer consentimientos). El estado vigente de cada alumno en cada nivel (web del centro, redes sociales): **«Autorizo»**, **«No autorizo»** o **«Pendiente»**, con la fecha de la última decisión.

**Revocar el acceso de un tutor a un alumno.** Es una acción con consecuencias legales y **por defecto la Secretaría no la tiene**: solo el Administrador de Centro, que puede delegarla en un rol propio. Quien tiene el permiso ve **«Revocar»** en la fila del vínculo: la confirmación nombra al tutor, al alumno y el motivo (**«Resolución judicial»**, el único; la pantalla no guarda el detalle de la resolución). Con el permiso de leer revocaciones, la fila revocada muestra el motivo y la fecha. **«Levantar revocación»** devuelve el acceso con los mismos permisos que tenía. Si se intentan demasiadas revocaciones seguidas, el sistema las limita durante un rato y lo dice con un mensaje junto al botón.

## Consentimientos de imagen

En **Familias → Consentimientos de imagen** (`/familias/consentimientos`; se llega con el botón de la cabecera del listado) ves, por alumno y por nivel, el estado **vigente** del consentimiento de imagen, calculado a partir de las decisiones de los representantes legales. Un alumno sin ninguna decisión aparece como **«Pendiente»**, y también pasa a «Pendiente» cuando se da de alta un segundo representante legal que aún no ha decidido. Puedes filtrar por nivel y por estado.

- **Histórico.** **«Histórico»** en una fila abre las decisiones de ese alumno, de la más reciente a la más antigua: fecha, nivel, decisión, canal (portal de familias o presencial) y versión del texto. Son un registro **que no se puede editar ni borrar**.
- **Informe.** Con el permiso de exportar, **«Exportar»** genera en segundo plano un informe CSV con los filtros activos; cuando está listo, aparece el enlace de descarga, que caduca.
- **Registrar una decisión.** Esta pantalla es de consulta: las decisiones las registra el propio tutor en el portal de familias (llegará más adelante) o el centro en nombre de la familia cuando le entregan el papel.

## Personas autorizadas a recoger

> **Ojo:** quitar a un alumno de la unidad familiar o borrar el vínculo de un tutor **no retira** las autorizaciones de recogida ya dadas a terceros. Siguen vigentes y la conserjería las verá. Si no deben valer, retíralas antes en esta sección.

En la **ficha de una unidad familiar**, la sección **«Personas autorizadas a recoger»** aparece si tu rol puede leer las autorizaciones de recogida. Elige un alumno para ver su **tabla de autorizaciones** (persona, relación, tipo, vigencia, estado, canal y la fecha de retirada; la columna «Motivo» solo aparece si alguna autorización de la tabla lo tiene) y, con **«Ver lista de recogida»**, la lista de quienes pueden recogerle **ahora**, con fotografía, documento enmascarado y teléfono. Ver la lista y los datos de una persona queda **registrado en la auditoría** y tiene un cupo de consultas: solo se piden cuando pulsas el botón, nunca solos, y la pantalla lo recuerda con un aviso.

- **«Nueva autorización»** (permisos de crear autorizaciones y de leer textos legales) abre un asistente de tres pasos: **1. Persona** (buscas por tipo y número de documento; si ya existe, la reutilizas; si cambias el documento tienes que volver a buscar), **2. Autorización** (relación, canal, vigencia y la versión publicada del texto; el tutor que autoriza se muestra y no se puede cambiar) y **3. Fotografía** (JPEG, PNG o WebP de hasta 5 MB; el servidor manda sobre ese límite). Si tu rol no puede actualizar, el asistente te avisa y se omite la fotografía (**«Cerrar sin fotografía»**). El botón aparece **deshabilitado** con su explicación si la unidad **no tiene tutor principal** o si tu rol puede crear pero **no consultar los textos legales**.
- En las filas **no retiradas** hay acciones, y cada una exige su permiso: con el permiso de **actualizar**, **«Cambiar fecha de fin»** (solo en autorizaciones permanentes), **«Subir fotografía»**, **«Quitar fotografía»** (solo en las vigentes) y **«Ver datos»** de la persona; con el de **eliminar**, **«Retirar»**. Sin ninguno de los dos permisos la columna de acciones no aparece. Retirar una autorización y quitar una fotografía piden confirmación; **retirar no se puede deshacer**, y sin fotografía las autorizaciones de un tercero dejan de estar vigentes (la fotografía se puede volver a subir). Si otra persona ya retiró la autorización, el aviso lo dice y la tabla se recarga.
- La lista ya cargada **no se actualiza sola** tras retirar una autorización: vuelve a pulsar «Ver lista de recogida».
- Algunos textos de seguridad y privacidad de esta sección están todavía **solo en castellano**.

La pantalla de conserjería (entrega en la puerta) ya está disponible; cómo se usa se explica en el manual de conserjería (`docs/manual-usuario/conserjeria.md`) y, desde dirección, en la sección «Conserjería: entrega de alumnos en la puerta» del manual de dirección. Con el permiso de leer alertas de entrega, el listado de alertas también está a tu alcance y su consulta queda registrada en la auditoría.

## Salida autónoma del alumno

En la **ficha de una unidad familiar**, la sección **«Salida autónoma»** aparece si tu rol puede consultar las autorizaciones de salida autónoma. Para cada alumno de la unidad indica el estado: **«Autorización vigente»**, **«Autorización retirada»** o **«Sin autorización»**, junto con el tutor que autorizó, la vigencia y quién la registró (o la retiró y cuándo). Si quien la registró ya no existe como usuario, aparece **«Usuario eliminado»**. Que el alumno pueda salir solo **hoy** depende además de su edad y de su etapa, y solo lo comprueba conserjería en la puerta: esta sección **no lo dice**.

- **Registrar una autorización.** Con el permiso de crear, **«Registrar autorización»** abre un formulario: elige el **tutor que autoriza**, el **texto legal publicado** y, si quieres, las fechas **«Válida desde»** (si la dejas vacía, desde hoy) y **«Válida hasta»** (si la dejas vacía, sin fecha de fin). El canal es siempre presencial: se registra el documento firmado por el tutor. El botón aparece **deshabilitado** con su explicación si tu rol no puede consultar los textos legales.
- **Retirar una autorización.** Con el permiso de actualizar, **«Retirar»** pide confirmación. **No se puede deshacer**: para autorizarle de nuevo hay que registrar una autorización nueva. Desde ese momento el alumno deja de poder salir solo.
- **Un alumno, una autorización vigente.** Hasta que no retires la actual no puedes registrar otra.
- **Si el tutor que la firmó es revocado, pierde la representación legal o se da de baja su vínculo, la autorización se retira sola** (consta como retirada por quien hizo el cambio). Aunque después se levante la revocación o se restituya la representación, **no vuelve a valer**: hay que registrar una autorización nueva firmada.

**Si algo falla**, el aviso te lo explica:

| Lo que ves | Qué significa |
|------------|---------------|
| «Ese tutor no puede autorizar la salida autónoma de este alumno: se requiere un vínculo activo con representación legal.» | El tutor elegido no tiene vínculo activo con el alumno o no es representante legal. Elige otro tutor o revisa los vínculos en la ficha. |
| «Esta persona no es un alumno del centro.» / «No consta una matrícula vigente del alumno, por lo que no se puede determinar su etapa.» | El alumno no tiene matrícula vigente. Hay que regularizarla antes. |
| «El alumnado de Educación Infantil no puede salir solo.» | No se admite autorización de salida autónoma en Infantil. |
| «La etapa del alumno no tiene fijada una edad mínima de salida autónoma. Fíjela en la pantalla de edades mínimas.» | Dirección debe fijar la edad de esa etapa (ver el manual de dirección). |
| «La versión elegida no es la versión publicada del texto de autorización de salida autónoma. Utilice la versión vigente.» / «No hay un texto de autorización de salida autónoma publicado. Publíquelo antes de registrar autorizaciones.» | El texto legal cambió o no existe. Lo publica la administración del centro; vuelve a abrir el formulario. |
| «La autorización no puede empezar antes de hoy.» | Corrige la fecha «Válida desde». |
| «Este alumno ya tiene una autorización de salida autónoma sin retirar.» | Retira la anterior primero. |
| «La autorización ya está retirada.» | Otra persona la retiró; la tabla se actualiza. |

El texto de la autorización lo redacta y publica el centro: este manual no lo proporciona. Quién lo publica y cómo se crea la versión del tipo «Autorización de salida autónoma» se explica en el apartado «Condiciones de uso del centro» del manual de administración (`docs/manual-usuario/admin.md`); sin texto publicado no puedes registrar autorizaciones. Antes de usar la función con datos reales, el centro debe contar con la validación jurídica indicada en `docs/modulos/REQ-PRL/funcional.md` (apartado 12).

## Condiciones de uso del centro

Las condiciones de uso las publica la administración del centro (`REQ-FAM-UNIT-003`); por defecto la Secretaría puede **consultar** las versiones de los textos legales (`GET /terms-versions`) pero no crearlas, editarlas ni publicarlas: esos botones no aparecen. En **Condiciones de uso** (`/configuracion/condiciones-de-uso`, en el menú lateral) ves las versiones de las condiciones y del texto de consentimiento de imagen de cada nivel: tipo, versión, título, estado (**«Borrador»**, **«Publicada»** o **«Retirada»**, siempre en texto) y fecha de publicación; filtras por tipo y por estado, y **«Leer»** abre el texto. Para saber si una familia ha aceptado la versión vigente, debajo aparece **«Aceptaciones»** (de la más reciente a la más antigua; muestra la fecha, la versión, el idioma en que se mostró y el identificador del usuario, sin IP ni dispositivo). Si una familia dice que «no puede entrar» y la aplicación le pide aceptar las condiciones, no es un fallo: debe leer y aceptar el texto (ver el manual de familias).

## Alumnado y matrículas

**Qué ves.** En **Alumnado** (`/alumnado`, en el menú lateral) ves el listado de alumnos del centro. Se filtra por **curso**, **grupo** y **estado de la matrícula**, y se busca por nombre; los filtros, el orden y la página quedan en la dirección de la página. El curso académico es el que eliges en el selector de la barra superior. **«Incluir bajas»** muestra también a los alumnos dados de baja, marcados con el texto «baja».

**Dar de alta a un alumno.** **«Nuevo alumno»** abre un diálogo con nombre, apellidos, fecha de nacimiento, documento (tipo y número) e idioma. La **unidad familiar** es opcional: se busca por código y, si la eliges, el alumno se añade a ella (necesitas además poder modificar familias). Al guardar llegas a su ficha.

**La ficha del alumno** (`/alumnado/…`) reúne:

- **Datos personales.** El **documento sale enmascarado**: solo se ven los últimos cuatro caracteres y nunca el número completo. **«Corregir datos»** abre un diálogo en el que solo se envía lo que cambias; para conservar el documento actual, déjalo en blanco, y si escribes uno nuevo indica también el tipo. La pertenencia a la unidad familiar no se cambia aquí, sino en Familias.
- **Fotografía.** **«Mostrar fotografía»** pide la imagen en ese momento (el enlace caduca en pocos minutos; si caduca, vuelve a pulsarlo). **«Subir fotografía»**, **«Sustituir»** y **«Quitar»** (este último pide confirmación) aparecen si puedes actualizar alumnos. Solo se admite JPEG o PNG de hasta 5 MB; el servidor reprocesa la imagen y descarta sus metadatos, y la pantalla avisa si el tipo o el tamaño no valen.
- **Matrículas.** Las del alumno, con curso, grupo, estado y fechas (véase más abajo).
- **Tutores y contacto de emergencia** y **Consentimiento de imagen.** No se cargan solos: pulsa **«Mostrar vínculos»** o **«Mostrar consentimientos»**. Es así a propósito: **consultarlos queda registrado en la auditoría** con tu usuario, y por eso solo se piden cuando los necesitas. Aparecen únicamente si tu rol puede leer vínculos de tutor o consentimientos de imagen. Cada estado se muestra siempre en texto («Activo», «Revocado», «Autorizo», «No autorizo», «Pendiente»), nunca solo con color.

**Dar de baja a un alumno y restaurarlo.** **«Dar de baja»** (permiso de eliminar alumnos) pide confirmación. La baja es lógica: no borra a la persona ni su pertenencia a la familia, y no se permite si el alumno tiene una **matrícula activa** (dala de baja antes) o una baja de matrícula con **fecha posterior a hoy** (hay que esperar a ese día). Para recuperarlo, activa **«Incluir bajas»** en el listado y pulsa **«Restaurar»** en su fila.

**Matricular.** En la sección de matrículas de la ficha, **«Matricular»** (permiso de crear matrículas) matricula al alumno en el **curso académico seleccionado**: eliges el curso y, opcionalmente, el grupo. Si la matriculas sin grupo, después puedes dárselo con **«Asignar grupo»** (permiso de actualizar matrículas); para cambiar de un grupo a otro se pide una solicitud de cambio. En una matrícula de ese curso:

- **«Dar de baja la matrícula»** (solo en una matrícula **activa**) pide la **fecha de baja** y el **motivo** (traslado, baja voluntaria u otro). La matrícula se conserva entera y **no se puede revertir**.
- **«Anular matrícula»** (permiso de eliminar matrículas; se ofrece en cualquier estado de la matrícula dentro del curso escribible) la borra como si no hubiera existido; es para un error de alta. Para un traslado o una baja, usa la baja de la matrícula. **Infantil (0-3):** una matrícula que ya tiene partes diarios o un plan de adaptación no se puede anular; el sistema lo rechaza. Usa la baja, o pide al administrador del centro que elimine antes esos partes o el plan si se crearon por error.

**Lista de clase y exportación.** En **Listas de clase** (`/alumnado/listas`) ves las matrículas del curso elegido; el curso de etapa y el grupo son **opcionales**, y también se filtra por estado. **«Exportar»** (permiso de exportar matrículas) genera en segundo plano un CSV con los filtros activos; cuando está listo, aparece el enlace de descarga, que caduca. Hay un límite de peticiones de exportación por hora; si lo superas, espera el tiempo que indique el aviso.

**Solicitar un cambio de grupo.** En la ficha (matrícula activa con grupo) o en la acción de cada fila de la lista de clase, **«Solicitar cambio de grupo»** abre un diálogo: eliges el **grupo de destino** (solo se ofrecen los del mismo curso) y escribes un **motivo**, obligatorio y de hasta 500 caracteres. No incluyas datos de salud ni de convivencia (el diálogo lo recuerda). Solo puede haber una solicitud pendiente por matrícula. La Secretaría **solicita, pero no aprueba**: la decisión la toma la Dirección. En **Cambios de grupo** (`/alumnado/cambios-de-grupo`) ves las solicitudes y su estado (Pendiente, Aprobada, Rechazada o Cancelada) y, con el permiso de actualizar matrículas, **«Cancelar»** una solicitud pendiente.

**Con el curso cerrado.** Si el curso académico seleccionado es de **solo lectura** (cerrado o archivado), un aviso lo indica y desaparecen todas las acciones de escritura: alta de alumno, corrección, baja, restauración, matricular, baja y anulación de matrícula, y solicitar o cancelar cambios de grupo. **Sigues pudiendo consultar y exportar la lista de clase.** **Sin curso resuelto** (ni `?academic_year=` en la dirección ni curso activo) no se ofrece ninguna acción ni la exportación, y la lista de clase y los cambios de grupo avisan de que falta un curso académico: elige uno en el selector de la barra superior.

**Almacenamiento de ficheros.** La fotografía y la descarga de la exportación dependen del almacenamiento de ficheros del centro. Si no está disponible, la ficha y la lista se siguen mostrando, pero subir la fotografía falla sin guardar nada; avisa a quien administra el sistema.

### Ratio de Infantil (0-3)

En **Administración → Ciclo de Infantil 0-3** puede consultar el estado de ratio, las excepciones y el registro diario, sin cambiarlos. Si al matricular en un grupo de Infantil aparece bajo «Grupo» que **no admite más alumnos**, el grupo está completo: elija otro o pida a dirección que conceda una excepción de ratio y vuelva a pulsar «Matricular».

## Asistencia: justificar faltas e informes

Cada consulta de faltas y retrasos queda registrada en la auditoría del centro: quién y cuándo, sin copiar las marcas.

**Informes de asistencia** (`/asistencia/informes`, menú de inicio). Elige el **curso** en la barra superior, un **grupo** y un intervalo de fechas (o un período lectivo como atajo) y pulsa **Ver informe**: una fila por alumno con faltas sin justificar, faltas justificadas, retrasos y número de pases, con el **pase diario** y el **de sesión por separado** (no se suman). El intervalo debe caer dentro de un único curso académico. Pulsa el nombre de un alumno para abrir su **ficha de asistencia**.

**Justificar.** En la ficha, indica el intervalo (**máximo 31 días**, fechas ordenadas) y pulsa **Justificar intervalo**: se justifican de una vez todas las faltas y retrasos sin justificar de ese alumno en esas fechas, y se avisa de cuántas marcas se han justificado; repetirlo no cambia nada. No se guarda motivo ni justificante. Para deshacer una, pulsa **Retirar justificación** en su fila: la marca vuelve a contar como sin justificar. Si el curso es de solo lectura, el servidor rechaza el cambio.

**Alertas** (`/asistencia/alertas`). Cuando un alumno acumula el número de faltas sin justificar que fija el umbral del centro (y cada múltiplo), aparece una alerta «Abierta» con el recuento. Con permiso de edición de asistencia, **Atender** la marca como «Atendida» (queda quién y cuándo); no se reabre ni se borra. Justificar después no borra la alerta. Al crearse cada alerta, los tutores legales con vínculo activo reciben un aviso en la aplicación y por correo (el correo pueden desactivarlo ellos o el centro); corregir o justificar después no lo retira. El tutor de grupo no recibe aviso.

## Catálogo de competencias

Con el módulo de calificaciones contratado, en **Configuración de evaluación** (`/evaluacion/configuracion`), bloque **Competencias**, puede abrir el catálogo de cada etapa y consultar sus competencias y descriptores. No puede cambiarlos.

## Avisos

La **campana** de la cabecera muestra sus avisos sin leer y lleva a **Avisos** (`/avisos`). En **Preferencias de avisos** (`/cuenta/avisos`) elige por qué canales externos recibirlos; los de seguridad, urgentes y de obligación contractual o legal no se pueden desactivar. La notificación push todavía no se envía.

**Entregas de avisos** (`/administracion/avisos/entregas`): estado de cada envío por canal y, si no salió, el motivo. Se filtra por fecha, estado, canal y destinatario. La dirección de destino se muestra enmascarada y no se ve el texto del aviso. Cada consulta queda registrada en la auditoría del centro.
