# Manual de dirección

> Estructura académica (`REQ-ACAD-001`, pasos `1.11-b`, `1.11d-a` y `1.11d-b`), conserjería (`REQ-PRL-004`, paso `1.14b-c2`) y aprobación de cambios de grupo (`REQ-ALUM`, paso `1.15-d`). El resto de funciones de este perfil se documentan con cada módulo.

Para activar la cuenta, iniciar sesión, recuperar la contraseña o gestionar tu seguridad y tus sesiones, ver [Acceso a la aplicación y tu cuenta](acceso.md).

## Estructura académica del centro

**Qué ves.** En **Estructura académica** (`/academico/estructura`, en el menú lateral) consultas cómo se organiza el centro en cada curso académico: **etapas**, **cursos de etapa**, **grupos**, **subgrupos** y **asignaturas**, y qué asignaturas cursa cada grupo. Por defecto, la Dirección tiene el permiso de leer la estructura. Es solo consulta: ver la estructura no es ver alumnado; los datos de alumnos tendrán su propio permiso y pantallas.

**Cómo navegar.** La tabla de **etapas** (filtrable por tipo de etapa y por régimen) lleva a la ficha de cada una; la etapa muestra sus cursos, el curso sus grupos y asignaturas, y el grupo sus subgrupos y las asignaturas que cursa. Las migas de pan y los enlaces «Volver a…» te devuelven al nivel anterior.

**El selector de curso académico.** En la barra superior, **«Curso académico»** muestra el curso que estás viendo (por defecto, el activo). Al elegir otro, la dirección de la página incluye `?academic_year=…`, que puedes guardar o compartir. Los cursos **cerrados** solo se pueden consultar si tienes el permiso de leer el histórico de cursos cerrados (por defecto la Dirección lo tiene); sin él no aparecen en el selector y, aunque tengas el enlace, la aplicación responde como si no existieran. Un curso cerrado muestra un aviso permanente de solo lectura.

**Nombres en tu idioma.** Los nombres de etapas, cursos y asignaturas se muestran en el idioma de tu perfil; si el centro no los ha traducido a ese idioma, ves el del idioma por defecto del centro.

**Períodos lectivos de una etapa.** En la ficha de una etapa, la sección **«Períodos lectivos»** lista, de solo lectura, los trimestres, cuatrimestres o semestres de esa etapa en el curso que estás viendo (nombre en tu idioma, tipo, inicio, fin y posición). Por defecto, la Dirección tiene el permiso de leer la configuración académica, que es el que muestra esta sección. No hay «Nuevo período», «Editar» ni «Borrar»: los períodos los gestiona la administración del centro. Si ves la estructura pero no esta sección, te falta el permiso de leer la configuración académica; díselo a quien administra el centro. En un curso cerrado, la sección sigue siendo de consulta.

**Escalas de calificación.** En **Escalas de calificación** (`/academico/escalas`, en el menú lateral) consultas, de solo lectura, las escalas con las que se califica en el curso que estás viendo en el selector: código, nombre en tu idioma, tipo (numérica, cualitativa o mixta), rango y aprobado (en la numérica y la mixta, «Desde 5»; en la cualitativa, los códigos de los valores aprobados). La ficha de cada escala muestra sus valores o tramos en orden, con «Aprobado» o «Suspenso» escrito. Por defecto, la Dirección tiene el permiso de leer la configuración académica, que es el que muestra esta entrada del menú. No hay «Nueva escala», «Editar» ni «Borrar»: las escalas las gestiona la administración del centro. Si no ves la entrada, te falta el permiso de leer la configuración académica; díselo a quien administra el centro. En un curso cerrado, las escalas siguen siendo de consulta (y solo se ven con el permiso de leer el histórico de cursos cerrados).

**Qué no puedes hacer.** Crear, editar o borrar elementos de la estructura (no hay botones) ni asignar asignaturas a un grupo: lo hace la administración del centro. Si crees que te falta algún permiso, díselo a quien administra el centro.

## Evaluaciones de calificación

