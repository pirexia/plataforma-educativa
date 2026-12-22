# ADR-084 · Paso de lista sin conexión en la PWA: almacenamiento local, sincronización y conflictos

**Estado**: **ACEPTADA** (2026-12-22, el usuario, con `OPEN-084-01` = B, `-02` = A y `-03` = A). Redactado por `architect`. `1.13-c` queda diseñado y **se construye antes del primer centro con datos reales**, no ahora.
**Fecha**: 2026-12-22
**Resuelve**: la solicitud de `docs/modulos/REQ-ACAD/asistencia.md §10.9`. Parte de dos decisiones ya tomadas por el usuario (2026-11-14) que aquí no se reabren: `OPEN-ACAD-47` = A y `OPEN-ACAD-52` = A.
**Se apoya en**: `ADR-008` (PWA en fase 1), `ADR-025` (cookie de sesión), `ADR-038 §8` (idempotencia), `ADR-079 §4.4` (Web Push). No sustituye a ninguno.
**Afecta a**: `1.13-c`, `1.19e`, `apps/web`, módulo `Asistencia`, `infra/containers/web/nginx.conf`, los guiones de E2E.

## Contexto

`RMOB-COM-001` exige pasar lista sin cobertura y sincronizar después con los conflictos resueltos. `1.13-a` y `1.13-b` ya funcionan en línea. Comprobado en el código el 2026-12-22:

| Hecho | Dónde | Consecuencia |
|---|---|---|
| La hoja del día, `recorded_at`, `version` y los dos `409` existen. El `409` de versión devuelve las marcas, quién y cuándo | `apps/api/app/Modules/Asistencia/Application/DaySheetService.php`, `AttendanceRollService.php:365` (`roll_exists`) y `:924` (versión) | El contrato de sincronización ya está. Faltan cinco cambios pequeños (§8) |
| Las claves de idempotencia caducan a las 24 h y se purgan **una vez al día**; la repetición no mira la caducidad | `RequireIdempotencyKey.php:94`, `routes/console.php:22` | Una clave vive entre 24 y ~48 h. El cliente solo cuenta con 24 |
| El middleware compara el *hash* del cuerpo **literal** y guarda también los `4xx` de negocio | `RequireIdempotencyKey.php:42-73`, `:101-106` | La cola guarda el cuerpo ya serializado; tras corregir un `4xx`, clave nueva |
| `PUT /attendance-rolls/{id}` no usa `Idempotency-Key` | `Asistencia/Http/routes.php` | La repetición de una corrección la protege solo la versión (§4.3) |
| Sin red, `GET /me` falla con estado `0`, la sesión queda en `error` y el *layout* pinta un error a pantalla completa | `useSession.ts`, `guard.ts`, `AppShellLayout.vue:161-167` | Hoy la aplicación no abre sin red, tampoco con *service worker* (§6) |
| **No hay CSP** en la SPA: `nginx.conf` no envía ninguna y `SECURITY.md:82` la deja para el primer despliegue | `infra/containers/web/nginx.conf` | La defensa principal frente a un XSS no está puesta (§4) |
| nginx sirve todo `*.js` como `immutable` durante un año | `nginx.conf` | `/sw.js` necesita su propia regla `no-store` |
| Los E2E usan `npm run dev` en `http://demo.plataforma.test:5173` | `apps/web/playwright.config.ts:22`, `apps/web/scripts/e2e-real-api.sh:8` | No es un contexto seguro: ahí no hay *service worker* ni Web Crypto. Hace falta otro arranque (§9) |

## Decisión

### 1. Opción A: cola propia en IndexedDB, enviada por la aplicación abierta

| Opción | Veredicto |
|---|---|
| **A** · Cola propia y *service worker* solo para el armazón | **Elegida.** Un camino de envío, el cliente de API de siempre (cookie, CSRF) y conflictos en pantalla |
| **B** · Background Sync | No evita A. **Ni Firefox ni Safari lo implementan**, y en Chrome existe desde la 49 [1]. Tampoco renueva una sesión ni pregunta por un conflicto |
| **C** · Reintento en memoria | Incumple `RMOB-COM-001`: se pierde al recargar |
| **D** · Aplicación nativa | Contradice `ADR-008` |
| **No hacerlo ahora** | **Opción legítima**, no un descarte. No hay centros reales, el pase en línea funciona y el contrato del servidor no caduca. Contra: el requisito es de fase 1 y lo llama «crítico». Se propone aceptar el diseño ya y fijar aparte cuándo se construye (`OPEN-084-01`) |

