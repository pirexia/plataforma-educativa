# Manual de profesorado

> Estructura académica (`REQ-ACAD-001`, pasos `1.11-b`, `1.11d-a` y `1.11d-b`) y alumnado de tus grupos (`REQ-ALUM`, paso `1.15-d`). El resto de funciones de este perfil se documentan con cada módulo.

Para activar la cuenta, iniciar sesión, recuperar la contraseña o gestionar tu seguridad y tus sesiones, ver [Acceso a la aplicación y tu cuenta](acceso.md).

## Estructura académica del centro

**Qué ves.** En **Estructura académica** (`/academico/estructura`, en el menú lateral) consultas cómo se organiza el centro en cada curso académico: **etapas**, **cursos de etapa**, **grupos**, **subgrupos** y **asignaturas**, y qué asignaturas cursa cada grupo. Por defecto, el profesorado (y las tutorías y la orientación) tiene el permiso de leer la estructura: ver los grupos y asignaturas del centro no expone a ningún alumno. Es solo consulta: ver la estructura no es ver alumnado; los datos de alumnos tendrán su propio permiso y pantallas.

**Cómo navegar.** La tabla de **etapas** (filtrable por tipo de etapa y por régimen) lleva a la ficha de cada una; la etapa muestra sus cursos, el curso sus grupos y asignaturas, y el grupo sus subgrupos y las asignaturas que cursa. Las migas de pan y los enlaces «Volver a…» te devuelven al nivel anterior.

**El selector de curso académico.** En la barra superior, **«Curso académico»** muestra el curso que estás viendo (por defecto, el activo). Al elegir otro, la dirección de la página incluye `?academic_year=…`, que puedes guardar o compartir. Los cursos **cerrados** solo se pueden consultar si tienes el permiso de leer el histórico de cursos cerrados (por defecto el profesorado no lo tiene); sin él no aparecen en el selector y, aunque tengas el enlace, la aplicación responde como si no existieran. Un curso cerrado muestra un aviso permanente de solo lectura.

**Nombres en tu idioma.** Los nombres de etapas, cursos y asignaturas se muestran en el idioma de tu perfil; si el centro no los ha traducido a ese idioma, ves el del idioma por defecto del centro.

**Períodos lectivos de una etapa.** En la ficha de una etapa, la sección **«Períodos lectivos»** lista, de solo lectura, los trimestres, cuatrimestres o semestres de esa etapa en el curso que estás viendo (nombre en tu idioma, tipo, inicio, fin y posición). Por defecto, el profesorado (y las tutorías y la orientación) tiene el permiso de leer la configuración académica, que es el que muestra esta sección. No hay «Nuevo período», «Editar» ni «Borrar»: los períodos los gestiona la administración del centro. Si ves la estructura pero no esta sección, te falta el permiso de leer la configuración académica; díselo a quien administra el centro. En un curso cerrado, la sección sigue siendo de consulta.

**Escalas de calificación.** En **Escalas de calificación** (`/academico/escalas`, en el menú lateral) consultas, de solo lectura, las escalas con las que se califica en el curso que estás viendo en el selector: código, nombre en tu idioma, tipo (numérica, cualitativa o mixta), rango y aprobado (en la numérica y la mixta, «Desde 5»; en la cualitativa, los códigos de los valores aprobados). La ficha de cada escala muestra sus valores o tramos en orden, con «Aprobado» o «Suspenso» escrito. Por defecto, el profesorado (y las tutorías y la orientación) tiene el permiso de leer la configuración académica, que es el que muestra esta entrada del menú. No hay «Nueva escala», «Editar» ni «Borrar»: las escalas las gestiona la administración del centro. Si no ves la entrada, te falta el permiso de leer la configuración académica; díselo a quien administra el centro. En un curso cerrado, las escalas siguen siendo de consulta (y solo se ven con el permiso de leer el histórico de cursos cerrados).

**Qué no puedes hacer.** Crear, editar o borrar elementos de la estructura (no hay botones) ni asignar asignaturas a un grupo: lo hace la administración del centro. Si crees que te falta algún permiso, díselo a quien administra el centro.

**Tus propios grupos y clases.** Esta pantalla muestra la estructura **de todo el centro**. Las pantallas que muestren solo *tus* grupos o clases dependerán de la asignación de profesorado, que llegará con los horarios.

