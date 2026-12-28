# REQ-BO · Interfaz del backoffice (`apps/backoffice`) · paso `1.6f`

| Campo | Valor |
|-------|-------|
| Paso | `1.6f` de `PLAN-IMPLEMENTACION.md` (añadido el 2026-12-12 por decisión del usuario) |
| Estado | **APROBADA por el usuario el 2026-12-14**, con las diez `OPEN-BO-UI-NN` de §8 resueltas en su opción A (recomendada). `OPEN-BO-UI-01` resuelta por `ADR-096` (`ACEPTADA`, 2026-12-22) |
| Requisitos | `REQ-BO-001`, `-002`, `-004` (reducido), `-005` (puntos 1-2), `-006` (reducido), `-007`. Los mismos que `1.6`-`1.6e`; **esta especificación no añade requisitos funcionales** |
| Depende de | API `/api/platform/v1` de `1.6`-`1.6e` (**implementada**, 53 rutas en `apps/api/app/Modules/Backoffice/Http/routes.php`); `ADR-046 §4.1` y `§4.6`; `ADR-088` (**PROPUESTA**, ver §2.4); `ADR-052`/`ADR-064` y `docs/design-system.md §22`; `ADR-054` (tablas); `ADR-025`/`ADR-038` |
| **Clasificación del paso** | **crítico** (§7) |

> Fuente de verdad del comportamiento: `funcional.md`, `api.md` y `permisos.md` de este módulo. Este fichero solo describe **pantallas, flujos de cliente, despliegue de la SPA y pruebas**. Donde la interfaz necesita algo que la API no da, se lista como hueco (§1.3) y como pregunta abierta (§8); **no se inventa**.

---

## 1. Alcance

### 1.1 Pantallas y flujos, mapeados a la API

Todas las rutas son relativas a `/api/platform/v1`. «Cap.» es la capacidad de `permisos.md §4`; «Reauth» marca las operaciones de la lista cerrada de `api.md §4`.

| ID | Pantalla / flujo | Endpoints | Cap. | Reauth | REQ |
|----|------------------|-----------|------|:---:|-----|
| P-01 | **Canje de invitación** (fijar contraseña desde el enlace del correo) | `GET /csrf-cookie`, `POST /admin-invitation-redemptions` | — (posesión del token) | — | `REQ-BO-007` |
| P-02 | **Inicio de sesión** (credenciales) | `GET /csrf-cookie`, `POST /auth/session` | — | — | `REQ-BO-007` |
| P-03 | **Desafío MFA** (TOTP o código de respaldo) | `POST /auth/session/mfa` | — | — | `REQ-BO-007` |
| P-04 | **Alta del segundo factor** obligatoria (sin factor confirmado, la sesión solo alcanza `/mfa/*`, `RN-BO-05`) y presentación única de códigos de respaldo | `POST /mfa/factors`, `POST /mfa/factors/{id}/confirm`, `GET /mfa/recovery-codes` | Identidad | — | `REQ-BO-007` |
| P-05 | **Cierre de sesión**; caducidad por inactividad (`RN-BO-09`) | `DELETE /auth/session`; respuesta `401` de cualquier ruta | Identidad | — | `REQ-BO-007` |
| P-06 | **Diálogo de reautenticación** (transversal: se abre al recibir `403` `urn:pge:error:reauthentication-required` y reintenta la petición original una vez; admite código de respaldo) | `POST /auth/reauthenticate` | Identidad | — | `REQ-BO-007`, `RN-BO-08` |
| P-07 | **Marco de la aplicación**: cabecera con identidad y roles, navegación filtrada por capacidad, idioma | `GET /me` | Identidad | — | `REQ-BO-007` |
| P-10 | **Inventario de centros** (tabla paginada; filtros `status`, `module_code`, `autonomous_community`, `q`, `grace_expired`, `provisioning`; orden de `api.md §3.3`) | `GET /tenants` | `tenant.leer` | — | `REQ-BO-001` |
| P-11 | **Alta de centro** (formulario de `api.md §2.4.1`; `Idempotency-Key` obligatoria; seguimiento de `provisioning.state`) | `POST /tenants`, `GET /tenants/{id}` | `tenant.crear` | Sí | `REQ-BO-001` |
| P-12 | **Ficha del centro**: datos, estado, historial de estados, acciones de plataforma sobre el centro | `GET /tenants/{id}`, `GET /tenants/{id}/lifecycle-events` (página), `GET /tenants/{id}/admin-action-logs` | `tenant.leer` | — | `REQ-BO-001`, `-007` |
| P-13 | Editar nombre y `suspension_message` | `PATCH /tenants/{id}` | `tenant.actualizar` | — | `REQ-BO-001` |
| P-14 | Cambio de `slug` (con aviso de efectos, `api.md §2.5`) | `POST /tenants/{id}/slug` | `tenant.actualizar` | Sí | `REQ-BO-001` |
| P-15 | **Transiciones de estado** (suspender/reactivar, baja, rescate, eliminación con `confirmation_name`); solo se ofrecen las de la matriz de `api.md §2.4.2` para el estado actual; eliminación muestra «pendiente de segundo administrador» (`202`) | `POST /tenants/{id}/transitions` | Según destino (`tenant.suspender`, `tenant.baja`, `tenant.eliminar`) | Solo `en_baja`/`eliminado` | `REQ-BO-001` |
| P-16 | **Clonar centro** (muestra `copied`/`not_copied` de la respuesta) | `POST /tenants/{id}/clone` | `tenant.crear` | Sí | `REQ-BO-001` |
| P-20 | **Doble autorización**: bandeja (filtros `status`, `action`, `requested_by`), detalle con `payload` congelado, aprobar/rechazar con motivo | `GET /dual-authorizations`, `GET /dual-authorizations/{id}`, `POST …/approval`, `POST …/rejection` | `autorizacion.leer` + cap. de la acción (`permisos.md §5.2`) | Sí (aprobar y rechazar) | `REQ-BO-007` |
| P-30 | **Módulos del centro**: matriz de una fila por módulo con los tres estados (`esencial` bloqueado), `missing_dependencies`, `dependent_modules`, motivo | `GET /modules`, `GET /tenants/{id}/modules` | `modulo.leer` | — | `REQ-BO-002` |
| P-31 | Contratar / descontratar con **vista previa** obligatoria antes de confirmar, `cascade` explícito (por omisión `false`), muestra `applied`/`unchanged` y `cache_invalidated: false` | `POST /tenants/{id}/modules/preview`, `PUT /tenants/{id}/modules/{code}` | `modulo.contratar` | Solo `enabled: false` | `REQ-BO-002` |
| P-32 | **Operación masiva**: selección explícita de centros (desde el inventario), una dirección por lote, vista previa, `Idempotency-Key`; distingue los dos `202` (`module_rollout` vs `dual_authorization`) | `POST /module-rollouts/preview`, `POST /module-rollouts`, `GET /tenants` | `modulo.contratar_masivo` | Sí | `REQ-BO-002` |
| P-40 | **Ficha de salud** del centro (solo los bloques presentes; un campo ausente **no** se pinta como 0, `RN-BO-83`) | `GET /tenants/{id}/health` | `salud.leer` | — | `REQ-BO-004` |
| P-41 | **Trabajos fallidos** del centro (cursor; filtros sin `q`) y **reintento** con motivo | `GET /tenants/{id}/failed-jobs`, `POST /tenants/{id}/failed-jobs/{uuid}/retry` | `salud.leer`; `job.reintentar` | Sí (reintento) | `REQ-BO-004` |
| P-42 | **Métricas**: centros por estado, altas/bajas/eliminaciones del período; adopción por módulo con su denominador `of_tenants` | `GET /metrics/platform`, `GET /metrics/module-adoption` | `metrica.leer` | — | `REQ-BO-006` |
| P-50 | **Catálogo de *flags*** (tabla paginada; filtros `module_code`, `status`, `retired`, `q`) y detalle con reglas | `GET /feature-flags`, `GET /feature-flags/{key}` | `flag.leer` | — | `REQ-BO-005` |
| P-51 | **Editor de reglas** (conjunto completo, `PUT`), con vista previa de exposición | `POST /feature-flags/{key}/rules/preview`, `PUT /feature-flags/{key}/rules` | `flag.leer`; `flag.gestionar` | Sí (escribir reglas) | `REQ-BO-005` |
| P-52 | **Interruptor** `activo`/`forced_off` (apagar sin reautenticación; encender con ella, `api.md §2.12`) | `PUT /feature-flags/{key}/state` | `flag.gestionar` | Solo destino `activo` | `REQ-BO-005` |
| P-53 | ***Flags* de un centro** con `matched_by`; designar/retirar *early adopter* | `GET /tenants/{id}/feature-flags`, `PUT /tenants/{id}/early-adopter` | `flag.leer`; `tenant.actualizar` | — | `REQ-BO-005` |
| P-60 | **Administradores de plataforma**: listado, alta (invita), edición, roles, suspender/reactivar, baja, restablecer MFA | `GET/POST /admins`, `GET/PATCH/DELETE /admins/{id}`, `PUT /admins/{id}/roles`, `POST /admins/{id}/status`, `DELETE /admins/{id}/mfa` | `admin.*` | Sí (alta, baja, MFA) | `REQ-BO-007` |
| P-61 | **Lista blanca de IP** (con el aviso de `api.md §2.3`: borrar no comprueba autobloqueo) | `GET/POST /ip-allowlist`, `DELETE /ip-allowlist/{id}` | `ip_allowlist.*` | Sí (alta y baja) | `REQ-BO-007` |
| P-62 | **Registro de acciones de plataforma** (cursor; filtros de `api.md §3.3`; **sin exportación**, `api.md §2.9`) | `GET /admin-action-logs` | `auditoria_plataforma.leer` | — | `REQ-BO-007` |