### 2. *Service worker* escrito a mano

| | A mano | `vite-plugin-pwa` 2.0.0 (Workbox 7.4.1) |
|---|---|---|
| Licencia y versión | — | MIT, 2026-10-03; Workbox, MIT, 2026-05-04 [2] |
| Vite 8.3.7 (la instalada) | Sin acoplamiento | Compatible (`peerDependencies` llega a `^8.0.0`) [2] |
| Mantenimiento | Nuestro: ~100 líneas y un plugin de Vite que escribe la lista de ficheros | Activo, pero Workbox publicó tres versiones en 19 meses y cambió de equipo dentro de Chrome [3] |
| Coste añadido | Tests propios | `workbox-build` trae 37 dependencias directas de desarrollo (Babel, Rollup…) que vigilan Renovate y Trivy |

**A mano.** La librería es válida, pero solo usaríamos la precarga y el repliegue de navegación. Reversible: si `1.19e` u otra entrega necesitan estrategias de caché, se pasa a `injectManifest` sin tocar la cola. Reglas del fichero:

- Un solo `/sw.js` y un solo manifiesto. Los crea la primera entrega que llegue (`1.13-c` o `1.19e`); la otra los extiende y al revertir retira solo lo suyo.
- **Navegación: primero la red**, con ~3 s de espera, y después el armazón en caché. Así, con red, un despliegue se ve igual que hoy y un *service worker* defectuoso hace menos daño.
- Guarda solo el armazón. **Nunca intercepta ni guarda `/api/*`**, tampoco navegaciones (retornos de SSO).
- No usa `importScripts` y no envía la cola. Reversión: publicar un `/sw.js` que se desregistre y borre cachés (o solo su parte), ensayado y escrito en `RUNBOOK.md`.

### 3. IndexedDB sin librería

`idb` 8.0.4 (ISC, sin dependencias) y Dexie 4.4.7 (Apache-2.0) están mantenidas [2], pero necesitamos dos almacenes y unas cinco operaciones sin consultas. Se escriben tras una interfaz propia (`OfflineStore`, ~80 líneas), lo que permite cambiar a `idb` tocando un fichero. Se cifra **antes** de abrir la transacción (IndexedDB la cierra si se espera a otra promesa). Una sola pestaña envía a la vez, con Web Locks.

### 4. Cifrado: se mantiene, sin presentarlo como la protección

AES-GCM con clave no extraíble de Web Crypto. Lo que protege de verdad:

| Amenaza | ¿Protege? |
|---|---|
| Copia de los ficheros del navegador, **Chrome y Firefox** | **No.** El código de ambos escribe los bytes de la clave junto al resto del valor guardado [4][5] |
| Lo mismo, **Safari** | En parte: envuelve la clave con una maestra del llavero del sistema [6] |
| XSS, o alguien con el móvil desbloqueado | **No** |
| Inspección casual del almacenamiento, volcados de soporte | Sí |

Se mantiene porque cuesta poco y cumple la letra de `RMOB-COM-003` («sin almacenamiento local de datos sensibles **en claro**»). No permite rebajar ninguna otra medida. La protección real es: pocos datos y solo de hoy, el cifrado del propio móvil y la CSP. Por eso **la CSP estricta en la SPA es condición para activar el modo con datos reales**.

Alternativas valoradas:

- **Clave entregada por el servidor con la sesión**: en memoria, se pierde al recargar y sin red no se abre nada (incumple `CA-ACAD-193`); guardada, volvemos al mismo sitio. Descartada.
- **Clave derivada de un PIN**: frena a quien coge el móvil, pero quien copie los datos prueba un PIN corto en poco tiempo. Es una opción de `OPEN-084-02`, no una mejora del cifrado.
- **Clave ligada a una *passkey***: la única que uniría la clave a la huella o la cara. El producto no tiene *passkeys* y no he comprobado su soporte: **sin verificar**. Es la evolución natural si se añaden.

### 5. Caducidades y revocación