## Consultar el horario

En **Administración → Horarios** (`/academico/horarios`) consultas la rejilla semanal. Elige **«Ver por» Profesor** y tu nombre para ver tu horario, o **Grupo**, **Aula** o **Asignatura** para ver el de otros. Cada sesión muestra como texto la asignatura, el grupo (y el subgrupo si es un desdoble), el profesor y el aula; en pantallas estrechas la rejilla pasa a una lista por día. En la ficha de cada grupo, **«Profesorado»** dice quiénes son sus tutores y quién imparte cada asignatura. Por defecto el profesorado solo puede **consultar**: no hay botones para cambiar el horario. Ser tutor o profesor de un grupo no cambia tus permisos. Para buscar a otra persona por nombre necesitas el permiso de ver usuarios; si no lo tienes, elige la vista por grupo, aula o asignatura. Si el centro tiene una **jornada especial** (jornada intensiva), sus sesiones llevan en texto el nombre de la jornada y sus fechas, y en esos días sustituyen al horario ordinario de la etapa.

## Reservar un aula o un recurso

En **Administración → Reservas** (`/academico/reservas`) ves las reservas del curso por fecha y hora, con quién hizo cada una, y puedes filtrarlas por espacio o por fechas. **«Nueva reserva»** pide el espacio (un aula o un recurso, como un carro de portátiles o un proyector; necesitas poder ver los espacios), el día, la hora de inicio y la de fin. La hora de fin no se incluye: una reserva hasta las 11:00 y otra desde las 11:00 no chocan. Una reserva no puede coincidir con otra del mismo espacio ni, si es un aula, con una sesión del horario de ese día; si choca, el aviso, junto a los botones, dice con qué y no se guarda. Por defecto el profesorado **solo puede cancelar sus propias reservas**: **«Cancelar»** en la de otra persona responde que no existe. Las reservas no se editan: cancela y reserva de nuevo. Un curso cerrado no admite reservas nuevas ni cancelaciones. Si una persona del profesorado ya no existe en el centro (se ha dado de baja), en las asignaciones, tutorías, sesiones y reservas aparece como **«Usuario eliminado»**: el historial se conserva, pero su nombre ya no se muestra.

## Alumnado de tus grupos

**Qué ves.** En **Alumnado** (`/alumnado`) y **Listas de clase** (`/alumnado/listas`) ves **solo a los alumnos matriculados en los grupos en los que tienes asignación docente o tutoría en el curso elegido**; el resto no aparece, y abrir directamente la dirección de la ficha de otro alumno responde como si no existiera. Si no hay curso resuelto (ni `?academic_year=` ni curso activo), la lista de clase y los cambios de grupo avisan de que falta un curso académico: elige uno en el selector. Si no tienes asignación en ese curso, las pantallas salen vacías: pídele a Dirección que te asigne en **Profesorado** del grupo. El curso académico es el del selector de la barra superior.

**La ficha** muestra los datos personales (el documento **enmascarado**: solo los cuatro últimos caracteres), la fotografía (**«Mostrar fotografía»** la pide en ese momento) y las matrículas del alumno en tus grupos. Es de consulta: por defecto el profesorado no puede dar de alta, corregir ni dar de baja alumnos, ni matricular, ni exportar. Los vínculos con tutores y los consentimientos de imagen aparecen solo si tu rol puede leerlos y se piden con un botón porque **su consulta queda registrada en la auditoría**.

**Cambios de grupo.** En **Cambios de grupo** (`/alumnado/cambios-de-grupo`) ves las solicitudes de los alumnos de tus grupos, de solo lectura: solicitar, aprobar, rechazar y cancelar no están en tu perfil por defecto.

## Pasar lista

En **Pasar lista** (`/asistencia`, en el menú de inicio) ves las sesiones de tu horario del día. Cambia la **fecha** (no puede ser futura) para otro día; la sesión siguiente lleva la etiqueta «Siguiente». Cada sesión dice en texto si ya tiene pase («Pase guardado», con sus faltas y retrasos) o no («Sin pase»). Para el **pase diario** de un grupo, elige el grupo en **«Grupo (pase diario)»**: solo puedes abrir los grupos que alcanzas por tu perfil (los demás responden como si no existieran), y un docente que no es tutor no puede hacer el pase diario.