Con el módulo de calificaciones contratado, la Dirección tiene por defecto las dos pantallas completas salvo poner notas: **Configuración de evaluación** (`/evaluacion/configuracion`: períodos de evaluación, escala de cada etapa y sus excepciones, apertura de evaluaciones y publicación en bloque) y **Evaluaciones** (`/evaluacion/grupos`: cerrar con la confirmación de las calificaciones y competencias que faltan, reabrir con motivo, publicar y ver el registro). Una evaluación abierta no se puede borrar. Al publicar, las familias pueden ver las calificaciones y las competencias valoradas; reabrir retira la publicación. **No escribas datos personales en el motivo de reapertura.** En la rejilla de una evaluación (pulsa su nombre) consultas las notas, sin poder cambiarlas. Con **Competencias** consultas la valoración por competencias de cada grupo, también en solo lectura. El **historial académico** de un alumno se abre desde su ficha, en **Historial académico**: todos sus cursos, en solo lectura y sin impresión ni exportación. El detalle de cada acción está en el manual de administración. En **Configuración de evaluación**, el bloque **Competencias** permite además crear y mantener el catálogo de competencias de cada etapa, con los pasos del manual de administración.

**Boletines.** En cada evaluación, **Boletines** muestra los emitidos, su vigencia y quién los ha validado; puedes emitirlos y descargarlos, pero no validarlos. Si el centro exige la validación y faltan boletines, **Publicar** lo indica con su número y enlaza a la pantalla. Los **Ajustes del boletín** (pie y exigencia de validación) están en **Configuración de evaluación**.

## Horarios y profesorado

**Qué puedes hacer.** Por defecto, la Dirección compone el horario y gestiona el profesorado: en **Administración → Horarios** (`/academico/horarios`) ves y editas la rejilla semanal por grupo, profesor, aula o asignatura, y en la ficha de cada grupo, **«Profesorado»**, asignas tutores y docencia por asignatura. Los **espacios** (aulas y recursos) solo los consultas. En la ficha de cada etapa, **«Marcos horarios»**, puedes crear **jornadas especiales** (jornada intensiva) con su vigencia entre dos fechas, y en **Administración → Reservas** (`/academico/reservas`) reservas y cancelas aulas y recursos de cualquier persona. Es un permiso del rol: si tu centro lo ha cambiado, las acciones que no tengas no aparecen.

**Cómo funciona.** Una sesión es una asignación docente en una franja del marco horario de la etapa, con un aula opcional. No puede coincidir con otra del mismo profesor, aula o grupo (los desdobles por subgrupo sí conviven); si choca, el aviso nombra la sesión con la que choca y no se guarda. Asignar profesorado no concede permisos. Una jornada especial sustituye al marco ordinario de su etapa mientras dura su vigencia y convive con los marcos de las demás etapas; una reserva no puede coincidir con otra del mismo espacio ni, en un aula, con una sesión del horario de ese día. El horario y las reservas de un curso cerrado son de solo lectura. El detalle paso a paso está en el manual del Administrador de Centro («Horarios y profesorado»). Si una persona del profesorado ya no existe en el centro (se ha dado de baja), en las asignaciones, tutorías, sesiones y reservas aparece como **«Usuario eliminado»**: el historial se conserva, pero su nombre ya no se muestra.


## Conserjería: entrega de alumnos en la puerta

**Quién la usa.** Conserjería (y el personal con permisos de entrega de menores) en **Conserjería** (`/conserjeria`, en el menú lateral). Conserjería, secretaría y dirección ven el listado y el detalle de **Alertas de entrega** (`/conserjeria/alertas`, `alerta_entrega.leer`); registran la llamada y cierran la alerta dirección y la administración del centro. El manual propio de conserjería, con los pasos detallados, es `docs/manual-usuario/conserjeria.md`.

**Buscar al alumno.** Escribe al menos 2 letras del nombre o de los apellidos. Cada resultado muestra la unidad familiar cuando el alumno la tiene; elige al alumno. También aparecen los alumnos sin unidad familiar: si la lista de recogida está vacía, no se le entrega a nadie (registra una alerta y regulariza la unidad y los vínculos). El buscador solo devuelve alumnado.

**Lista de puerta.** Muestra, a la hora de la consulta, a quienes pueden recoger a ese alumno **ahora**, con fotografía, documento enmascarado y teléfono. No entregues al alumno a nadie que no figure; si la lista está vacía, no lo entregues y avisa a dirección. Consultar la lista queda registrado con tu usuario, la fecha y la hora, y tiene un cupo de consultas por hora; **«Volver a cargar la lista»** la recalcula.

**Salida.** (Conserjería y administración, `entrega_menor.crear`; dirección solo consulta.) Con **«Entregar a …»** eliges cómo has comprobado la identidad (fotografía, documento o ambos; si la persona no tiene fotografía solo vale el documento). Si es fuera de horario, indica el motivo y, si es «Otro», una nota. Al confirmar, la salida queda registrada con la hora.