| Dato | Regla |
|---|---|
| Hoja del día | Hasta el **final del día en la zona del centro**, con la hora calculada por el servidor (`expires_at`). **Se eliminan las 18 h**: solo actuarían en descargas anteriores a las 6:00 y son una segunda regla que probar. Si el reloj del móvil retrocede respecto a la descarga, se borra |
| Cola (sin nombres) | A los **7 días** deja de enviarse sola y pide revisión. A los **14 se borra** y se avisa. El borrador no ponía final, y conservar sin límite no se justifica |
| `401` (sesión caducada **o** revocada; no se distinguen) | Se borra la hoja y **se conserva la cola** hasta que entre el mismo usuario |
| `403` del módulo o del permiso | Se borra la hoja; la cola pasa a «Requiere revisión» |
| Cierre de sesión o entrada de otro usuario | `OPEN-ACAD-52` = A: avisar y borrar todo, también sin red |

**Excepción a `RMOB-COM-004` que se acepta**: el requisito pide borrar tras una revocación remota, y con `401` o `403` se conserva la cola (matrículas y marcas, sin nombres) hasta 14 días. Borrarla haría perder los pases en el caso habitual, la sesión caducada, que no se distingue de la revocación. La hoja con nombres sí se borra.

Las caducidades se aplican **al abrir la aplicación**: ningún navegador borra a su hora con ella cerrada. Un móvil sin red no recibe la revocación. Ambos riesgos se aceptan y se declaran en `PRIVACY.md`.

Safari añade su propio límite: sin instalar, borra lo guardado tras 7 días de uso del navegador sin tocar el sitio; instalada en la pantalla de inicio, está exenta [7]. Al instalarla, sus datos quedan separados de los de Safari, así que hay que iniciar sesión otra vez.

### 6. Abrir sin red con la sesión caducada

- Estado nuevo `offline` en `useSession`, solo si `GET /me` falla **por red** (`status 0`) o con `502/503/504` y hay una hoja vigente. Un `401` nunca lleva a él.
- El *guard* deja pasar solo a rutas con `meta.offline`: la hoja del día y el pase. El resto muestra «Necesita conexión». El *layout* reducido no enseña menú ni perfil, pero **sí «Cerrar sesión»**: borra los datos locales en el acto y deja apuntado que hay que cerrar la sesión en el servidor, lo que se envía al volver la red antes que nada. Límite que se declara: la cookie `httpOnly` no se puede borrar sin red, así que hasta entonces (o hasta que caduque por inactividad) la sesión sigue viva en ese navegador.
- Con la hoja se guardan los permisos `asistencia.crear` y `asistencia.actualizar` y si el curso admite escritura: hoy los pide a la API `RollView.vue`. Solo sirven para pintar; el servidor decide al recibir (`INV-002`, `INV-010`).
- **Visible sin sesión validada**: horario de hoy, nombres del alumnado de esas clases, sus marcas y quién hizo el pase. Nada más.
- **Riesgo que se acepta**: la caducidad por inactividad deja de proteger esos nombres durante el día. Quien tenga el móvil desbloqueado los ve y puede dejar marcas en la cola, aunque **no enviarlas** si la sesión ha caducado. Lo confirma el usuario en `OPEN-084-02`.
- **Auditoría.** Hoy la hoja del día solo deja fila `read` por cada pase **con marcas** (`RN-ACAD-195`); la lista de nombres no se audita (`asistencia.md §3.7`). Con el modo sin conexión esos nombres salen a un móvil, así que la entrega de la hoja con `offline.enabled` **registra además una fila `read` sin valores** (`INV-003`, `INV-008`; cambio de servidor de §8). Las consultas posteriores en el móvil sin red no se auditan: el servidor no las ve. Se declara en `PRIVACY.md`.

### 7. Navegadores

| Navegador | Mínimo | Nota |
|---|---|---|
| Chrome y Edge (Android, escritorio) | 111 | Mínimo de Vite y Tailwind 4 [8] |
| Safari (iOS, iPadOS, macOS) | 16.4 | Igual [8]. Se recomienda instalarla |
| Firefox | 128 | Igual [8] |
| Navegación privada, WebView de otras aplicaciones, contexto no seguro | Sin modo sin conexión | Solo en línea, y la pantalla lo dice |

