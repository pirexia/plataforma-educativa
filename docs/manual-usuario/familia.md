# Manual de familias

> Documento vivo, se amplía en cada fase con las pantallas que existan. Hoy cubre lo único que una familia tiene a su disposición: el **muro de condiciones de uso** (`REQ-FAM-UNIT-003`, paso `1.14-c`). El resto de pantallas de familia (comunicaciones, consentimientos, calendario…) se documentarán con cada módulo.

Para activar la cuenta, iniciar sesión, recuperar la contraseña o gestionar tu seguridad y tus sesiones, ver [Acceso a la aplicación y tu cuenta](acceso.md).

## Idioma de la pantalla de acceso

Antes de iniciar sesión puedes elegir el idioma con el selector del pie de la pantalla de acceso, cada idioma en su propia lengua. Solo aparecen los idiomas que el centro tiene activos, y si el centro tiene uno solo el selector no se muestra. La aplicación recuerda tu elección en ese navegador; al iniciar sesión se aplica la preferencia de tu cuenta, o el idioma por defecto del centro si el tuyo ya no está activo.

## Condiciones de uso del centro

**Cuándo aparece.** Si el centro ha publicado unas condiciones de uso y todavía no las has aceptado, al iniciar sesión la aplicación te lleva a la pantalla **«Condiciones de uso»** (`/condiciones-de-uso`) y no te deja entrar a ninguna otra hasta que las aceptes. Es una obligación del centro hacia las personas con vínculo de tutor legal: no afecta al personal.

**Qué ves.** El texto de las condiciones del centro, en tu idioma si el centro lo ha traducido (si no, en el idioma de respaldo del centro), en un recuadro con el nombre «Texto de las condiciones de uso». Puedes recorrerlo con el teclado. Es solo texto: no contiene enlaces ni imágenes.

**Cómo aceptar.** Lee el texto y pulsa **«Acepto las condiciones de uso»**. La aplicación registra qué versión leíste, en qué idioma, cuándo y desde qué dispositivo, y te lleva a tu página de inicio. Si pulsas dos veces o vuelves a aceptar la misma versión, no se duplica nada.

**Si cierras sesión sin aceptar.** El botón **«Cerrar sesión»** está siempre visible en esa pantalla. Si sales sin aceptar, la próxima vez que entres volverás a encontrar el muro: la aplicación no recuerda «más tarde».

**Si el centro cambia el texto.** Cuando el centro publica una versión nueva y marca que hay que volver a aceptarla, la próxima vez que entres verás de nuevo el muro con el texto actualizado. Si el centro publica una versión nueva **mientras estás leyendo**, al pulsar «Acepto» la aplicación te avisa («El centro ha publicado una nueva versión mientras leías») y muestra el texto actualizado: tienes que leerlo y aceptar de nuevo. Si la versión nueva no exige volver a aceptar, no ves el muro.

**Si algo falla.** Si no se carga el texto o no se registra la aceptación, la pantalla muestra un mensaje de error; inténtalo de nuevo en unos minutos. Si persiste, díselo a la secretaría del centro.

## Asistencia

El rol de tutor legal ya tiene permiso de lectura de las marcas de asistencia de sus hijos (`asistencia.leer` con ámbito `unidad_familiar`, `RN-ACAD-182`). Esa lectura se limita a la fecha de cada falta o retraso, su tipo, la asignatura y si está justificada. No muestra nombres de otros alumnos ni quién pasó lista. Cada consulta de faltas y retrasos queda registrada en la auditoría del centro: quién y cuándo, sin copiar las marcas.

Si el centro ha fijado un umbral, los tutores legales reciben un aviso cuando su hijo o hija acumula ese número de faltas sin justificar, y otro cada vez que se alcanza un múltiplo. El aviso llega a la campana de la aplicación y por correo. El correo se puede desactivar en «Preferencias de avisos» (categoría de servicio educativo); el aviso en la aplicación, no. Si cree que hay un error, contacte con el centro.

La pantalla para consultar la asistencia desde la aplicación de familias llega con el paso `1.22`. Hasta entonces, este manual no describe ninguna pantalla de asistencia para familias.

## Parte diario de Infantil (0-3)

El centro puede publicar un parte diario de su hijo o hija (comida, descanso, higiene, hitos, reposición de material y ánimo). Solo puede ver los partes **publicados** de los niños de los que es tutor con el acceso activo. Si su vínculo con el alumno tiene restringida la información de salud, no verá ningún parte suyo. **Todavía no hay pantalla para familias**; llegará en una entrega posterior. Si en el menú ve **Agenda de Infantil 0-3** o **Adaptación en Infantil 0-3**, esas pantallas son del personal del centro y solo mostrarán un aviso.

## Informe de desarrollo de Infantil (0-3)

Cuando el centro publica el informe de desarrollo de su hijo o hija, puede consultarlo: la valoración de cada indicador, las observaciones por área, el comentario global y quién lo redactó, validó y publicó. Solo se ven los informes **publicados** de los niños de los que es tutor con el acceso activo; si el centro publica una versión corregida, sustituye a la anterior. **Todavía no hay pantalla para familias**; llegará en una entrega posterior. Si en el menú ve **Informes de Infantil 0-3**, esa pantalla es del personal del centro y solo mostrará un aviso.

## Plan de adaptación de Infantil (0-3)

El centro puede publicar el plan de adaptación de su hijo o hija: las notas del educador, las horas de entrada y salida previstas cada día y cómo ha ido. Solo puede ver los planes **publicados** de los niños de los que es tutor con el acceso activo. Si su vínculo con el alumno tiene restringida la información de salud, no verá ningún plan suyo. **Todavía no hay pantalla para familias**; llegará en una entrega posterior.

## Avisos

La **campana** de la cabecera muestra cuántos avisos tiene sin leer. Al pulsarla se abre **Avisos**, donde puede abrir cada aviso (queda marcado como leído), marcar uno o marcarlos todos. En **Preferencias de avisos** (menú «Mi cuenta») elige si los avisos de servicio educativo y de administración de la plataforma le llegan además por correo o por notificación push (la notificación push todavía no se envía). Los de seguridad de la cuenta, urgentes y de obligación contractual o legal no se pueden desactivar. En la aplicación se muestran siempre.
