# Manual de administración de la plataforma (backoffice)

> Documento vivo (`REQ-BO`, paso `1.6f`), se amplía con cada entrega. Va dirigido al personal de la empresa que opera la plataforma, no a los centros. Hoy cubre el acceso, el inventario, el alta y la ficha de cada centro con su ciclo de vida, y la doble autorización (`1.6f-a` y `1.6f-b`). El resto de operaciones (módulos, salud, *flags*, administradores, lista blanca de IP y registro de acciones) se hace todavía por API.

El backoffice está en un nombre de equipo propio, distinto del de cualquier centro, y solo responde a las direcciones IP de la lista blanca. Está disponible en español, inglés, alemán y francés: se muestra en el idioma de su cuenta (antes de entrar, en el del navegador). Solo un superadministrador puede cambiar ese idioma, por API.

## Activar su cuenta

1. Recibirá un correo de invitación. Abra su enlace.
2. Elija una contraseña y repítala. Si no cumple la política, se le indica por qué.
3. Se le lleva al inicio de sesión. El enlace sirve una sola vez; si ha caducado o ya se usó, pida una invitación nueva.

## Iniciar sesión y segundo factor

El segundo factor (una aplicación de autenticación por código de seis cifras) es obligatorio, sin excepciones.

- **La primera vez**: tras su contraseña, escanee el código QR con la aplicación (o introduzca la clave a mano) y escriba el código que le muestre. Después verá los **códigos de respaldo una sola vez**: guárdelos en un lugar seguro antes de continuar. Si no tiene la aplicación a mano, use un código de respaldo (abajo).
- **Las siguientes**: correo, contraseña y el código de la aplicación. Cada código sirve una sola vez.

### Códigos de respaldo

Tanto al iniciar sesión como al confirmar su identidad, «Usar un código de respaldo» permite escribir uno de los que guardó en lugar del código de la aplicación. **Cada uno sirve una sola vez** y su uso queda registrado. Si ha perdido el dispositivo y no le quedan códigos, otro superadministrador debe restablecer su segundo factor.

La sesión caduca tras un tiempo de inactividad y se le pide entrar de nuevo. «Cerrar sesión», en la cabecera, la termina al momento.

## Confirmar su identidad

Las operaciones sensibles (dar de alta o clonar un centro, cambiar su identificador, darlo de baja o eliminarlo, aprobar o rechazar una solicitud, descontratar un módulo, enviar una operación masiva de módulos o reintentar un trabajo fallido) pueden pedirle de nuevo la contraseña y un código. Si acaba de usar un código, espere al siguiente. Si cancela, la operación no se ejecuta. Tras 10 intentos fallidos en 15 minutos se le pide esperar antes de volver a intentarlo.

## Qué ve cada rol

La cabecera muestra su nombre y sus roles. Solo aparecen las pantallas y los botones que su rol permite; el servidor vuelve a comprobarlo en cada operación. Dar de alta centros está reservado a quien tenga ese permiso (superadministrador).

## Inventario de centros

En **Centros** ve todos los centros, también los eliminados, con su identificador, estado, aprovisionamiento y fecha de alta. Puede buscar por nombre o identificador, filtrar por estado, módulo contratado y plazo de gracia vencido, y ordenar por nombre, estado o fecha. Los filtros quedan en la dirección de la página, para compartirla o volver; el texto de búsqueda no.

## Alta de un centro

1. Pulse **Alta de centro**.
2. Rellene el nombre, el **identificador** (será su subdominio: minúsculas, números y guiones), el motivo (queda en el registro de acciones), la configuración inicial (idiomas, zona horaria, moneda, comunidad autónoma) y los datos del primer administrador del centro, que recibirá una invitación.
3. Pulse **Crear centro** y confirme su identidad si se le pide.
4. La pantalla muestra el aprovisionamiento hasta que se completa. Si falla, avise a quien opere la plataforma (`operacion.md` de `REQ-BO`).

Si se corta la conexión mientras se crea, vuelva a pulsar **Crear centro** sin cambiar nada: no se creará un segundo centro.

## Ficha del centro

En el inventario, pulse el nombre de un centro. La ficha muestra sus datos, su estado, el historial de estados y las acciones de la plataforma sobre él. Solo aparecen las operaciones que su rol permite.

- **Editar datos**: nombre y mensaje de suspensión. Si no cambia nada, no se envía.
- **Cambiar el identificador**: la pantalla avisa de que la dirección actual dejará de funcionar para quien la tenga guardada. Exige motivo y confirmar su identidad. Los identificadores reservados por la plataforma se rechazan.
- **Clonar centro**: crea un centro nuevo a partir de la configuración de este, con su propio identificador y primer administrador. Al terminar se muestra lo que se ha copiado y **lo que no** (personas, usuarios, datos fiscales, imagen de marca, registro de auditoría, entre otros). No se ofrece en centros en alta o eliminados.