**Salida autónoma.** En la ficha del alumno aparece un indicador con texto e icono, **«Puede salir solo»** o **«No puede salir solo»**, y, solo cuando puede y se tiene `entrega_menor.crear`, el botón **«Registrar salida autónoma»**. El indicador es informativo y **no da el motivo**; el sistema vuelve a comprobar al registrar. Detalle en `conserjeria.md`.

**Entrada fuera de horario.** (Mismo permiso, `entrega_menor.crear`.) **«Registrar entrada fuera de horario»**: motivo obligatorio y, si es «Otro», una nota.

**Alerta.** Si quien se presenta **no está en la lista**, pulsa **«Quien se presenta no está en la lista»**: describe a la persona (nombre que dice tener y, si lo enseña, su documento). Se muestra el protocolo y los teléfonos del tutor principal y del contacto de emergencia. El sistema **no envía ningún aviso**: llamas tú. Abrir y consultar una alerta abierta queda registrado y gasta cupo de consultas.

**Llamada y cierre.** (`alerta_entrega.actualizar`: dirección y administración del centro sí; conserjería no, y a quien no lo tiene se le muestra «avisa a dirección».) Dirección registra en la alerta la hora de la llamada al tutor principal con **«Guardar la llamada»** y la cierra con **«Cerrar la alerta»**, eligiendo la resolución (no entregado, recogido por una persona autorizada, autorización puntual registrada u otra). Una alerta cerrada **no se puede reabrir** ni borrar. En **Alertas de entrega** filtras por estado y por fecha de apertura; el listado muestra nombres, no teléfonos, y su consulta también queda registrada.

**Si algo falla.** Un aviso de «vuelve a intentarlo en N segundos» significa que has agotado el cupo de consultas: espera o pide a administración que lo restablezca. Algunos textos de seguridad están todavía solo en castellano.

## Salida autónoma: edades mínimas

**Quién la usa.** Dirección (permiso de consultar y de actualizar las reglas de salida autónoma), en **Salida autónoma** (`/configuracion/salida-autonoma`, menú lateral, sección de administración).

La pantalla **«Salida autónoma: edades mínimas»** muestra una fila por etapa con la **edad mínima** a partir de la cual el alumnado puede salir solo del centro, **siempre que un tutor lo haya autorizado** (la autorización la registra secretaría). Reglas que debes conocer:

- Las etapas con edad son **Primaria, ESO, Bachillerato, FP y Universidad**. Mientras una etapa muestre **«Sin edad fijada: nadie de esta etapa puede salir solo»**, nadie de ella saldrá solo, aunque tenga una autorización vigente.
- **Infantil aparece como «No admitida»**: no tiene botones y su alumnado no puede salir solo.
- **«Fijar edad»** o **«Cambiar edad»** abre un diálogo: indica un número entero de **1 a 18** años. **«Borrar»** pide confirmación y, desde ese momento, nadie de esa etapa podrá salir solo, aunque tenga autorización vigente.
- Si el diálogo dice «Esa etapa no admite salida autónoma», la etapa es Infantil.
- Las edades que fije cada centro deben contar con validación jurídica antes de usarse con datos reales (`docs/modulos/REQ-PRL/funcional.md`, apartado 12).

Dirección puede **consultar** las autorizaciones en la ficha de familia, pero no registrarlas ni retirarlas: eso lo hace secretaría (ver su manual).

## Ciclo y ratio de Infantil (0-3)

Menú **Administración → Ciclo de Infantil 0-3** (permiso de lectura del ciclo). Trabaja sobre el curso académico elegido; en un curso cerrado todo es de solo lectura, salvo la autorización administrativa, que no depende del curso.

1. **Etapas del primer ciclo**: marque una etapa de Infantil de régimen privado e indique la fecha de corte de edad. La escala de los informes se elige aquí si puede ver las escalas.
2. **Tramo de cada grupo**: 0-1, 1-2 o 2-3 años.
3. **Máximo de alumnos por grupo**: uno por tramo, con su referencia normativa. El sistema no trae valores por defecto.
4. **Estado de ratio**: plazas ocupadas, capacidad y estado de cada grupo (se puede buscar por nombre) y estado de la autorización.
5. **Excepciones de ratio**: conceda una plaza más a un grupo, con justificación, o anule una no usada. No escriba en ella nombres de menores ni de otras personas, ni datos sobre su salud.
6. **Registro diario de ratio**: solo lectura, con filtro por grupo y por días excedidos.
7. **Autorización administrativa**: registre, edite o elimine la autorización del ciclo. Una caducada avisa, pero no bloquea nada.