Al abrir una sesión ves la lista del grupo con **todos presentes por defecto**. Cada alumno tiene tres opciones, **Presente**, **Falta** y **Retraso**, con texto e icono (nunca solo color) y botones de al menos 44 × 44 px, pensados para usar con una mano en el móvil; el contador «Faltas: N. Retrasos: M.» se actualiza al marcar. **«Guardar»**, fijo al pie, envía solo las excepciones: una clase sin ausencias se guarda con dos toques (abrir y Guardar). El estado dice «Sin guardar» o «Guardado». Para **corregir**, vuelve a abrir el pase, cambia las opciones y pulsa Guardar. Si otra persona ya había pasado lista de esa clase, se abre el pase existente; si lo ha modificado entre tanto, se muestra la versión actual para que la revises. «Guardar» no aparece si tu perfil no permite pasar lista o corregirla, o si el curso es de solo lectura. Sin conexión no se puede pasar lista todavía (llegará más adelante); la lista no muestra fotografías.

## Informes y fichas de asistencia

Cada consulta de faltas y retrasos queda registrada en la auditoría del centro: quién y cuándo, sin copiar las marcas.

Si tu perfil lo incluye, en **Informes de asistencia** (`/asistencia/informes`) eliges un **grupo** y un intervalo de fechas (o un período lectivo, si puedes consultarlos) y pulsas **Ver informe**. Ves una fila por alumno con las faltas sin justificar, las justificadas y los retrasos, y el número de pases en que figura, **separando el pase diario y el de sesión** (no se suman). Solo cuentan los pases que alcanzas por tu perfil: con ámbito de clase, los de tu asignatura. Pulsa el nombre de un alumno para abrir su **ficha de asistencia**, con sus marcas por fecha («Sin justificar» o «Justificada», siempre en texto). **Justificar** una falta o retirar la justificación no está en el perfil docente por defecto: lo hacen secretaría, dirección y la tutoría del grupo. La ficha del alumno tiene la dirección `/asistencia/alumno/:enrollment`. Las **alertas** de faltas sin justificar están en `/asistencia/alertas`, pero con ámbito de clase la lista sale vacía: no las ves.

## Parte diario de Infantil (0-3)

Si eres tutor o impartes en un grupo de primer ciclo, puedes llevar el parte diario de cada niño: ánimo, observaciones del día y anotaciones de comida, descanso, higiene, hitos y reposición. Entra por **Agenda de Infantil 0-3** (menú de inicio y accesos directos); está pensada para tableta y móvil.

1. Elige el **grupo** y la **fecha** (no puede ser futura) y pulsa **Consultar el día**. Nada se carga solo, porque cada consulta queda registrada. En la lista pueden aparecer grupos de Infantil que no son tuyos o sin tramo de edad: al consultarlos verás un aviso de que no se pueden mostrar.
2. **Registro para todo el grupo:** elige el tipo y sus valores con los botones, desmarca a quien no corresponda y pulsa **Registrar**.
3. **Un alumno:** pulsa **Anotar** en la casilla del tipo, o **Ánimo y notas** si aún no tiene parte.
4. **Publicar el grupo** publica todos los partes en borrador del día, tras confirmarlo.
5. **Abrir parte** lleva al parte de un alumno (pulsa **Consultar parte**): ahí cambias ánimo y observaciones, corriges o eliminas anotaciones, publicas y, con **Ver histórico**, ves los partes anteriores.

- Solo ves los partes de tus grupos.
- Un parte nace en **borrador** y las familias no lo ven. Al **publicarlo** (uno o todos los del grupo y día) pasan a verlo; lo que anotes después también les llega. No se puede despublicar: si creaste un parte por error, pide al administrador del centro que lo elimine.
- Cada consulta de un parte queda registrada en la auditoría.
- **No escribas información sanitaria** (enfermedades, síntomas, medicación, alergias u otros datos de salud) en el detalle de las anotaciones ni en las observaciones del día. Esos textos no están preparados para ese tipo de datos y las familias pueden leerlos.

## Informe de desarrollo de Infantil (0-3)