Service Worker, IndexedDB, Web Crypto y Web Locks están en todos esos mínimos [1]. Se **detecta la función**, no el navegador. El E2E automático cubre Chromium; iPhone y Android, a mano (`CA-ACAD-199`).

### 8. Sincronización, conflictos y cambios de servidor

Vale `asistencia.md §10.4` y `§10.5` con estas correcciones:

1. **Un elemento pendiente por pase.** Si todavía **no se ha intentado enviar**, un nuevo «Guardar» lo sustituye, conserva la base y lleva clave nueva. Si **ya se intentó** y no hay respuesta, no se toca (el servidor puede haberlo aceptado): el nuevo guardado queda detrás, toma como base lo enviado y sale cuando el primero se resuelve. Sustituirlo perdería en silencio una marca quitada.
2. El elemento guarda la **base completa** (marcas y versión), no solo la versión: sin ella no hay fusión posible cuando la hoja ya se borró. La pantalla de conflicto pide los nombres a la API, porque en ese momento hay red.
3. **Tres casos que faltan**: si el servidor ya tiene lo que se quería guardar (respuesta perdida de un `PUT`), se da por enviado; el mismo alumno con el **mismo** valor no es conflicto; y `in_progress` se reintenta y, si persiste, se envía con clave nueva, porque la clave natural del pase impide el duplicado.
4. `422 recorded_at_invalid` (móvil adelantado más de 5 minutos) se reenvía una vez **sin** `recorded_at` y con clave nueva. No se bloquea un pase por un reloj.
5. **Formato incompatible** (`RMOB-COM-002`): antes de enviar, la aplicación pide la hoja del día, lee `min_client_format` y, si el suyo es menor, obliga a actualizar sin tocar la cola. La comprobación es del cliente (cambia `CA-ACAD-197`, que la pone en la API). Cada versión de la aplicación lee el formato de cola actual y el anterior; uno más antiguo se muestra como «Requiere revisión» y no se envía. Sustituye a «el *service worker* nuevo no toma el control con cola pendiente»: la cola no vive en él.

Cambios de servidor, todos **aditivos**:

| Cambio | Motivo |
|---|---|
| `offline: { enabled, expires_at, min_client_format }` en la hoja del día | El docente no puede leer `GET /attendance-settings` (pide `configuracion_asistencia.leer`); `min_client_format` cubre `RMOB-COM-002` |
| Columna `offline_enabled` en `attendance_settings`, y campo **opcional** en su `PUT` | Ajuste del centro (`OPEN-ACAD-47`) |
| La lista guardada (`roster`) en los pases existentes de la hoja | Hoy hace falta una petición más por pase (`RollView.vue`), y sin red no se puede |
| Fila `read` al entregar la hoja con `offline.enabled`, también sin pases | Rastro de que los nombres salieron del servidor (§6) |
| Reglas de nginx para `/sw.js` y el manifiesto (`no-store`) y, al llegar la CSP, `worker-src 'self'; manifest-src 'self'` | Sin `worker-src`, el navegador usa `child-src`, `script-src` y `default-src`, por ese orden [9]: una CSP con `script-src 'self'` no lo bloquea |

**Límite funcional**: la hoja trae las sesiones del horario, no los pases diarios, que exigen `group`. Sin red solo se podrá hacer el pase diario de un grupo **abierto ese día con conexión**. Afecta a quien pasa lista una vez al día; #885 («mis grupos») lo resolvería.

### 9. Entregas

No cabe en 3 tramos. Se parte en dos, ambas críticas:

| Entrega | Tramos | Contenido |
|---|---|---|
| **`1.13-c1`** | T1 | *Service worker*, manifiesto, nginx y arranque de E2E sobre la aplicación **compilada** en contexto seguro |
| | T2 | Cambios de servidor; `offline_enabled` nace en `false` y sin interfaz |
| | T3 | `OfflineStore`, cifrado, precarga, caducidades, borrado, apertura sin red en solo lectura y **su E2E real con la red cortada** (activando el ajuste por API) |
| **`1.13-c2`** | T1 | Cola, envío y reanudación tras iniciar sesión |
| | T2 | Fusión, pantalla de conflicto, formato incompatible |
| | T3 | Ajuste del centro y aviso de privacidad, E2E de envío y conflictos con la red cortada y prueba en móviles |

