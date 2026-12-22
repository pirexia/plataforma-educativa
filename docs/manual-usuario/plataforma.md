# Manual de administración de la plataforma (backoffice)

> Documento vivo (`REQ-BO`, paso `1.6f`), se amplía con cada entrega. Va dirigido al personal de la empresa que opera la plataforma, no a los centros. Hoy cubre el acceso, el inventario de centros y el alta de un centro (`1.6f-a`). El resto de operaciones (ciclo de vida, módulos, salud, *flags*, administradores, lista blanca de IP y registro de acciones) se hace todavía por API.

El backoffice está en un nombre de equipo propio, distinto del de cualquier centro, y solo responde a las direcciones IP de la lista blanca. Está disponible en español, inglés, alemán y francés: se muestra en el idioma de su cuenta (antes de entrar, en el del navegador). Solo un superadministrador puede cambiar ese idioma, por API.

## Activar su cuenta

1. Recibirá un correo de invitación. Abra su enlace.
2. Elija una contraseña y repítala. Si no cumple la política, se le indica por qué.
3. Se le lleva al inicio de sesión. El enlace sirve una sola vez; si ha caducado o ya se usó, pida una invitación nueva.

## Iniciar sesión y segundo factor

El segundo factor (una aplicación de autenticación por código de seis cifras) es obligatorio, sin excepciones.

- **La primera vez**: tras su contraseña, escanee el código QR con la aplicación (o introduzca la clave a mano) y escriba el código que le muestre. Después verá los **códigos de respaldo una sola vez**: guárdelos en un lugar seguro antes de continuar. Hoy la pantalla de acceso **no admite** un código de respaldo en lugar del de la aplicación; si pierde el dispositivo, otro superadministrador debe restablecer su segundo factor.
- **Las siguientes**: correo, contraseña y el código de la aplicación. Cada código sirve una sola vez.

La sesión caduca tras un tiempo de inactividad y se le pide entrar de nuevo. «Cerrar sesión», en la cabecera, la termina al momento.

## Confirmar su identidad

Las operaciones sensibles (como dar de alta un centro) pueden pedirle de nuevo la contraseña y un código. Si acaba de usar un código, espere al siguiente. Si cancela, la operación no se ejecuta.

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