Si eres tutor o impartes en un grupo de primer ciclo, redactas el informe de cada niño para un trimestre (o el final de ciclo): valoras cada indicador con la escala del centro, escribes una observación por cada una de las tres áreas y un comentario global. Entra por **Informes de Infantil 0-3** (menú de inicio).

1. **Consultar**: filtra por grupo, estado o período y pulsa **Consultar**. Nada se carga solo, porque cada consulta queda registrada. **Abrir** y después **Consultar informe** muestran uno.
2. **Nuevo informe**: elige grupo, alumno (también los de baja), clase (de período o final de ciclo) y período, y pulsa **Crear informe**. El centro debe tener elegida la escala de los informes de esa etapa; si no, verás el motivo.
3. **Redactar**: marca el valor de cada indicador (o «Sin valorar»), escribe las observaciones y el comentario y pulsa **Guardar**. No se guarda solo. Si dos personas cambian el mismo campo, queda lo último guardado.
4. **Enviar a validación**: guarda antes. Se te dice cuántos indicadores quedan sin valorar; se puede enviar igualmente, pero hacen falta las tres observaciones.
5. **Si te lo devuelven**: en la lista el borrador aparece marcado como **Devuelto** hasta que lo vuelves a enviar; al abrirlo se ve el motivo.
6. **Rectificar** un informe publicado (el vigente): pulsa **Rectificar**, se abre un borrador con la versión siguiente y repite el proceso. Las versiones se listan al final del informe; la anterior pasa a **Sustituido** cuando se publica la nueva.

- Solo ves los informes de tus grupos. Hay un informe por niño, período y clase.
- El informe nace en **borrador**. Cuando esté completo (las tres áreas con observación) lo **envías a validación**; desde entonces no lo puedes cambiar. Dirección lo valida o te lo devuelve con un motivo.
- No puede validarlo quien lo redactó, quien lo envió ni quien haya escrito en él.
- Las familias solo ven el informe cuando Dirección lo **publica**. Publicado no se edita ni se borra: si hay un error, abres una **rectificación**, que repite el proceso y sustituye al anterior.
- Cada consulta de un informe queda registrada en la auditoría.
- **No escribas información sanitaria** (enfermedades, síntomas, medicación, alergias u otros datos de salud) en las observaciones ni en el comentario. Esos textos no están preparados para ese tipo de datos y las familias pueden leerlos.

## Plan de adaptación de Infantil (0-3)

Si eres tutor o impartes en un grupo de primer ciclo, puedes preparar el plan de adaptación de cada niño: unas notas y, por cada día, la hora de entrada y de salida previstas y, cuando pase, cómo ha ido (la evolución). Entra por **Adaptación en Infantil 0-3**: elige un grupo (o todos los tuyos) y pulsa **Consultar planes**; **Abrir** muestra el plan. Con **Nuevo plan** eliges el grupo y el alumno, escribes las notas y añades cada día con su entrada y salida. En el plan abierto se guarda el calendario, se anota la evolución de cada día ya llegado y se publica.

- Solo ves los planes de tus grupos. Se puede preparar antes del primer día del niño, si su matrícula cubre las fechas. Hay un plan por matrícula y como máximo 60 días, dentro del curso.
- El plan nace en **borrador** y las familias no lo ven. Al **publicarlo** lo ven entero, **también las notas** y la evolución que anotes después. No se puede despublicar: si lo creaste por error, pide al administrador del centro que lo elimine.
- La evolución se anota el propio día o después, nunca antes. Puedes corregirla o borrarla. Un día con evolución no se puede quitar ni cambiar de fecha mientras la tenga.
- El plan se queda en el grupo en que se creó. Si el niño cambia de grupo, el educador nuevo no lo ve; el administrador del centro puede continuarlo o eliminarlo para que se cree otro.
- Cada consulta de un plan queda registrada en la auditoría.
- **No escribas información sanitaria** (enfermedades, síntomas, medicación, alergias u otros datos de salud) en las notas ni en la evolución. Esos textos no están preparados para ese tipo de datos y las familias pueden leerlos.

## Avisos

La **campana** de la cabecera muestra tus avisos sin leer y lleva a **Avisos** (`/avisos`). En **Preferencias de avisos** (`/cuenta/avisos`) eliges por qué canales externos recibirlos; los de seguridad, urgentes y de obligación contractual o legal no se pueden desactivar.