## Parte diario de Infantil (0-3)

La Dirección puede leer los partes diarios de todos los grupos de 0-3, pero no crearlos, cambiarlos, publicarlos ni eliminarlos. Si un parte se ha creado por error, lo elimina el Administrador de Centro (deja de verlo la familia al momento; no existe despublicar). Cada lectura queda registrada en la auditoría. Se consultan en **Agenda de Infantil 0-3**: elija grupo (los que tienen tramo) y fecha y pulse **Consultar el día**; **Abrir parte** muestra el detalle y el histórico.

## Informe de desarrollo de Infantil (0-3)

La Dirección elige la escala cualitativa de los informes en cada etapa de primer ciclo, mantiene los indicadores por área y tramo de edad y **valida, devuelve y publica** los informes. También puede **editar, enviar y eliminar** informes en borrador y **eliminar** indicadores que no estén valorados. La escala se elige en la pantalla del ciclo.

- **Indicadores**: **Administración → Indicadores de Infantil 0-3**. Se listan por tramo y área. **Nuevo indicador** pide tramo, área, texto en cada idioma activo y posición (un número); **Editar** cambia el texto y la posición y **Eliminar** lo quita. Un indicador ya valorado no se puede borrar ni, si el informe se envió, cambiar de texto.
- **Informes**: **Informes de Infantil 0-3** (menú de inicio). Filtra, pulsa **Consultar**, **Abrir** y **Consultar informe**. No crea ni rectifica informes. Un borrador se ve en lectura; si pulsa **Editar el borrador** (se le advierte) y escribe, o si lo envía, **ya no podrá validarlo**. **Eliminar borrador** solo está en borradores.
- **Bandeja**: en la misma pantalla, **Por validar** y **Por publicar** listan los informes pendientes de todos los grupos. No hay contador ni aviso: hay que pulsarlos.
- **Validar y devolver**: abre el informe. Si puede validarlo, verá **Validar**; si lo redactó, envió o editó, verá el motivo en su lugar. **Devolver** (desde pendiente o validado) pide un motivo, sin nombres ni datos de salud, que el docente lee al abrir el borrador.
- **Publicar**: solo un informe validado; pide confirmación porque la familia lo verá y ya no se podrá editar ni borrar.
- **Versiones**: si hay varias, se listan al final del informe. Un informe sustituido lo dice y enlaza a la versión vigente. **Rectificar** lo hace el docente, no la Dirección.

- Un informe pendiente se **valida** o se **devuelve** con un motivo; uno validado y sin publicar también se puede devolver. No puedes validar un informe que hayas redactado, enviado o editado (valoraciones, observaciones o comentario), tampoco su rectificación.
- Al **publicar**, la familia lo ve con los nombres de quien lo redactó, validó y publicó. No hay firma digital.
- Un informe publicado no se edita ni se borra; se rectifica con una versión nueva y la anterior se conserva.
- No puedes cambiar el texto de un indicador ya usado en un informe enviado, ni borrar el período, la escala o una matrícula con informes.
- Cada lectura queda registrada en la auditoría.

## Plan de adaptación de Infantil (0-3)

La Dirección puede leer los planes de adaptación de todos los grupos de 0-3, pero no crearlos, cambiarlos, publicarlos ni eliminarlos. Los preparan los educadores; uno creado por error lo elimina el Administrador de Centro. Cada lectura queda registrada en la auditoría. Se consultan en **Adaptación en Infantil 0-3**, con **Consultar planes** y **Abrir**.

## Alumnado y cambios de grupo

**Qué ves.** Por defecto, la Dirección consulta el alumnado (**Alumnado**, `/alumnado`, con la ficha de cada alumno: datos personales con el documento enmascarado, fotografía y matrículas) y las **Listas de clase** (`/alumnado/listas`), que además puede **exportar** en CSV (se genera en segundo plano y el enlace de descarga caduca). No da de alta ni corrige alumnos ni matrículas: eso es de Secretaría.

**Aprobar o rechazar un cambio de grupo.** En **Cambios de grupo** (`/alumnado/cambios-de-grupo`) ves las solicitudes del curso elegido, con alumno, grupo de origen y de destino, motivo, estado, quién la solicitó y la fecha. Con el permiso de aprobar, en cada solicitud **pendiente** hay dos acciones:

