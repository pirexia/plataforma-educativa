# ARCHITECTURE.md — Arquitectura de la Plataforma de Gestión Educativa

| Campo | Valor |
|-------|-------|
| Versión | 2.5.15 |
| Fecha | 2026-12-23 |
| Estado | Vigente, en construcción. Las decisiones canónicas son los ADR (`docs/adr/` y §18 de los requisitos) |
| Documento de requisitos | `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` |

---

## 1. Visión general

Plataforma SaaS multi-tenant para la gestión integral de centros educativos. Monolito modular en backend con frontend desacoplado, empaquetado en contenedores y desplegable desde un único servidor hasta un clúster orquestado sin cambios en la aplicación.

**Segmento inicial**: centros concertados de la Comunidad de Madrid, con primer ciclo de Infantil en régimen privado. Complementa a Raíces/Roble, no lo sustituye (`ADR-016`).

---

## 2. Stack tecnológico

### 2.1 Decisión (`ADR-007` cerrado)

| Capa | Elección | Motivo principal |
|------|----------|------------------|
| **Backend** | Laravel, PHP 8.4+ | Resuelve de serie colas, permisos, MFA, i18n, generación documental y multi-tenancy. En solitario, cada pieza que no hay que ensamblar es una semana ganada. |
| **API** | REST + OpenAPI, versionada | `INV-006`, `REQ-API-001` |
| **Frontend** | Vue 3 + TypeScript + Vite, SPA | Separación real de capas, preparado para equipo, reutilizable en móvil |
| **UI** | Tailwind CSS + shadcn-vue (Reka UI) + TanStack Table | `ADR-023` |
| **Base de datos** | PostgreSQL 18 | Único motor que cubre a la vez particionado por curso, seguridad a nivel de fila, full-text y PITR |
| **Caché y colas** | Redis (caché); colas: `database` con worker `queue:work` (#128), Redis + Horizon elegido, no instalado | `INV-012` |
| **Almacenamiento** | Compatible S3 (Garage en desarrollo, CI y E2E desde `ADR-076`) | `ADR-013`, `ADR-076` |
| **Buscador** | Full-text nativo de PostgreSQL | `ADR-010` |
| **PDF** | Servicio contenerizado HTML→PDF | Plantillas en HTML reutilizando el design system |
| **Móvil** | PWA (fase 1) → Capacitor sobre la misma SPA (fase 3) | `ADR-008` |
| **Contenedores** | **Podman**; `compose.yaml` estándar en desarrollo, Quadlet/systemd en producción → Kubernetes | `ADR-003`, `ADR-024`, `ADR-027`, `ADR-030` |
| **CI/CD** | GitHub Actions | `RNF-MANT-004` |
| **Tests** | Pest (API), Vitest + Playwright (web) | `RNF-MANT-001` |
| **Observabilidad** | OpenTelemetry + stack de métricas, logs y trazas | `RARQ-CLOUD-003` |

### 2.2 Actualizabilidad del stack

Requisito explícito. Se garantiza con cuatro medidas:

1. **Runtime en contenedor**: actualizar PHP, Node o PostgreSQL es cambiar una etiqueta de imagen y validar en preproducción, no reinstalar servidores.
2. **Cadencia predecible**: Laravel publica una versión mayor al año con guía de actualización; PostgreSQL tiene 5 años de soporte por versión mayor.
3. **Actualización automatizada de dependencias**: Renovate o Dependabot con agrupación por tipo, actualizaciones menores automáticas si los tests pasan y mayores como PR revisada.
4. **Aislamiento de terceros**: pasarelas de pago, firma, SMS, almacenamiento y buscador van tras interfaces propias (`RNF-MANT-007`). Cambiar de proveedor no toca los módulos de negocio.

---

## 3. Estructura del repositorio

Monorepo con separación real de despliegue (`A3`).

```
/
├── apps/
│   ├── api/                    # Laravel
│   │   ├── app/Modules/        # un directorio por bounded context
│   │   │   ├── Acad/ Alum/ Asistencia/ Auth/ Backoffice/ Calif/ Core/ Curso/ FamUnit/ Inf/ Prl/
│   │   │   └── <Modulo>/{Domain,Application,Infrastructure,Http,Database}
│   │   └── tests/
│   ├── backoffice/             # Vue 3 + TS, SPA de plataforma (`ADR-046`, `ADR-096`)
│   ├── landing/                # sitio estático público (`ADR-072`), sin JS necesario (un único script propio de mejora, `ADR-075`); se despliega aparte de la plataforma
│   └── web/                    # Vue 3 + TS
│       ├── src/components/ui/  # shadcn-vue (código propio)
│       ├── src/modules/        # espejo de los módulos de la API
│       └── tests/
├── infra/
│   ├── containers/             # Containerfiles por servicio
│   ├── compose/                # entornos dev, staging, prod
│   └── terraform/              # infraestructura como código
├── docs/
│   ├── REQUISITOS-PLATAFORMA-EDUCATIVA.md
│   ├── modulos/REQ-XXX/
│   ├── manual-usuario/
│   └── adr/
├── CLAUDE.md
├── memory.md
└── PLAN-IMPLEMENTACION.md
```

Cada módulo de `apps/api/app/Modules/` es un bounded context autónomo: no importa código interno de otro módulo (`INV-007`). La comunicación es por interfaces públicas o eventos de dominio.

### 3.1 Frontend: *design system* (paso 1.7, `ADR-052`)

`apps/web/src/design-system/` y `apps/web/src/components/ui/` son la frontera del *design system*: no importan de `@/modules`, `@/api`, `@/tenant`, el *router* ni `vue-i18n` (verificado por test, no por revisión — `docs/design-system.md` §10). El segundo consumidor (la SPA del backoffice, `apps/backoffice`, `ADR-046`, desde `1.6f-a`) la recibe como copia verificada en el CI (`scripts/sync-ui.mjs --check`), no como paquete compartido (`ADR-096`).

Tres niveles de tokens, todos variables CSS (`docs/design-system.md` §4):

| Nivel | Quién escribe | Dónde |
|-------|---------------|-------|
| **Entrada de marca** (`--brand-*`) | Solo la capa A, en tiempo de ejecución (CSSOM) | Ninguna hoja de estilos los define |
| **Semántico** (`--primary`, `--background`…) | La hoja de tokens (`design-system/tokens.css`) | `:root`/`.dark` |
| **Utilidad** (`--color-*`, clases Tailwind) | La hoja de tokens | `@theme inline` de `style.css` |

Dos capas independientes aplican el tema del centro sobre esos tokens:

- **Capa A** (`design-system/theme/brandPalette.ts`): sin noción de tenant. Aplica `{ primary, primaryForeground } | null` al documento vía CSSOM, y calcula `--primary-on-background` con una función pura de derivación de contraste (`design-system/color/deriveOnBackground.ts`) que garantiza ≥ 4,5:1 contra todas las superficies neutras del modo — necesaria porque ningún color cumple AA a la vez contra los fondos claro y oscuro.
- **Capa B** (`tenant/useTenantBranding.ts`): conoce el tenant. Único llamador de `GET /tenant/branding` en la SPA; entrega los colores a la capa A, el *favicon* al documento, y cachea los dos colores en `localStorage` para evitar el destello de tema neutro en visitas repetidas.

El modo oscuro (`design-system/color-mode/useColorScheme.ts`) es ortogonal a la marca: cambiar de modo nunca llama a la capa A. Envuelve `useColorMode` de `@vueuse/core` (`RNF-MANT-007`): es el único fichero que importa esa API de VueUse.

Detalle completo, catálogo de tokens y criterios de aceptación: `docs/design-system.md`.

### 3.2 Frontend: *shell*, navegación y panel de inicio (paso 1.8, `REQ-CORE-008`, `ADR-053`)

Tres regímenes de *layout* por ruta (`src/layouts/{PublicLayout,AppShellLayout,BareLayout}.vue`), elegidos en `src/App.vue` a partir de `route.meta.layout`: **público** (pantallas sin sesión, sin *shell*, sin `GET /me`), **con aplicación** (con sesión, barra superior + navegación lateral persistente/*drawer*/hamburguesa según *breakpoint*, miga de pan) y **desnudo** (con sesión, sin navegación — hoy solo el muro de alta obligatoria de MFA).

**Registro de navegación** (`ADR-053`): cada módulo declara un único `shell.ts` en su superficie pública (junto a `api/index.ts`, `types/index.ts`, `locales/`), con tres listas — `routes`, `navigation`, `dashboardBlocks` —, cualquiera vacía. `src/navigation/modules.ts` importa el `shell` de cada módulo en una lista explícita y ordenada (`moduleShells`, mismo patrón que `src/i18n/index.ts`); `src/router/index.ts` concatena sus rutas, y el registro de navegación y el panel hacen lo mismo con las otras dos listas (`src/navigation/registry.ts`). Solo `home`, el *catch-all* y la pantalla de centro no encontrado viven fuera de un `shell.ts` de módulo.

Los permisos de una pantalla se declaran **una sola vez**, en `meta.permissions` (anyOf) de su ruta — la entrada de navegación no lleva permisos propios: es visible si y solo si el *guard* dejaría montar la ruta a la que apunta. `meta.permissions` vacía (`[]`) significa «cualquier usuario autenticado» y solo se admite en una lista cerrada de rutas de autoservicio por identidad, verificada por test (`src/navigation/modules.spec.ts`).

**Estado de sesión** (`src/session/useSession.ts`): singleton en memoria (mismo patrón *composable* sin Pinia que la capa B del *design system*), nunca en `localStorage`/`sessionStorage`. El *guard* del *router* (`src/router/guard.ts`) pide `GET /me` una sola vez por navegación a una ruta con sesión; cualquier `403` que no sea el muro de MFA recarga la sesión (deduplicada), incluido `module-disabled`, que además dispara el estado «módulo no disponible» si la ruta actual deja de estar permitida tras la recarga; cualquier `401` (salvo el propio `GET /me`, que resuelve el *guard*) vacía la sesión y navega a `/entrar` con el destino saneado (`src/router/redirect.ts`, evita redirección abierta) — ambos mecanismos viven en `src/api/client.ts`, con importación dinámica de `@/router`/`@/session` para no crear un ciclo de módulos.

Detalle completo, reglas de negocio y criterios de aceptación: `docs/modulos/REQ-CORE/funcional.md §12`; convención transversal para los módulos siguientes: `docs/adr/ADR-053-registro-de-navegacion-y-bloques-del-panel.md`.

### 3.3 Frontend: tablas de datos (paso 1.9, `ADR-054`)

`apps/web/src/data-table/` es el componente único de tabla de datos (nivel de aplicación, como `src/tenant/` y `src/navigation/`; no va en `components/ui` porque tiene textos propios traducidos, ni en `src/modules/core` porque lo consumen todos los módulos). **`@tanstack/vue-table` se importa solo aquí** (`RN-CORE-37`, `RNF-MANT-007`): `src/data-table/useTableModel.ts` es el único punto que lo toca, y un módulo consumidor declara columnas, filtros y fuente de datos con los tipos propios del componente (`src/data-table/types.ts`, superficie pública `src/data-table/index.ts`). La versión 8 → 9 de TanStack se cambiaría en ese directorio sin tocar un consumidor.

- **Paginación en tres modos** (`ADR-038 §4.2` y, para `local`, `REQ-PERM/funcional.md §20.11`): `page` (paginador numerado, 25/50/100 por página) y `cursor` (botón «Cargar más», sin desplazamiento infinito, tope `MAX_CURSOR_ROWS = 1000` filas acumuladas) paginan en servidor; **`local`** (ampliación aditiva de 1.5b) no pagina ni pide nada: filtra, ordena y pagina en el cliente un campo de un recurso ya cargado (las concesiones de un rol, los permisos efectivos de un usuario). En `page` y `cursor`, orden de una sola columna y filtros (texto `q`, enumerado —múltiple, o de selección única con `multiple: false` y valor `initial` de reposo, `RN-CORE-94`—, rango de fechas, booleano) también en servidor; el componente no hace peticiones ni construye URLs: recibe del módulo una función de petición (`RN-CORE-38`). Solo gana la respuesta de la última consulta y `q` se espera 300 ms.
- **Sin virtualización** (`OPEN-CORE-19`): `@tanstack/vue-virtual` no está instalada; el tope del modo `cursor` resuelve el único caso real sin el coste de accesibilidad.
- **Vista móvil**: por debajo de 768 px, lista de tarjetas construida con el mismo contrato de columnas (una sola representación en el DOM); desplazamiento horizontal interno como opción declarada por tabla (`RN-CORE-55`).
- **Columnas configurables**: visibilidad y «Restablecer», en `localStorage` (`plataforma.table.<tableId>`, `{"v":1,"hidden":[…]}`, solo `id` de columna; `tableId` literal `<modulo>.<nombre>`). Las filas viven solo en memoria (`RN-CORE-50`).
- **Estado de la consulta en la URL**: opcional por tabla y como máximo una por ruta; `q` y `cursor` nunca (`RN-CORE-54`). Un filtro `enum` con `initial` no se combina con `urlState`: se ignora `initial` y se avisa por consola (`OPEN-CORE-55`).
- **Exportación**: el componente solo dispara la solicitud al *endpoint* de exportación del módulo dueño del recurso (en cola, `INV-012`) y consulta `GET /data-exports/{id}` con espera creciente; **nunca genera el fichero** (`RN-CORE-46`).
- **Tests de arquitectura** (`src/data-table/architecture.spec.ts`, patrón de `docs/design-system.md §10`): importación única de TanStack, frontera de `src/data-table/**` (sin `@/modules`), toda tabla nueva por el componente con una lista cerrada de excepciones que solo puede reducirse (`RN-CORE-53`) y que **está vacía desde `1.9f`**: `MfaExemptionsArea.vue`, `AdminSsoView.vue` y `SessionsView.vue`, las tres tablas de `REQ-AUTH`, pasan ya por el componente (acciones por fila con `ConfirmDialog`, `RN-CORE-64`; acción tras éxito con `refresh()`, `RN-CORE-96`; errores de carga del componente, `RN-CORE-95`), `tableId` literal y único, y ningún fichero de exportación construido en el cliente. Desde 1.5b (`RN-CORE-53` modificada con aprobación expresa del usuario, `REQ-PERM/funcional.md §20.12`) el test tiene una **segunda lista cerrada, de rejillas de edición** (vistas cuyas celdas son controles de formulario que editan un único recurso): puede importar `@/components/ui/table`, no contener `<table` crudo ni importar `@tanstack/vue-table`, y solo crece con una especificación aprobada expresamente por el usuario; hoy contiene únicamente `src/modules/core/components/roles/RolePermissionMatrix.vue`.

Detalle completo, reglas de negocio y criterios de aceptación: `docs/modulos/REQ-CORE/funcional.md §13`; decisiones: `docs/adr/ADR-054-tablas-de-datos-y-exportacion-de-listados.md`.

**Interfaz pública de `core` desde 1.9c** (`INV-007`, `docs/modulos/REQ-CORE/funcional.md §14.6.4`): el enumerado `App\Modules\Core\Domain\DocumentType` (`dni`, `nie`, `pasaporte`) es la **única fuente de verdad** del catálogo cerrado de tipos de documento de identidad; los módulos posteriores (`REQ-ALUM`, `REQ-FAM-UNIT`, `REQ-RRHH`) lo consumen por esa interfaz, nunca leyendo `people.document_type` ni copiando la lista. De él salen la validación del servidor, el `enum` de OpenAPI y —en la entrega siguiente, issue #312— el `CHECK` de la base de datos; el cliente lleva una constante comprobada contra él (`apps/web/src/modules/core/documentTypes.ts`). La importación de usuarios (`UserImportRowValidator`, trabajos `ValidateUserImport`/`ExecuteUserImport` en `core-imports`) aplica las mismas reglas que la API.

**Pantallas de 1.9e** (`funcional.md §14.26`): `core` registra en `shell.ts` `core-settings`, `core-branding-assets`, `core-modules` y `core-profile`; esta última es la **séptima** ruta con `meta.permissions: []` (autoservicio por identidad, `RN-CORE-24`, `CA-CORE-264`). La configuración se guarda **por grupo** (`PATCH /tenant/settings` con solo las claves modificadas) y refresca la capa B (`useTenantBranding().refresh()`); el perfil sustituye el estado de sesión con la respuesta de `PATCH /me` (`useSession().updateSessionProfile`). Sin cambios de servidor. **Ampliación de 1.9d** (`funcional.md §14.25`): tipo de filtro `entity` (selección única por búsqueda asíncrona con `search`/`resolve` aportadas por el consumidor, serializado como `<id>=<ulid>`; `DataTableEntityFilter.vue`). **Ampliaciones de 1.9b** (`docs/modulos/REQ-CORE/funcional.md §14`): el filtro `boolean` admite una variante de **dos estados** (`twoState`, una casilla: marcada envía `<id>=true`, desmarcada no envía el parámetro) y las opciones de un filtro `enum` admiten un `label` literal (nombres ya traducidos por el servidor). Las confirmaciones de acciones destructivas pasan por un único componente de aplicación, `src/components/ConfirmDialog.vue` + `useConfirm.ts`, sobre `alert-dialog` de shadcn-vue (`docs/design-system.md §12.3c`). Servidor: la exportación de usuarios (`POST /users/exports`, `GenerateUserExport`) usa `CsvWriter` y un esquema cerrado sin documento ni fecha de nacimiento (`ADR-055`, `OPEN-CORE-32`); `GET /data-exports/{id}` autoriza por `kind` (`DataExportsController::PERMISSION_BY_KIND`) y una exportación fallida es `200` con `status: "fallida"`.

### 3.4 Módulos de la API: forma, reglas comprobadas y referencias (paso 1.7b, `ADR-056`)

**Forma real** (contada sobre `Auth`, `Backoffice` y `Core`, `ADR-056 §1.2`; desde `1.11-b`, `Acad` es el primer módulo de **negocio** con tablas por curso y la referencia de los patrones de más abajo). El esqueleto común es pequeño; todo lo demás es contenido:

- `Infrastructure/<Modulo>ServiceProvider.php`, descubierto por `ModuleServiceProviderDiscovery` (sin registro a mano), que carga `Database/migrations` con `loadMigrationsFrom` e implementa `DeclaresModuleRegistry` (`moduleDescriptor()` + `declaredPermissions()`; `Backoffice` es el único que no, porque es de plataforma).
- `Http/routes.php`, **requerido** desde `routes/api-v1.php` (o `routes/api.php` en `Backoffice`): el `require` lo añade `make:module` en `routes/api-v1.php`; en `routes/api.php` (plataforma) se escribe a mano.
- `Database/migrations/`. Los modelos Eloquent viven en `Domain/Models/`; las factorías, cuando existen, en `apps/api/database/factories/`, y los tests en `apps/api/tests/Feature/<Modulo>/` (ni `Tests/` ni `Database/factories` dentro del módulo).
- `lang/{es,en,de,fr}/<código>.php` y la entrada `name_key` del módulo en `lang/*/modules.php`.
- Ninguna capa vacía por adelantado: `Domain/`, `Application/` y `Http/{Controllers,Requests,Resources}` aparecen cuando hay contenido.

**Reglas comprobadas por test** (`AR-01` a `AR-12` de `ADR-056`, más `AR-13` de `ADR-057` desde `1.10`, más `AR-14` de `#383`, más `AR-15` de `#380`, más `AR-16` de `ADR-062` desde `1.11-b`). Cada regla usa la técnica que ve la verdad de lo que comprueba (`ADR-056 §3.1`) y viven en el grupo `arch` (`./vendor/bin/pest --group=arch`; las de la web, en Vitest). Todas nacen en verde: cada violación existente se corrigió o es una **excepción nominal dentro del propio test**, con motivo, que solo puede reducirse (el test falla si una entrada ya no hace falta) y cuya ampliación exige especificación aprobada expresamente por el usuario (`ADR-056 §3.2`, `OPEN-056-02`).

| Regla | Qué comprueba | Test |
|-------|---------------|------|
| `AR-01` (`INV-007`) | un módulo solo usa de otro su `Domain`, **excluido `Domain\Models`**; regla invertida (#378 B2): lo vedado se calcula por sistema de ficheros, una carpeta nueva en la raíz de un módulo queda vedada sin tocar el test. `AR-01`, `AR-02` y la parte `arch()` de `AR-08` tienen control negativo permanente (#378 B1) | `apps/api/tests/Feature/Architecture/ModuleBoundariesTest.php` |
| `AR-02` | el núcleo (`App\Support`, `App\Http`, `App\Models`, `App\Providers`) no usa internos de módulo; **0 excepciones** desde #375 (los *middleware* de sesión y `SyncModuleRegistry` dependen de `App\Support\Sessions\ActiveSessionCloser` y `App\Support\FeatureFlags\FeatureFlagCatalogInvalidator`, que implementan Auth y Core) | `CoreBoundariesTest.php` |
| `AR-03` | `ServiceProvider` por convención, descubierto, con catálogo y migraciones cargadas; excepción: `Backoffice` | `ModuleConventionsTest.php` |
| `AR-04` (`ADR-029`) | en el esquema real (`pg_catalog`): ni `varchar`, ni `timestamp` sin zona, ni `ENUM`, ni `character(n≠26)`; 13 columnas de 7 tablas de Laravel como excepción | `SchemaConventionsTest.php` |
| `AR-05` | toda `public_id` es `character(26) NOT NULL` con índice único propio; **sin excepciones** | `SchemaConventionsTest.php` |
| `AR-06` (`INV-003`) | todo `TenantModel`/`AppendOnlyModel` concreto implementa `Auditable`; 6 excepciones. Desde #378 B4 además **ningún modelo concreto de `app/` sobre una tabla con columna `tenant_id` (esquema real, `pg_catalog`) extiende `Model` directamente**, con control negativo permanente sobre un esquema de control | `AuditableModelsTest.php` |
| `AR-07a` (`INV-002`) | toda ruta de `api/v1` lleva `permission:`; 35 rutas de autoservicio o públicas como excepción por nombre (las 33 de `1.7b`, más `GET /academic-years/current`, ampliación aprobada de `1.10`, más `GET /academic-years/selectable`, ampliación aprobada de `1.11`). Desde `1.11-a` (#378 B3, `CA-ACAD-039`) además **el código de cada `permission:` debe estar declarado por algún módulo** (`declaredPermissions()`), de modo que una errata falla en CI y no con un `403` permanente. Desde #1188, además **toda ruta de `api/` es de `api/v1`, de `api/platform/` o está en una lista cerrada por nombre y URI** (`api.health` y las 6 del simulador de SSO, solo local y testing), para que un prefijo nuevo no quede sin vigilar | `RouteAuthorizationTest.php` |
| `AR-07b` (`RMOD-009`) | toda ruta de un módulo no esencial lleva `module-enabled:<código>` antes de `permission:`. Desde #378 B3, además, toda ruta de `api/v1` pertenece a un módulo (controlador de `App\Modules` con registro declarado), y en `api/platform/*` el código de cada `require-platform-capability:` existe en `PlatformCapability` (`identity` aparte) | `RouteAuthorizationTest.php`, `PlatformRouteArchitectureTest.php` |
| `AR-08` | `App\Models\Role` confinado a `Core`/núcleo y los literales `'administrador_centro'`/`'soporte_plataforma'` a una lista; 5 clases y 6 ficheros de excepción. Desde #378 B5 el escáner ve también concatenación estática, heredoc/nowdoc, cadenas interpoladas y SQL (busca el código como subcadena); límite declarado: lo que depende de una variable. En el frontend, `roleLiterals.spec.ts` aplica el mismo criterio (#376): 12 de los 16 códigos como literal, sin `direccion`, `tutor_legal`, `docente` ni `estudiante`; la decisión por `.code` sigue prohibida para todos | `RoleConfinementTest.php` |
| `AR-09` | cable trampa: ningún permiso declarado es de categoría especial hasta que se diseñe la auditoría de lectura (`ADR-044 §4.4`) | `SpecialCategoryTripwireTest.php` |
| `AR-10` | todo recurso con ámbito restringido está en un mapa cerrado (hoy `auditoria`, desde `1.12-b` `reservas` desde `1.14-a` `familia` —tres modelos, tres servicios sancionados— y `vinculo_tutor`, y desde `1.14-b` `consentimiento_imagen` —`ImageConsentDecision`, servicio `ImageConsentService`, que además lee los vínculos para calcular el estado— y desde `1.14b-a` `autorizado_recogida` —`PickupAuthorization` y `PickupPhoto`, un único servicio `PickupListService`— y desde `1.15-a` `alumno` —`Student` y, desde `1.15-c`, `StudentPhoto`, servicios `StudentService` y `StudentPhotoService`—, y desde `1.15-b` `matricula` —`Enrollment`, `EnrollmentService` y `EnrollmentStructureDeletionVeto`, más, desde `1.15-c`, `GroupChangeRequest`, `GroupChangeService` y `GroupChangeRequestStructureDeletionVeto`—; y, además de `asistencia` (`1.13`), `evaluacion` —`GroupEvaluation` y `GroupEvaluationTransition`; `GroupEvaluationService`, `GroupEvaluationTransitionService`, `CalifScopeService`, el veto `GroupEvaluationStructureDeletionVeto` y la validación de cierre del curso `UnpublishedEvaluationsClosureCheck`— y `calificacion` —`Grade`, `GradingComponent` y `ComponentGrade`; `GradeService`, `ComponentService`, `AssignmentGradeUsage` y los vetos, `1.16`—; y `agenda_infantil` —`DailyLog`; `DailyLogService`, `DailyLogReader` y el veto `InfantDailyLogEnrollmentVeto`, `1.18-b`—; `adaptacion_infantil` —`AdaptationPlan`; `AdaptationPlanReader`, `AdaptationPlanService` y el veto `InfantAdaptationEnrollmentVeto`, `1.18-d`—; más `evaluacion_competencias` y `boletin`; **quince claves**) y solo `ScopedQuery` lo consulta; límite: no ve relaciones ni `DB::table` (`familia` lee los vínculos por la relación `Guardian::links()`) | `ScopedQueryConfinementTest.php` |
| `AR-11` | web: `shell.ts`, `locales/{es,en,de,fr}.json`, registro en `navigation/modules.ts` e `i18n/index.ts`, solo superficie pública de otro módulo (`api/`, `types/`, `shell`) | `apps/web/src/modules/architecture.spec.ts` |
| `AR-12` (`INV-009`) | cada `lang/es/*.php` tiene gemelo en `en`, `de` y `fr` con las mismas claves y sin literales vacíos | `TranslationParityTest.php` |
| `AR-13` (`ADR-057 §5.3`, `RN-CURSO-23`, 1.10) | en el esquema real (`pg_catalog`: `pg_attribute` + `pg_trigger` + `pg_proc`), toda tabla del esquema `public` con columna `academic_year_id` tiene un disparador **habilitado** `academic_year_write_guard`, `BEFORE … FOR EACH ROW` sobre `INSERT`, `UPDATE` y `DELETE`, que ejecuta `app.assert_academic_year_writable()`; los ayudantes de `TenantMigration` lo crean solos. Lista de excepciones **vacía** (ampliarla exige especificación aprobada expresamente por el usuario). **Acciones referenciales (`security-reviewer` M-1)**: ninguna clave foránea (`pg_constraint`, `contype='f'`) de una tabla con `academic_year_id` puede tener `ON DELETE`/`ON UPDATE` `CASCADE`, `SET NULL` ni `SET DEFAULT` (`confdeltype`/`confupdtype` en `c`, `n`, `d`), con lista de excepciones vacía y su control negativo; el motivo es que PostgreSQL ejecuta esas acciones con los privilegios del propietario de la tabla hija, exento del disparador, así que un `ON DELETE CASCADE` desde una tabla de un curso cerrado lo saltaría sin error (medido 2026-10-08). **Límite no visto**: solo FKs de tablas que tienen la columna; una FK en una tabla padre sin ella no se mira. No vacuidad sobre la unión de esquema real y tabla sonda (`1.11` añade la aserción sobre el esquema real solo) | `AcademicYearWriteGuardTest.php` (grupo `arch`) |
| `AR-14` (`#383`, `ADR-057 §5.2`, 1.10) | confina la conexión `pgsql_owner` (propietario: exento del disparador de curso; **no** de RLS, que le aplica por `FORCE`; `BYPASSRLS` lo tiene `plataforma_platform`). Ningún fichero de `app/` menciona la cadena `pgsql_owner` salvo migraciones de módulo y una **lista cerrada de dos**: `SyncModuleRegistry` y `TenantMigration` (las purgas dejaron de usarla con `ADR-100`); la lista solo puede reducirse y cada entrada se verifica viva. Además, esquema real: ninguna función `SECURITY DEFINER` del propietario menciona una tabla con `academic_year_id`. Desde `1.11-a` (#387 B-4, `CA-ACAD-040`) el escaneo incluye `database/` (salvo `database/migrations/`), `routes/` y `bootstrap/`. Revisión de seguridad de `1.11-a`: decodifica los escapes de las cadenas (`\x6f`, octal, `\u{…}`), no distingue mayúsculas en nombres de clase, ve `array(Clase::class,'m')`, la coma final y la concatenación de literales en un invocable, detecta también `env('DB_OWNER…')`, y la exención de `database/migrations/` y `app/Modules/*/Database/migrations/` exige además nombre de migración y una clase que extienda `Migration` (no cualquier fichero colocado ahí); límites añadidos: `class_alias()`. Desde `#414` el escáner ve también la concatenación estática de literales, heredoc/nowdoc y cadenas interpoladas, `use` agrupado, `namespace X { }` con llaves, `parent::`/`static::`/`self::` en una subclase e invocables por literal (`call_user_func`…). Límites que ningún análisis estático supera, cubiertos por el motor (`DatabaseCapabilitiesTest`: `plataforma_app` no puede crear ni alterar objetos de esquema ni tablas temporales: `TEMPORARY` revocado a `PUBLIC` en el aprovisionamiento y `pg_temp` al final del `search_path`, `SYSADMIN.md §2b`): `$clase::método()`, `config($variable)` y nombres armados en ejecución; tampoco ve dependencias indirectas entre funciones ni escanea `config/` ni `tests/`. Las acciones referenciales las cubre `AR-13`; una futura purga de tenant (`#371`) correrá como propietario y tendrá que entrar en la lista con especificación aprobada | `OwnerConnectionConfinementTest.php` (grupo `arch`) |
| `AR-15` (`#380`, `INV-003`, `ADR-035`) | ninguna **escritura masiva por modelo** (`Modelo::query()->where()…->update()/delete()/forceDelete()/restore()/insert()/upsert()/increment()`) sobre un modelo `Auditable`: una sola sentencia SQL no dispara los eventos de modelo del *observer* y el cambio no deja rastro en `audit_logs`. Se actualiza o borra **por instancia** (`->get()->each(fn ($m) => $m->delete())`) o se audita de forma explícita. El escáner (`PhpScanner::chainsFromStaticCallOn`) sigue la cadena que arranca en una llamada estática sobre la clase del modelo; excepciones: lista cerrada de cuatro jobs de purga física por retención (`PurgeMfaFactors`, `PurgeMfaEnrollments`, `PurgeUserKnownDevices`, `PurgeUserSessions`), con ratchet. **Límites declarados**: no ve una cadena partida en varias sentencias (`$q = Modelo::query(); $q->delete()`), ni una que arranca en una relación o instancia (`$usuario->sesiones()->delete()`), ni DML crudo (`DB::table()`, `DB::statement`); sobre tablas de curso ese camino lo cubre el disparador de `AR-13`/`ADR-057`, sobre el resto queda en revisión |
| `AR-16` (`ADR-062 §5.8`, `CA-ACAD-015`, `1.11-b`) | en el esquema real (`pg_catalog`), toda columna `*_translations` es `jsonb NOT NULL` y lleva el `CHECK` de `ADR-062 §5.1` (nombre canónico `{tabla}__{columna}_check` y definición con sus cuatro requisitos); **0 excepciones**, no vacía sobre el esquema real solo (`education_levels`, `courses`, `subjects`) y con control negativo permanente. Límite: no ve un campo que debió ser traducible y se declaró `text` | `TranslatableColumnsTest.php` (grupo `arch`) |
| Confinamiento de `TenantMigration` (`#387 B-4`, `CA-ACAD-040`, `1.11-a`; regla `arch()` sin número `AR-`) | solo las migraciones (`database/migrations/`, `app/Modules/*/Database/migrations/`) y los *fixtures* de test usan `TenantMigration`, que corre por la conexión del propietario. Escanea `app/`, `database/`, `routes/`, `bootstrap/` y `config/`; exención por ruta nominal y cerrada (`TenantMigration.php`, que lo define), no vacía (ve más de diez migraciones que lo usan). Límite: no ve `$clase::método()` ni referencias por cadena | `TenantMigrationConfinementTest.php` (grupo `arch`) |

**Patrón «contrato síncrono por módulo + trabajo en cola del llamador»** (`ADR-048 §4.9`, desde `1.12b`; referencia: la apertura del curso siguiente, `REQ-CURSO/funcional.md §5.7`). Cuando una operación cruza módulos y es pesada, el módulo coordinador (`curso`) define en su `Domain` una interfaz síncrona (`AcademicYearRolloverParticipant`) y un registro (`AcademicYearRolloverRegistry`, *singleton* poblado desde el `boot()` de cada módulo participante); la asincronía la pone el coordinador con su propio trabajo en cola (`RunAcademicYearRollover`, `RevertAcademicYearRollover`), que invoca a cada participante dentro de **una** transacción (todo o nada) y nunca importa el código del participante (`INV-007`, `AR-01`). Reglas del patrón: el trabajo actúa como el solicitante (`Auth::setUser()` antes de abrir ninguna transacción, comprobando que sigue activo), toda transición de estado es condicional bajo `FOR UPDATE`, un solo intento sin reentrega (`retry_after > timeout`) y una salida para la copia huérfana (cancelación a los 30 minutos). El filtro por módulo contratado es común a todas las contribuciones (`ModuleScopedContribution`).

**Punto de extensión del núcleo: registro de muros de sesión** (`ADR-067`, ACEPTADA el 2026-10-28; **implementado en `1.14-c`** (`App\Support\Sessions\SessionWall`, `SessionWallRegistry` y `App\Http\Middleware\RequireSessionWalls`, que sustituyó a `RequireMfaEnrollment`); `MfaEnrollmentWall` de `Auth` y `TermsAcceptanceWall` de `FamUnit` son los dos muros registrados). Un **muro de sesión** deja la sesión viva pero solo admite unas pocas rutas hasta que el usuario cumple una condición (alta de MFA, `REQ-AUTH-003`; aceptación de las condiciones de uso, `REQ-FAM-UNIT-003`). Mismo patrón que `App\Support\Authorization\ScopeResolverRegistry`: el núcleo expone el contrato `App\Support\Sessions\SessionWall` (`code()`, `errorType()`, `moduleCode()`, `exemptRouteNames()`, `blocks(User)`) y el registro `SessionWallRegistry` (*singleton*), y cada módulo registra la **clase** de su muro desde el `boot()` de su *ServiceProvider* (`Auth\Infrastructure\MfaEnrollmentWall`, `FamUnit\Infrastructure\TermsAcceptanceWall`); el núcleo no conoce ningún módulo (`INV-007`, `ADR-044 §4.10`). El *middleware* `RequireSessionWalls` (alias `require-session-walls`, posición 10 del grupo `v1`, en lugar de `require-mfa-enrollment`) resuelve cada muro del contenedor **en cada petición** (nunca una instancia capturada en el arranque) y los recorre en un **orden cerrado** (`mfa-enrollment`, `terms-acceptance`): un muro de un módulo no contratado no se evalúa, una ruta exenta de un muro pasa sin evaluar ese ni los posteriores (exención heredada, evita encerrar a un usuario con dos muros) y el primero que bloquea responde `403` con su `type`. Sin caché del resultado entre peticiones. Un muro solo deniega, nunca autoriza: toda ruta exenta está además en `AR-07a`. `GET /me` expone `session_walls` y el *guard* de la SPA lleva al muro con él; los *shells* declaran sus muros en `sessionWalls`. Listas cerradas nuevas (orden de muros, exentas por muro, rutas de `api/v1` sin el *middleware*) y su comprobación por test sobre la tabla de rutas, incluido un barrido de todas las rutas de `api/v1` con un muro que siempre bloquea: `ADR-067 §6`-`§7`. Un tercer muro es una clase, una línea en la lista de orden y su lista exenta, con aprobación.

Los detectores de llamadas y literales comparten **un único escáner de tokens** (`apps/api/tests/Support/PhpScanner.php`, con casos fijos en `Architecture/PhpScannerTest.php`). Dos trampas de `arch()` descubiertas en este paso, ya tenidas en cuenta: con **varios objetivos** en una sola llamada, `not->toUse` pasa en vacío (por eso hay un `arch()` por objetivo), y `information_schema` solo muestra las tablas sobre las que el rol de la conexión tiene privilegios (por eso el esquema se consulta en `pg_catalog`). Fuera de la automatización, y por qué: `ADR-056 §3.4`.

**Corrección de la medición de `ADR-056 §3.3`.** El ADR dice que `AR-05` tenía 0 violaciones y que el paso no lleva migraciones. Al medir con tests reales (`CA-056-01`) eran **2**: `feature_flags.public_id` y `feature_flag_rules.public_id` eran `text`. Decisión del usuario (2026-10-07): corregirlas, no registrar una excepción. El paso incluye por tanto una migración (`2026_10_07_100100_narrow_feature_flags_public_id_to_char26`), con `down()` que restaura `text`, y `db-reviewer` es obligatorio en él. El `ADR-056` es inmutable: la corrección vive aquí y en `CHANGELOG.md`.

**Referencias por patrón, no por módulo.** Ninguno de los tres módulos es representativo entero (`Core` es el cimiento, `Auth` el más cargado de seguridad y `Backoffice` es de plataforma), así que se señalan ficheros concretos. Cada entrada apunta a código **bajo test**; son ficheros y clases, nunca números de línea. `doc-reviewer` comprueba que toda ruta citada existe.

| Patrón | Referencia | Lo fija |
|--------|-----------|---------|
| Declaración de módulo y permisos con `applicable_scopes` explícito por entrada | `CoreServiceProvider::declaredPermissions()` (`apps/api/app/Modules/Core/Infrastructure/CoreServiceProvider.php`); `AuthServiceProvider` (`apps/api/app/Modules/Auth/Infrastructure/AuthServiceProvider.php`) declara el suyo, con todo `['todos']` explícito | Para `CoreServiceProvider`: `apps/api/tests/Feature/Core/PermissionCatalogTest.php` y `apps/api/tests/Feature/Core/SyncModuleRegistryTest.php`; `AR-07a`, `AR-09` y `AR-10` leen el catálogo de todos los módulos |
| Listado + detalle + exportación de un recurso con ámbito restringido | Auditoría de `Core`: `AuditLogsController`, `EloquentAuditQuery`, `AuditoriaPropiosScopeResolver`, `GenerateAuditLogExport` (`apps/api/app/Modules/Core/`); segundo ejemplo desde `1.12-b`: reservas de `acad` (`FacilityBookingService`, `ReservasPropiosScopeResolver`, `apps/api/app/Modules/Acad/`) | `apps/api/tests/Feature/Core/AuditoriaScopeTest.php`, `apps/api/tests/Feature/Acad/AcadFacilityBookingsApiTest.php` (`CA-ACAD-139`), `AR-10` |
| Recurso de tenant con `public_id`, `Auditable` y 404 entre tenants | Invitaciones de `Core`: `Domain/Models/UserInvitation.php`, `Http/Controllers/InvitationsController.php` | `apps/api/tests/Feature/Core/InvitationsEndpointsTest.php` (y `apps/api/tests/Feature/Auth/InvitationRedemptionTest.php` para el canje) |
| Tarea en cola por tenant (`INV-012`) | `apps/api/app/Modules/Core/Infrastructure/Jobs/GenerateUserExport.php` | `apps/api/tests/Feature/Core/UserExportEndpointsTest.php` |
| Interfaz pública consumida por otro módulo | `apps/api/app/Modules/Core/Domain/TenantSettingsReader.php` (la consume `Auth`) | `AR-01` |
| Contrato transversal por curso y bloqueo de escritura por disparador de PostgreSQL (`ADR-057`) | Interfaces `AcademicYearContext`, `AcademicYearDirectory`, `AcademicYearWriteGuard`, `AcademicYearReadAccess` y `AcademicYearClosureRegistry` en `apps/api/app/Modules/Curso/Domain/`; desde `1.11d-a`, en el mismo directorio, el punto de extensión del cambio de fechas del curso (`AcademicYearDateChangeCheck`, `AcademicYearDateChange`, `AcademicYearDateChangeFailure`, `AcademicYearDateChangeRegistry`, implementado por `Curso/Infrastructure/InMemoryAcademicYearDateChangeRegistry.php`) y la lectura del curso con bloqueo compartido (`AcademicYearSharedLock`, implementada por `Curso/Infrastructure/EloquentAcademicYearSharedLock.php`); función en `apps/api/database/migrations/2026_10_07_100200_create_academic_year_write_guard_function.php`; enganche en `TenantMigration::tenantTable()`/`tenantTableAppendOnly()`/`guardAcademicYearWrites()` (`apps/api/app/Support/Tenancy/TenantMigration.php`); traducción de `SQLSTATE YC001` a `409 urn:pge:error:academic-year-closed` en `Curso/Infrastructure/AcademicYearClosedTranslator.php` | `apps/api/tests/Feature/Curso/AcademicYearWriteGuardTest.php`, `AcademicYearContractTest.php`, `apps/api/tests/Concurrency/CursoConcurrencyTest.php`; para el punto de extensión del cambio de fechas, `apps/api/tests/Feature/Curso/AcademicYearDateChangeTest.php` y `apps/api/tests/Concurrency/CursoConcurrencyTest.php`; `AR-13` |
| Evento de dominio entre módulos | `apps/api/app/Modules/Core/Domain/Events/UserDeactivated.php` → `apps/api/app/Modules/Auth/Infrastructure/Listeners/RevokeSessionsOnUserDeactivated.php` | Ningún test localizado la ejercita por el nombre del evento; `AR-01` vigila la frontera entre módulos |
| Migración de tabla de tenant | `apps/api/app/Modules/Core/Database/migrations/2026_08_19_100200_create_user_invitations_table.php` | `AR-04`, `AR-05`, `IsolationBatteryTest` |
| Módulo de frontend | `apps/web/src/modules/core` (`shell.ts`, tabla de datos) | `AR-11` (`apps/web/src/modules/architecture.spec.ts`), `apps/web/src/navigation/architecture.spec.ts` |
| Módulo de negocio con tablas por curso: migración con claves foráneas de tres columnas hacia el padre del mismo curso, disparador puesto por el ayudante y lectura con `AcademicYearReadAccess` (`1.11-b`) | `apps/api/app/Modules/Acad/Database/migrations/2026_10_13_100200_create_courses_table.php` y `2026_10_13_100600_create_group_subjects_table.php`; `Acad/Application/StructureYears.php` (curso por las interfaces de `Curso\Domain`) | `AcadSchemaTest.php`, `AcadClosedYearGuardTest.php`, `AcadEndpointsMatrixTest.php` (`apps/api/tests/Feature/Acad/`), `AR-13`, `AR-16` |
| Contenido del centro traducible (`ADR-062`): columna, validación, resolución en servidor, desglose en auditoría y campo de la SPA | `TenantMigration::translatableColumn()`, `App\Support\I18n\TranslationsValidator` y `TranslationResolver`, `AuditChangeBuilder`; `Acad/Http/Resources/ResolvesStructure.php`; `apps/web/src/components/TranslatableField.vue` | `TranslationsValidatorTest.php`, `TranslationsAuditTest.php`, `AcadEducationLevelsApiTest.php`, `AR-16` |
| Ámbito restringido por **relaciones activas** y no por pertenencia (`unidad_familiar`, `1.14-a`, `REQ-FAM-UNIT/funcional.md §3.6`): resolutor que acota por un vínculo `activo` consultado en cada petición, sin caché (`RN-FAM-UNIT-34`), e interfaces públicas de lectura/escritura del módulo dueño de la relación | `apps/api/app/Modules/FamUnit/`: `Infrastructure/FamiliaUnidadFamiliarScopeResolver.php` y `VinculoTutorUnidadFamiliarScopeResolver.php` (se registran en `FamUnitServiceProvider::boot()` y resuelven sus dependencias en perezoso), `Application/FamilyScope.php`, interfaces `FamilyMembership`, `GuardianRecipients` y `FamilyUnitStudents` en `Domain/`; la ampliación de `Core\Domain` que evita leer `people`/`users` (`PersonDirectory`) | `apps/api/tests/Feature/FamUnit/FamUnitScopeTest.php` (`CA-FAM-UNIT-040`, `-041`, `-044`), `GuardianLinkRevocationTest.php` (`CA-FAM-UNIT-030` a `-039`), `FamUnitInterfacesTest.php`, `AR-10` |
| Estado **calculado en origen** con una interfaz pública de comprobación en cerrado (`ImageConsentPolicy`, `1.14-b`, `ADR-066`, `INV-014`): sin tabla de estado ni caché, una sola sentencia por llamada, lista vacía = excepción | `apps/api/app/Modules/FamUnit/Domain/ImageConsentPolicy.php` y `ImageConsentLevel.php` (contrato), `Application/ImageConsentService.php` (cálculo, servicio sancionado de `AR-10`), `Infrastructure/EloquentImageConsentPolicy.php` | `ImageConsentStateTest.php` (`CA-FAM-UNIT-055`), `ScopedQueryConfinementTest.php` |
| Ficheros privados (`1.14b-a`, `ADR-068 §5.3`, `INV-001`): tipo real por contenido, rechazo previo a decodificar, imagen **nueva** sin EXIF/XMP/IPTC y clave con el prefijo del centro tomado de `TenantContext`, firmada con caducidad corta; extensiones de PHP `gd` y `exif` tras `ImageSanitizer` (`RNF-MANT-007`) | `apps/api/app/Support/Files/` (`ImageUploadPolicy`, `ImageSanitizer`, `GdImageSanitizer`, `PrivateObjectStore`); `config/files.php`; primer consumidor, `FamUnit\Application\PickupPhotoService` | `apps/api/tests/Unit/Files/GdImageSanitizerTest.php`, `apps/api/tests/Feature/Support/PrivateObjectStoreTest.php`, `PickupPersonsApiTest.php` |
| Auditoría de **lectura** de datos no especiales sobre un sujeto identificado por alias (`1.14b-a`, `ADR-068 §5.4`): fila `read` con `changes` nulo escrita **antes** de devolver los datos; fallo en cerrado | `App\Support\Audit\AuditRecorder::recordRead()`; la escribe `FamUnit\Application\PickupListReader` dentro de `AuthorizedPickupList::entriesFor()` | `apps/api/tests/Feature/Audit/AuditRecorderReadTest.php`, `PickupListTest.php` (CA-068-04) |
| Lista **calculada** de personas autorizadas a recoger a un menor, con exclusión por revocación en la misma sentencia y un único servicio sancionado por `AR-10` (`1.14b-a`, `REQ-FAM-UNIT-005`, `ADR-032`, `ADR-068`) | `apps/api/app/Modules/FamUnit/Application/PickupListService.php`, `Domain/AuthorizedPickupList.php` (interfaz pública, sin eventos ni caché) y `Infrastructure/EloquentAuthorizedPickupList.php` | `apps/api/tests/Feature/FamUnit/PickupListTest.php`, `ScopedQueryConfinementTest.php` |
| Módulo **consumidor** de una lista maestra de otro módulo (`prl`, `1.14b-b`, `REQ-PRL-004`, `ADR-068 §5.1`, `depends_on ['fam_unit']`): solo lee por la interfaz pública (`AuthorizedPickupList`, con `grantFor()` para la base y la referencia de evidencia), guarda **hechos** de solo anexar (`student_movements`: `REVOKE UPDATE, DELETE` y corrección = movimiento nuevo) y alertas, **recomprueba la autorización dentro de la transacción de escritura**, con bloqueo `FOR SHARE` (`1.14b-d1`: `AuthorizedPickupList::grantForLocked`, `PersonDirectory::lockLiveByPublicIds` y `Prl\Application\LockedTransaction`), y responde igual ante «no figura» que ante «excluido»; idempotencia por índice único parcial `(centro, usuario, clave)` de la propia tabla, sin lista ni estado de autorización copiados | `apps/api/app/Modules/Prl/` (`Application/StudentMovementService.php`, `PickupAlertService.php`, `DoorService.php`, `Domain/Models/`), `apps/api/openapi/paths/prl.yaml`; documentación en `docs/modulos/REQ-PRL/` | `apps/api/tests/Feature/Prl/` (`StudentMovementsApiTest.php`, `PickupAlertsApiTest.php`, `DoorApiTest.php`, `PrlSchemaTest.php`, `PickupGrantLockedTest.php`, `PrlTenantIsolationApiTest.php`, `PrlArchitectureTest.php`), `tests/Concurrency/PrlConcurrencyTest.php`, `apps/web/e2e/prl-door-api.spec.ts` (API real) |
| Exportación asíncrona de un `kind` cuyos datos son de **otro módulo** (`1.14-b`, `REQ-FAM-UNIT/api.md §4`): el módulo dueño de los datos escribe su trabajo en cola y recorre los estados de la solicitud con `Core\Domain\ExportJobLifecycle`; `Core` solo guarda el `kind` y su permiso en `DataExportsController` | `apps/api/app/Modules/Core/Domain/ExportJobLifecycle.php`, `apps/api/app/Modules/FamUnit/Infrastructure/Jobs/GenerateImageConsentsExport.php` | `ImageConsentsListingAndExportTest.php` (`CA-FAM-UNIT-061`, `-095`) |
| Ruta de un módulo **no esencial**: autenticación → `module-enabled` → `permission:` | `apps/api/app/Modules/Acad/Http/routes.php` con `App\Http\Middleware\RequireAuthenticatedUser` (**no** el alias `auth`: Laravel lo ordena antes de `resolve-tenant` y da `500` con una cookie real, hallazgo del E2E de `1.11-b`) | `AcadEndpointsMatrixTest.php` (pila ordenada del router), `AR-07a`, `AR-07b` |
| Generador del esqueleto de un módulo de la API (`1.11b`, `ADR-056 §3.5`) | `apps/api/app/Console/Commands/MakeModuleCommand.php`, `apps/api/app/Support/Modules/Scaffolding/ModuleScaffolder.php` y las plantillas de `apps/api/stubs/module/`; mensajes en `apps/api/lang/*/make-module.php` | `apps/api/tests/Feature/Modules/MakeModuleCommandTest.php` (comportamiento: validaciones sin escribir, idempotencia, sin capas vacías) y el *job* `make-module` de `.github/workflows/ci-api.yml` con `apps/api/scripts/verify-make-module.sh` (extremo a extremo: `CA-056-34`/`-35`) |
| Regla entre filas que el motor no garantiza (`btree_gist` ausente): **ancla de serialización por curso** (`1.12-a`, `RN-ACAD-125`) | `apps/api/app/Modules/Acad/Application/TimetableAnchor.php` (`FOR UPDATE` de la fila `timetables` del curso antes de leer con qué se compara) y `TimetableSessionService` (único servicio que escribe sesiones; desde `1.12-b` también `FacilityBookingService` (reservas, único que consulta `FacilityBooking`) y `TimetableFrameService` (alta y cambio de fechas de un marco especial, que toma el ancla **después** de marco y franjas para no interbloquear con una sesión concurrente, `funcional.md §20.1` I-10); `FOR SHARE` de los padres → `FOR UPDATE` del ancla → lecturas y escritura; nunca `FOR UPDATE` sobre la fila del curso, `datos.md §8.3`) | `apps/api/tests/Concurrency/AcadConcurrencyTest.php` (`CA-ACAD-126`, `-136`, `-138`, dos procesos reales; la prueba falla si se quita el ancla) |
| Rejilla semanal a medida, sin librería de calendario (`1.12-a`, `funcional.md §18.8`) | `apps/web/src/modules/acad/components/TimetableGrid.vue`: CSS Grid con semántica de tabla, *roving tabindex* y lista por día por debajo de 768 px (`composables/useNarrowGrid.ts`) | `apps/web/src/modules/acad/components/TimetableGrid.spec.ts` (`CA-ACAD-134`) |
| Puerto **declarado por el módulo que decide e implementado por otro** que depende de él, para no crear un ciclo (`1.14c-a`, `INV-007`): el declarante registra con `bindIf` una implementación ausente que **falla en cerrado** y el implementador la sustituye con `bind` | `apps/api/app/Modules/FamUnit/Domain/StudentStageReader.php`, `FamUnit/Infrastructure/AbsentStudentStageReader.php` (`bindIf`) y `Alum/Infrastructure/EnrollmentStudentStageReader.php` | `apps/api/tests/Feature/FamUnit/AutonomousExitApiTest.php`, `AR-01` |
| Parte diario de Infantil (`inf`, `1.18-b`, `REQ-INF-003`, `depends_on ['curso', 'acad', 'alum', 'fam_unit']`): consume `alum` y `fam_unit` solo por sus interfaces (`EnrollmentRoster`, `FamilyMembership` con la categoría `salud`), resolutores `grupo` y `unidad_familiar` sobre `DailyLog`, lectura auditada con cupo por centro y usuario, y veto de anulación de matrícula `infant_daily_logs` | `apps/api/app/Modules/Inf/` (`Application/DailyLogService.php`, `DailyLogReader.php`, `DailyLogReadGuard.php`, `Infrastructure/InfantDailyLogEnrollmentVeto.php`), `apps/api/openapi/paths/inf.yaml`; documentación en `docs/modulos/REQ-INF/` | `apps/api/tests/Feature/Inf/`, `tests/Concurrency/InfConcurrencyTest.php`, `apps/web/e2e/inf-daily-log-http-real.spec.ts` |
| Plan de adaptación de Infantil (`inf`, `1.18-d`, `REQ-INF-004`): mismo patrón que el parte (resolutores `grupo` y `unidad_familiar` sobre `AdaptationPlan`, `AR-10`, lectura auditada con el mismo cupo) y vetos `infant_adaptation_plans` de anulación de matrícula, borrado de grupo y cambio de tramo | `apps/api/app/Modules/Inf/` (`Application/AdaptationPlanService.php`, `AdaptationPlanReader.php`, `Infrastructure/InfantAdaptationEnrollmentVeto.php`), `apps/api/openapi/paths/inf.yaml`; documentación en `docs/modulos/REQ-INF/` | `apps/api/tests/Feature/Inf/`, `tests/Concurrency/InfConcurrencyTest.php` |
| Informe de desarrollo de Infantil (`inf`, `1.18-c`, `REQ-INF-002`): flujo `borrador` → `pendiente_validacion` → `validado` → `publicado` (con devolución y rectificación), resolutores `grupo` y `unidad_familiar` sobre `DevelopmentReport` (`AR-10`), inmutabilidad del publicado también por disparador, envío con los indicadores valorados en `FOR SHARE` y vetos en `acad` y `alum` | `apps/api/app/Modules/Inf/` (`Application/DevelopmentReportService.php`, `DevelopmentReportReader.php`, `Database/migrations/2026_12_28_120500_*`), `apps/api/openapi/paths/inf.yaml` | `apps/api/tests/Feature/Inf/InfReport*`, `tests/Concurrency/InfConcurrencyTest.php`, `apps/web/e2e/inf-development-report-http-real.spec.ts` |
| **Antirreferencia** para módulos de tenant | `Backoffice`: de plataforma, sin tenant, sin catálogo | — |

**Regla de especificación (`RN-CURSO-33`, `OPEN-057-03` resuelta 2026-10-08)**: toda especificación de módulo con datos por curso (`academic_year_id`) incluye un criterio de aceptación de **lectura denegada de curso cerrado** (usuario sin `curso_historico.leer` recibe `404` en el listado y en el detalle de un curso `cerrado`/`archivado`): la escritura la cubre el disparador (`AR-13`), pero la lectura depende de que cada *endpoint* invoque `AcademicYearReadAccess` y ningún test estático lo ve. Está en `docs/modulos/_PLANTILLA/funcional.md` y en la skill `modulo-nuevo`; `1.11` es el primero que debe cumplirlo, con su primera entidad real.

**Disparador de revisión** *(ejecutado al cerrar `1.11-b`: `Acad` entra en tres filas nuevas; el generador `make:module` del paso `1.11b` —distinto de este paso `1.11-b`— la volvió a revisar al cerrarse: entra la fila del generador y sus plantillas se revisaron contra la forma real de `Curso` y `Acad`)*: al cerrar `1.11` (`REQ-ACAD`, el segundo módulo de negocio tras `REQ-CURSO`) esta tabla se revisa y el primer módulo de negocio sustituye a `Core` en las filas donde sea más representativo. Con `1.10` entra `Curso`, que **no** es todavía un módulo de negocio representativo (no tiene tablas por curso propias): es el dueño del contrato transversal que las tablas de `ACAD`, `ALUM`, `CALIF`… heredarán, y `1.11` debe repetir `CA-CURSO-040` con su primera entidad real y añadir a `AR-13` la aserción de no vacuidad sobre el esquema real solo (`ADR-057 §5.3`). El generador `make:module` se difirió a `1.11b` precisamente para codificar el patrón ya observado en `Curso` y `Acad`; está construido (`ADR-056 §3.5`).

---

## 4. Arquitectura de despliegue

### 4.1 Servicios

```
                    ┌──────────────┐
   Internet ───────►│ Reverse proxy│  TLS, cabeceras, rate limit
                    │  (Traefik)   │
                    └──────┬───────┘
                ┌──────────┴──────────┐
                ▼                     ▼
        ┌──────────────┐      ┌──────────────┐
        │  web (SPA)   │      │  api (PHP)   │  N réplicas
        │  estático    │      │              │
        └──────────────┘      └──────┬───────┘
                                     │
        ┌────────────┬───────────────┼───────────────┬────────────┐
        ▼            ▼               ▼               ▼            ▼
  ┌──────────┐ ┌──────────┐   ┌───────────┐   ┌──────────┐ ┌──────────┐
  │PostgreSQL│ │  Redis   │   │  workers  │   │    S3    │ │   PDF    │
  │          │ │caché+cola│   │  (colas)  │   │ ficheros │ │ servicio │
  └──────────┘ └──────────┘   └───────────┘   └──────────┘ └──────────┘
```

**Servicio de PDF (`ADR-078`)**: WeasyPrint en su propio contenedor, en la red interna `plataforma-pdf` (sin salida ni puertos publicados, sin secretos ni volúmenes), que solo comparte con `worker`: ni `api` ni el resto lo alcanzan, porque ningún PDF se genera en la petición (`INV-012`). El `worker` está además en la red de la plataforma. La aplicación solo conoce la interfaz `PdfRenderer` (`App\Support\Pdf`); las plantillas parten del *layout* base de `apps/api/resources/views/pdf/`. Detalle: `docs/modulos/REQ-CORE/servicio-pdf.md`.

**Almacenamiento S3 (`ADR-076`)**: la aplicación solo habla la API S3 (Flysystem S3, SigV4); toda URL firmada y todo fichero privado nuevo pasan por `PrivateObjectStore`, y las llamadas directas heredadas al disco (escrituras, lecturas y borrados de jobs) se migran en `S-2`; en producción lo sirve el proveedor que decida `OPEN-STO-01`. **Garage** (un nodo, imagen fijada por digest, `infra/garage/`) es el S3 de desarrollo, CI y E2E, con datos sintéticos, y **nunca se despliega en un servidor**. Las URL se firman con un *endpoint* propio (`AWS_URL_SIGNING_ENDPOINT`, el que alcanza el navegador) distinto del de operación, con caducidad topada por `FILES_SIGNED_URL_MAX_TTL_MINUTES`. El test de conformidad (`composer test:conformance`) prueba el contrato contra un S3 real; en CI lo ejecuta el job `Conformidad del almacén (Garage)`.

### 4.1b Entornos (`ADR-080`, `ADR-087`, `ADR-088`)

| Entorno | Dónde y cómo | Datos |
|---|---|---|
| **Desarrollo** | WSL2 con Podman y `compose.yaml` (`ADR-030`) | Sintéticos (`REQ-SEED`) |
| **Staging** | VPS con Podman **sin privilegios**, unidades Quadlet de usuario (`install.sh <tag> --user`), rama `staging` (`CLAUDE.md §4`); Traefik en red `host` con *backends* en loopback (`ADR-088`); Mailpit opcional (`ADR-087`). Dominios `centros.adagiox.eu` y `panel.adagiox.eu` | Solo sintéticos; destruible; certificados de pruebas |
| **Producción** | Por decidir (`OPEN-11`, `OPEN-08`) | Reales, cuando exista |

Staging no usa `compose` (`ADR-028`) y no es producción: ver `SYSADMIN.md §4c` y `RUNBOOK.md §3b.9` para su estado verificado y lo pendiente. `ADR-088` está en `PROPUESTA`.

### 4.2 Evolución de la infraestructura (`ADR-024`)

| Etapa | Centros | Infraestructura |
|-------|---------|-----------------|
| **E0** | Desarrollo | **WSL2 en equipo personal** (Ryzen 7, 16 GB, SSD 512 GB), Podman, perfil reducido. Solo datos sintéticos (`ADR-030`) |
| **E0b** | 1 (piloto) | Host de alojamiento pendiente de decidir (`OPEN-11`). Datos reales, contrato de encargado de tratamiento, copias en proveedor distinto |
| **E1** | 1-3 | 2 VPS: aplicación + workers en uno, PostgreSQL y Redis en otro. Backups a segundo proveedor |
| **E2** | 4-10 | Kubernetes gestionado, réplica de lectura, almacenamiento de objetos gestionado, multi-AZ |
| **E3** | 11+ | Autoescalado horizontal, réplicas por zona, recuperación en segunda región |

La aplicación es **stateless** desde E0, de modo que el salto a E2 no requiere cambios de código.

### 4.3 Red y dependencias entre contenedores

Reglas derivadas de `ADR-028`, que resuelven dos fallos ya sufridos en despliegues anteriores: acoplamiento de reinicio entre servicios y resolución de nombres rota tras recrear la pila.

| Regla | Detalle |
|-------|---------|
| **El frontend no habla con el backend** | La SPA es estática. Traefik enruta `/api/*` a la API y `/*` a los ficheros estáticos. Quien llama a la API es el navegador. Sin relación entre ambos contenedores, reiniciar uno no afecta al otro. |
| **Red externa con subred fija** | Se crea una vez y no se destruye. `compose down` queda **prohibido** en el servidor: destruye la red y rompe la resolución. Para actuar sobre un servicio, `up -d --no-deps <servicio>`. |
| **`Wants=` + `After=`, nunca `Requires=`** | `Requires=` propaga paradas y reinicios: es el origen del acoplamiento. `After=` ordena el arranque y `Wants=` expresa preferencia sin arrastrar. |
| **Ninguna IP cacheada** | Referencias solo por nombre de servicio. Ninguna IP en configuración ni variables de entorno. Traefik observa el socket de Podman y actualiza rutas al vuelo. |
| **Reintentos, no dependencias rígidas** | Si la API arranca antes que PostgreSQL, reintenta con espera exponencial. |
| **Chequeo de salud en todo servicio** | Un servicio está arrancado cuando su chequeo pasa, no cuando el proceso existe. |
| **Dos réplicas de API** | En host único, tras Traefik y recreadas de una en una: es lo que hace cumplible `RARQ-DEP-001` sin orquestador. |

**Prueba obligatoria antes de cada despliegue**: reiniciar la API sin que caiga el frontend; reiniciar PostgreSQL y que la API reconecte sola; recrear la API y que Traefik enrute a la IP nueva sin tocar nada más. Si falla una, no se despliega.

### 4.4 Alta disponibilidad y portabilidad

- El SLA del 99,9% (`RNF-PERF-005`) se alcanza en E2 con multi-AZ dentro de un proveedor.
- **No se implementa multi-cloud activo-activo**: coste y complejidad desproporcionados. Lo que se garantiza es **portabilidad**: contenedores, infraestructura como código y ningún servicio propietario, de modo que levantar en otro proveedor sea cuestión de horas.
- Copias replicadas en un **segundo proveedor** dentro de la UE, con al menos una copia inmutable (`REQ-BKP-001`).

---

## 5. Seguridad de la arquitectura

- **Frontera única**: la API es el único punto donde se aplica la autorización. La SPA oculta opciones, no protege nada (`INV-002`).
- **Sesión por cookie** `httpOnly`, `Secure`, `SameSite=Lax` con CSRF, misma raíz de dominio. Prohibido JWT en almacenamiento del navegador (`ADR-025`).
- **Resolución de tenant por subdominio** en middleware previo a cualquier acceso a datos (`ADR-014`, implementado en `App\Http\Middleware\ResolveTenant`).
- **Aislamiento de tenant**: seguridad a nivel de fila en PostgreSQL (`FORCE ROW LEVEL SECURITY`) como **barrera primaria** — cubre SQL crudo, informes y acceso administrativo, no solo el ORM. El scope global de Eloquent (`App\Support\Tenancy\TenantModel`) es una capa de ergonomía secundaria: rellena `tenant_id` al crear y da semántica 404, pero RLS sigue en pie si se desactiva. Detalle completo de la implementación (tres roles de base de datos, claves foráneas compuestas, colas y caché conscientes de tenant) en `ADR-033`. Tests automáticos de acceso cruzado en cada pipeline (`RNF-MANT-006`, `tests/Feature/Tenancy/`).
- Datos de categoría especial en tablas separadas y cifradas a nivel de campo.
- **Backoffice de plataforma** (`REQ-BO-007`, `ADR-046`, paso 1.6): mismo monolito y mismo despliegue de API, con *guard* de sesión (`platform`), grupo de rutas (`/api/platform/v1`) y SPA propia (`apps/backoffice`, `1.6f-a`: contenedor de estáticos propio con sus cabeceras y CSP, sin *bundle* común con `apps/web`; el código de interfaz compartido es una copia verificada, `ADR-096`); **no** un servicio desplegable aparte (`ADR-002` no se toca — la Opción B se descartó por duplicar la resolución de dependencias de módulos entre dos despliegues). Separación de dominio real por `Host()` en Traefik, no solo por prefijo de ruta: sin esa regla, el *host* de un centro alcanzaría el mismo grupo de rutas. Cuatro barreras independientes: `Host()` en Traefik, lista blanca de IP en el *ingress* (`ipallowlist`), `RequirePlatformHost` en la aplicación (`404`, antes de sesión y credenciales) y *guard*/cookie/tabla de sesión distintos (`platform_sessions`, no `sessions`). MFA obligatorio para los cuatro roles internos, sin excepción. `App\Support\Tenancy::runAsPlatform()` exige propósito declarado (`PlatformAccessPurpose`) y ausencia de tenant activo — es infraestructura compartida por todo el producto, no código del módulo.
- **Modelo de datos núcleo**: `Person` (identidad) separada de `User` (credencial de acceso), para que una persona con varios papeles en el centro (p. ej. madre y docente a la vez) no se duplique en el censo. Auditoría (`INV-003`) mediante una tabla `audit_logs` única, polimórfica y append-only — inmutabilidad forzada con `REVOKE UPDATE, DELETE` a nivel de motor para **ambos** roles de aplicación (`plataforma_app` y `plataforma_platform`), no solo por convención de código. Catálogo de permisos y de módulos activables materializado desde el código por el comando idempotente `platform:sync-registry`, nunca mantenido a mano. Detalle completo en `ADR-034`.

---

## 6. Dimensionado de hardware

### 6.1 Supuestos de cálculo

- Un centro típico: 900 alumnos, 90 empleados, 1.400 tutores → **~2.400 usuarios**.
- Concurrencia real de pico: **8-12% de los usuarios** (paso de lista de 9:00 y publicación de notas).
- Almacenamiento: **2 GB base por tenant** + **30 MB por alumno y curso** (documentos, fotos, boletines, adjuntos).
- Base de datos: **~150 MB por 1.000 alumnos y curso**, más auditoría, que crece por separado y se archiva.

### 6.2 Tabla por tramos

| Tramo | Centros | Usuarios | Concurrentes pico | Documentos | Infra |
|-------|---------|----------|-------------------|-----------|-------|
| **T0** Desarrollo / piloto | 1 | ≤ 600 | ≤ 50 | ≤ 50 GB | 1 host |
| **T1** Producción inicial | 1-3 | ≤ 3.000 | ≤ 250 | ≤ 300 GB | 2 hosts |
| **T2** Crecimiento | 4-10 | ≤ 12.000 | ≤ 900 | ≤ 1,5 TB | Clúster |
| **T3** Escala | 11-30 | ≤ 35.000 | ≤ 2.500 | ≤ 5 TB | Clúster multi-AZ |

### 6.3 Recursos por componente

**T0 — un único host**

| Componente | vCPU | RAM | Disco |
|-----------|------|-----|-------|
| Todo (api, web, PostgreSQL, Redis, workers, PDF; el almacén S3 es del proveedor, `ADR-076`) | 4 | 8 GB | 80 GB NVMe |

**Desarrollo — WSL2 en equipo personal**

| Recurso | Asignación |
|---------|-----------|
| RAM total del equipo | 16 GB |
| Límite de WSL2 en `.wslconfig` | 10-11 GB |
| Reservado a Windows | 5-6 GB |

Con ese margen, la pila completa no cabe con holgura. **Perfil reducido obligatorio**: PostgreSQL, Redis, API y frontend en desarrollo; Garage (almacén S3), servicio de PDF y workers solo cuando se prueban. `shared_buffers` de PostgreSQL en valores de desarrollo. Volumen de datos sintéticos bajo (300 alumnos) para el día a día; el volumen alto solo para medir.

Los ficheros del proyecto residen en el **sistema de ficheros de Linux**, nunca en `/mnt/c`.

Las mediciones de rendimiento aquí son **orientativas, no concluyentes**: las cifras de dimensionado se validan en el entorno de destino.

**T1 — host único de piloto (pendiente de ubicación, `OPEN-11`)**

| Componente | vCPU | RAM | Disco |
|-----------|------|-----|-------|
| Host con todos los servicios en Podman | 4 | 16 GB | 160 GB NVMe |

Reparto orientativo en reposo: PostgreSQL ~2 GB, PHP-FPM ~1,5 GB, workers ~750 MB, servicio PDF hasta 512 MB (límite del contenedor), Redis ~512 MB, sistema y Podman ~1,1 GB. El almacén de objetos S3 **no ocupa RAM del host**: en servidores es el del proveedor (`ADR-076 §2.2`; Garage es solo de desarrollo, CI y E2E). Las imágenes se construyen en CI, **nunca en el host**.

**T1 ampliado — dos hosts**

| Host | Componentes | vCPU | RAM | Disco |
|------|------------|------|-----|-------|
| Aplicación | api (2 réplicas), web, workers (2), PDF, proxy | 4 | 8 GB | 80 GB |
| Datos | PostgreSQL, Redis, almacenamiento de objetos | 4 | 16 GB | 300 GB NVMe |

**T2 — clúster**

| Componente | Réplicas | vCPU c/u | RAM c/u | Disco |
|-----------|----------|----------|---------|-------|
| api | 3 | 2 | 4 GB | — |
| workers | 3 | 2 | 4 GB | — |
| web (estático) | CDN | — | — | — |
| PostgreSQL primario | 1 | 8 | 32 GB | 1 TB NVMe |
| PostgreSQL réplica lectura | 1 | 4 | 16 GB | 1 TB NVMe |
| Redis | 1 | 2 | 8 GB | 20 GB |
| PDF | 2 | 2 | 4 GB | — |
| Objetos | gestionado | — | — | 1,5 TB |

**T3 — escala**

| Componente | Réplicas | vCPU c/u | RAM c/u | Disco |
|-----------|----------|----------|---------|-------|
| api | 4-8 (autoescalado) | 4 | 8 GB | — |
| workers | 4-8 | 4 | 8 GB | — |
| PostgreSQL primario | 1 | 16 | 64 GB | 4 TB NVMe |
| PostgreSQL réplicas | 2 | 8 | 32 GB | 4 TB |
| Redis | 3 (clúster) | 2 | 8 GB | 40 GB |
| PDF | 4 | 2 | 4 GB | — |
| Objetos | gestionado | — | — | 5 TB+ |

### 6.4 Reglas de dimensionado

- **RAM de PostgreSQL**: objetivo, que el conjunto de datos activo quepa en memoria. Aproximación: 4 GB base + 1 GB por cada 1.000 alumnos activos. `shared_buffers` al 25% de la RAM del host.
- **Workers**: el cuello de botella no es la web, son los picos de generación de PDF (boletines, facturas mensuales) y los envíos masivos. Dimensiona workers por el pico de cierre de mes, no por la carga media.
- **Disco**: NVMe siempre para la base de datos. Provisiona al doble del uso previsto a 12 meses.
- **CPU**: la generación de PDF es intensiva y a ráfagas. Aísla ese servicio para que no compita con la API.
- **Red**: cada centro descarga boletines y documentos en ventanas concentradas; verifica el tráfico incluido del proveedor.

### 6.5 Coste orientativo mensual

| Tramo | VPS europeo | AWS equivalente |
|-------|-------------|-----------------|
| T0 | 15-25 € | 60-90 $ |
| T1 | 45-80 € | 185-230 $ |
| T2 | 250-400 € | 900-1.400 $ |
| T3 | 800-1.200 € | 3.000-4.500 $ |

En AWS, vigilar el **NAT Gateway**: cuesta más que una instancia pequeña y suele quedar fuera de las estimaciones iniciales. Los planes de ahorro a un año recortan entre un 30% y un 40%.

---

## 7. Decisiones arquitectónicas nuevas

### ADR-023 · Librería de componentes de interfaz
**Decisión**: Tailwind CSS + shadcn-vue (sobre Reka UI) como design system único, con TanStack Table para las vistas de datos intensivas. Se descarta PrimeVue. 
**Motivo**: el branding por tenant (`RUX-BRAND-002`) se resuelve con variables CSS de forma trivial, mientras que el retematizado dinámico de PrimeVue es costoso; Reka UI aporta accesibilidad WCAG 2.2 AA por construcción; y el código de los componentes es propio, que es lo que permite el aspecto limpio y propio que exige `RUX-001`. 
**Consecuencia**: prohibido introducir una segunda librería de componentes. La rejilla de horarios (`REQ-ACAD-002`) se construye a medida con CSS Grid; si se evalúa una librería de calendario, revisar antes la licencia de las vistas de recursos.

### ADR-024 · Evolución de la infraestructura
**Decisión**: contenedores sobre un único host en E0-E1; Kubernetes gestionado a partir de 3-5 centros. Sin multi-cloud activo-activo. **Actualizado por `ADR-027`**: el host inicial es una VM RHEL 10 sobre VMware, no un VPS de proveedor público. `ADR-027` queda a su vez **sustituido para la etapa de desarrollo (E0) por `ADR-030`**: el host de desarrollo es WSL2 en equipo personal (ver tabla de §4.2); la VM VMware queda como candidata a entorno de preproducción.
**Motivo**: adoptar Kubernetes antes de tener producto consume semanas de operación que hacen falta en desarrollo. La aplicación stateless hace el salto barato cuando toque. 
**Consecuencia**: `RARQ-INF-006` se cumple a partir de la etapa E2. La portabilidad, no la redundancia simultánea, es la protección frente a la dependencia de proveedor.

### ADR-025 · Autenticación de la SPA
**Decisión**: sesión por cookie `httpOnly` con CSRF y mismo dominio raíz. Prohibido JWT en `localStorage` o `sessionStorage`. 
**Motivo**: con frontend y backend separados, la tentación es el token en almacenamiento del navegador, que convierte cualquier XSS en robo de sesión y contradice `RSEC-OWASP-003` y `RSEC-OWASP-006`. 
**Consecuencia**: la SPA se sirve bajo el mismo dominio raíz que la API por subdominio. Los clientes móviles y de terceros usan tokens de API con ámbito limitado, no la sesión web.

### ADR-027 · Plataforma de contenedores y host inicial
**Decisión**: el host inicial es una **VM RHEL 10 sobre VMware** (4 vCPU, 16 GB, 160 GB), con **Podman** como runtime de contenedores. Se mantienen ficheros `compose.yaml` estándar, ejecutados con `podman compose` en desarrollo y convertidos a unidades **Quadlet/systemd** antes de alojar datos reales. **Sustituido para la etapa de desarrollo (E0) por `ADR-030`**: ver más abajo.
**Motivo**: RHEL 10 no distribuye Docker y Docker CE no está soportado en esa plataforma. Podman es el runtime nativo, integra con systemd y SELinux, y permite mantener los mismos ficheros de composición. Quadlet aporta arranque ordenado, dependencias y reinicio automático, que en un host único sustituyen a lo que en Kubernetes daría el orquestador. 
**Consecuencia**: sustituye la referencia a VPS de proveedor público de `ADR-024` para el host inicial. El host no instala PHP, Node ni PostgreSQL: solo ejecuta contenedores. SELinux permanece en `enforcing` y los volúmenes se montan con `:Z`. Las imágenes se construyen en CI y el host solo las descarga.

**Estado tras `ADR-030` (`docs/adr/ADR-030-entorno-de-desarrollo-en-wsl2.md`)**: para la etapa **E0** (desarrollo), este ADR queda sustituido — el host de desarrollo es WSL2 en el equipo personal del desarrollador, no esta VM (ver tabla de §4.2). La VM VMware sigue vigente como candidata a entorno de **preproducción o piloto (E0b)** si su titularidad resulta adecuada.

**Riesgo abierto**: si la infraestructura VMware no es de titularidad propia, hay que resolver la titularidad del entorno y la figura de encargado de tratamiento **antes** de alojar datos de alumnos. Ver `OPEN-06`.

### ADR-026 · Estructura de documentación
**Decisión**: híbrida. Documentos raíz para lo transversal y un directorio por módulo con plantilla fija. 
**Motivo**: con 53 módulos, un documento único es inmanejable, provoca conflictos de merge constantes y consume el contexto del agente innecesariamente. La documentación por módulo permite cargar solo lo relevante. 
**Consecuencia**: norma obligatoria en `CLAUDE.md`. Ningún módulo se cierra sin su documentación; ninguna fase se cierra sin revisión por un subagente especializado.