## Evaluaciones de calificación

Con el módulo de calificaciones contratado, en **Evaluaciones** (`/evaluacion/grupos`) ves el estado y la publicación de las evaluaciones de los grupos que te corresponden, y el registro de cada una. **Configuración de evaluación** la consultas sin poder cambiarla, incluido el catálogo de **Competencias** de cada etapa (**Abrir**), con sus descriptores. Si eres tutor o tutora de un grupo, puedes **cerrar** su evaluación (si faltan calificaciones o valoraciones de competencias, se te pide una segunda confirmación con los números) y **reabrirla** indicando un motivo; si estaba publicada, se retira la publicación. 

### Valorar competencias

Si la etapa tiene un catálogo de competencias con escala, verás **Competencias** junto a la evaluación (en el listado y en la rejilla de notas). Las pone el tutor o la tutora del grupo mientras la evaluación está abierta; en un grupo que no tutorizas solo puedes consultarlas, si tienes permiso. Elige el valor de cada casilla y pulsa **Guardar**: nada se guarda solo. **Poner un valor a quien falta** rellena las casillas vacías de una competencia sin tocar las ya valoradas, y tampoco guarda hasta que pulses **Guardar**. En el móvil se ve una competencia cada vez (selector **Competencia**). Si otra persona cierra la evaluación mientras editas, pasa a solo lectura y lo que no se guardó sigue a la vista.

### Poner calificaciones

En **Evaluaciones**, pulsa el nombre de la evaluación de tu grupo. Si impartes varias asignaturas en él, elígela en **Asignatura**.

- Escribe la nota de cada alumno (admite coma o punto) o elige el valor de la escala. **Intro** o flecha abajo pasan al siguiente alumno, **Mayús+Intro** o flecha arriba al anterior y **Esc** recupera la nota guardada.
- Con **Añadir comentario** abres el comentario. **No incluyas datos de salud ni de necesidades educativas: el comentario lo verán las familias.**
- Nada se guarda solo: pulsa **Guardar**. Si algún valor no es válido, no se guarda nada de ese envío y se señala el alumno. Al vaciar nota y comentario se borra la calificación, previa confirmación.
- Si sales de la pantalla o cambias de asignatura con cambios sin guardar, se te pide confirmación. Si la sesión caduca, lo no guardado se pierde.
- En **Elementos ponderados** (solo escalas numéricas) defines nombres y pesos (deben sumar 100) y anotas la nota de cada elemento. El programa propone una media; **no es la calificación** hasta que la copias (**Usar propuesta** o **Usar propuestas en las vacías**, que no toca las ya puestas) y guardas. Quitar un elemento borra sus notas.
- Si la evaluación está cerrada, el curso es de solo lectura o la asignatura no es tuya (por ejemplo, como tutor), solo puedes consultar. Si otra persona la cierra mientras editas, lo que no se había guardado sigue a la vista para que lo copies.
- Dos personas que editen la misma nota a la vez: queda la última guardada.

### Boletines

En **Evaluaciones**, **Boletines** abre los de esa evaluación (necesitas permiso para leerlos).

- Si tutorizas el grupo y la evaluación está cerrada, **Emitir boletines** genera el de cada alumno. La pantalla muestra el avance y actualiza la lista sola. Volver a emitir sustituye los vigentes, que pierden su validación.
- **Descargar** abre el PDF. Cada descarga queda registrada.
- Si el centro exige tu validación, revisa cada boletín y pulsa **Validar** (o **Seleccionar los pendientes** y **Validar seleccionados**, hasta 100). Antes de confirmar se muestra el texto que aceptas y cuántos boletines valida. Basta una validación por boletín y no se puede retirar: si hay un error, corrígelo, vuelve a emitir y valida el nuevo.
- En los grupos que solo impartes no puedes emitir ni validar.
- Si al validar se te pide volver a iniciar sesión, sal y entra de nuevo.
- Mientras falten validaciones no se puede publicar la evaluación y las familias no ven esos boletines.

### Historial académico

En la ficha de un alumno a tu alcance, **Historial académico** muestra, por curso y evaluación cerrada, las calificaciones que puedes consultar (las de tus asignaturas o, si eres tutor o tutora, las de tu grupo). Es de solo lectura.