- **«Aprobar»** abre un diálogo con una nota opcional (hasta 500 caracteres). Al confirmar, la matrícula pasa al grupo de destino. **No puedes aprobar una solicitud que hayas hecho tú**: el servidor la rechaza con un aviso; la decide otra persona con permiso. Si entretanto la matrícula se dio de baja o cambió de grupo, la aprobación falla y no cambia nada.
- **«Rechazar»** exige una **nota** (obligatoria, hasta 500 caracteres) con el motivo. La solicitud queda «Rechazada» con quién y cuándo.

Quien tiene el permiso de actualizar matrículas puede **«Cancelar»** una solicitud pendiente (también la propia). Una solicitud ya decidida no admite más cambios. El motivo y la nota son texto libre y no se guardan en el registro de cambios de la auditoría. No incluyas en ellos datos de salud ni de convivencia (el diálogo lo recuerda).

**Con el curso cerrado.** Si el curso seleccionado es de solo lectura, un aviso lo indica y desaparecen **Aprobar, Rechazar y Cancelar**; las solicitudes pendientes se siguen viendo y la lista de clase se puede exportar. **Sin curso resuelto** (ni `?academic_year=` en la dirección ni curso activo) no se ofrece ninguna acción ni la exportación, y la lista de clase y los cambios de grupo avisan de que falta un curso académico: elige uno en el selector de la barra superior.


## Asistencia: justificar faltas e informes

Cada consulta de faltas y retrasos queda registrada en la auditoría del centro: quién y cuándo, sin copiar las marcas.

**Informes de asistencia** (`/asistencia/informes`, menú de inicio). Elige el **curso** en la barra superior, un **grupo** y un intervalo de fechas (o un período lectivo como atajo) y pulsa **Ver informe**: una fila por alumno con faltas sin justificar, faltas justificadas, retrasos y número de pases, con el **pase diario** y el **de sesión por separado** (no se suman). El intervalo debe caer dentro de un único curso académico. Pulsa el nombre de un alumno para abrir su **ficha de asistencia**.

**Justificar.** En la ficha, indica el intervalo (**máximo 31 días**, fechas ordenadas) y pulsa **Justificar intervalo**: se justifican de una vez todas las faltas y retrasos sin justificar de ese alumno en esas fechas, y se avisa de cuántas marcas se han justificado; repetirlo no cambia nada. No se guarda motivo ni justificante. Para deshacer una, pulsa **Retirar justificación** en su fila: la marca vuelve a contar como sin justificar. Si el curso es de solo lectura, el servidor rechaza el cambio.

**Alertas** (`/asistencia/alertas`). Cuando un alumno acumula el número de faltas sin justificar que fija el umbral del centro (y cada múltiplo), aparece una alerta «Abierta» con el recuento. Con permiso de edición de asistencia, **Atender** la marca como «Atendida» (queda quién y cuándo); no se reabre ni se borra. Justificar después no borra la alerta. Al crearse cada alerta, los tutores legales con vínculo activo reciben un aviso en la aplicación y por correo (el correo pueden desactivarlo ellos o el centro); corregir o justificar después no lo retira, así que conviene pasar lista con cuidado. El tutor de grupo no recibe aviso: ve la alerta aquí.

**Ajustes de asistencia** (`/asistencia/ajustes`, menú de administración). Fija el **umbral de faltas sin justificar** (entero de 1 a 999; vacío = sin alertas) y pulsa **Guardar**. Cambiarlo no recalcula ni borra las alertas existentes: rige para los pases posteriores. Solo ve y edita esta pantalla quien tiene los permisos de configuración de asistencia.

## Avisos

La **campana** de la cabecera muestra tus avisos sin leer y lleva a **Avisos** (`/avisos`). En **Preferencias de avisos** (`/cuenta/avisos`) eliges por qué canales externos recibirlos; los de seguridad, urgentes y de obligación contractual o legal no se pueden desactivar.

**Avisos del centro** (`/administracion/avisos`): nombre visible del remitente de los correos, dirección de respuesta y valores por defecto para quien no haya elegido sus preferencias. **Entregas de avisos** (`/administracion/avisos/entregas`): estado de cada envío y, si no salió, el motivo; la dirección de destino se muestra enmascarada y no se ve el texto del aviso. Cada consulta de las entregas queda registrada en la auditoría del centro.