> **Estado de la implementación (`1.6f-a`)**, sin cambiar lo aprobado: en **P-10** los filtros `autonomous_community` y `provisioning` no se ofrecen (issue [#933](https://github.com/pirexia/plataforma-educativa/issues/933)).

> **Estado de la implementación (`1.6f-b`, implementada)**: P-12 a P-16 y P-20 entregadas. En **P-20** el filtro `requested_by` solo se ofrece con `admin.leer` (busca en `GET /admins`), y solicitante y aprobador se muestran por identificador público (o «Usted»).
>
> **Estado de la implementación (`1.6f-c`, implementada)**: P-30 a P-32 y P-40 a P-42 entregadas. P-40 y P-41 comparten la ruta `/centros/:id/salud`; la fecha final de los filtros se envía con `T23:59:59` para que el día elegido quede incluido; las métricas están en `/metricas`.
>
> **Estado de la implementación (`1.6f-d`, tramo 1)**: P-50 a P-53 entregadas en `/flags`, `/flags/:key` y `/centros/:id/flags`. El catálogo no ofrece ordenar (la API ignora `sort`). En P-51 la regla de un centro concreto pide su identificador público. En P-53 la API no informa de si el centro ya es piloto: se ofrecen designar y retirar. Cuando `newly_exposed`/`newly_hidden` llegan vacías no se distingue «ninguno» de «más de 50».
>
> **Estado de la implementación (`1.6f-d`, tramo 2)**: P-60 a P-62 entregadas en `/administradores`, `/lista-blanca` y `/registro`. La API no filtra administradores por rol ni ordena, ni informa de la invitación: «pendiente de activación» se deduce de que la cuenta no ha iniciado sesión ni tiene segundo factor. El registro muestra actor, centro y objeto por identificador público. El `409` de «último superadministrador» no se alcanza desde la interfaz (quien actúa es siempre superadministrador): se cubre con Vitest y con el test de la API.

### 1.2 Fuera de alcance

Todo lo que `funcional.md §2.2` excluye sigue fuera y **no tiene pantalla**: planes y facturación (`REQ-BO-003`), impersonación (`REQ-SUP-003`), ventanas de mantenimiento y avisos (`REQ-BO-005` puntos 3-4), exportación durante la baja, purga física, aprovisionamiento *enterprise*. Tampoco hay exportación CSV de ningún listado (no existe en la API). Ninguna pantalla muestra datos personales de alumnos, familias o personal de los centros (`RN-BO-33`).

### 1.3 Huecos de la API que la interfaz necesita (verificados el 2026-12-14 sobre el código)

| # | Hueco | Efecto en la UI | Pregunta |
|---|-------|-----------------|----------|
| H-1 | `GET /me` (`PlatformAdminResource`) devuelve `roles` y `mfa_enrolled`, **no las capacidades** | La navegación y los botones no pueden filtrarse por capacidad sin duplicar en el cliente el mapa rol→capacidad, que `permisos.md §2` declara de fuente única en el código | `OPEN-BO-UI-02` |
| H-2 | No hay autoservicio de **idioma** propio: el idioma se cambia con `PATCH /admins/{id}`, que exige `admin.actualizar` (solo `superadministrador`) | `soporte`, `operaciones` y `comercial` no pueden cambiar su idioma | `OPEN-BO-UI-05` |
| H-3 | No hay **cambio de contraseña** propio (solo se fija al canjear la invitación) | Ningún flujo de «cambiar mi contraseña». **No se inventa**: `REQ-BO-007` no lo pide expresamente | `OPEN-BO-UI-05` |
| H-4 | La ventana de reautenticación (`platform_admin_sessions.reauthenticated_at`) **no se expone** | El cliente no puede avisar antes: reacciona al `403` tipado (P-06). Es suficiente; se documenta, no se pide cambio | — |
| H-5 | **URL del enlace de invitación** que lleva el correo de `SendPlatformAdminInvitationEmail`: no verificado que apunte a una ruta del *host* de plataforma ni su forma | P-01 necesita una ruta estable (`/invitacion/{token}` o similar) que el correo y la SPA compartan | `OPEN-BO-UI-06` |
| H-6 | Los filtros de `GET /admin-action-logs` se llaman `actor_platform_admin_id` y `affected_tenant_id` (`api.md §3.3`): **sin verificar** que acepten `public_id` (`ADR-029`) y no la clave interna | Si aceptan clave interna, P-62 no puede filtrar por centro ni por actor con lo que la API le da | `OPEN-BO-UI-06` |
| H-7 | Formato de la respuesta de `POST /mfa/factors` (si incluye la URI `otpauth://` o una imagen del QR): sin verificar | Condiciona si la SPA necesita una librería de QR (dependencia nueva) | `OPEN-BO-UI-07` |
| H-8 | **`REQ-SEED` no crea ningún administrador de plataforma** ni entrada de lista blanca; `compose.yaml` no define `BACKOFFICE_HOST` | Sin esto **no hay E2E real posible** (con lista vacía, `RN-BO-07` deniega todo) | `OPEN-BO-UI-04` |

---

## 2. Arquitectura del SPA

### 2.1 Estructura propuesta de `apps/backoffice`

Proyecto Vite independiente con su propio `package.json`, `dist` y contenedor (`ADR-046 §4.1`). Misma pila que `apps/web` (Vue 3 + TS + Vite, Tailwind, shadcn-vue/Reka UI, TanStack Table, vue-i18n): **sin dependencias nuevas** salvo lo que decida `OPEN-BO-UI-07`.

```
apps/backoffice/
├── package.json · vite.config.ts · tsconfig*.json · components.json · playwright.config.ts
├── src/
│   ├── main.ts · App.vue · router/ (guardas: sesión, MFA, capacidad)
│   ├── api/            client.ts (CSRF, 401, 403 reauth, Idempotency-Key), recursos tipados por área
│   ├── session/        estado de sesión (/me), diálogo de reautenticación (P-06)
│   ├── components/ui/  componentes shadcn-vue (copia verificada, ADR-096)
│   ├── data-table/     componente de tablas (copia verificada, ADR-096)
│   ├── i18n/           index.ts + locales/{es,en,de,fr}.json
│   ├── areas/          auth · tenants · dual-auth · modules · health · metrics · flags · admins · ip-allowlist · audit
│   └── style.css       tokens de ADR-052 (sin tema por tenant: no hay tenant)
└── e2e-real/           especificaciones Playwright contra la API real (§5)
infra/containers/backoffice/ Containerfile (etapas dev/build/prod) · nginx.conf
infra/quadlet/backoffice.container   router Traefik de `/` (§2.3)
```

Reglas: **ningún `import` desde `apps/web`** (ni ruta relativa ni alias), comprobado por regla de ESLint o test de arquitectura en `apps/backoffice` (`CA-BOUI-002`); y **ningún `import` de `apps/backoffice` en `apps/web`**. Lo que se reutilice entra por la copia verificada de `ADR-096`.

### 2.2 Qué se reutiliza de `apps/web` y cómo

| Pieza de `apps/web` | Uso en el backoffice |
|---|---|
| `src/components/ui/*` (15 componentes vendorizados, `components.json` estilo `reka-nova`) | Mismos componentes. **Mecanismo: `ADR-096`** (copia verificada en el CI; la lista cerrada de rutas copiadas es la del ADR, que amplía esta tabla) |
| `src/data-table/` (TanStack, modos página y cursor, `ADR-054`) | Ídem. El backoffice usa página (`/tenants`, `/admins`, `/ip-allowlist`, `/dual-authorizations`, `/feature-flags`) y cursor (`/admin-action-logs`, `/failed-jobs`); `/lifecycle-events` pagina por página |
| `src/api/client.ts` (`apiFetch`, lectura de `XSRF-TOKEN`, `X-XSRF-TOKEN` en métodos no seguros, `credentials: 'include'`) | **Patrón**, no el fichero: el manejo de `401`/`403` de `apps/web` (`redirectToSessionWall`) es del tenant. El cliente del backoffice se escribe propio |
| Tokens de `ADR-052` y reglas de `design-system.md §22` | Mismos tokens y reglas; **sin** capa de marca por tenant (`useTenantBranding` no aplica) |
| `apps/web/src/i18n` | Mismo mecanismo (vue-i18n, códigos `es`/`en`/`de`/`fr`); claves propias, salvo los bloques `dataTable` y `shell.states`, idénticos a los de `apps/web` (`ADR-096`). Correspondencia `platform_admins.locale` (`es-ES`…) → código de la SPA en un único sitio |

> **Lo que `ADR-046` no decide**: dice que no se comparte *bundle*, pero no si el código fuente se comparte por copia o por paquete. Es una decisión estructural del monorepo (hoy no hay `package.json` raíz, ni *workspaces*, ni `packages/`) y afecta a `ADR-052` (fuente única del *design system*). Resuelto por `ADR-096` (`ACEPTADA`, 2026-12-22).

### 2.3 Enrutado de Traefik para la raíz de `panel.<dominio>`

Estado de partida (verificado): solo existe el *router* de `api@.container` `Host(__BACKOFFICE_HOST__) && PathPrefix(/api/platform)`, prioridad 20, con `platform-ipallowlist@docker`. `plataforma-web` ya está acotado por `HostRegexp` de centros. No hay *router* para `/` del *host* de plataforma (`OPEN-088-06`, «Cerrada (prevista)»).

| # | Cambio | Fichero |
|---|---|---|
| T-1 | Unidad nueva `backoffice.container` (contenedor de estáticos `nginx`, imagen propia etiquetada como las demás, `ADR-037`), `Wants=`+`After=`, nunca `Requires=`/`BindsTo=`, volúmenes con `:Z` si los hubiera, red externa (`ADR-028`) | `infra/quadlet/backoffice.container` |
| T-2 | *Router* `plataforma-backoffice`: `Host(__BACKOFFICE_HOST__) && PathPrefix(/)`, **prioridad menor que 20** para que `/api/platform` siga yendo a la API | Ídem |
| T-3 | Mismo *middleware* `platform-ipallowlist@docker` sobre T-2 (la SPA tampoco se sirve fuera de la lista: `ADR-046 §4.3`) | Ídem |
| T-4 | Cabeceras de seguridad y CSP (§2.5), en el sitio que decida `OPEN-BO-UI-03` | `infra/containers/backoffice/nginx.conf` o etiquetas de Traefik |
| T-5 | `install.sh`/`install-lib.sh` sustituyen `__BACKOFFICE_HOST__` también en la unidad nueva; reversión documentada en `operacion.md §0.2` fila 4 y `SYSADMIN.md` | `infra/` |

`ADR-088` está en **PROPUESTA**: si cambiara la forma de los *routers* antes de implementar, T-2/T-3 se adaptan a lo aceptado. Se señala, no se resuelve aquí.

### 2.4 Sesión, CSRF, MFA y reautenticación en el cliente

| Aspecto | Comportamiento del cliente |
|---|---|
| Cookie | La de sesión es `httpOnly` y de nombre propio (`BO_SESSION_COOKIE`); el cliente **nunca la lee**. Solo lee `XSRF-TOKEN` para la cabecera `X-XSRF-TOKEN`. **Nada en `localStorage`/`sessionStorage`** salvo preferencias no sensibles (visibilidad de columnas) |
| Arranque | `GET /csrf-cookie` antes del primer método no seguro; `GET /me` para decidir: `401` → P-02; `mfa_enrolled: false` → P-04; si no, P-07 |
| Rutas protegidas | Guardas del *router*: sin sesión → P-02 conservando la ruta de destino; sin factor → P-04; sin capacidad (según `OPEN-BO-UI-02`) → página «sin acceso». **La guarda es comodidad, no seguridad**: el servidor decide (`INV-002`) |
| `401` en cualquier llamada | Sesión caducada (`RN-BO-09`): se limpia el estado en memoria y se va a P-02 con aviso traducido |
| `403` `reauthentication-required` | Se abre P-06; tras `POST /auth/reauthenticate` correcto se **reintenta una sola vez** la petición original, **con la misma `Idempotency-Key`** si la llevaba. Cancelar no reintenta. Se distingue por `type`, nunca por texto (`api.md §4`) |
| `403` `ip-not-allowed` / `403` genérico | Pantalla de error genérica, sin revelar la causa (`api.md §5`) |
| `429` | Mensaje con el `Retry-After` |
| `Idempotency-Key` | En `POST /tenants`, `POST /tenants/{id}/clone` y `POST /module-rollouts`: se genera una por **intento de envío del formulario** y se conserva en reintentos de ese intento |
| `202` | Se muestra el recurso devuelto: `dual_authorization` → «pendiente de un segundo administrador» con enlace a P-20; `module_rollout` → «encolado» |
| Errores `422` | Por campo, con las claves `bo.*` traducidas que ya devuelve la API |
| Códigos de respaldo | Se muestran una vez (P-04) y no se guardan en el cliente |

### 2.5 Cabeceras y CSP propias

Hoy **no hay CSP ni cabeceras de seguridad en ninguna parte del producto** (`nginx.conf` de `apps/web` solo pone `Cache-Control`; ningún *middleware* `headers` en Traefik; issue #704). `CLAUDE.md §8` las exige «desde el primer despliegue»; esto es del backoffice y **no arregla `apps/web`** (se reporta, no se toca).

Política propuesta para la SPA del backoffice (el valor exacto se valida en la implementación contra el `build` real):

| Cabecera | Valor |
|---|---|
| `Content-Security-Policy` | `default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'` (`'unsafe-inline'`/`'unsafe-eval'` prohibidos) |
| `Strict-Transport-Security` | `max-age=31536000` (sin `preload` mientras el dominio sea de pruebas, `CLAUDE.md §9`) |
| `X-Content-Type-Options` | `nosniff` |
| `Referrer-Policy` | `no-referrer` (el enlace de invitación lleva un token en la URL) |
| `Permissions-Policy` | `camera=(), microphone=(), geolocation=()` |
| `Cross-Origin-Opener-Policy` | `same-origin` |
| `Cache-Control` | `index.html` sin caché; activos con *hash*, inmutables |

**Pendiente para `1.6f-a`** (`ADR-096`, visto en el paquete `reka-ui` 2.11.0, no en navegador): el `Select` copiado inserta un `<style>` en línea que `style-src 'self'` bloquea; se resuelve con el *hash* de ese estilo o sin `Select`, nunca con `'unsafe-inline'`. **Estado (`1.6f-a`)**: resuelto sin `Select`; la copia de `reka-ui` `select` no se importa en ninguna pantalla (se usa el `<select>` nativo).

En producción la SPA y la API comparten *host* (`connect-src 'self'` basta). En desarrollo y E2E, si la API va en otro puerto (§5.1), el `connect-src` de **desarrollo** incluye ese origen; la política de producción no cambia.

### 2.6 i18n, accesibilidad y diseño

- Cuatro idiomas (`es` por defecto, `en`, `de`, `fr`), ningún literal en plantillas (`INV-009`), comprobación de paridad de claves equivalente a `lint:i18n` de `apps/web`. Los textos de seguridad (MFA, códigos de respaldo, eliminación) se traducen con aviso al usuario (`ADR-097`).
- Idioma inicial: `locale` de `GET /me`; antes de la sesión, el del navegador acotado a los cuatro.
- WCAG 2.2 AA: foco gestionado en diálogos (P-06, confirmaciones), objetivos de 44 px, *reflow* a 320 px, estados de carga y vacío en todo listado (`design-system.md §22`).
- Sin tema por tenant; modo oscuro como `apps/web` (`ADR-052`).

---

## 3. Partición en entregas

Cada entrega ≤ 3 tramos de `implementer` (skill `ahorro-de-cuota`, punto 7), con su E2E real, su revisión y su cierre.

| Entrega | Contenido | Tramos estimados |
|---|---|---|
| **`1.6f-a`** · Chasis de la SPA, despliegue y acceso | Andamiaje de `apps/backoffice` (Vite, Tailwind, componentes según `ADR-096`, i18n, cliente HTTP de §2.4); contenedor de estáticos, *router* T-1..T-5 y cabeceras/CSP; servicio de desarrollo y E2E (§5.1) y semilla de plataforma (`OPEN-BO-UI-04`); P-01 a P-07; **P-10** (inventario, solo lectura) y **P-11** (alta de centro, que es el camino para crear los centros de staging sin `bo:create-admin`). Resolución de H-1 si `OPEN-BO-UI-02` = A | 3 |
| **`1.6f-b`** · Ciclo de vida y doble autorización | P-12 a P-16 y P-20 | 2-3 |
| **`1.6f-c`** · Módulos, salud y métricas | P-30 a P-32, P-40 a P-42 | 3 |
| **`1.6f-d`** · *Flags* y administración de plataforma | P-50 a P-53, P-60 a P-62 | 3 |

Si `1.6f-a` no cabe en tres tramos, **P-11 pasa a `1.6f-b`** (`OPEN-BO-UI-08`). El manual de usuario de plataforma (`docs/manual-usuario/`) se crea en `1.6f-a` y crece por entrega (`OPEN-BO-UI-09`).

---

## 4. Criterios de aceptación

Formato Dado/Cuando/Entonces. Los ID `CA-BOUI-NNN` llevan el `REQ-BO-NNN` que cubren (`INV-015`).

### 4.1 `1.6f-a`

- **`CA-BOUI-001`** (`REQ-BO-007`) · *Dado* el *host* de plataforma, *cuando* se pide `/` desde una IP de la lista blanca, *entonces* se sirve la SPA del backoffice y **no** la de los centros; *cuando* se pide desde el *host* de un centro, *entonces* no se sirve el backoffice.
- **`CA-BOUI-002`** · *Dado* el código de `apps/backoffice`, *cuando* se ejecuta su lint/test de arquitectura, *entonces* falla si algún fichero importa de `apps/web`; y el `dist` del backoffice no contiene ningún fichero del `dist` de `apps/web`.
- **`CA-BOUI-003`** · *Dado* la SPA desplegada, *cuando* se pide `index.html`, *entonces* la respuesta lleva todas las cabeceras de §2.5 y la CSP no contiene `unsafe-inline` ni `unsafe-eval`; *y* la consola del navegador no registra ninguna violación de CSP durante los E2E.
- **`CA-BOUI-004`** (`REQ-BO-007`) · *Dado* un token de invitación válido, *cuando* el invitado fija su contraseña en P-01, *entonces* la API responde con éxito, **no** se abre sesión y se le lleva a P-02; *dado* un token usado o caducado, *entonces* se muestra el error de `410` sin revelar más.
- **`CA-BOUI-005`** (`REQ-BO-007`) · *Dado* credenciales correctas, *cuando* se envían, *entonces* se pide el segundo factor y **no** se alcanza ninguna pantalla de P-07 en adelante hasta superarlo; *dado* credenciales incorrectas, *entonces* el mensaje es el mismo para usuario inexistente y contraseña errónea.
- **`CA-BOUI-006`** (`REQ-BO-007`, `RN-BO-05`) · *Dado* un administrador sin factor confirmado, *cuando* inicia sesión, *entonces* solo puede ver P-04; tras confirmar el TOTP ve los códigos de respaldo una vez y entra en P-07.
- **`CA-BOUI-007`** (`REQ-BO-007`) · *Dado* una sesión, *cuando* el usuario cierra sesión o la sesión caduca, *entonces* la siguiente navegación lleva a P-02 y la cookie de sesión ya no vale contra la API.
- **`CA-BOUI-008`** (`REQ-BO-007`, `RN-BO-08`) · *Dado* una sesión sin reautenticación viva, *cuando* se envía una operación sensible, *entonces* se abre P-06; tras reautenticar, la operación se ejecuta **una sola vez** (una única fila en `admin_action_logs`); *cuando* se cancela, *entonces* no se ejecuta.
- **`CA-BOUI-009`** · *Dado* el almacenamiento del navegador tras un E2E completo, *entonces* no contiene la cookie de sesión accesible por script, ni tokens, ni códigos de respaldo, ni contraseñas en `localStorage`/`sessionStorage`.
- **`CA-BOUI-010`** (`REQ-BO-007`) · *Dado* un administrador con rol `soporte`, *cuando* entra, *entonces* la navegación y los botones de escritura de P-10/P-11 no se muestran; *y cuando* fuerza la URL de P-11 y envía, *entonces* la API devuelve `403` y la UI lo muestra.
- **`CA-BOUI-011`** (`REQ-BO-001`) · *Dado* el inventario, *cuando* se filtra por `status` y se busca por `q`, *entonces* la tabla refleja la respuesta de `GET /tenants` con paginación y el estado de filtros en la URL.
- **`CA-BOUI-012`** (`REQ-BO-001`) · *Dado* un superadministrador reautenticado, *cuando* da de alta un centro en P-11, *entonces* se crea con `201`, se muestra `provisioning.state` hasta `completado` y aparece en P-10; *y* un doble clic o un reintento tras corte de red **no** crea dos centros (misma `Idempotency-Key`).
- **`CA-BOUI-013`** (`REQ-BO-001`, `RN-BO-49`) · *Dado* el formulario de alta, *cuando* el `slug` es la etiqueta reservada o ya existe, *entonces* se muestra el error del campo con la clave `bo.tenant.slug_reserved`/`slug_taken` traducida.
- **`CA-BOUI-014`** · *Dado* cada pantalla de la entrega en los cuatro idiomas, *entonces* no hay claves sin traducir y la paridad de claves pasa.
- **`CA-BOUI-015`** · *Dado* cada pantalla de la entrega, *cuando* se analiza con la herramienta de accesibilidad que ya use `apps/web` (sin introducir una nueva), *entonces* no hay infracciones WCAG 2.2 AA de nivel serio o crítico. *(Estado: **verificado con dos excepciones pendientes de aceptación por el usuario** (`aria-hidden-focus` y `aria-valid-attr-value`, §4.5), 2026-12-28, `1.6f-a` a `-d`, issue [#932](https://github.com/pirexia/plataforma-educativa/issues/932).)*

- **`CA-BOUI-016`** · *Dado* las rutas copiadas de `ADR-096`, *cuando* se ejecuta `sync-ui.mjs --check` en el CI, *entonces* pasa sin deriva y falla en cada caso de la tabla «Verificación» del ADR.

### 4.2 `1.6f-b`

- **`CA-BOUI-020`** (`REQ-BO-001`) · *Dado* un centro `activo`, *cuando* `operaciones` lo suspende con motivo y mensaje, *entonces* pasa a `suspendido`, el historial lo muestra y la acción «reactivar» aparece; las transiciones no permitidas para el estado actual **no** se ofrecen.
- **`CA-BOUI-021`** (`REQ-BO-001`, `RN-BO-13`) · *Dado* cualquier transición, *cuando* el motivo está vacío, *entonces* no se envía (validación de cliente) y, forzado, la API devuelve `422` mostrado en el campo.
- **`CA-BOUI-022`** (`REQ-BO-001`, `RN-BO-18`) · *Dado* un centro `en_baja`, *cuando* se pide la eliminación con un `confirmation_name` distinto, *entonces* se muestra el `422` y no aparece ninguna solicitud en P-20; con el nombre exacto, *entonces* se muestra «pendiente de segundo administrador» y el centro **sigue** `en_baja`.
- **`CA-BOUI-023`** (`REQ-BO-007`) · *Dado* una solicitud pendiente, *cuando* el mismo solicitante intenta aprobarla, *entonces* la UI muestra el `409` `bo.dual_auth.same_actor`; *cuando* la aprueba un segundo superadministrador reautenticado, *entonces* el centro pasa a `eliminado`.
- **`CA-BOUI-024`** (`REQ-BO-007`) · *Dado* el detalle de una solicitud, *entonces* se muestra el `payload` congelado completo antes del botón de aprobar. En una eliminación se muestra además el nombre y el identificador web del centro (issue #974).
- **`CA-BOUI-025`** (`REQ-BO-001`) · *Dado* un clon, *cuando* termina, *entonces* la UI muestra `copied` y `not_copied` de la respuesta.
- **`CA-BOUI-026`** (`REQ-BO-001`) · *Dado* un cambio de `slug`, *entonces* exige reautenticación y motivo y muestra el aviso de efectos antes de confirmar.

### 4.3 `1.6f-c`

- **`CA-BOUI-030`** (`REQ-BO-002`) · *Dado* la matriz de un centro, *entonces* los módulos esenciales aparecen bloqueados en las dos direcciones y las incoherencias (`missing_dependencies`) se señalan.
- **`CA-BOUI-031`** (`REQ-BO-002`, `RN-BO-67`) · *Dado* contratar un módulo con dependencias no contratadas, *cuando* se abre la confirmación, *entonces* se muestra la vista previa con `cascaded_dependencies` e `impact` y `cascade` está desmarcado por omisión; sin marcarlo, el envío muestra el `409` con los códigos.
- **`CA-BOUI-032`** (`REQ-BO-002`) · *Dado* descontratar, *entonces* exige reautenticación; contratar no.
- **`CA-BOUI-033`** (`REQ-BO-002`, `RN-BO-81`) · *Dado* una operación masiva, *entonces* solo se admite una lista explícita de centros; una descontratación masiva produce una solicitud en P-20 y **ninguna** celda cambia hasta su aprobación.
- **`CA-BOUI-034`** (`REQ-BO-004`, `RN-BO-83`) · *Dado* una ficha de salud sin `platform_incident`, *entonces* ese bloque no se pinta; *dado* `jobs.failed = 0`, *entonces* se muestra 0.
- **`CA-BOUI-035`** (`REQ-BO-004`) · *Dado* un trabajo fallido del centro, *cuando* `operaciones` lo reintenta con motivo y reautenticado, *entonces* desaparece del listado y el bloque `jobs` se actualiza; `soporte` no ve el botón.
- **`CA-BOUI-036`** (`REQ-BO-006`) · *Dado* las métricas, *entonces* `closed` y `deleted` se muestran como series separadas y la adopción muestra `of_tenants`; un periodo invertido muestra `bo.metrics.invalid_period`.

### 4.4 `1.6f-d`

- **`CA-BOUI-040`** (`REQ-BO-005`) · *Dado* el editor de reglas, *cuando* se guarda, *entonces* se envía el **conjunto completo** en un `PUT`, exige reautenticación y muestra `impact`.
- **`CA-BOUI-041`** (`REQ-BO-005`) · *Dado* un *flag* activo, *cuando* se pasa a `forced_off`, *entonces* **no** se pide reautenticación; volver a `activo` sí la pide.
- **`CA-BOUI-042`** (`REQ-BO-005`) · *Dado* los *flags* de un centro, *entonces* cada fila muestra `matched_by` traducido.
- **`CA-BOUI-043`** (`REQ-BO-007`, `RN-BO-10`/`-11`) · *Dado* un superadministrador, *cuando* intenta quitarse su propio rol o dejar la plataforma sin superadministrador, *entonces* se muestra el `409` correspondiente.
- **`CA-BOUI-044`** (`REQ-BO-007`) · *Dado* el alta de un administrador, *entonces* exige reautenticación y el nuevo aparece sin contraseña utilizable (pendiente de invitación).
- **`CA-BOUI-045`** (`REQ-BO-007`) · *Dado* la lista blanca, *cuando* se borra una entrada, *entonces* se muestra antes el aviso de que no se comprueba el autobloqueo.
- **`CA-BOUI-046`** (`REQ-BO-007`) · *Dado* el registro de acciones, *entonces* pagina por cursor, filtra por acción y rango y **no** ofrece exportación.

### 4.5 Verificación de accesibilidad (`CA-BOUI-015`, issue #932, 2026-12-28)

**Método.** `apps/web` no tiene herramienta automática. Por decisión de la sesión, **desviación de `CA-BOUI-015`**: se usó `axe-core` 4.14.1 una sola vez, descargado fuera del repositorio e inyectado desde un guion temporal que no se conserva, **sin dependencia nueva**. Contra la API real y la imagen de producción, en Chromium, idioma `es`, con las etiquetas `wcag2a`, `wcag2aa`, `wcag21a`, `wcag21aa`, `wcag22aa` y `best-practice`, en tema claro y oscuro. Además, a mano (guion y capturas): reflow a 320 px y recorrido del foco con teclado. La verificación no se repite en el CI; lo que sí corre son las regresiones de foco y reflow.

**Analizado** (85 estados, cada uno en claro y oscuro): acceso (credenciales, errores, código, respaldo), activación (inicial, errores, caducada), alta del segundo factor y códigos, sin acceso, no encontrada, no disponible; inventario (con selección, filtros y menús), alta de centro (vacía, errores, creado), ficha (transición, clonado, eliminación, pendiente), módulos (matriz, contratar, descontratar, resultado), operación masiva, salud y reintento, flags de un centro y centro piloto, catálogo, ficha del flag (reglas, vista previa, errores, interruptor), métricas, autorizaciones (bandeja, detalle, mismo solicitante), administradores (listado, alta, ficha y acciones), lista blanca (alta y retirada), registro y el diálogo de reautenticación.

**Resultado de la herramienta.**

| Regla | Nivel | Dónde | Decisión |
|---|---|---|---|
| `aria-hidden-focus` | serio | Los 28 estados con un menú desplegable de la tabla abierto (`reka-ui` oculta el resto de la página con `aria-hidden`) | **Excepción pendiente de aceptación por el usuario.** No se corrige: se considera falso positivo. Comprobado en navegador que con `Tab` el foco no sale del menú ni llega a contenido oculto, y que `Escape` lo devuelve al botón. La herramienta sí lo marca como serio |
| `page-has-heading-one` | moderado (buena práctica) | «No disponible», y los estados con menú abierto | Anotado |
| `region` | moderado (buena práctica) | Menús en portal, fuera de las regiones de la página | Anotado |
| `aria-valid-attr-value` | sin determinar (la herramienta lo gradúa crítico) | Grupos de algunos menús de la tabla con `aria-labelledby` sin destino (componente compartido con `apps/web`): el grupo queda sin nombre | **Excepción pendiente de aceptación por el usuario.** Sin corregir |

Sin más infracciones; ninguna de contraste en claro ni en oscuro.

**Reflow a 320 px.** Sin desplazamiento horizontal de página en ningún estado. El diálogo de reautenticación a 320×500 se desplaza en vertical.

**Foco: encontrado y corregido** (WCAG 2.4.3):

- El foco caía en `body` al cancelar o completar un panel en línea (transición, clonado, acción sobre un administrador, interruptor de flag, centro piloto), al completar un reintento, una retirada de la lista blanca o una resolución de doble autorización, al quitar una regla o un centro de una selección, y con «Comprobar de nuevo», «Dar de alta otro», «Reintentar» del segundo factor (también cuando vuelve a fallar) y «Reintentar» la vista previa de `ModuleChangeForm`. Tras un `409` que retira el formulario de una doble autorización, va al mensaje de error visible. Ahora va al botón de origen, al aviso del resultado o al primer campo (`src/layouts/focus.ts`).
- Acceso, activación, alta del factor, reautenticación y cierre de sesión deshabilitaban el botón al enviar y el navegador le quitaba el foco. Ahora usan `aria-disabled`, como el resto, y el botón base atenúa ese estado (`aria-disabled:opacity-50`, en `apps/web` y copiado con `sync-ui`).

El diálogo de reautenticación ya atrapaba el foco y lo devolvía al cerrar.

**Regresiones**: `apps/backoffice/src/a11y-focus.spec.ts` (Vitest) y `apps/backoffice/e2e-real/bo-a11y-foco.spec.ts`; los dos fallan sin las correcciones.

**No cubierto**: lector de pantalla (NVDA, VoiceOver, Orca); ampliación de texto o zoom distinto del reflow a 320 px; `en`, `de` y `fr` (los textos más largos podrían comportarse distinto a 320 px); Firefox y Safari; el foco al usar «Reintentar» de los estados de error compartidos y al deshabilitarse la paginación de la tabla.

---

## 5. E2E reales

### 5.1 Entorno

| Pieza | Propuesta |
|---|---|
| *Host* | `BACKOFFICE_HOST` de desarrollo en `*.test` que **no** termine en `TENANCY_BASE_DOMAIN` (`operacion.md §2`, `RN-BO-49`); nombre concreto en `OPEN-BO-UI-04` |
| SPA | Servicio de desarrollo propio en `compose.yaml` (Vite en `127.0.0.1`, puerto distinto del de `apps/web`), igual que el servicio `web`; sin proxy desde el *frontend* (`ADR-028`), API directa en el puerto de la API, como hace `apps/web` |
| CSP en E2E | `CA-BOUI-003` se comprueba contra la **imagen de producción** del contenedor de estáticos (petición HTTP a su `index.html`), porque Vite de desarrollo no sirve esas cabeceras |
| Datos | Semilla de plataforma de `OPEN-BO-UI-04` + centros de `REQ-SEED`; todo sintético (`REQ-SEED-005`, `@example.com`) |
| TOTP | Calculado en el propio test con `node:crypto` (HMAC-SHA1, RFC 6238) a partir del secreto sintético; **sin dependencia nueva** |
| Script | Suite nueva `backoffice` en `apps/web/scripts/e2e-real-api.sh` o script propio `apps/backoffice/scripts/e2e-real-backoffice.sh` con `npm run test:e2e:real` en `apps/backoffice` (`OPEN-BO-UI-10`) |
| CI | Entrada nueva `backoffice` en la matriz de `ci-e2e-real.yml` (cuarto *job* en paralelo), cubierta por el agregador «E2E real (API)», que sigue siendo el único *check* requerido (`ADR-091`). El filtro de cambios del *job* `cambios` incluye `apps/backoffice/**`, `infra/containers/backoffice/**` y `apps/api/app/Modules/Backoffice/**` |

### 5.2 Lista de E2E por entrega y cómo se demuestra que detectan el fallo

Cada fichero referencia en su nombre o título el `REQ-BO-NNN` y los `CA-BOUI` que cubre. «Sabotaje» es la rotura deliberada con la que se ejecuta una vez y **debe fallar**; el resultado se anota en el informe de la entrega (`CLAUDE.md §3`).

| Entrega | E2E | Cubre | Sabotaje que debe hacerlo fallar |
|---|---|---|---|
| a | `bo-auth-login-mfa.spec.ts` | `CA-BOUI-005`, `-007` | Quitar la cabecera `X-XSRF-TOKEN` del cliente (login `419`), o saltar la guarda de MFA del *router* (se ve P-07 sin factor → aserción falla) |
| a | `bo-auth-login-mfa.spec.ts` (código de respaldo, #931) | `CA-BO-179` | Quitar `whereNull('used_at')` del consumo del código en el servidor (el segundo uso entra) |
| b | `bo-auth-login-mfa.spec.ts` (límite de segundo factor, #952; cuenta `bloqueo` de la semilla) | `CA-BO-180` | Quitar el recuento de fallos de segundo factor del acceso (el undécimo intento entra) |
| b | `bo-admin-revocation.spec.ts` (#969, #970, #972; cuentas `revoca*` de la semilla) | `REQ-BO-007` | No borrar la sesión ni comprobar el estado al suspender; contar filas con `FOR UPDATE` en la guarda del último superadministrador; no registrar o no rotar la sesión del primer alta del segundo factor |
| a | `bo-auth-enrol.spec.ts` | `CA-BOUI-004`, `-006` | Hacer que P-04 no llame a `confirm` (la sesión sigue limitada a `/mfa/*`) |
| a | `bo-reauth.spec.ts` | `CA-BOUI-008`, `-012` | Desactivar el reintento tras P-06, o generar nueva `Idempotency-Key` en el reintento (dos centros) |
| a | `bo-tenants-inventory.spec.ts` | `CA-BOUI-011`, `-013` | Ignorar el parámetro `status` en la llamada |
| a | `bo-capability-ui.spec.ts` | `CA-BOUI-010` | Mostrar las acciones sin filtrar por capacidad |
| a | `bo-headers-csp.spec.ts` (HTTP) + escucha de `securitypolicyviolation` en todos los E2E | `CA-BOUI-001`, `-003` | Quitar la CSP de `nginx.conf`, o introducir un `<script>` en línea |
| a | `bo-storage.spec.ts` | `CA-BOUI-009` | Guardar el resultado de `/me` o los códigos de respaldo en `localStorage` |
| b | `bo-tenant-lifecycle.spec.ts` | `CA-BOUI-020`, `-021`, `-026` | Ofrecer todas las transiciones sin mirar el estado; quitar `reason` del cuerpo |
| b | `bo-tenant-delete-dual-auth.spec.ts` (dos superadministradores) | `CA-BOUI-022`, `-023`, `-024` | Enviar `confirmation_name` del campo equivocado; ocultar el `payload` |
| b | `bo-tenant-clone.spec.ts` | `CA-BOUI-025` | No pintar `not_copied` |
| c | `bo-modules-matrix.spec.ts` | `CA-BOUI-030` a `-032` | `cascade: true` por omisión |
| c | `bo-module-rollout.spec.ts` | `CA-BOUI-033` | Tratar el `202` de `dual_authorization` como éxito aplicado |
| c | `bo-health-jobs.spec.ts` | `CA-BOUI-034`, `-035` | Pintar `0` en un bloque ausente |
| c | `bo-metrics.spec.ts` | `CA-BOUI-036` | Sumar `closed` y `deleted` |
| d | `bo-flags.spec.ts` | `CA-BOUI-040` a `-042` | Enviar solo la regla modificada; pedir reauth al apagar |
| d | `bo-admins-ip.spec.ts` | `CA-BOUI-043` a `-045` | Omitir la confirmación previa al borrado de IP |
| d | `bo-audit-log.spec.ts` | `CA-BOUI-046` | Paginar por página en vez de por cursor |

Los E2E que necesitan un trabajo fallido (`bo-health-jobs`) o un centro `en_baja` lo preparan por la API real o por la semilla, nunca con datos simulados. Si alguno no es viable como E2E real, se dice en el informe, se cubre con el mejor sustituto y se abre issue.

---

## 6. Permisos

No hay matriz nueva: la UI aplica la de `permisos.md §4` sin cambiarla. Cada acción de §1.1 se muestra solo si el administrador tiene su capacidad (fuente según `OPEN-BO-UI-02`), y **la API vuelve a comprobarla** siempre. Ninguna capacidad nueva, ningún rol nuevo.

---

## 7. Clasificación del paso y revisores

**Clasificación del paso: crítico** (`ADR-069 §4.2`). Toca autenticación y sesión en el cliente (login, MFA, reautenticación, CSRF), un *router* nuevo de Traefik y cabeceras/CSP de una superficie de plataforma que opera sobre tablas que cruzan tenants; y, según `OPEN-BO-UI-02`/`-04`, posibles cambios en `apps/api` (campo de `GET /me`, semilla de administradores con secreto MFA).

| Revisor | Cuándo |
|---|---|
| Codex (`review`, `adversarial-review`) | Primero, en cada entrega (`ADR-069`) |
| `security-reviewer` | Cada entrega (paso crítico), con su columna del reparto; en `1.6f-a` con foco en sesión, CSRF, CSP, enrutado y semilla |
| `doc-precheck` → `doc-reviewer` | Cada entrega (manual de usuario, `operacion.md`, `SYSADMIN.md`, `CHANGELOG.md`) |
| `db-reviewer` | Solo si aparece una migración (no se prevé ninguna) |
| `traductor` | Si una entrega añade más de ~15 claves no legales; los textos legales y de seguridad, `implementer` o `traductor` sea cual sea el número (`ADR-097`) |

---

## 8. Preguntas abiertas

> **Resueltas el 2026-12-14**: el usuario aprobó la opción A (recomendada) de `OPEN-BO-UI-01` a `-10`. Las demás opciones quedan como registro. El ADR derivado de `OPEN-BO-UI-01` es `ADR-096` (`ACEPTADA`, 2026-12-22).

Opción recomendada, la primera. No se resuelve ninguna aquí.

- **`OPEN-BO-UI-01` · Cómo reutilizar componentes de `apps/web` sin compartir *bundle*.** **Resuelta: `ADR-096`, opción A.**
  - **A (recomendada)** · Copia vendorizada en `apps/backoffice/src/components/ui` y `src/data-table`, como ya hace shadcn-vue, con un test que compare los ficheros copiados con su origen y avise de la deriva. Sin herramientas nuevas en el monorepo.
  - B · Paquete compartido (`packages/ui`) con *workspaces* npm. Fuente única, pero cambia la estructura del monorepo, el `Containerfile` y el CI de `apps/web`.
  - C · Copia sin test de deriva.
- **`OPEN-BO-UI-02` · Capacidades en el cliente (H-1).**
  - **A (recomendada)** · Añadir `capabilities` (lista calculada en el servidor desde el mismo mapa único) a `GET /me`. Cambio compatible de API (`ADR-038 §7.2`), en `1.6f-a`.
  - B · Duplicar el mapa rol→capacidad en el cliente.
  - C · Mostrar todo y depender del `403`.
- **`OPEN-BO-UI-03` · Dónde se ponen cabeceras y CSP.**
  - **A (recomendada)** · En `nginx.conf` del contenedor de estáticos del backoffice: viajan con la imagen y se prueban en CI.
  - B · *Middleware* `headers` de Traefik en la etiqueta del *router*.
  - C · Ambos.
- **`OPEN-BO-UI-04` · Datos y entorno del E2E (H-8).**
  - **A (recomendada)** · Semilla de plataforma solo para entornos de desarrollo y E2E (nunca en staging ni producción): dos superadministradores, uno de cada rol restante, uno sin factor y una invitación pendiente con token conocido, todos con secretos sintéticos; entrada de lista blanca para el origen del E2E; `BACKOFFICE_HOST=panel.plataforma-bo.test` (o el nombre `*.test` que el usuario elija) en `compose.yaml`.
  - B · Preparar todo desde el propio E2E con `bo:create-admin` y lectura del correo en el *driver* `log`.
  - C · E2E solo HTTP, sin navegador.
- **`OPEN-BO-UI-05` · Autoservicio de idioma y contraseña (H-2, H-3).**
  - **A (recomendada)** · Fuera de `1.6f`: la UI sigue el `locale` de `GET /me` sin selector; el idioma lo cambia un superadministrador; sin cambio de contraseña propio (no lo pide `REQ-BO-007`).
  - B · Añadir `PATCH /me` solo para `locale` en `1.6f-a`.
  - C · Añadir también cambio de contraseña propio (requisito nuevo: lo decide el usuario).
- **`OPEN-BO-UI-06` · Verificaciones de API antes de implementar (H-5, H-6).**
  - **A (recomendada)** · `explorer` verifica en el código la URL del correo de invitación y el tipo de identificador de los filtros de `GET /admin-action-logs`; si alguno no encaja (URL fuera del *host* o clave interna), se corrige en `apps/api` dentro de la entrega afectada con su test.
  - B · Adaptar la UI a lo que haya sin tocar la API.
- **`OPEN-BO-UI-07` · QR del alta del segundo factor (H-7).**
  - **A (recomendada)** · Usar lo que ya resuelva el alta de MFA de `apps/web` (misma librería o mismo formato del servidor), sin dependencia nueva; si el servidor no da QR, mostrar la clave para entrada manual.
  - B · Introducir una librería de QR en `apps/backoffice` (dependencia nueva, justificación obligatoria).
  - C · Solo clave manual, sin QR.
- **`OPEN-BO-UI-08` · Qué entra en `1.6f-a`.**
  - **A (recomendada)** · Chasis + acceso + inventario + alta de centro (§3).
  - B · Chasis + acceso + inventario; el alta pasa a `1.6f-b`.
- **`OPEN-BO-UI-09` · Manual de usuario de plataforma.**
  - **A (recomendada)** · Fichero nuevo `docs/manual-usuario/plataforma.md`, que crece por entrega.
  - B · Sección dentro de `docs/manual-usuario/admin.md` (hoy del administrador de centro).
- **`OPEN-BO-UI-10` · Dónde vive el script de E2E.**
  - **A (recomendada)** · En `apps/backoffice` (`npm run test:e2e:real`), con su propia entrada en la matriz del CI.
  - B · Como suite `backoffice` dentro de `apps/web/scripts/e2e-real-api.sh`.

---

## 9. Observaciones fuera de ámbito (se reportan, no se arreglan)

- **Sin CSP ni cabeceras de seguridad en `apps/web`** (issue #704): incumple `CLAUDE.md §8`. Esta especificación solo cubre el backoffice.
- `ADR-088` sigue en **PROPUESTA** aunque sus cambios de `infra/quadlet` están desplegados; `1.6f-a` añade un *router* sobre esa base.
- `api.md §2.1` anota que `POST /admin-invitation-redemptions` no tiene `CA-BO` numerado; P-01 lo cubre en la UI con `CA-BOUI-004`, pero el hueco del lado API sigue.