`c1` no enciende nada para nadie, así que se puede mezclar sola. **El ajuste es `false` por defecto en todos los centros y lo activa cada centro.** La CSP de la SPA no la construye ninguna de estas entregas (es del primer despliegue real, `OPEN-11`): hasta que esté, ningún centro con datos reales puede activarlo, y `SYSADMIN.md` lo lista como condición. Lo primero de `c1`·T1 es demostrar el E2E en contexto seguro (`*.localhost`, HTTPS local o una opción de Chromium): cuál funciona con la resolución de centro por subdominio está **sin verificar**, y si ninguna sirve, se para.

## Consecuencias

- Los nombres de menores salen del servidor a móviles personales. Validación jurídica, aviso legal redactado por personas en los cuatro idiomas y CSP son **condiciones antes de datos reales**, no antes de programar.
- Excepción acotada a la regla de no guardar datos de personas en el navegador (`UI-3` de `REQ-FAM-UNIT/funcional.md`; `asistencia.md §11.3`): solo este módulo y solo estos datos. `localStorage` sigue prohibido.
- El docente tiene que abrir la aplicación con red una vez al día y volver a abrirla para enviar.

## Fuentes (consultadas el 2026-12-22)

1. Compatibilidad, MDN: `SyncManager`, `ServiceWorker`, `CryptoKey`, `LockManager`, `IDBFactory` en https://raw.githubusercontent.com/mdn/browser-compat-data/main/api/ (`<nombre>.json`).
2. Versiones, fechas, licencias y `peerDependencies`: https://registry.npmjs.org/vite-plugin-pwa, `/workbox-build`, `/idb`, `/dexie`.
3. Traspaso al equipo Aurora: https://raw.githubusercontent.com/GoogleChrome/workbox/v7/README.md.
4. Chromium, `WriteCryptoKey`: https://raw.githubusercontent.com/chromium/chromium/main/third_party/blink/renderer/bindings/modules/v8/serialization/v8_script_value_serializer_for_modules.cc. Leído el código, no probado sobre un perfil real.
5. Firefox, `CryptoKey::WriteStructuredClone`: https://raw.githubusercontent.com/mozilla-firefox/firefox/main/dom/crypto/CryptoKey.cpp. Igual.
6. WebKit: https://raw.githubusercontent.com/WebKit/WebKit/main/Source/WebCore/crypto/cocoa/SerializedCryptoKeyWrapCocoa.mm. Que Safari en iOS use justo esa clave maestra está **sin verificar**.
7. https://webkit.org/tracking-prevention/ y https://developer.mozilla.org/docs/Web/API/Storage_API/Storage_quotas_and_eviction_criteria. Sin probar en un iPhone.
8. https://raw.githubusercontent.com/vitejs/vite/main/docs/guide/build.md y https://raw.githubusercontent.com/tailwindlabs/tailwindcss.com/main/src/docs/compatibility.mdx.
9. https://raw.githubusercontent.com/mdn/content/main/files/en-us/web/http/reference/headers/content-security-policy/worker-src/index.md.

## Decisiones del usuario (2026-12-22)

| ID | Pregunta | Opciones | Decidido (= recomendación) |
|---|---|---|---|
| `OPEN-084-01` | ¿Cuándo se construye? | **A** · Es el siguiente paso. **B** · Antes del primer centro con datos reales, pero no ahora. **C** · Se aplaza a la fase 3 con la aplicación nativa (cambia `RMOB-COM-001`) | **B.** El pase en línea ya funciona y el diseño queda cerrado. A solo compensa si hay ya un centro piloto con mala cobertura |
| `OPEN-084-02` | Los nombres de las clases de hoy, ¿pueden verse sin red aunque la sesión haya caducado? | **A** · Sí, hasta el final del día. **B** · Sí, tras un PIN propio de la aplicación. **C** · No, solo mientras dure la sesión (30 minutos por defecto) | **A.** Con C el modo casi no sirve para una jornada. B añade otra clave que olvidar y protege poco si el móvil ya tiene bloqueo |
| `OPEN-084-03` | ¿Quién hace la prueba en un iPhone y un Android reales, y con qué certificado? | **A** · El usuario, con sus móviles y un certificado válido en staging. **B** · Solo emulación, y se declara no probado | **A.** El certificado de pruebas actual no vale para un *service worker*. Sin esa prueba no se activa el modo |