## Cambiar el estado de un centro

Todos los cambios exigen un **motivo**, que queda en el registro.

| Estado actual | Operaciones | Efecto |
|---|---|---|
| Activo | Suspender · Dar de baja | Suspendido, las personas del centro no pueden usar la plataforma (puede dejarles un mensaje). La baja abre un plazo de gracia de 90 días |
| Suspendido | Reactivar | Vuelve a funcionar y se borra el mensaje |
| En baja | Rescatar · Eliminar | Rescatar lo devuelve a activo y cancela el plazo de gracia |

**Eliminar un centro** pide escribir su nombre exacto. No elimina nada en ese momento: crea una solicitud que **otro administrador** debe aprobar. El aviso «pendiente de un segundo administrador» enlaza a la solicitud.

## Autorizaciones (doble autorización)

En **Autorizaciones** está la bandeja de solicitudes, con filtros por estado y operación (y por quién la solicitó, si puede consultar los administradores).

1. Abra la solicitud. Se muestran su motivo, quién y cuándo la pidió, cuándo caduca (por omisión, una hora después) y los **datos congelados de la operación**: eso es exactamente lo que se ejecutará.
2. Para **aprobar**, pulse «Aprobar» (el motivo es opcional) y confirme su identidad. Al aprobar, la operación se ejecuta.
3. Para **rechazar**, escriba el motivo (obligatorio) y pulse «Rechazar».

Los botones solo aparecen si la solicitud está pendiente y tiene permiso para esa operación. No puede aprobar una solicitud que hizo usted. También se le avisa si ya estaba resuelta, si ha caducado o si las condiciones han cambiado desde que se pidió (la solicitud queda como fallida).

## Módulos de un centro

En la ficha del centro, pulse **Módulos del centro**. La tabla muestra cada módulo con su estado (esencial, contratado o no contratado), sus dependencias y el último motivo registrado. Los módulos **esenciales** están bloqueados: no se pueden contratar ni descontratar. Si un módulo contratado tiene una dependencia sin contratar, se marca como **incoherencia**.

Contratar y descontratar solo está disponible con ese permiso y en centros activos, suspendidos o en baja:

1. Pulse **Contratar** o **Descontratar** en la fila. Se calcula la **vista previa**: qué módulos cambiarían, cuáles se arrastran por dependencias y a cuántos usuarios afecta.
2. El **arrastre** está desmarcado: si hace falta, márquelo. Sin él, la operación se rechaza y se indican los módulos implicados.
3. Escriba el motivo y confirme. Descontratar pide además confirmar su identidad.

Al terminar se muestra lo que se ha aplicado y lo que no ha cambiado. Si aparece el aviso de que no se ha podido invalidar la caché, avise a operaciones.

## Operación masiva de módulos

1. En **Centros**, marque los centros uno a uno (la selección se mantiene al buscar o pasar de página y se vacía al cerrar la sesión) y pulse **Operación masiva de módulos**.
2. Elija el módulo, una sola operación (contratar o descontratar) y escriba el motivo.
3. Pida la **vista previa**. Si no todos los centros cambiarían, se le avisa: se omiten los que ya están en ese estado o no admiten cambios de módulos.
4. Envíe la operación y confirme su identidad. **Contratar** queda encolado y se aplica en segundo plano. **Descontratar** crea una solicitud de doble autorización: **ningún centro cambia** hasta que otro administrador la apruebe.

## Salud de un centro

En la ficha del centro, pulse **Salud del centro**. Se muestran solo los datos que la plataforma ha podido medir: estado del centro, trabajos en cola y fallidos, módulos contratados y sus incoherencias de dependencias, la versión desplegada y las últimas migraciones. Un apartado que no aparece no se ha medido (no equivale a cero). El apartado **Incidencia de plataforma** solo aparece si ha habido un aprovisionamiento fallido o ha vencido un plazo de gracia.

### Trabajos fallidos y reintento

Debajo está la lista de trabajos fallidos del centro. Puede filtrarla por fecha del fallo, cola y tipo de trabajo (no hay búsqueda de texto libre). **Cargar más** trae los siguientes.

Con el permiso de reintento (soporte no lo tiene):

1. Pulse **Reintentar** en la fila.
2. Escriba el motivo y confirme su identidad.
3. El trabajo vuelve a la cola y desaparece de la lista. Si otra persona ya lo había reintentado, se le avisa y la lista se actualiza.

## Métricas

En **Métricas**, del menú principal, están las altas, bajas y eliminaciones del período (tres cifras distintas, que no se suman), los centros por estado y la adopción de cada módulo sobre el número de centros considerados. Los módulos esenciales no tienen recuento porque van incluidos siempre. Para otro período, elija **Desde** y **Hasta** y pulse **Aplicar período**; sin fechas se muestran los últimos 30 días.
