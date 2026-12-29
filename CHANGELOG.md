# CHANGELOG

Historial de la documentación del proyecto. Cuando exista código, este fichero recogerá también las versiones de la aplicación.

Formato: versionado semántico por documento. Mayor = cambio que invalida decisiones previas. Menor = contenido nuevo. Parche = correcciones.

---

## 2026-12-28 · Retirada de Nemotron y Copilot como consultas auxiliares

- Cierre del piloto de `ADR-093`/`ADR-095` por decisión del usuario: se eliminan `infra/tools/nemotron-ask`, `infra/tools/copilot-ask`, sus pruebas, la skill `consulta-nemotron` y las consultas de `explorer`, `triage-ci` y `doc-precheck`.
- `CLAUDE.md` 2.30.0. Codex (`ADR-069`) no cambia.

---

## 2026-12-28 · issues bajos de Infantil: #1123, #1156, #1157, #1166 (`REQ-INF-001`, `-003`, `-004`)

- Quitar el máximo de ratio o el tramo de un grupo pide confirmación (#1156).
- «Nuevo plan» de adaptación avisa antes de descartar lo editado en el plan abierto (#1166).
- El menú lateral de escritorio queda fijo bajo la barra superior, con su propio desplazamiento: sus enlaces ya no pasan por debajo de ella (#1157, axe `target-size`).
- Índices del lado hijo de `infant_daily_logs` a `users` y a `enrollments`, migración *expand* `CONCURRENTLY` (#1123).
- Documentación de `RN-INF-47` (editores) y `OPEN-INF-21` (decidida A).

---

## 2026-12-28 · E2E reales que faltaban (#1092, #855, #796, #811, #1052)

- Cabeceras de seguridad de la API y 404 de un centro inexistente con la sesión abierta (#704, #1075).
- Un mismo `worker` atiende dos centros: importar en uno y exportar en otro (#853, #855).
- El 404 de consentimientos no revela datos del alumno ajeno; guarda del orden de los specs respecto al muro de condiciones (#796).
- `direccion` abre, registra la llamada y cierra una alerta de entrega (#811).
- El barrido de fotografías de alumno borra de Garage el objeto huérfano y conserva el vivo (#1052).

---

## 2026-12-28 · Aviso de datos sensibles, totales de impacto de flags y texto del muro de MFA (#607, #1030, #488)

- **#607** [REQ-ALUM-003, INV-008]: los diálogos de solicitar y decidir un cambio de grupo avisan de no escribir datos de salud ni de convivencia. La auditoría de lectura o el campo restringido siguen pendientes de `1.23b`.
- **#1030** [REQ-BO-005]: la vista previa y el `impact` de las reglas de un flag devuelven además `newly_exposed_total` y `newly_hidden_total`; el panel distingue «Ninguno» de «demasiados para enumerarlos».
- **#488** (D-40) [REQ-AUTH-003, INV-009]: el `403` del muro de inscripción del segundo factor devuelve `title` y `detail` traducidos en los cuatro idiomas, no la clave.

---

## 2026-12-28 · Metadatos de las imágenes de marca, listados sin curso, aviso de MFA y nombre de los grupos de menú (#491, #815, #116, #1112)

- **Marca del centro (#491):** un JPEG, PNG o WebP subido como logo, favicon o fondo de acceso se recodifica en el servidor y se guarda sin metadatos (EXIF, XMP, IPTC, perfiles), con un máximo de 4096 px de lado. Una imagen ilegible o mayor de 12 megapíxeles se rechaza con `422 core.validation.image_dimensions`. Los ya guardados no se reprocesan.
- **Sin curso activo (#815):** estructura, escalas y reservas ya no piden el listado cuando no hay curso, así que desaparece el 404 de la consola.
- **MFA (#116):** el aviso de cumplimiento aclara que el listado inferior muestra a todos los usuarios del centro.
- **Menús de tablas y de usuario (#1112):** los rótulos pasan dentro de su grupo, que así tiene nombre accesible (web y backoffice).

---

## 2026-12-28 · Foco tras retirar una fila, identificadores de CALIF y documentación de REQ-CORE (#330, #1070, #294)

- **Tablas (#330, WCAG 2.4.3):** si al recargar una tabla desaparece la fila que tenía el foco, el foco vuelve a la tabla en vez de quedar en `body`.
- **Trazabilidad (#1070):** los `CA-CALIF-100` a `-105` de `interfaz-1.16-d.md` pasan a `-170` a `-175`, también en sus tests.
- **Documentación (#294):** cabeceras de alcance y frases sueltas de `REQ-CORE`, manual de administración y sistema de diseño puestas al día.

---

## 2026-12-28 · Idioma de la persona, borrado de suscripciones y CHECK sin bloqueo (#145, #222, #219, #245)

- `people.locale`: `CHECK` de los cuatro idiomas (`2026_12_28_100000`), normalizando antes cualquier otro valor (#145).
- `plataforma_app` ya no puede escribir `module_subscriptions.deleted_at` (#222).
- Excepción a las dos barreras de `CloneTenant::cloneModuleSubscriptions()` documentada y con test (#219).
- Test de arquitectura: una migración que cambie un `CHECK` sin `NOT VALID` falla el CI (#245).

---

## 2026-12-28 · Aviso de reactivar el módulo al borrar estructura (#1171) y E2E CA-ACAD-053 (#1178)

- El `409 acad.conflict.has_dependents` avisa de que, si los dependientes son de un módulo desactivado, hay que pedir a la plataforma que lo reactive para poder borrarlos (cuatro idiomas).
- Corregida una carrera en el E2E `acad-structure` (CA-ACAD-053): la URL de «nuevo curso» casaba con la de la ficha y el test salía de la pantalla antes de que el alta del segundo curso terminara.

---

## 2026-12-28 · Validaciones del panel de plataforma traducidas y E2E móvil de calificaciones (#1113, #1072)

- **Panel de plataforma (#1113, INV-009):** los mensajes de validación de `/api/platform` salen en es, en, de y fr y nombran el campo traducido.
- **E2E (#1072):** la comprobación de desplazamiento horizontal de calificaciones compara con 320 px, no con `innerWidth`.

---

## 2026-12-28 · Accesibilidad del backoffice (#932)

- Verificadas con `axe-core`, usado una sola vez y sin dependencia, todas las pantallas de `1.6f` en claro y oscuro, más reflow a 320 px y foco (`CA-BOUI-015`, `REQ-BO/interfaz.md §4.5`).
- Corregido: el foco ya no cae en `body` al cerrar o completar paneles ni al enviar un formulario.

---

## 2026-12-28 · E2E de alertas de entrega sin fallos por la cola del servidor de desarrollo (#878)

- El listado filtrado por fecha responde en ~0,1 s (30 medidas; máximo 121 ms). `php artisan serve` atiende una petición cada vez (8 en paralelo: 0,9 s), así que las aserciones de `CA-PRL-035` esperan ahora hasta 15 s.

---

## 2026-12-28 · La evidencia de la salida autónoma la protege la base de datos (#857)

- La aplicación ya no puede borrar autorizaciones de salida autónoma, y el motor rechaza cambiar una retirada o cambiar en una vigente el alumno, el tutor, el texto, el canal o quién la registró [REQ-FAM-UNIT-005]. Migración `2026_12_29_100100`, reversible.
- Los otros tres puntos del issue ya estaban resueltos o no aplican: el nombre de la clave foránea se acortó y la documentación de los `CHECK` se completó antes de mezclar `1.14c`; el tope de bloqueo de una migración ya aplicada no tiene efecto.

---

## 2026-12-28 · Retirada del alias CONTAINER_CLI (#755)

- Los guiones y el CI leen solo `CONTAINER_RUNTIME` (`podman` por defecto; `docker` admitido). El alias `CONTAINER_CLI` deja de leerse: quien lo tenga definido en su entorno debe cambiarlo por `CONTAINER_RUNTIME`. `ADR-080 §5`.
- `.github/scripts/comprobar-php.sh`, `imagen-de-prueba.sh` y `test-escaneo.sh` conservan una variable propia con ese nombre para sus pruebas; no es el alias.

---

## 2026-12-28 · Arranque de la API sin errores de Caddy (#710)

- La imagen de producción de la API guarda los datos y la configuración de Caddy en `/tmp/caddy`, que sí puede escribir: desaparecen el aviso `unable to get instance ID` y el error `could not clean default/global storage` de cada arranque. Sin cambio de comportamiento.

---

## 2026-12-28 · Pruebas reales de las pantallas de acceso y nombre accesible del menú de usuario (#69)

`test` + `fix` [REQ-AUTH]. E2E real de `CA-AUTH-060` a `-062` (suite `auth-pantallas`), con la dependencia de desarrollo `@axe-core/playwright` (MPL-2.0, Deque; versión 4.14.1 de noviembre de 2026, publicada con cada versión de axe-core). Se añade aquí, y no en entregas anteriores, porque `CA-AUTH-062` pide una herramienta de accesibilidad. La auditoría encontró que el botón del menú de usuario no incluía en su nombre accesible el nombre visible (WCAG 2.5.3): corregido en los cuatro idiomas.

---

## 2026-12-28 · CSP estricta en la web (#677)

- **Seguridad** (#677, `RSEC-OWASP-006`): la web envía una `Content-Security-Policy` estricta (sin `unsafe-inline` ni `unsafe-eval`) y las respuestas JSON de la API, `default-src 'none'`. Los E2E simulados se repiten en el CI contra el bundle de producción con esa política (`npm run test:e2e:csp`). Variable opcional `WEB_CSP_IMG_ORIGINS` (orígenes de imagen; por defecto `https:`).
- **Arreglo** (#1120; documentación, #1121): la imagen de producción de la web compilaba `VITE_API_URL=/api` y la API sirve en `/api/v1`; la SPA desplegada no alcanzaba ningún endpoint. Ahora es `/api/v1`.

---

## 2026-12-28 · Manual: pantallas de acceso y manual de alumnado (#65)

- Nuevo `docs/manual-usuario/acceso.md` (activación, inicio de sesión, segundo factor, bloqueo, recuperación y cuenta propia), enlazado desde los manuales de rol, y nuevo `estudiante.md` [REQ-AUTH-001].
- `admin.md`: retirada la pantalla de cuentas bloqueadas, que no existe (solo API), y corregida la ubicación de «Perfil» (#1161).

---

## 2026-12-28 · Issues Bajos y #60: código de validación por módulo, SVG y documentación

- **Validación (#60, `INV-007`)**: una regla de clase de un módulo sale ahora con `code` `<módulo>.validation.<regla>` en vez de `core.validation.…`. Los `code` ya publicados (`core.validation.plain_text`, `core.validation.list_of_ulids`) no cambian.
- **SVG de marca (#54, `RSEC-OWASP-012`)**: las declaraciones de DTD se rechazan antes de parsear (una bomba de entidades de parámetro no termina de cargar), igual que las codificaciones no compatibles con ASCII y las entidades sin declarar; el `DOCTYPE` simple de los editores se sigue aceptando. Además, un `javascript:` partido con tabuladores o saltos de línea ya se elimina.
- **Documentación**: plazo del aviso de caducidad de credenciales SSO en el manual de admin (#154), los nueve valores de `event` en `REQ-CORE/api.md §8` (#289, punto 3) y la versión de requisitos en el `README` (#255).

---

## 2026-12-28 · El veto de borrado por matrículas se aplica con `alum` desactivado (#597)

`fix` [REQ-ALUM]. Un grupo o curso de etapa con matrículas vivas ya no se puede borrar aunque el módulo `alum` esté desactivado en el centro (`RetainedDataDeletionVeto`, decisión del usuario; excepción a `RN-ACAD-21`/`RN-CURSO-60`). Los demás vetos siguen exigiendo su módulo activo.

---

## 2026-12-28 · La auditoría registra el identificador público de los registros enlazados (#455)

`fix` [REQ-CORE, ADR-102]. `changes` deja de contener claves internas (`group_id`, `created_by`…): se registra el `public_id` del registro enlazado, o se redacta como identificador si no lo hay. Las filas ya escritas no cambian.

---

## 2026-12-28 · SPA: recarga de sesión robusta tras entrar (#428)

- Tras crear la sesión, la SPA pide un `GET /me` nuevo en vez de reutilizar uno que ya estuviera en vuelo; el muro de MFA avisa y se queda si `/me` sigue exigiendo el alta [REQ-AUTH-003].

---

## 2026-12-28 · La exportación de otra persona responde 404 (#297)

- `GET /data-exports/{id}` responde `404` (antes `403`) a quien no la solicitó, para no revelar que el identificador existe. Cambio de contrato decidido por el usuario; `CA-CORE-229` actualizado. El `403` sigue para quien la pidió y ha perdido el permiso.

---

## 2026-12-28 · Los 404 por identificador quedan en el log (#258)

- `REQ-CORE-008` criterio 1 (`CA-CORE-300`): todo `404` de la API pedido con un identificador se apunta en el log con `request_id`, centro, usuario, ruta e identificador. Solo se escriben valores con forma de ULID. Sin cambios en la respuesta.

---

## 2026-12-28 · Cobertura de la purga de tokens de desbloqueo (#203)

- Se confirma que `PurgeUnlockTokens` sí se ejecuta con el centro fijado: la cola restaura `tenant_id` (ADR-033 §8). No había fallo; se añade el test que lo comprueba con la cola de base de datos y dos centros.

---

## 2026-12-28 · Acceso externo en desarrollo: el callback vuelve a la SPA (#141) [REQ-AUTH-002]

- En desarrollo, donde la SPA y la API usan puertos distintos, los `302` de los *callbacks* de Google, OIDC y SAML vuelven a la SPA (`AUTH_SPA_DEV_PORT`, solo `local`/`testing`). En producción y *staging* no cambia nada.
- E2E real nuevo del acceso con Google contra el proveedor simulado (`CA-E2ECI-63`).

---

## 2026-12-28 · Tests de la pantalla de administración de MFA (#120)

- Tests de componente de `AdminMfaView`, `MfaRoleRequirementArea`, `MfaResetArea` y `MfaUserPicker` (`CA-AUTH-176`, `REQ-AUTH-003`). Sin cambios de comportamiento.

---

## 2026-12-28 · La pantalla de MFA dice que falta el permiso (#1147)

- En `/administracion/mfa`, un 403 al cargar los roles muestra «No tienes permiso para esta acción» en vez de un error inesperado (`CA-AUTH-176`, `REQ-AUTH-003`). Con E2E real.

---

## 2026-12-28 · Vetos de borrado también con el módulo desactivado (#1143)

- Los vetos que otros módulos registran en `acad` (estructura, períodos lectivos y escalas) se ejecutan siempre, esté o no utilizable su módulo en el centro (decisión del usuario; amplía #597). Excepción a `RN-CURSO-60`, que sigue rigiendo los registros de `curso` y los vetos de matrícula de `alum`.
- Se elimina la marca `RetainedDataDeletionVeto`.

---

## 2026-12-28 · CI: límite de tiempo y diagnóstico para los shards de Pest (#1141)

`chore` [CI]. El job `pest` se corta a los 30 minutos y, si falla o se corta, muestra las consultas activas, las esperas de bloqueo y las consultas de más de 30 s. La causa del cuelgue sigue sin identificar.

---

## 2026-12-28 · La purga de tokens de desbloqueo ya no se salta filas (#1108)

- `PurgeUnlockTokens` recorre los bloqueos con `eachById()`; con `each()` y más de 1000 tokens vencidos en un centro dejaba parte para la siguiente pasada.

---

## 2026-12-28 · Vínculo federado pendiente y desafíos abandonados (#1106)

- Una fusión o emparejamiento pendiente del segundo factor solo se aplica a la cuenta para la que se inició. Antes podía acabar en la de otra persona que entrara después en el mismo navegador.
- Abrir un desafío nuevo cierra el abandonado de la misma sesión; antes respondía con un error 500.

---

## 2026-12-28 · Último acceso con Google o SSO (#1095)

- `user_identities.last_login_at` se anota al crear la sesión federada, también tras el segundo factor. Antes la API devolvía siempre `null`.

---

## 2026-12-28 · Boletines: emisión y descarga endurecidas (#1061, `REQ-CALIF-002`)

- La descarga de boletines tiene un cupo de 300 por hora, por centro y usuario (`429` con `Retry-After`).
- El comando de emisiones huérfanas ya no anula una emisión que espera turno en la cola, y cierra con su resultado la que no tiene boletines pendientes.
- Si falla el encolado, la emisión queda `fallida` en el acto y el grupo puede volver a emitir.
- Un logotipo que agota el tiempo del servicio de PDF se quita en el último intento; un logotipo WebP grande se reduce a 1.000 px.

---

## 2026-12-28 · 1.18-e2b: revisión y publicación del informe de desarrollo de Infantil (`REQ-INF-002`)

- Pantallas (es, en, de, fr): bandeja **Por validar** y **Por publicar**, validar, devolver con motivo, publicar, rectificar y versiones; la lista marca los informes devueltos y quien no puede validar ve el motivo.
- API: `returned` en la lista y `validation_excluded` en el detalle, solo para el personal. El `403` de autovalidación dice ahora «redactado, enviado o editado».
- E2E de navegador contra la API real `CA-INF-162` a `-167` (suite `inf-browser`, de 16 a 22).
- Sin cambios de permisos ni de base de datos.

---

## 2026-12-28 · 1.18-e2a: indicadores e informes de desarrollo en borrador de Infantil (`REQ-INF-002`)

- Pantallas **Indicadores de Infantil 0-3** e **Informes de Infantil 0-3** (es, en, de, fr): indicadores por tramo y área, lista con filtros, alta, redacción, guardado, envío a validación y eliminación de borradores. Quien puede validar es avisado antes de editar o enviar. Ninguna lectura auditada se lanza sola.
- E2E de navegador contra la API real `CA-INF-157` a `-161` (suite `inf-browser`, de 11 a 16).
- Solo SPA: sin cambios de API, permisos ni base de datos.

---

## 2026-12-28 · 1.18-e1b: agenda del día, parte y adaptación de Infantil (`REQ-INF-003`, `REQ-INF-004`)

- Pantallas **Agenda de Infantil 0-3** (día del grupo, rejilla por alumno, registro masivo, publicación, parte e histórico) y **Adaptación en Infantil 0-3** (planes, calendario, evolución y publicación), en es, en, de y fr. Ninguna lectura auditada se lanza sola.
- Rejilla `DailyLogGrid.vue` añadida a la lista cerrada de rejillas de edición (`RN-CORE-53`).
- E2E de navegador contra la API real `CA-INF-144` a `-150` (suite `inf-browser`, de 4 a 11).
- Solo SPA: sin cambios de API, permisos ni base de datos.

---

## 2026-12-28 · 1.18-e1a: pantallas del ciclo y ratio de Infantil (`REQ-INF-001`)

- Pantalla **Ciclo de Infantil 0-3** (es, en, de, fr): etapas de primer ciclo y escala de informes, tramo de cada grupo, máximo por tramo, estado de ratio, excepciones, registro diario y autorización administrativa, según los permisos y con el curso cerrado en solo lectura.
- El alta de matrícula de `alum` ya muestra bajo «Grupo» el motivo del rechazo por ratio: queda cubierto por E2E.
- E2E de navegador contra la API real `CA-INF-140` a `-143` (suite `inf-browser`).
- Solo SPA: sin cambios de API, permisos ni base de datos.

---

## 2026-12-28 · 1.18-d: plan de adaptación de Infantil (`REQ-INF-004`)

- Plan de adaptación por API: calendario de entradas y salidas previstas, notas, evolución diaria, publicación, baja, listado y detalle, y lectura de la familia (solo publicado, vínculo activo sin restricción de `salud`).
- Lecturas auditadas y con el cupo del parte; permisos `adaptacion_infantil.*` con ámbito; vetos de anulación de matrícula, borrado de grupo y cambio de tramo.
- Demostración: bloque `adaptacion_infantil` de `REQ-SEED` en el centro concertado. E2E real `CA-INF-124` a `-133`.
- Sin pantallas todavía (`1.18-e1`, `1.22`). Despliegue: migraciones, `platform:sync-registry` e `inf:grant-permissions`.

---

## 2026-12-28 · 1.18-c: informe de desarrollo de Infantil (`REQ-INF-002`)

- Por API: indicadores por área y tramo, escala cualitativa del ciclo, informe con valoraciones, observaciones y comentario, envío, validación (nunca por quien lo redactó o envió), devolución (también de validado sin publicar), publicación y rectificación; el publicado es inmutable.
- La familia solo ve el publicado vigente. Lecturas auditadas y con cupo; permisos `informe_desarrollo.*` con ámbito; vetos sobre matrícula, período, escala, estructura y tramo.
- Demostración: bloque `informes_infantil` de `REQ-SEED` en el centro concertado. E2E real `CA-INF-113` a `-123`.
- Sin pantallas (`1.18-e2`), PDF ni firma (`1.18-g`). Despliegue: migraciones, `platform:sync-registry` e `inf:grant-permissions`.

- Correcciones de revisión: no valida quien escribió contenido del informe (#1149, pendiente de confirmación), test de curso cerrado (#1150) y documentación (#1148).

---

## 2026-12-28 · 1.18-b: parte diario de Infantil (`REQ-INF-003`)

- Parte diario por API: día del grupo, anotaciones (comida, descanso, higiene, hito, reposición), registro masivo, publicación, detalle e histórico, y lectura de la familia (solo publicado, vínculo activo sin restricción de `salud`).
- Lecturas auditadas y con cupo; permisos `agenda_infantil.*` con ámbito; vetos de anulación de matrícula, borrado de grupo y cambio de tramo.
- Demostración: bloque `agenda_infantil` de `REQ-SEED` en el centro concertado. E2E real `CA-INF-096` a `-099` y `-104` a `-109`.
- Sin pantallas todavía (`1.18-e1`, `1.22`). Despliegue: migraciones, `platform:sync-registry` e `inf:grant-permissions`.

---

## 2026-12-28 · Revisión de vigencia de 1.18-b aprobada (parte diario de Infantil)

- Aprobada por el usuario (`REQ-INF/funcional.md §13.3`, `OPEN-INF-36` = A): valores del parte fijados y precisiones de `datos.md` y `api.md §2`. Solo documentación.

---

## 2026-12-25 · La descarga de exportaciones queda auditada (#295)

- `GET /data-exports/{id}` registra una lectura (`event = 'read'`) cada vez que entrega el enlace de descarga. Antes solo se auditaba la solicitud. Sin migración.

---

## 2026-12-25 · OpenAPI del reintento de trabajo fallido (#233)

- La respuesta `200` del reintento describe los campos de `jobs`, con el mismo esquema que la ficha de salud (`PlatformTenantHealthJobs`). Solo documentación.

---

## 2026-12-25 · Reautenticación duplicada en el reintento de trabajos fallidos (#232)

- `TenantHealthController::retry()` ya no repite la comprobación que hace el middleware de la ruta. Sin cambio de comportamiento; un test nuevo exige el 403.

---

## 2026-12-25 · Un centro eliminado ya no cambia de nombre ni de slug (#202)

- `PATCH /tenants/{id}` y `POST /tenants/{id}/slug` sobre un centro `eliminado` responden 422 `bo.tenant.deleted_is_immutable`.

---

## 2026-12-25 · Comentario y datos de REQ-BO (#178)

- Corregido el recuento de tareas programadas en `routes/console.php` y las columnas de `platform_admin_mfa_factors` en `REQ-BO/datos.md`. Sin cambio de comportamiento.

---

## 2026-12-25 · La auditoría ya no anota el «último uso» en cada acceso (#142)

- `user_identities.last_login_at` y `user_mfa_factors.last_used_at`/`last_used_step` no generan filas `updated` ni figuran en `changes`, como ya decía `datos.md` de `REQ-AUTH`. El acceso sigue constando como `login` (`ADR-101`).

---

## 2026-12-25 · El informe de importación de usuarios queda auditado (#1100)

- El detalle de una importación registra una lectura cada vez que entrega `report_url`. El listado, las respuestas de `POST` y el estado `ejecutando` ya no traen el enlace.

---

## 2026-12-25 · Ficha de un centro eliminado en el backoffice (#1098)

- La ficha ya no ofrece editar el centro ni cambiar su identificador cuando está eliminado; la API ya lo rechazaba.

---

## 2026-12-24 · Cabeceras de seguridad básicas (#704, parcial)

- La API y el nginx de la SPA envían `X-Content-Type-Options`, `X-Frame-Options` y `Referrer-Policy` (la SPA, además, `Permissions-Policy`) en toda respuesta (`RSEC-OWASP-005`, `CLAUDE.md §8`). Quedan pendientes la CSP (#677) y HSTS, que espera al certificado de producción.

---

## 2026-12-24 · Índices del backoffice (#230, #231)

- Índice de `tenant_lifecycle_events (occurred_at)` para `GET /metrics/platform` y de expresión en `failed_jobs` por centro para la salud y los trabajos fallidos (`REQ-BO-004`, `REQ-BO-006`). Migración aditiva y `CONCURRENTLY`.
- #1085: la salud y los trabajos fallidos de cualquier centro ya no fallan por un trabajo serializado con propiedades privadas.

---

## 2026-12-24 · Issues de severidad baja (#1047, #1064, #1068, #1071, #1075, #1076)

- **#1075:** con una sesión abierta, un centro inexistente o no activo ya responde 404 o 503 en vez de 500 (`ResolveTenant` corre antes que la sesión).
- **#1068:** los cursos memorizados por `CalifScopeService` y `AttendanceScopeService` van por centro (`INV-001`).
- **#1047:** el tope de descriptores se comprueba antes de validar cada elemento, y los errores `unknown_field` de `calif` se acotan en número y longitud (`REQ-CALIF-001`).
- **#1071:** la URL de la norma de una plantilla de competencias tiene que ser `https`.
- **#1064, #1076:** dos E2E intermitentes (cambio de idioma y 429 en el acceso de apoyo).

---

## 2026-12-24 · Las purgas detectan un borrado de objeto fallido (#912)

- `PrivateObjectStore::delete()` lanza si el almacén no borra; las purgas de exportaciones e importaciones conservan la fila para reintentarlo y el trabajo queda en `failed_jobs` (`RN-CORE-21`, `ADR-076`).

---

## 2026-12-24 · Asignar el primer grupo desde la ficha (#621)

- La ficha del alumno ofrece «Asignar grupo» a una matrícula activa sin grupo (`REQ-ALUM-003`, `RN-ALUM-28`).

---

## 2026-12-24 · `fix(landing)`: el despliegue comprueba las redirecciones de dominio (#583)

- `scripts/deploy.sh` exige, tras publicar, que `www` y los dominios secundarios respondan 301 hacia `https://adagiox.com` (`DEPLOY_REDIRECT_URLS`). Las cabeceras ya se comprobaban.
- Probado contra un servidor local, sin Cloudflare; la primera ejecución real será el próximo despliegue desde `main`.

---

## 2026-12-24 · `fix(infra)`: el worker ya no recibe las credenciales del propietario (#457)

- Rol nuevo `plataforma_purge` (`ADR-100`) con `SELECT` y `DELETE` solo sobre `login_attempts`; las purgas SAML usan el rol de la aplicación.
- **Requiere un paso manual al actualizar** (`SYSADMIN.md`): `TENANCY_PURGE_PASSWORD`, reaplicar `01-tenancy.sql.tpl` y `DB_PURGE_*` en el fichero del `worker`, antes de migrar.
- Reaplicar `01-tenancy.sql.tpl` sobre una base migrada ya no devuelve `UPDATE` ni `DELETE` a las tablas de solo anexar (#1090).
- Correcciones de la revisión de la tarde: descartar una importación ya no pierde la fila si el almacén no borra el fichero; los barridos de huérfanos siguen con el resto y fallan al final; las cabeceras de seguridad cubren también las respuestas que corta el framework.

---

## 2026-12-24 · La caducidad de autorizaciones dobles consta como `system` (#191)

- `ExpireDualAuthorizations` registraba `actor_type = console`, como si la hubiera ejecutado un operador. Ahora declara `system`. Las entradas anteriores no se cambian (`admin_action_logs` es de solo anexar).

---

## 2026-12-24 · La invitación no se envía si el alta se revierte (#189)

- Administrador de plataforma: el token se guarda por una conexión distinta de la de la cola, así que un alta revertida dejaba el correo encolado. `SendPlatformAdminInvitationEmail` se despacha ahora tras el `COMMIT`.
- Alta de centro y de usuario: con la cola `database` ya era atómico; `SendInvitationEmail` pide `afterCommit()` solo con otros *drivers*.

---

## 2026-12-24 · `docs`: puesta al día de la documentación

- `PRIVACY.md` (0.3.14) y `SECURITY.md` (0.3.21): calificaciones, competencias y boletines de menores.
- `SYSADMIN.md` (0.9.10): purga y medición de la demo. `README.md` (2.6.59): estado y tabla de versiones.
- `PLAN-IMPLEMENTACION.md` (2.3.35): marcas de los pasos ya mezclados.

---

## 2026-12-24 · Calificaciones: valoración por competencias en pantalla (1.16-e2)

- Web: rejilla de valoración por competencias de cada evaluación de grupo: guardado explícito de lo cambiado, «poner un valor a quien falta», solo lectura fuera de la tutoría, teclado y 320 px, en es, en, de y fr [REQ-CALIF-001].
- E2E real: R1 a R7 en `alum-competencias-pantalla-real.spec.ts` [REQ-CALIF-001].

---

## 2026-12-24 · Imagen de la API sin cabeceras del núcleo (0.10g-f, alcance reducido)

- La imagen de producción de la API purga `linux-libc-dev` y con él `g++`, `libstdc++-dev` y `libc6-dev` (CVE-2026-143060, #906) [ADR-090, RSEC-PENT-004]. La construcción falla si reaparece o si falta una extensión de PHP.
- No es E6 completa: quedan otros paquetes `-dev` en la imagen.
- Siguen sin arreglo de Debian `libxml2` (CVE-2026-6653, #904 y #907) y `gosu` en `postgres:18` (CVE-2025-68121, #908; la imagen oficial no se ha reconstruido).

---

## 2026-12-24 · Imagen de la API en Debian trixie (0.10g-e)

- La imagen de la API pasa a `frankenphp:1-php8.4-trixie` y las etapas de construcción de la web y del backoffice a `node:26-trixie-slim`, fijadas por digest [ADR-090, RSEC-PENT-004]. La construcción falla si la base no es Debian 13.
- Desaparecen las críticas sin arreglo de `zlib1g` (CVE-2023-45853, #905) y `libsqlite3-0` (CVE-2025-7458, #903).
- Comprobado: extensiones de PHP (salvo `redis`, que solo se compila en CI) y salida de `intl` (fechas, números y ordenación en es, en, de y fr) idéntica a la de la imagen anterior. Pendiente en el VPS: despliegue en ventana y reversión a la imagen anterior.

---

## 2026-12-24 · `docs`: README de módulos de la API

- `apps/api/app/Modules/README.md` enumera los once módulos (decía cinco).

---

## 2026-12-24 · Ámbitos, API de plataforma y reglas de flags (#911, #933, #940, #1029)

- Un ámbito que el permiso no declara ya no concede, aunque el recurso tenga resolutor (#911, INV-002).
- `GET /platform/v1/tenants`: valor inválido en un filtro conocido es `422`, 25 por página (máximo 100), `provisioning` filtra en curso y fallido; OpenAPI sin envoltorio `data` donde no lo hay (#933). `autonomous_community` sigue sin implementar (#1030).
- El veto de ratio de infantil falla en cerrado si no encuentra curso o grupo (#940; el índice redundante que describía ya no existía).
- Las reglas de flags solo admiten la columna de su eje y las fechas anteriores a 1970 son `422` (#1029).

---

## 2026-12-24 · Planificador desplegable, idempotencia por usuario y barrido de fotografías de alumno

- **#453**: nuevo servicio `scheduler` (`schedule:work`) en `compose.yaml` e `infra/quadlet/scheduler.container`; `install.sh` indica cómo arrancarlo. Sin probar en servidor. Al arrancarlo por primera vez se ejecutan las purgas programadas sobre los datos acumulados.
- **#558**: la `Idempotency-Key` se acota siempre por usuario; otro usuario del centro no recibe la respuesta guardada (`INV-008`, `ADR-038 §8`).
- **#606**: `alum:purge-orphan-photos` (diario) borra los objetos de fotografías de alumno sin fila viva con más de 7 días (`alum.photo.orphan_grace_days`).

---

## 2026-12-24 · Recogida sin tutor vinculado

- **#879** (`ADR-099`): sin ningún tutor con vínculo activo, las autorizaciones de tercero se conservan pero no valen en la puerta (`ineffective_reason = sin_tutor`). Sustituye la decisión del 2026-12-15.

---

## 2026-12-24 · Test intermitente CA-CURSO-064

- **#1065**: el test ya no depende del orden en que la base devuelve los roles.

---

## 2026-12-24 · Boletines: emisión, documento y descarga (1.17-a, REQ-CALIF-002)

- API de ajustes, emisiones y boletines: `POST /report-card-runs` (`202`, cola `calif-pdf`, un trabajo por boletín), listado, detalle y descarga auditada con URL firmada. Permisos `boletin.leer` y `boletin.crear`; la familia solo ve lo publicado y emitido después del último cierre (`OPEN-CALIF-34`).
- Documento PDF/A en es-ES, en, de y fr: logotipo (SVG, PNG o WebP convertido; si el motor lo rechaza, el boletín sale sin él), centro, alumno, curso, grupo, evaluación, calificaciones, tutores, pie del centro y aviso de documento no oficial (pendiente de validación jurídica, `OPEN-CALIF-33`).
- Comandos programados `calif:cancel-stale-report-card-runs` y `calif:purge-orphan-report-cards` (sin planificador todavía, #453).
- Conformidad de la plantilla real (`CA-CALIF-062`), `medir.py --plantilla` (`CA-CALIF-063`) y E2E real (`CA-CALIF-064`), con el servicio `pdf` en el grupo `alum` del CI.

---

## 2026-12-24 · Calificaciones: catálogo de competencias en pantalla (1.16-e1)

- Web: bloque «Competencias» en «Configuración de evaluación» y pantalla del catálogo de cada etapa: escala cualitativa opcional, importación de plantilla con su resultado, competencias y descriptores, solo lectura sin permiso o con el curso cerrado, teclado y 320 px, en es, en, de y fr [REQ-CALIF-001].
- E2E real: K1 a K6 en `alum-competencias-pantalla-real.spec.ts` [REQ-CALIF-001].

---

## 2026-12-24 · Calificaciones: rejilla de calificación en pantalla (1.16-d2)

- Web: rejilla `/evaluacion/grupos/:id`, enlazada desde «Evaluaciones»: una asignatura cada vez, escala numérica o cualitativa, comentario con aviso de privacidad, guardado explícito en lotes de 100, errores por alumno, confirmación al salir con cambios, elementos ponderados con propuesta y uso por teclado y a 320 px, en es, en, de y fr [REQ-CALIF-001].
- `GradingGrid.vue` entra en la lista cerrada de rejillas de edición de `RN-CORE-53` (`OPEN-CALIF-50`) [REQ-CALIF-001].
- E2E real: E2 a E7 y E10 en `alum-calificaciones-pantalla-real.spec.ts` [REQ-CALIF-001].
- Web: historial académico `/evaluacion/alumnos/:id`, de solo lectura, con enlace «Historial académico» en la ficha del alumno; exige `evaluacion.leer` (`OPEN-CALIF-52`), así que las familias no entran [REQ-CALIF-001].
- E2E real: E9 (ficha → historial con nombres; tutor legal sin acceso) [REQ-CALIF-001].

---

## 2026-12-24 · Calificaciones: valoración por competencias, API (1.16-c2)

- El tutor del grupo valora las competencias de cada alumno en cada evaluación (`GET`/`PUT …/competency-results`); las familias las ven solo publicadas y el historial lista también las evaluaciones que solo tienen competencias [REQ-CALIF-001].
- Al cerrar se avisa de las valoraciones que faltan (evaluación final o ya empezada) y se puede confirmar; con valoraciones no se borran competencias ni catálogo, no se cambia la escala ni se anula la matrícula [REQ-CALIF-001].
- Permisos nuevos `evaluacion_competencias.*`: tras desplegar, `platform:sync-registry` y `calif:grant-permissions`.
- Web: el diálogo de cierre reconoce las competencias pendientes y el de publicación las menciona. La rejilla en pantalla llega en 1.16-e2.

---

## 2026-12-24 · `REQ-CALIF`: catálogo de competencias (`1.16-c1`, T1 y T2)

- Tres tablas (`competency_catalogs`, `competencies`, `competency_descriptors`) con RLS, auditoría y vetos de borrado en `acad` (`REQ-CALIF-001`).
- API del catálogo por curso y etapa, con escala cualitativa, e importación de una plantilla que **solo añade**: lo que el centro editó, creó o borró se respeta. Sin pantallas (`1.16-d`).
- **Todavía no hay ninguna plantilla publicada**: los textos del BOE son de T3.
- Revisiones de seguridad y base de datos en Claude (Codex no disponible): issues #1044, #1045 y #1046 corregidos; #1047 (Bajo) queda abierto.

---

## 2026-12-24 · `REQ-CALIF`: plantillas de competencias del BOE (`1.16-c1` T3)

- Primaria (RD 157/2022), ESO (RD 217/2022) y Bachillerato (RD 243/2022): 8 competencias y 34, 34 y 38 descriptores, importables y adaptables por el centro (`REQ-CALIF-001`).
- Español comparado literal con el XML de datos abiertos del BOE. **Inglés, alemán y francés son traducciones propias, no oficiales**, sin cotejar con la versión oficial europea.

---

## 2026-12-24 · 1.15b-d: purga de la demo, medición con volumen y siembra de cierre e Infantil [REQ-SEED-006]

- `demo:measure`: tiempos y planes sobre el centro generado más grande. Con 1.196 alumnos todo queda por debajo de 200 ms (p95).
- El generador pasa a la versión 2: evaluaciones abiertas, cerradas y publicadas (`1.16-b`); autorización del 0-3 y una excepción de ratio anulada (`1.18-a2`).
- `demo:purge`, con `infra/tools/demo-purge.sh`: retira un centro generado sin tocar los demás.

---

## 2026-12-24 · REQ-SEED 1.15b-c: datos operativos de demostración

- `demo:seed` genera además pases de lista del primer trimestre con faltas, retrasos, justificaciones y alertas; notas de la primera evaluación en evaluaciones de grupo abiertas; y salidas de puerta (donde está contratado `prl`) [REQ-SEED-004].
- Se rechaza, antes de escribir, un curso de referencia cuyo primer trimestre no haya terminado; el curso por defecto es el último que lo cumple.
- Los bloques nuevos se pueden añadir a una ejecución existente con `demo:seed --run=<id> --blocks=…`.
- E2E real `test:e2e:real:demo`: resumen de asistencia y rejilla de notas por ámbito de docente, y salidas de puerta.

---

## 2026-12-24 · REQ-SEED 1.15b-b: centro completo de demostración

- `demo:seed` genera ahora la estructura académica (etapas, cursos, grupos, materias, espacios, docencia, horarios, períodos y escalas), Infantil 0-3 con ratios ficticias (`demo-concertado`), alumnado y matrículas, y familias (unidades, tutores, restricción judicial, consentimientos de imagen, autorizados de recogida y textos legales de demostración) [REQ-SEED-001] [REQ-SEED-004] [REQ-SEED-006].
- `demo-concertado` imparte Infantil 0-3 privado y 3-6, primaria y ESO concertados.
- E2E real `test:e2e:real:demo`: docente y sus grupos, tutor revocado, consentimientos y grupo 0-3 lleno.

---

## 2026-12-23 · `docs`: vigencia de los documentos raíz

- `README.md` (2.6.58) y `ARCHITECTURE.md` (2.5.15): entregas mezcladas, once módulos, `apps/backoffice` y estado del documento.
- `memory.md`: reducido a estado vigente; la versión anterior, íntegra, en `docs/proceso/memoria-archivo.md`.

---

## 2026-12-23 · `develop` en verde: tests esperados del E2E real del backoffice

- `e2e-real-esperados.json` pasa de 26 a 30: #1022 añadió cuatro tests y no subió el número, y `ci-web.yml` fallaba en `develop` (REQ-BO-007).
- Auditoría: restaurar un registro ya no añade una fila «updated» espuria (#1042, INV-003); era el fallo intermitente de `AuditObserverTest`.

---

## 2026-12-23 · Aviso a la familia por faltas sin justificar

- Al alcanzarse el umbral de faltas sin justificar, los tutores legales con vínculo activo reciben un aviso en la aplicación y por correo, en su idioma, con el nombre de pila y el recuento (`REQ-ACAD-003` punto 3, `RN-ACAD-197`). El correo se puede desactivar; el aviso en la aplicación, no.
- Sin migraciones. Sin variables ni colas nuevas (usa `notify`).
- Operación: tras desplegar hay que reiniciar `worker`; antes de revertir, dejar vaciarse la cola `notify`.

---

## 2026-12-23 · Calificaciones: configuración y evaluaciones de grupo en pantalla (1.16-d1)

- API: campos de solo lectura para las pantallas del personal (nombres de evaluación y grupo, `can_approve`, `readable`, `writable`, `enrollment_active` y nombres en el historial), sin migración ni permisos nuevos [REQ-CALIF-001].
- Web: módulo `calif` con «Configuración de evaluación» (períodos, escalas por etapa, apertura y publicación en bloque) y «Evaluaciones» (cerrar con confirmación de ausencias, reabrir con motivo, publicar y registro), en es, en, de y fr [REQ-CALIF-001].
- E2E real nuevo `alum-calificaciones-pantalla-real.spec.ts` y cuenta docente y tutor en el preparador.
- La rejilla de calificación, el historial del alumno y su enlace en la ficha llegan en 1.16-d2.

---

## 2026-12-23 · Especificaciones de los próximos pasos (`1.15b`, `1.19a`, `P`, `1.17-a`)

- **`REQ-SEED` (`1.15b`)**: revisión de vigencia; pasa a cuatro entregas.
- **`REQ-COM` (`1.19a-1` y `-2`)**: revisión de vigencia.
- **Servicio de PDF (paso `P`)**: especificación nueva (`REQ-CORE/servicio-pdf.md`).
- **Boletines (`1.17-a`)**: revisión de vigencia (`REQ-CALIF/boletines-1.17.md`).

- **Aprobadas por el usuario el 2026-12-23** las cuatro especificaciones, con todas las recomendaciones. `REQ-SEED-005` (`REQUISITOS` 3.2.47) y `CLAUDE.md §11` (2.29.1) cambian la convención de documentos de identidad ficticios.

---

## 2026-12-23 · Detalle de `1.16-c` aprobado (competencias LOMLOE)

- `docs/modulos/REQ-CALIF/competencias-1.16-c.md` (**APROBADO** el 2026-12-23, sin código): catálogo por curso y etapa, plantilla importable extraída del BOE (precisión de `OPEN-CALIF-12` = A), evaluación por matrícula y competencia, partición en `1.16-c1` y `-c2`, y preguntas `OPEN-CALIF-36` a `-45`.
- Estructura de las plantillas comprobada en el BOE (34, 34 y 38 descriptores); los textos aún no se han extraído ni comparado.

---

## 2026-12-23 · Servicio de PDF, tramo 3: plantillas base y conformidad (paso `P`, `REQ-CALIF-002`)

- Hoja y *layout* base de PDF en `apps/api/resources/views/pdf/` (A4, Noto Sans, paginación traducida en es, en, de y fr con `lang/*/pdf.php`).
- El job `Conformidad del servicio de PDF` valida además una plantilla de referencia en los cuatro idiomas: texto extraíble y fuentes incrustadas (`poppler-utils`) y PDF/UA-1 y PDF/A-3a con veraPDF 1.30.4 (imagen fijada por digest, solo en el CI, vigilada por Renovate).
- Test de arquitectura: las plantillas de PDF no admiten `{!!`, `<script`, `http:`, `https:` ni `file:`, tampoco PHP sin escapar, e incluyen solo vistas `pdf.*` (#1021).
- Documentación del servicio actualizada (`SYSADMIN.md`, `RUNBOOK.md`, `ARCHITECTURE.md`).

---

## 2026-12-23 · `feat(pdf)`: contrato `PdfRenderer` y conformidad, tramo 2 (paso `P`)

- `App\Support\Pdf`: interfaz `PdfRenderer`, adaptador `HttpPdfRenderer` (sin reintentos ni contenido en registros), doble `FakePdfRenderer` con las mismas reglas de recursos que el servicio y `config/pdf.php`.
- `composer test:pdf-conformance` (job `pdf-conformance`): los mismos casos contra el doble y el servicio real.
- `pdf-pila-real` (`npm run test:e2e:real:pdf`, grupo `resto`): trabajo de prueba en el `worker`, Garage, registros y red. Ningún endpoint, cola ni pantalla nuevos.

---

## 2026-12-23 · `feat(pdf)`: servicio de renderizado PDF, tramo 1 (paso `P`)

- Imagen `plataforma-pdf` (WeasyPrint 70.0 y Gunicorn 27.0.1, Noto Sans, sin Ghostscript) con envoltorio HTTP `POST /render` y `GET /healthz`; recursos solo declarados en la petición.
- Red interna `plataforma-pdf` (solo `worker` y `pdf`), servicio en `compose.yaml` y unidades Quadlet; construcción, pruebas, Trivy y Renovate en el CI.
- Medición de `§6` cumplida (1.200 documentos en 3,6 min, pico 181 MiB). Todavía no lo llama nadie: el adaptador llega en T2.

---

## 2026-12-23 · Lote F de issues pequeños (#269, #486, #254, #277, #675, #757, #854)

- Una exportación con un `kind` sin generador se rechaza antes de crear la fila, en vez de quedar `pendiente` (#269).
- `REQ-AUTH/api.md §C.1.1`: el `403 mfa-enrollment-required` no lleva miembros de extensión (#486).
- El *favicon* del centro solo se aplica si su URL es `http:` o `https:` (#254); el enlace de descarga de exportaciones lleva `noreferrer` (#277).
- La ilustración de acceso pasa a `src/modules/auth/assets` y se publica con hash en el nombre (#675).
- «Asignar profesorado» anuncia la carga (`aria-busy`) y queda deshabilitado si las asignaturas no cargan (#757).
- E2E `acad-structure`: espera a los cursos antes de abrir el desplegable (#854).
- Backoffice (tras `1.6f-b`): el fallo de ejecución de una doble autorización guarda y devuelve el código `execution_failed`, nunca el mensaje de la excepción (#953); el desafío MFA y el paso TOTP se consumen con `UPDATE` condicional (#954); el intento de contraseña se cuenta antes de verificarla (#961).

---

## 2026-12-23 · `fix`: lote de issues (#319, #333, #753; cerrados sin cambios #348 y #785)

- La exportación de auditoría admite `actor_type` y `module` escalares con comas, como el listado (#319).
- «Mis sesiones»: con dos revocaciones seguidas, el botón de la primera no se reactiva antes de tiempo (#333).
- Los guiones de E2E `prl`, `alum` e `inf` usan la purga compartida con sus salvaguardas (#753).
- #348 y #785 ya estaban resueltos (`RN-PERM-47`, `CA-CORE-015`); se comprobaron sus tests y se cerraron.

---

## 2026-12-23 · `fix`: lote de issues (#950, #960, #817, #305, #304, #945, #758, #818)

- El acceso espera a la cookie CSRF antes de enviar: se acaba el `419` al pulsar «Entrar» muy pronto (#817).
- Un `403` de `GET /me` ya no encadena recargas de `/me` (#305); perder la sesión al reintentar o desde un muro lleva a `/entrar` sin pasar por «Sin acceso» (#304).
- Al agotar el límite de exportaciones, la pantalla muestra el motivo y la espera que envía la API (#945).
- `infra/garage/init.sh` ya no vuelve a aplicar un *layout* existente, causa del fallo intermitente «Invalid new layout version» (#758, #818).
- El E2E del backoffice `CA-BOUI-007` deja de ser intermitente (#950, #960).

---

## 2026-12-23 · `fix`: lote de issues pequeños (#935, #914, #592, #919, #913, #852, #782, #581)

- Una respuesta `5xx` ya no se guarda como resultado idempotente: la clave se libera y el reintento se ejecuta (#935).
- Las tablas de tenant se crean en una transacción: si un paso falla, no quedan a medias (#914).
- La subida de una imagen de marca responde `503` si el almacenamiento no la guarda, en vez de `200` (#592).
- `migrate:fresh` funciona sobre una base ya migrada (#852).
- Los avisos de borrado vetado de `acad` nombran matrículas, evaluaciones de grupo y calificaciones en los cuatro idiomas (#913).
- Test de la guarda `endpoint_no_seguro` de OIDC (#919), `timeout-minutes` en el agregador del E2E real (#782) y WCAG 2.2 en los requisitos (#581).

---

## 2026-12-23 · Backoffice: errores sin mensaje de excepción, sesiones al retirar roles, huella y filtro «hasta» (#968, #984, #1010, #1011)

- Los trabajos en cola guardan en `admin_action_logs.context` un código estable y la clase de la excepción; el mensaje de las filas antiguas se devuelve como `redacted` (#968).
- Retirar un rol a un administrador de plataforma cierra sus sesiones; cada sesión revocada (roles, suspensión, borrado, restablecimiento de MFA) deja `sesion.cerrada` (#984).
- Antes de ejecutar una doble autorización se recalcula la huella de sus parámetros (`RN-BO-20`, #1011).
- Un «hasta» con fecha sin hora incluye el día entero en el registro de acciones, los trabajos fallidos y las métricas; la SPA ya no añade `T23:59:59` (#1010).

---

## 2026-12-23 · Notas, plazas y permisos que no se pierden sin querer (#977, #978, #979, #980)

- Crear una asignación de escala bloquea la asignatura para que no se borre a la vez.
- Una clave mal escrita al guardar notas es un `422` y no borra la nota.
- No se puede borrar un alumno con una baja de matrícula fechada a futuro.
- Los comandos `*:grant-permissions` no reponen concesiones que el centro revocó.

---

## 2026-12-23 · La aprobación de una eliminación dice qué centro es y caduca si el centro se rescata (#974)

- El detalle de la solicitud muestra el nombre y el identificador web del centro.
- La solicitud queda atada a la baja que la motivó: tras un rescate y otra baja, aprobarla falla.

---

## 2026-12-23 · Notas sin carreras con anulaciones y cambios del backoffice atómicos con su auditoría (#973, #975, #976, #987)

- Guardar notas bloquea el grupo y las matrículas: anular la matrícula o retirar la asignatura a la vez espera y queda vetado.
- Editar un administrador y dar de alta o baja una IP permitida, también por consola, se deshacen si falla el registro de auditoría.

---

## 2026-12-23 · La doble autorización exige dos cuentas que no controle la misma persona (#971)

- Quien crea una cuenta de plataforma o restablece su segundo factor no puede aprobar sus solicitudes, ni al revés, tampoco a través de cadenas (`RN-BO-112`).
- Una cuenta dada de alta por otro administrador espera 72 horas antes de aprobar (`BO_DUAL_AUTH_NEW_APPROVER_WAIT_HOURS`, `RN-BO-113`).

---

## 2026-12-23 · Backoffice: suspender o restablecer el MFA expulsa al momento, y se puede actuar sobre otro superadministrador (#969, #970, #972)

- Cerrar una sesión de plataforma destruye también la sesión HTTP; un administrador suspendido recibe `401` en su siguiente petición y no puede completar el segundo factor.
- La guarda del último superadministrador ya no falla con `500` (`FOR UPDATE` con `count`); guarda, cambio y auditoría de suspender y eliminar van en una transacción.
- El acceso previo al alta del factor queda registrado y auditado, y la sesión cambia de identificador al confirmarlo (#972).

---

## 2026-12-23 · `ci`: menos esperas en el CI y menos conflictos entre PR (#955, `ADR-098`)

- Changelog, memoria y métricas van en ficheros por PR en `docs/pendiente/`; `infra/tools/consolidar-pendientes.sh` los consolida al cerrar fase.
- Los PR solo de documentación o `.claude/` saltan Pest, web e imágenes.
- Un push nuevo cancela las ejecuciones antiguas de API, web, imágenes y dependencias del mismo PR.
- El E2E real construye la imagen de la API desde la caché de capas.

---

## 2026-12-23 · E2E real de los arreglos de #978 y #979 (#1006)

- La suite `alum` comprueba por HTTP real que una clave mal escrita en el `PUT` de notas es `422` y que un alumno con baja fechada a futuro no se puede borrar (`409`).

---

## 2026-12-23 · E2E reales de arreglos recientes (#969, #970, #972, #319, #333, #277)

- Backoffice: `bo-admin-revocation.spec.ts` cubre que suspender o restablecer el MFA de un administrador cierra su sesión viva, que un superadministrador puede suspender, degradar y eliminar a otro, y que la sesión del primer alta de MFA rota y es revocable (`REQ-BO-007`). La suite pasa de 22 a 26 pruebas.
- Web (suite `core`): exportación de auditoría con módulos y tipos de actor separados por comas (#319), dos cierres de sesión solapados (#333) y `rel` del enlace de descarga (#277).

---

## 2026-12-23 · `feat(backoffice)`: flags, administradores, lista blanca de IP y registro de acciones en la interfaz `1.6f-d` [REQ-BO-005] [REQ-BO-007]

- Catálogo de *flags*, editor de reglas con vista previa, interruptor de emergencia, flags de un centro y centro piloto (`/flags`, `/centros/:id/flags`; `CA-BOUI-040` a `-042`).
- Administradores de plataforma (`/administradores`), lista blanca de IP con aviso de autobloqueo (`/lista-blanca`) y registro de acciones por cursor y sin exportación (`/registro`; `CA-BOUI-043` a `-046`).
- API: `GET /admin-action-logs` filtra actor y centro por `public_id` (antes `500`); un filtro, correo repetido, CIDR o regla de *flag* inválidos responden `422` en vez de `500`.
- Las acciones del registro siguen mostrando quién actuó y sobre qué centro tras una baja (#1028).

---

## 2026-12-23 · `feat(backoffice)`: módulos de centro y operación masiva en la interfaz `1.6f-c` (tramo 1) [REQ-BO-002]

- Matriz de módulos de un centro (`/centros/:id/modulos`) con esenciales bloqueados e incoherencias señaladas; contratar y descontratar con vista previa obligatoria y arrastre desmarcado (`CA-BOUI-030` a `-032`).
- Selección de centros en el inventario y operación masiva (`/modulos/operacion-masiva`), que distingue el lote encolado de la solicitud de doble autorización (`CA-BOUI-033`).

## 2026-12-23 · `feat(backoffice)`: salud, trabajos fallidos y métricas en la interfaz `1.6f-c` (tramo 2) [REQ-BO-004] [REQ-BO-006]

- Ficha de salud del centro (`/centros/:id/salud`) que no pinta lo no medido, y trabajos fallidos con filtros y reintento reautenticado (`CA-BOUI-034`, `-035`).
- Métricas de plataforma y adopción por módulo (`/metricas`), con altas, bajas y eliminaciones por separado (`CA-BOUI-036`).
- Semilla de plataforma del E2E (solo desarrollo/test): modo `failed-job <slug>` para centros `e2e-bo-…`, en una cola sin worker que el `teardown` vacía.

---

## 2026-12-23 · `feat(backoffice)`: ciclo de vida de centros y doble autorización en la interfaz `1.6f-b` [REQ-BO-001] [REQ-BO-007]

- Ficha del centro (`/centros/:id`): edición, cambio de identificador, clonado, historiales y transiciones de estado según la capacidad (`CA-BOUI-020`, `-021`, `-025`, `-026`).
- Doble autorización (`/autorizaciones`): bandeja con filtros, detalle con el `payload` congelado completo, aprobar y rechazar (`CA-BOUI-022` a `-024`).
- Códigos de respaldo en el acceso y en la reautenticación (#931).
- Límite de 10 fallos por administrador en 15 minutos en el segundo factor (#952) y en `POST /auth/reauthenticate`.

---

## 2026-12-23 · 1.19a-2: preferencias de aviso, límites, remitente del centro y traza (API e interfaz)

- Preferencias por categoría y canal (`GET`/`PUT /me/notification-preferences`) y valores por defecto del centro, aplicados en el motor: usuario, centro y producto; la entrega desactivada queda `omitido` por `preferencia` (`REQ-CORE-007`).
- Ajustes de avisos del centro (`GET`/`PUT /notification-settings`): nombre visible del remitente y dirección de respuesta; sin ella, el correo pide no responder.
- Topes del envío masivo por centro: 2.000 destinatarios por envío y 20 envíos al día; se rechaza antes de crear o encolar nada.
- Traza de entregas (`GET /notification-deliveries`), con destino enmascarado y sin cuerpo.
- OpenAPI: rutas de avisos, incluidas las de la campana que faltaban por enlazar.
- Interfaz: campana de avisos en la cabecera (contador, sondeo cada minuto con la pestaña visible), `/avisos`, preferencias en `/cuenta/avisos`, ajustes del centro en `/administracion/avisos` y traza en `/administracion/avisos/entregas`. La traza filtra por fecha, estado, canal y destinatario; los filtros por tipo y origen de la API no tienen control en pantalla.

---

## 2026-12-23 · `feat(core)`: motor de avisos y API de la campana, `1.19a-1` [REQ-CORE-007]

- Contrato `Notifier` en `core`: los módulos declaran sus tipos de aviso y emiten a usuarios ya resueltos; idempotente, con consulta del estado de las entregas por el propio emisor.
- Aviso en la aplicación y correo (HTML y texto, sin adjuntos), con reintentos, cortacircuitos y colas `notify-urgent`, `notify` y `notify-bulk` en el `worker`.
- API `/me/notifications` (listado, recuento, marcar leído y todos). El recuento no refresca la sesión.
- Purga diaria `core:purge-notifications` a 12 meses, también en centros suspendidos o de baja (no corre sola hasta desplegar el planificador, #453).
- Sin preferencias, traza por API ni interfaz: llegan con `1.19a-2`. Sin proveedor de correo, no se entrega correo real.
- Al desplegar: `migrate --database=pgsql_owner` y reiniciar el `worker`.

---

## 2026-12-23 · `feat(inf)`: excepciones de ratio, registro diario y autorización del primer ciclo, `1.18-a2` [REQ-INF-001]

- Excepciones de ratio de solo anexar (`/infant-ratio-exceptions`, con `Idempotency-Key` y permiso nuevo `ciclo_infantil.aprobar`): la matrícula que la usa la consume; una matrícula que consumió una no se puede anular (`409`, `infant_ratio_exception`). El aforo (máximo más concesiones vigentes y consumidas por matrículas que ocupan plaza) se calcula en una sola clase.
- Registro diario de ratio: comando `inf:record-daily-ratios`, programado a las 03:00 UTC (no corre solo hasta desplegar el planificador, #453), y `GET /infant-ratio-records`.
- Autorización administrativa del centro (`/infant-cycle-authorizations`) con su estado calculado; no bloquea ninguna operación.
- `alum` gana una contribución posterior a guardar la matrícula y un método de lectura en `EnrollmentRoster`.
- Al desplegar: `migrate --database=pgsql_owner`, `platform:sync-registry` e `inf:grant-permissions`.

---

## 2026-12-23 · `feat(calif)`: elementos ponderados, cierre, publicación e historial `1.16-b` [REQ-CALIF-001] [REQ-CALIF-003]

- Elementos ponderados y sus notas por clase, con media propuesta calculada en el servidor (`GET`/`PUT components`, `PUT component-grades`, `calculated_value`).
- Cierre, reapertura con motivo y publicación (una o todo un período), con registro de solo anexar y permisos `evaluacion.aprobar` y `.publicar`.
- Un curso académico con evaluaciones de grupo abiertas o sin publicar ya no se puede cerrar.
- Historial académico (`GET /students/{public_id}/academic-record`); las familias ven solo lo publicado de sus hijos.
- Solo API: las pantallas son de `1.16-d`. Despliegue: `calif:grant-permissions` en los centros existentes (`docs/modulos/REQ-CALIF/operacion.md §10`).

---

## 2026-12-23 · `feat(seed)`: generador de datos sintéticos, cimientos `1.15b-a` [REQ-SEED-001] [REQ-SEED-005] [REQ-SEED-006]

- Comandos `demo:seed` y `demo:status` (solo `local`/`testing`, fuera de la imagen de producción): tres centros ficticios con bloques `centros`, `curso` y `personal`, semilla reproducible, huella y verificador de la convención sintética.
- Marca `tenants.is_synthetic` y tablas `seed_*`; el generador se niega si hay algún centro sin marca.
- Cuentas activas con contraseña de `DEMO_SEED_PASSWORD` o generada (mostrada una vez); exención temporal de MFA solo en desarrollo.
- Los lotes en cola van a la cola `default` de `worker`, no a `long` (pendiente de confirmación). No se generan teléfonos.
- E2E real nuevo: `npm run test:e2e:real:demo` (grupo `resto` del CI).
- Al desplegar: `migrate --database=pgsql_owner`.

---

## 2026-12-23 · `docs(calif)`: revisión de vigencia de `1.16-b` (aprobada)

- `REQ-CALIF/funcional.md §14`: contraste de `1.16-b` con el código tras `1.13` y `1.16-a`, tres tramos, precisiones P1-P12, criterios `CA-CALIF-045` a `-049` y E2E. Aprobada por el usuario el 2026-12-23, con `OPEN-CALIF-31` = A. Sin código.

---

## 2026-12-23 · `docs(inf)`: revisión de vigencia de `1.18-a2` [REQ-INF-001]

- `REQ-INF/funcional.md §13.2` aprobada (`OPEN-INF-33` a `-35`, opción A): sin recuperar días perdidos del registro de ratio, columna de plazas de excepción y estado `no_iniciada` de la autorización. Sin código.

## 2026-12-22 · `feat(inf)`: ciclo, grupos y control de ratio de Infantil 0-3, `1.18-a1` [REQ-INF-001]

- Módulo nuevo `inf` (solo API): etapas de primer ciclo, tramo de cada grupo, máximos por tramo con referencia normativa y estado de ratio. Permisos según `REQ-INF/permisos.md §4`: `ciclo_infantil.leer` y `.actualizar` para administración del centro y dirección; solo `.leer` para secretaría.
- La matrícula, la asignación y el cambio de grupo se rechazan con `409 inf.conflict.ratio_exceeded` al alcanzar el máximo, también con dos altas simultáneas.
- `acad` impide borrar una etapa o un grupo que `inf` usa; `alum` permite a un veto devolver su propio código de error.
- Tres tablas nuevas (*expand*). Despliegue: `migrate --database=pgsql_owner`, `platform:sync-registry`, `inf:grant-permissions`.

## 2026-12-23 · `deps`: alertas de Dependabot en `apps/web` y `apps/backoffice`

- `override` de `css-select` a 7.0.0 (arrastra `domutils` 4.1.2 y `css-what` 8.1.0; solo desarrollo, vía el CLI de `shadcn-vue`; retirarlo cuando `vue-metamorph` use `node-html-parser` 9). `hono` y `postcss-selector-parser` actualizados.

## 2026-12-23 · `test(e2e)`: E2E real de los arreglos del PR #929 (#927)

- `CA-E2ECI-62`: siete tests contra la API real. Suite `core` (26 a 32, `z-core-fixes-real.spec.ts`): filtro de auditoría por módulo (#490, #318), descarga solo por `https` (#619), redirección por `401` de carga en sesiones y SSO, que desde #334 depende solo de `apiFetch`; `429` de la exportación de auditoría (#296) y `/mfa-exemptions` (#117). Suite `fam-unit` (6 a 7, `fam-unit-z-rate-limit-real.spec.ts`): `429` del módulo (#470).
- Sin cambios en la aplicación. Hallazgo: la pantalla no muestra el mensaje del `429` de exportación (#945).

---

## 2026-12-22 · `fix(api)`: límites de frecuencia, filtro de auditoría y pendientes de REQ-AUTH (#158, #89, #490, #318, #117, #296, #470)

- La guarda SSRF en cada redirección tiene test (`CA-AUTH-320`, `CA-AUTH-263`); el transporte de `SsrfSafeFetcher` es sustituible solo para probarlo (#158).
- `plataforma.env.example` documenta las variables `AUTH_*` de sesión y dispositivos (#89).
- `GET /audit-logs?module=` y sus facetas cubren todos los módulos: cada uno declara sus alias. `academic_year` pasa de `core` a `curso` y `permission_role` entra en `core` (#490, #318).
- Límites nuevos con `429` y `Retry-After`: `/mfa-exemptions` 60 por hora (#117); exportación de usuarios y de auditoría 10 por hora cada una (#296); rutas de `fam_unit` 240 por minuto (#470). Todos por centro y usuario.

---

## 2026-12-22 · `fix(web)`: idioma, almacenamiento bloqueado, descargas y `401` (#674, #676, #619, #334)

- Con `localStorage` bloqueado, `resolveInitialLocale` ya no lanza al arrancar (#676).
- La descarga de una exportación solo se ofrece por `https:`; `http:` únicamente si la propia SPA se sirve por `http` (#619).
- `SessionsView` y `AdminSsoView` dejan de navegar por su cuenta ante un `401` de carga: la redirección a `/entrar` la hace solo `apiFetch` (#334).
- #674 (la resolución automática de idioma no se guarda como elección) ya estaba corregido desde `1.15a-a`; se añade su E2E real (`core-public-locale-real.spec.ts`, suite `core`, 24 a 26 tests), que cubre también #676.

---

## 2026-12-22 · `chore(claude)`: `espera-ci`, `test-writer` y contexto sin duplicar (#942, #939)

- `espera-ci`: la rama remota solo se borra con la mezcla confirmada; si falla, el PR sigue abierto y el guion termina con error.
- `test-writer` trabaja en el *checkout* principal, en secuencia: el contenedor no ve un *worktree*.
- `CLAUDE.md` 2.28.0: `§2` deja de repetir `asignacion-de-modelos` y `ahorro-de-cuota`, que importa en cada sesión y son la fuente única.

## 2026-12-22 · `chore(claude)`: auditoría de instrucciones y `ADR-097`

- `ADR-097` (`ACEPTADA`): `implementer` y `traductor` traducen los textos legales fijos del producto y se avisa siempre al usuario. Sustituye en parte a `ADR-072`, `ADR-078`, `ADR-079` y `ADR-082`.
- `CLAUDE.md` 2.27.0: delegar solo lo grande e independiente, esperas elegidas por lo que se espera, `apps/backoffice` y `apps/landing` en el monorepo, apertura con la respuesta o la objeción.
- Agentes y skills: importes solo en céntimos enteros, E2E final con `espera-e2e`, revisores en Haiku en la tabla de modelos y datos caducados corregidos. Abierto #939 (`test-writer` en *worktree*).

## 2026-12-22 · `ci`: imágenes por digest y acciones por SHA (`0.10g-b`) [ADR-090]

- Imágenes de terceros (Containerfile, Quadlet, `install-lib.sh`, compose y *workflows*) fijadas por etiqueta y digest; acciones de CI fijadas por SHA con la versión en comentario (#626, #781). `compose.prodlike.yaml` usa el mismo Traefik que el servidor (`v3.7.19`).
- `.github/scripts/comprobar-fijado.sh` falla el PR si algo queda sin fijar; prueba en `test-fijado.sh`.
- Renovate: digests y SHA al día; sin mayores de PostgreSQL, Node ni FrankenPHP.

---

## 2026-12-22 · `feat(backoffice)`: interfaz de plataforma `1.6f-a` [REQ-BO-007] [REQ-BO-001]

- `apps/backoffice`: SPA propia con acceso, segundo factor, reautenticación, inventario y alta de centros, en cuatro idiomas; código de interfaz copiado de `apps/web` con control de deriva (`ADR-096`). `GET /me` devuelve las capacidades; el alta y la clonación exigen `Idempotency-Key`.
- Despliegue: imagen `plataforma-backoffice` con cabeceras y CSP propias, unidad `backoffice.container` con su *router* de Traefik, servicio de desarrollo en `compose.yaml`.
- E2E real contra la imagen de producción y la API real (grupo `backoffice` de la matriz de `ci-e2e-real.yml`). Sin migraciones.
- Correcciones de revisión: el registro de acceso de `nginx` no anota `/activar/…` (token de invitación); la idempotencia de plataforma no guarda ni reproduce un 5xx; la reversión y el cambio de `BACKOFFICE_ALLOWED_IPS` incluyen `backoffice.service` (`RUNBOOK.md §3b`).


---

## 2026-12-22 · `landing`: favicon propio (#593)

- `favicon.svg` enlazado en todas las páginas y comprobado por `npm run check`. Ya no se pide `/favicon.ico`.

---


## 2026-12-22 · `chore(claude)`: carga asegurada de skills

- `CLAUDE.md` 2.26.0: importa `asignacion-de-modelos` y `ahorro-de-cuota` en todas las sesiones y añade la tabla de acciones con su skill obligatoria.
- Gancho nuevo `.claude/hooks/require-skills.sh` (con `test-require-skills.sh`): bloquea abrir un PR, mezclarlo o lanzar el E2E real sin su skill cargada. Solo en local y Remote Control; los hilos en la nube de un proyecto no ejecutan hooks.
- Precargas: `implementer` suma `postgres-rendimiento`; `architect` suma `aislamiento-tenant` y `datos-personales`.

---

## 2026-12-22 · `tests`: cuatro tests intermitentes corregidos (#535, #814, #866, #889)

- Sin barrido de sesiones al azar en los tests, segundo apellido fijo en las personas de prueba y simulador SSO por `127.0.0.1`. Sin cambios en el producto.

## 2026-12-22 · `fix(core)`: las purgas no borran objetos de otro centro [INV-001]

- `PurgeExpiredExports` y `PurgeImportArtifacts` borran a través de `PrivateObjectStore`: una clave ajena al prefijo del centro no se borra, su fila queda intacta, deja un `Log::error` sin la clave y el trabajo termina fallando (#612, `OPEN-CORE-71`).
- Soporte e2e: `teardown` solo retira un centro con la marca e2e si además tiene a su administrador e2e o ningún usuario; en `testing` admite las bases `plataforma_test_N` de la suite en paralelo (#620).
- Test guarda de que las escrituras de `familia` y `vinculo_tutor` solo admiten el ámbito `todos` (#867).

---

## 2026-12-22 · `1.16-a`: calificaciones, API del módulo `calif` sin pantallas [REQ-CALIF-001]

- Módulo `calif` nuevo: períodos de evaluación, asignación de escalas por etapa y asignatura, apertura de evaluaciones de grupo y calificaciones por conjunto con comentario, resolutores `clase`, `grupo` y `unidad_familiar`, límite de escrituras (`config/calif.php`) y comando `calif:grant-permissions`.
- Cuatro tablas nuevas y vacías, y una migración de `acad` con índices únicos en `subjects`, `grading_scales` y `grading_scale_values`. Interfaces `AcademicPeriodDirectory` y `GradingScaleDirectory` de `acad` construidas, con sus registros de vetos; vetos de `calif` en `acad` y en `alum`.
- Estado: en `develop` (PR #915). Sin pantallas (`1.16-d`). Documentación en `docs/modulos/REQ-CALIF/` y `REQ-ACAD`; despliegue en `REQ-CALIF/operacion.md §9` y `SYSADMIN.md`.

---

## 2026-12-22 · `ci`: escaneo de imágenes y de lo desplegado (`0.10g-a`) [ADR-090]

- `build-images.yml` escanea `plataforma-api` y `plataforma-web` con Trivy (en PR, sin publicar; en `develop` y etiquetas, la imagen publicada por digest) y falla por `CRITICAL` con arreglo, sin contar `linux-libc-dev`. El informe completo va a *code scanning* desde un job aparte.
- Flujo nuevo `escaneo-desplegado.yml` (diario y a mano): imágenes `sha-<7>` de `staging` y `main`, imágenes de terceros fijadas en `staging`, *lockfiles* de esos commits y versión de PHP embebida.
- `aquasecurity/trivy-action` fijada por SHA; prueba `.github/scripts/test-escaneo.sh` de que los controles fallan cuando deben; el rojo del escaneo programado no impide etiquetar una versión; retirada la exclusión sobrante de `.trivyignore`.

---

## 2026-12-22 · `docs(adr)`: paso de lista sin conexión [REQ-ACAD-003]

- `ADR-084` `ACEPTADO` (cola propia en IndexedDB, *service worker* a mano). `1.13-c` queda en dos entregas y se construirá antes del primer centro con datos reales. Solo documentación.

---

## 2026-12-22 · `docs(adr)`: preguntas de `0.10g-a` resueltas [ADR-090]

- El usuario aprueba las resoluciones de `OPEN-090-13` a `-19` (anexo de `ADR-090`, `§6.2`). `OPEN-090-19` queda sin objeto: la rama por defecto es `develop`. Ningún cambio de código ni de CI.

---

## 2026-12-22 · `docs(adr)`: código de interfaz compartido del backoffice [REQ-BO-007]

- `ADR-096` (`ACEPTADA`) resuelve `OPEN-BO-UI-01`: `apps/backoffice` recibirá una copia de los componentes, la tabla de datos y los tokens de `apps/web`, con un control en el CI que falla si divergen. Colores neutros. Solo documentación; la SPA aún no existe.

---

## 2026-12-22 · `feat(asistencia)`: auditoría de la lectura de marcas de menores [REQ-ACAD-003]

- Por decisión del usuario, toda respuesta que devuelve marcas de asistencia o recuentos derivados deja filas `read` sin valores en `audit_logs` antes de salir (`RN-ACAD-194` a `-196`, `CA-ACAD-201` a `-210`). Sustituye el «no» de `asistencia.md §11.2`. Si el rastro no se puede escribir, no sale ningún dato.
- Sin migraciones, permisos ni cambios en las respuestas de la API.

---

## 2026-12-16 · `chore(proceso)`: los agentes de lectura consultan primero a Nemotron [ADR-093]

- `explorer`, `triage-ci` y `doc-precheck` consultan primero a `infra/tools/nemotron-ask` para resumir o localizar en material de más de ~300 líneas, triar logs y preparar borradores, con `copilot-ask` solo de reserva. La respuesta sigue siendo una pista: las citas y los veredictos salen del material, no de Nemotron. No cambian `implementer`, los revisores, Codex ni el modelo de la sesión.
- `docs/metricas-agentes.md` explica cómo anotar, estimar y contrastar el uso para decidir el piloto el 2026-12-28. Se ajustan las skills `consulta-nemotron` y `ahorro-de-cuota`.

---

## 2026-12-16 · `1.13-b` T1 a T3: ajustes, alertas, justificación, informes y SPA de asistencia [REQ-ACAD-003]

- T1 (base de datos y permisos): tablas de ajustes y de alertas de asistencia (dos migraciones nuevas, `2026_12_15_100300` y `100400`), permisos `asistencia.aprobar` y `configuracion_asistencia.leer`/`actualizar`, `PersonEnrollmentDirectory` y el resolutor de ámbito `unidad_familiar` (`RN-ACAD-182`).
- T2, endpoints 7 a 14: marcas, resumen por grupo, justificar/retirar (centro, `asistencia.aprobar`), ajustes de umbral y alertas con evaluación dentro de la transacción del pase (sin duplicados bajo concurrencia). Vista `unidad_familiar` solo de marcas (`RN-ACAD-182`).
- T3, SPA: informes de asistencia, ficha del alumno (`/asistencia/alumno/:enrollment`), alertas (`/asistencia/alertas`) y ajustes (`configuracion_asistencia.leer`, sección de administración).
- OpenAPI, Pest, concurrencia de dos procesos y E2E real HTTP (`alum-timetable-asistencia-justificacion-http-real.spec.ts` y `alum-attendance-reports-real.spec.ts`, CA-ACAD-190). Documentación en `docs/modulos/REQ-ACAD/`.

---

## 2026-12-15 · `1.13-a2`: correcciones de la revisión [REQ-ACAD-003]

- Hoja del día: legibilidad del curso y alcance por sesión propia. Alta: alcance antes del `409` por curso cerrado y de cualquier bloqueo; `FOR SHARE` del grupo frente a su borrado. Idempotencia del alta: clave por usuario y sin nombres guardados (`IdempotencyReplayer`, opcional en el middleware compartido; solo los endpoints con replayer, es decir asistencia, acotan la clave por usuario: los demás conservan clave y cuerpo guardado, y sus registros ya persistidos siguen valiendo).

---

## 2026-12-15 · `1.13-a2`: pase de lista en línea (servicios y endpoints) [REQ-ACAD-003]

- Seis endpoints (`day-sheet`, alta, listado, lectura, corrección con `version` y anulación) en el módulo `Asistencia`, con un único servicio que toma el candado por centro, grupo y fecha, `404` idéntico fuera de ámbito, idempotencia en el alta y límite de ritmo. Sin migración nueva respecto a `1.13-a1`.
- Ampliaciones de solo lectura aprobadas el 2026-12-15: `EnrollmentRoster::entriesByIds/entriesByPublicIds` (`alum`), `SubjectDirectory` y `TimetableSessionDirectory::findManyById` (`acad`).
- OpenAPI, Pest, prueba de concurrencia de dos procesos y E2E real HTTP (`alum-timetable-asistencia-http-real.spec.ts`). Documentación en `docs/modulos/REQ-ACAD/` (`operacion.md §12.7`, `asistencia.md`).

---

## 2026-12-15 · `1.13-a1`: interfaces de ámbito, directorio de sesiones y registro de vetos [REQ-ACAD-003]

- Módulo `Asistencia` con migraciones, modelos y resolutores de ámbito `grupo` y `clase`, más las interfaces `classPairsFor` y `TimetableSessionDirectory` (`acad`) y `EnrollmentRoster` (`alum`), y el registro único de vetos. Sin endpoints: lo entrega `1.13-a2`.
- Pull request #884, mezclado el 2026-12-15.

---

## 2026-12-15 · `1.14d-b`: la puerta encuentra también al alumnado sin unidad familiar [REQ-PRL-004, REQ-FAM-UNIT-005]

- `ADR-094`: `GET /door/students` busca entre todo el alumnado con faceta de alumno viva, tenga o no unidad familiar o vínculo; quien no tiene unidad sale con `family_unit_code` nulo. Sin migración, sin permisos ni traducciones nuevas.
- Una autorización de tercero dada válidamente sigue vigente aunque después se quite al alumno de la unidad o se borre el vínculo del tutor (issue #879, opción A, confirmada el 2026-12-15), fijado con un Pest en `Prl/DoorApiTest`.
- Pest y E2E real contra la API (`test:e2e:real:prl`). Documentación de `REQ-PRL` y `REQ-FAM-UNIT` y OpenAPI.
- Revisiones: Codex `adversarial-review` aprobado sin hallazgos; `security-reviewer`, un Medio (#879).

## 2026-12-15 · `chore(proceso)`: Copilot CLI como segunda consulta auxiliar [ADR-095]

- `ADR-095` (`ACEPTADA`) sustituye en parte a `ADR-093`, solo en el descarte de Copilot. El guion `infra/tools/copilot-ask` reutiliza los filtros de `nemotron-ask`. Corre Copilot sin herramientas, en un directorio vacío y con el material dentro del prompt, porque en `-p -s` ignora la entrada estándar. Antes de cada llamada consulta la cuota de chat (200 al mes) y se niega si quedan 50 o menos, que son la reserva del usuario.
- Pruebas sin red ni gasto de cuota en `infra/tools/test-copilot-ask.sh` (18/18, incluidos la reserva negativa y el candado entre llamadas simultáneas; falla si se rompen la reserva o el candado). Prueba real: responde bien sobre `block-protected-branch.sh`.
- La skill `consulta-nemotron` gana la sección de Copilot y su criterio de rentabilidad: Nemotron primero. Se actualizan `CLAUDE.md` (2.23.0), `asignacion-de-modelos`, las métricas y `SETUP-ENTORNO.md §7.3c`.

## 2026-12-14 · `fix(proceso)`: `nemotron-ask` usa Nemotron 3 Ultra [ADR-093]

- La primera prueba contra la API real mostró que `nemotron-3-super-120b-a12b` se retiró el 2026-10-03 (HTTP 410). El modelo grande pasa a ser `nvidia/nemotron-3-ultra-550b-a55b` (`--model ultra`, ~15 s en un fichero de 9 KB); `lightning` sigue igual. Se descartó `nemotron-3.5-super-vl-120b-a12b`, que gastó todo el tope en razonamiento y devolvió una respuesta vacía.
- Una respuesta vacía sale ahora con código 5 en vez de 0, y el tope por defecto sube a 16 384 tokens, porque incluye el razonamiento. `ADR-093` no cambia: su decisión no depende del modelo concreto.

## 2026-12-14 · `chore(proceso)`: Nemotron como lector auxiliar y autonomía de GitHub [ADR-093]

- `ADR-093` (`ACEPTADA`): `infra/tools/nemotron-ask` consulta Nemotron (NVIDIA, gratuito) sobre ficheros o logs que lee él mismo, rechaza rutas y contenidos con secretos y devuelve una pista de solo lectura. Pruebas sin red en `infra/tools/test-nemotron-ask.sh` (19/19, incluidos enlaces simbólicos, secretos en la pregunta y ficheros fuera del repositorio). Skill `consulta-nemotron`, línea en `CLAUDE.md §2` (2.22.0), fila en `asignacion-de-modelos` y piloto con métricas hasta el 2026-12-28. Se descartan el MCP, Copilot Free como nivel propio y Codex como implementador.
- `.claude/settings.json`: `gh`, `git push` y `git merge` y el MCP de GitHub dejan de pedir confirmación (decisión del usuario, 2026-12-14). Siguen prohibidos el *push* forzado, `reset --hard` y el borrado del repositorio, y el gancho de ramas protegidas no cambia.

## 2026-12-12 · `1.14d-a`: la restitución del tutor no revive la salida autónoma [REQ-PRL-004, REQ-FAM-UNIT-005]

- Decisión del usuario (2026-12-12, confirmación jurídica 1): si el tutor que autorizó la salida autónoma es revocado, pierde la representación legal o se da de baja su vínculo, y luego se restituye, la autorización antigua **no** vuelve a valer: hace falta una nueva firmada. Antes `lift()` reabría el mismo vínculo y la autorización revivía.
- `GuardianLinkService::revoke()`, `update()` (al quitar `is_legal_guardian`), `delete()` y la baja del tutor (`GuardianService::delete()`) retiran, en la misma transacción y con auditoría, las autorizaciones vivas del vínculo (`RN-PRL-24` c, `RN-FAM-UNIT-94`); la comprobación de (c) en cada consulta sigue como segunda barrera. Sin migración de datos.
- Pest `AutonomousExitRestitutionTest` y caso `CA-PRL-060` en `E2E-1c-1` (`test:e2e:real:prl`). Documentación de `REQ-PRL`, `REQ-FAM-UNIT` y manuales de administración y secretaría.

## 2026-12-10 · `1.11d`: pruebas negativas y E2E real de escalas de calificación [REQ-ACAD-001]

- Solo pruebas, sin cambios de producción: Pest de `RN-ACAD-85`, `-86` y `-88` por `values` en `PATCH`, `DELETE` de escalas mixtas e inexistentes, y tres E2E reales de `CA-ACAD-101` (rechazos por pantalla, edición y borrado, y HTTP real). Cierra `1.11d`.

## 2026-12-09 · `1.14c-b`: salida autónoma del menor, pantallas [REQ-FAM-UNIT-005, REQ-PRL-004]

- Ficha de familia: sección «Salida autónoma» por alumno (estado, tutor, vigencia, quién registró y quién retiró), con alta y retirada para quien tenga permiso. La API expone el nombre visible de quien registra y de quien retira (decisión del usuario, 2026-12-09).
- Pantalla «Salida autónoma: edades mínimas» (`/configuracion/salida-autonoma`): las cinco etapas admitidas y Infantil como «No admitida». Los tipos de texto legal de la interfaz incluyen `autorizacion_salida_autonoma`.
- Conserjería: indicador «Puede salir solo» / «No puede salir solo» (texto e icono, sin motivo) y botón «Registrar salida autónoma».
- `E2E-1c-2` (navegador contra la API real) en `test:e2e:real:prl` (18/18); `prl-door-real.spec.ts` espera el límite de intentos de acceso.
- **Cierra `1.14c`.** Antes de datos reales siguen pendientes las validaciones jurídicas de `OPEN-FAM-UNIT-31`, `-08` y `-10`.

## 2026-12-08 · `1.14c-a`: salida autónoma del menor, API [REQ-FAM-UNIT-005, REQ-PRL-004]

- Autorizaciones de salida autónoma (alta, consulta y retirada) y edad mínima por etapa; sin regla o sin texto publicado, nadie sale solo. La puerta registra la salida sin persona que recoge cuando la autorización está vigente.
- La puerta devuelve solo personas con faceta de alumno viva, exijan o no matrícula (cierra `OPEN-FAM-UNIT-52`). Infantil no sale solo hasta `1.18`.
- `ADR-092`: `prl` depende de `fam_unit` y `alum`; `terms_versions.kind` pasa a 5 valores.
- **Antes de desplegar**: contratar `alum` (con `curso` y `acad`) en todo centro con `prl`, o su puerta queda sin alumnos. Orden y reversión en `docs/modulos/REQ-PRL/operacion.md §12.8`.
- Sin pantallas: llegan en `1.14c-b`.

## 2026-12-08 · `fix(core)`: el usuario de un trabajo en cola no queda en el *worker* (#853)

- `ExecuteUserImport` y `RunModuleRollout` restauran al terminar el usuario autenticado que hubiera antes. Hasta ahora, tras una importación de usuarios, los trabajos siguientes del mismo proceso firmaban con quien la pidió: los de otros centros fallaban por clave foránea (exportaciones) y los del mismo centro quedaban mal atribuidos (`INV-003`).
- Tras desplegar, reiniciar los *workers*.


## 2026-12-10 · `fix(deps)`: alerta de `decode-uri-component` (Dependabot 69)
- `override` de npm en `apps/web`: `decode-uri-component` por debajo de 0.5.1 pasa a 0.5.1 (denegación de servicio por reemplazo cuadrático). Dependencia transitiva de herramientas de desarrollo (`vite` → `stylus` → `css` → `source-map-resolve`; también `shadcn-vue`).
- La 0.5.1 es solo ESM y `source-map-resolve` la carga con `require`: esa ruta (mapas de código de `stylus`) no se usa en el proyecto, que no tiene ficheros `.styl`. `vite build`, `vue-tsc` y Vitest (2361) siguen en verde.

## 2026-12-08 · `fix(deps)`: alertas de `glob` y `minimatch` (#844)

- `overrides` de npm limitados al rango vulnerable: `glob` por debajo de 14.0.6 pasa a 14.0.6 (`apps/web` y `apps/landing`) y `minimatch` entre 7.4.0 y 11.0.7 pasa a 11.0.9 (`apps/web`). Son dependencias de herramientas de desarrollo.
- Fuerzan versiones mayores sobre lo que piden `stylus`, `js-beautify`, `vue-metamorph`, `editorconfig`, `eslint`, `@eslint/config-array`, `@ts-morph/common`, `@typescript-eslint/typescript-estree` y `rimraf` 3: retirarlos cuando esos paquetes pidan por sí mismos una versión corregida.
- Limitación conocida (señalada por Codex, rebajada de Alta a Baja): `rimraf` 3 fallaría con `glob` 14 ante una ruta con comodines. Su único consumidor, `chrome-launcher` 0.13.4, solo le pasa su directorio temporal, sin comodines.
- Mismo día: `minimatch` en `apps/web` sube de 11.0.9 a 11.0.11 (alerta baja nueva sobre 11.0.9, ya corregida en `apps/landing`).
- #849: `acad-visual-capturas-real.spec.ts` tiene un límite propio de 90 s; las comprobaciones de #847 la dejaron al borde de los 30 s por defecto y agotó el tiempo en el CI.

## 2026-12-07 · `fix(web)`: el diálogo de confirmación ya no desborda con nombres largos (#846)

- `ConfirmDialog.vue` (único componente de confirmación, `RN-CORE-64`): el pie salta de línea, el botón de confirmar parte su texto y las palabras muy largas no ensanchan el cuadro.
- E2E real: `acad-visual-capturas-real.spec.ts` comprueba a 1440 y 320 px que nada sobresale del diálogo.
- `CA-E2ECI-61`: primera revisión del usuario de un artefacto real hecha (`docs/proceso/e2e-real-ci.md §9.13.9`); de ella sale este arreglo.

## 2026-12-05 · `docs(plan)`: paso `1.14b` cerrado con `1.14b-d1` (`OPEN-PRL-01` A)

- `PLAN-IMPLEMENTACION.md`: `1.14b` pasa a `[x]`; `1.14b-d2` (salida autónoma) pasa a un paso propio nuevo, `1.14c` (`1.15` ya estaba completa y no podía heredarla; decisión del usuario), sin especificación; `-d3` (avisos) y `-d4` (alumno no recogido) quedan como obligaciones heredadas de `1.19a` y `1.13` (más #453), ya anotadas en esas entradas. La decisión la aprobó el usuario el 2026-11-04.
- `docs/modulos/REQ-PRL/funcional.md`: cabecera al día (`-d1` mezclada en #525/#526, no «pendiente de PR»).

## 2026-12-03 · `test(e2e)`: capturas visuales en el E2E real (`E2E-CI-e`, issue #737) — pendiente de CI

Implementados los dos tramos en la rama `feature/E2E-CI-e-pruebas-visuales` (PR abierto): manifiesto de 14 capturas (`apps/web/e2e/e2e-real-capturas-manifiesto.json`), *spec* `acad-visual-capturas-real.spec.ts` en la suite `acad-timetable` (un acceso, sin escrituras, `acad-timetable`: 2 esperados; `CA-E2ECI-51`, `-55`, `-58`), guion de comprobación con su Vitest (`CA-E2ECI-52`), Vitest sin comparación de imágenes (`CA-E2ECI-59`) y, en `ci-e2e-real.yml`, comprobación, subida del artefacto `e2e-real-capturas-resto` (7 días) y sección «Capturas visuales» del resumen, solo en `resto` (`CA-E2ECI-52` a `-54`). `RN-UI-07` y `CA-UI-024` de `REQ-CORE/capa-visual.md` pasan de «antes y después a mano por `verificador`» a «artefacto del CI revisado por el usuario» (`CA-E2ECI-61`). Verificado en CI (PR #820): artefacto con los 14 PNG y el manifiesto, roturas deliberadas en #821 y #822 (cerrados); mediciones de reloj y límites en `§9.13.8`. Pendiente: `push` a `develop` (`CA-E2ECI-57`) y revisión del usuario de un artefacto real (`CA-E2ECI-61`). Detalle: `docs/proceso/e2e-real-ci.md §9.13`.

## 2026-12-01 · `test(e2e)`: listados, solo lectura, selector de curso e idioma/tema/320 px en el E2E real (`E2E-CI-d5`, issue #737) — pendiente de CI

Tramos 1 y 2 implementados en local (sin mezclar): `CA-E2ECI-39` a `-41` (idioma en/de/fr, tema y 320 px del *shell* para `core`, `curso`, `acad`, `fam-unit` y `prl`) y `CA-E2ECI-42`, `-42b`, `-42c` (listados de usuarios y cursos con estado en la URL, `direccion` y `secretaria` en solo lectura, selector de curso académico). Specs nuevos con guarda de entorno local. Correcciones de revisión: `skipUnlessLocalTarget()` en los seis specs nuevos (solo corren contra `localhost`, `127.0.0.1` o `*.plataforma.test`), un único acceso por `describe` y restauración de idioma y cursos en `finally`/`afterAll`; deuda aceptada (guarda de entorno ausente en specs anteriores y sin comprobación de centro sintético por nombre, a `E2E-CI-e`). Roturas deliberadas demostradas (`useSessionLocaleSync`, `onColorModeSelected`, `min-w-[600px]` en el *shell*, `sort` y `status` en los listados, «Nuevo curso» visible, botón en `ModulesView`, `select()` sin `academic_year`). Pest completo 2392 pasados y 1 fallo intermitente ajeno (`CA-AUTH-302`, #814); Vitest 2305/2305. `alum` fuera de `-39`/`-40` y 404 de `acad` sin curso (#815) pendientes de decisión. Pendientes: PR y tres mediciones en el CI. Detalle: `docs/proceso/e2e-real-ci.md §9.11` y `§9.12`.

## 2026-12-01 · `test(e2e)`: cierre de `E2E-CI-d4` (PR #812, `11282d5`, issue #737)

Mezclado con 25 checks en verde; reparto medido en CI: `alum` 482-501 s, `core` ~392 s, `resto` 339-388 s, sin reequilibrio. `P-02` por `direccion` diferido (#811). Detalle: `docs/proceso/e2e-real-ci.md §9.10`.

## 2026-11-30 · `test(e2e)`: cursos, espacios y aceptaciones en el E2E real, tramo 3 (`E2E-CI-d4`, issue #737)

Tres specs nuevos y una ampliación: `curso-edit-reopen-real` (suite `curso-rollover`, edición de un curso en planificación y reapertura de uno cerrado, U-02 y U-03), `acad-facilities-real` (suite `acad-structure`, espacios, D-04) y `alum-timetable-direccion-http-real` (`alum-http`, `direccion` escribe horarios por HTTP, D-03), todos con `CA-E2ECI-37`, más el criterio nuevo `CA-E2ECI-37b` (F-07, consulta de aceptaciones de condiciones por HTTP, añadida al test del muro de `alum-terms-wall-real`). Recuentos: `acad-structure` 2, `curso-rollover` 3, `alum-http` 22. P-02 por `direccion` queda diferida (issue #811). Roturas deliberadas y trampas (orden de ficheros en `alum`, worker viejo) en `docs/proceso/e2e-real-ci.md §9.10`.

## 2026-11-30 · `test(e2e)`: importación, auditoría y marca en el E2E real, tramo 2 (`E2E-CI-d4`, issue #737)

Un spec nuevo en la suite `core` (`apps/web/e2e/core-staff-async-real.spec.ts`, `core` 15→18, `CA-E2ECI-37` y `CA-E2ECI-38`): importación de usuarios por fichero con una fila inválida (cola `core-imports`), auditoría filtrada en pantalla y exportada con el CSV descargado de Garage (cola `core-exports`) y logotipo del centro (rechazos `422`/`415`, sustitución y eliminación con el objeto servido desde Garage; el centro debe empezar sin logotipo y acaba sin él). Solo código de prueba y documentación; roturas deliberadas y trampas en `docs/proceso/e2e-real-ci.md §9.10`. Se anotan dos discrepancias de permisos de la matriz (`auditoria.exportar` y `configuracion.actualizar`).

## 2026-11-30 · `test(e2e)`: cuenta, usuarios y ajustes en el E2E real, tramo 1 (`E2E-CI-d4`, issue #737)

Un spec nuevo en la suite `core` (`apps/web/e2e/core-staff-writes-real.spec.ts`, `core` 10→15, `CA-E2ECI-37`): perfil propio, cambio de contraseña propia, sesiones propias, edición de un usuario por el administrador y ajustes fiscales del centro (filas C-13, A-07, A-08, C-03a y C-10 de la matriz), cada flujo por la interfaz con un error de validación del servidor mostrado en el formulario (salvo las sesiones, que no tienen formulario) y el resultado confirmado por HTTP real. Usuario desechable propio y valor del centro restaurado en `finally`; `fixtures/realSession.ts` gana `loginStatus` y `redeemInvitation`. Cinco roturas deliberadas del servidor hacen fallar su test. El fichero hace solo 4 accesos para no agotar el límite de 10 por minuto que sufre el siguiente fichero de `core`. Sin cambios de código de producto. Local: 15/15 en 170 s de Playwright (155 s con 10 tests). Detalle y trampas en `docs/proceso/e2e-real-ci.md §9.10`.

## 2026-11-30 · `ci(e2e)`: reparto del E2E real en tres jobs `alum`, `core` y `resto` (`E2E-CI-c3`, issue #737)

La matriz de `ci-e2e-real.yml` pasa de dos jobs a tres por decisión del usuario (el reloj mediano del paso era 7:59 y quedaban ~1:55 hasta el umbral de `D3`): `alum` sin cambios, `core` nuevo (solo la suite `core`) y `resto` con las otras seis suites de `e2e-real-api.sh` y `prl`. El agregador «E2E real (API)» conserva nombre y `needs`. `E2E_ONLY` de `e2e-real-api.sh` admite una lista separada por comas con validación estricta, que la matriz pasa en `solo:`. `CA-E2ECI-47` a `-50` verificados: Vitest; los *rulesets* exigen solo el agregador; roturas deliberadas en `core` y en `resto` ponen en rojo su job y el agregador (PR borradores #809 y #810, cerrados); tres ejecuciones en CI con reloj mediano 7:17 y máximo 7:23 (antes 7:59 y 8:05). `CLAUDE.md` 2.21.0 (fila Tests: tres jobs, reloj mediano ~7 min) y `SYSADMIN.md` actualizados. Detalle: `docs/proceso/e2e-real-ci.md §9.9`.

## 2026-11-30 · `test(e2e)`: enlaces de correo y SSO en el E2E real, tramo 3 (`E2E-CI-d3`, issue #737)

`CA-E2ECI-35` (3 tests) y `CA-E2ECI-36` (1 test) en la suite `core` (`core` 6→10): con el *mailer* `log`, el *helper* `apps/web/e2e/fixtures/mailLog.ts` lee del final de `laravel.log` el enlace del correo y los tests completan invitación (`/activar`), recuperación (`/recuperar` → `/restablecer`) y desbloqueo (`/desbloquear`) y la persona inicia sesión, cada flujo con un usuario sintético propio; `/administracion/sso` se cubre en listado y validación del formulario. Google y SSO institucional se declaran no viables en E2E real, con sustitutos Pest e issue #805. Se retira el `afterAll` de 35 s del tramo 2 y el test de desbloqueo espera una vez 61 s. Roturas deliberadas y cifras en `docs/proceso/e2e-real-ci.md §9.8`; `-d3` completa en local, pendientes `CA-E2ECI-19` y `-20` en CI.

## 2026-11-29 · `test(e2e)`: MFA con TOTP en el E2E real, tramo 2 (`E2E-CI-d3`, issue #737)

`CA-E2ECI-33` en la suite `core` (`core` 5→6): un usuario sintético obligado a MFA, sin exención y con la obligación vencida (dato nuevo del modo `core` de `apps/api/tests/Support/e2e-real-tenant.php`, `e2e-mfa@example.com` con el rol `administrador_centro`) llega al muro de MFA, da de alta el TOTP, cierra sesión, vuelve a entrar con segundo factor y el administrador le restablece el MFA desde `/administracion/mfa`. Helper TOTP con `node:crypto` (`apps/web/e2e/fixtures/totp.ts`, vectores de la RFC 6238 en Vitest) y tres roturas deliberadas en `docs/proceso/e2e-real-ci.md §9.8`. Queda el tramo 3 (`-35`, `-36`).

## 2026-11-29 · `test(e2e)`: autenticación en el E2E real, tramo 1 (`E2E-CI-d3`, issue #737)

Un spec nuevo en la suite `core` (`apps/web/e2e/core-auth-real.spec.ts`, `core` 3→5): credencial errónea en `/entrar` con mensaje genérico y `GET /me` ⇒ `401` (`CA-E2ECI-32`) y concesión y revocación de una exención de MFA por el administrador con lectura HTTP, más el rechazo `403` de la autoexención (`CA-E2ECI-34`, `CA-AUTH-161`). Roturas deliberadas (`CA-E2ECI-18`) y trampa del buscador de `/administracion/mfa` en `docs/proceso/e2e-real-ci.md §9.8`; sin tocar `e2e-real-tenant.php`. Quedan los tramos 2 (`-33`) y 3 (`-35`, `-36`).

## 2026-11-20 · `test(e2e)`: datos de menores y familias en el E2E real (`E2E-CI-d2`, issue #737)

Siete specs en `alum-http` (16→21) y `alum-browser` (39→52): HTTP del tutor sobre unidades, vínculos, consentimientos, autorizados y matrículas (`CA-E2ECI-27`), revocar y levantar el vínculo desde la ficha de familia (`-28`), texto de consentimiento y exportación desde Garage (`-29`), ficha del alumno con edición, baja, restauración y fotografía (`-30`), muro de condiciones de uso del tutor con `403 terms-acceptance-required` y aceptación en navegador (`-31`, `OPEN-E2ECI-25` = B), alta de unidad, tutor y vínculo por secretaría con error de validación en el formulario (`-31b`) y baja y anulación de matrícula desde la ficha con ámbito del docente (`-31c`). Roturas deliberadas por test (`CA-E2ECI-18`) en `docs/proceso/e2e-real-ci.md §9.7`; sin tocar `e2e-real-tenant.php`. Guion `alum` en local: 2:44 a 4:54. `CA-E2ECI-20` medido en el CI (run 44724836036, tres intentos con `1ac7484`, todos en verde): `alum` 437, 403 y 458 s; `resto` 344, 314 y 303 s; reloj del paso (el mayor de los dos) mediana 7:17 y máximo 7:38; **`D3` no se cumple** (< ~10 min, holgura ~2:20 sobre el máximo); sin `-d2` eran 5:50. La regresión de `alum-screens-real.spec.ts:118` (exportación CSV) por el límite de 10 accesos por minuto tras ~10 inicios de sesión de los specs nuevos se corrigió con `test.setTimeout(120_000)` (`1ac7484`). Pendiente: `CA-E2ECI-19` (Pest en verde; lo bloqueaba #801, ajeno a `-d2`, corregido en #802).

## 2026-11-19 · `ci(e2e)`: matriz de dos jobs para el E2E real (`E2E-CI-c2`, issue #737)

`ci-e2e-real.yml`: el job `e2e-real` pasa a matriz de dos jobs paralelos, `alum` y `resto` (`core`, `prl`, `acad-*`, `curso-rollover`, `fam-unit`), con `fail-fast: false`, pila y centro propios por job, comprobación de esperados por grupo, tiempos `suite=ci-<grupo>` y artefactos por grupo. El agregador «E2E real (API)» conserva nombre y regla. Decisión del usuario tras medir (job único 9-11 min; 10:57 en el push a `develop`). `docs/proceso/e2e-real-ci.md §9.6` (`CA-E2ECI-43` a `-46`) y `e2e-real-ci.spec.ts` actualizados. **Verificado en CI** (PR #789): tres mediciones (`alum` mediana 335 s, `resto` 350 s; reloj mediano 5:50, máximo 8:03 por un `apt` lento) y rotura deliberada en cada grupo (`CA-E2ECI-45` y `-46`). Causa de la dispersión de tiempos: la instalación de paquetes del sistema de Playwright (`apt`), no las suites.

## 2026-11-18 · `test(e2e)`: autorización en pantalla en el E2E real (`E2E-CI-d1`, issue #737)

Tres specs nuevos: `prl-z-authorization-real` (suite `prl`, 3→9 tests), `core-authorization-real` y `alum-authorization-real` (suite `alum-browser`, 20→39): denegación por rol × ruta (pantalla «Sin acceso», sin petición al recurso, 403 por HTTP real), ámbito `grupo` y `propios`, alta con rol, permisos efectivos con `deny` y multi-rol, invitaciones, retirar un rol y «a sí mismo». `CA-E2ECI-24` y `-25` enmendados por decisión del usuario (el «último administrador» sale del E2E real, #785; la reserva ajena da 404 mostrado). Cada test demostrado con la función rota. Sin código de producción ni cambios en `e2e-real-tenant.php`. Mediciones del CI: ver `docs/proceso/e2e-real-ci.md §9`.

## 2026-11-18 · `docs`: matriz flujo × rol × cobertura E2E real (`E2E-CI-d0`, issue #737) — APROBADA

Sin código. `docs/proceso/e2e-real-ci-matriz.md`: 67 filas (11 cubiertas, 18 parciales, 33 sin E2E real, 2 NV, 3 no viables), 53 huecos (31 P1, 14 P2, 8 P3) y partición en `E2E-CI-d1`..`-d5`. `docs/proceso/e2e-real-ci.md`: criterios `CA-E2ECI-17` a `-42` (`§9.4`, con `-22b`), preguntas `OPEN-E2ECI-16` a `-25` (`§10.1`) y corrección de `§6.2`. Aprobada por el usuario el 2026-11-18 (`OPEN-E2ECI-16` a `-25` en la opción A, con el riesgo del token en el log aceptado expresamente).

## 2026-11-18 · `feat(ci)`: todas las suites del E2E real en el CI (`E2E-CI-c`, issue #737)

- `ci-e2e-real.yml`: el job `e2e-real` pasa a «E2E real · todas las suites» y ejecuta en serie `test:e2e:real` (siete suites), `:prl` y `:alum`, sin cortar unas por otras, con informe JSON por suite, resumen con tabla de recuentos y tiempos, verificación de cada suite contra `apps/web/e2e/e2e-real-esperados.json` y `timeout-minutes: 30` definitivo. Guiones con informe por suite (`lib/e2e-informe.sh`).
- **Verificado** (PR #776, borrador, run 44326426824): 3 intentos en verde, job 7:39, 8:22 y 8:15 (mediana 8:15, máximo 8:22; el disparador de `D3` no se cumple y **`E2E-CI-c2` no se activa**); `curso-rollover` pasa sin `worker-long`; `acad-timetable` (#741, cerrado) pasa en los tres. **Demostrado que detecta el fallo**: rotura deliberada en `prl` (run 44332315618, PR desechable #777) deja job y agregador en rojo con el resto de suites ejecutadas; esperado de `prl` subido a 4 (run 44335425615, PR #778) da «E2E real INCOMPLETO» y rojo.
- **Guarda de `jq` (#780) verificada en CI**: run 44338603732 sobre `c792290` (job 8:27, agregador verde, 23 checks en verde y 1 saltado); 8:27 es una cuarta observación y el máximo observado, sin recalcular la tabla de `CA-E2ECI-11`. **#779** decidido por el usuario: se mantienen las trazas, riesgo documentado. #779 y #780 se cierran al mezclar.
- **Corrección a la especificación** (`docs/proceso/e2e-real-ci.md §12.2`): `curso-rollover.spec.ts` ya usaba `resolveContainerRuntime()`.
- **Pendiente tras el merge**: `CA-E2ECI-13` aplicado a `-c` y, solo desde ese verde, `docker` verificado para `:prl`, `:alum` y `curso-rollover` (`ADR-091 §4.3`). `CLAUDE.md` §1 sigue diciendo «solo la suite `core`»: lo actualiza la sesión con aprobación del usuario.

## 2026-11-18 · `docs`: protección de ramas verificada (rulesets) y `RUNBOOK.md` §2.3 corregido; cierre de la sesión (issue #737)

- Con la API de reglas por rama (`gh api repos/<repo>/rules/branches/<rama>`) se comprobó tras la migración del usuario a *rulesets*: `develop` exige 11 checks (con Trivy), `staging` y `main` 10 (sin Trivy), todos con «E2E real (API)»; excepción de administrador (`always`) y `strict=false`; el *ruleset* antiguo `main-y-staging`, sin excepciones, se conserva a propósito. **Corrección**: antes de ese día el único check requerido era el E2E real; lo que `RUNBOOK.md §2.3` decía («ocho checks required desde 0.7») no era cierto. `RUNBOOK.md §2.3` y `SYSADMIN.md §4` reescritos con lo comprobado.
- `PLAN-IMPLEMENTACION.md`: `E2E-CI-b` hecho; siguiente `E2E-CI-c`. `memory.md`: cierre de la sesión y archivo de los bloques ya cerrados en `docs/proceso/memoria-archivo.md`. Métricas de agentes al día. Solo documentación.

## 2026-11-18 · `docs`: `E2E-CI-b` verificado (`CA-E2ECI-02`, `-04`, `-06`, `-07`, `-12`, `-13`), `CLAUDE.md` 2.18.0 (issue #737)

- **`CA-E2ECI-02`** (PR #769, solo `CLAUDE.md`): `cambios` decide `ejecutar=false`, `e2e-real` queda saltado y el agregador verde. **`-04`** (PR desechable #771, cerrado): cancelar `e2e-real` a mano deja el agregador en `failure` (run 44305934380). **`-12`** (PR desechable #770, cerrado): con un test saltado, el verificador de esperados falla, `core` y el agregador en rojo (run 44305921589). **`-06`**: la tabla de tiempos trae las seis fases y el registro de `develop` (run 44297600055, 3.466 líneas) no contiene ninguna contraseña `E2e-` sin enmascarar. **`-07`**: E2E real local de la suite completa, `:prl` y `:alum`, `EXIT=0` en las tres (`core` 3, resto de suites 1 cada una, PRL 3, alumnado 16 + 20). **`-13`**: el *push* a `develop` ejecuta el job sin mirar el diff (run 44297600055).
- **`CLAUDE.md` 2.18.0** (cambio aprobado expresamente por el usuario): las filas «Tests» y «Contenedores» de `§1` reflejan que el E2E real de `core` corre en el CI y que `docker` está verificado en ese camino.
- **Pendiente**: `CA-E2ECI-08` (el usuario marca «E2E real (API)» como *required check* en `develop`, `staging` y `main`) y, tras la primera promoción a `staging`, el comportamiento de un *check* requerido ante el avance rápido. Siguiente paso: `E2E-CI-c`. El resumen del job (`$GITHUB_STEP_SUMMARY`) no es accesible por la API de GitHub: se comprobó su contenido por el artefacto `e2e-tiempos.json` y por el éxito del paso que lo escribe.

## 2026-11-18 · `docs`: `docker` verificado en el camino del E2E real `core` (`ADR-091 §4.3`, issue #737)

- Tras mezclar `E2E-CI-b`, el agregador «E2E real (API)» pasó en verde sobre `develop` (commit `4071f75`, run 44297600055): `CA-E2ECI-13` verificado y `docker` cuenta como verificado **solo** en ese camino (suite `core`). `:prl`, `:alum` y `curso-rollover` (`E2E-CI-c`) y el uso local siguen sin verificar. Actualizados `SYSADMIN.md` (fila `CONTAINER_RUNTIME`), la cabecera de `infra/lib/container-runtime.sh` y `memory.md`. Sin cambios de comportamiento.

## 2026-11-18 · `feat(ci)`: E2E real en el CI, piloto `core` (`E2E-CI-b`, `ADR-091`, issue #737)

- Nuevo `.github/workflows/ci-e2e-real.yml` (`cambios`, `e2e-real`, agregador «E2E real (API)»), `apps/web/e2e/e2e-real-esperados.json`, instrumentación `E2E_TIEMPO` en los tres guiones de E2E real y cabecera de `infra/lib/container-runtime.sh` según `ADR-091 §4.3`.
- **Hallazgos de `docker` en CI** (primera ejecución real de la pila con `docker compose`): (1) `compose.yaml` no declaraba el fichero de construcción y Docker busca `Dockerfile` (Podman, `Containerfile`): ahora `dockerfile: Containerfile` en los cuatro `build`; (2) `docker compose` valida todo `compose.yaml` también con `exec`, y el servicio `web` declara `env_file: apps/web/.env`: el job lo crea; (3) `runner.temp` no existe en el `env:` de un job.
- **Fe de erratas de `ADR-091` (§10)**: la API de `compose.yaml` sirve con `php artisan serve`, no con FrankenPHP; la decisión no cambia (opción A del usuario). La imagen `dev` no instala dependencias: `composer install` en el host antes del `compose up`.
- **Verificado**: `core` en verde en Actions (3 tests, 25,7 s de Playwright). **Demostrado que detecta el fallo** (`CA-E2ECI-03`): con el scroll tras navegar roto a propósito, `e2e-real` falla en `RNF-MANT-007` (2 pasados, 1 fallado, sin reintentos), el agregador queda en rojo y se genera `e2e-real-informe-fallo` (7 días). **No verificado aún**: `CA-E2ECI-02` (PR solo de documentación, verde sin ejecutar), `-04`, `-12` y `-08` (el *check* requerido lo marca el usuario). **Tampoco verificados**: `CA-E2ECI-06` (revisión del resumen y del enmascarado en un registro), `-07` (regresión local de los tres guiones con `espera-e2e`, pendiente: `:prl` y `:alum` no corren en el piloto) y `-13` (push a `develop`, tras mezclar). `docker` no cuenta como verificado hasta el agregador verde en `develop` (`ADR-091 §4.3`). `CLAUDE.md §1` (filas «Tests» y «Contenedores») sigue diciendo que el E2E real no corre en el CI: su cambio necesita aprobación expresa.

## 2026-11-18 · `docs`: ADR-091 (E2E real en el CI), `ACEPTADA`; `REQUISITOS` 3.2.38 (issue #737)

- El usuario resolvió `OPEN-091-01` a `-03` en la opción A: *check* requerido en `develop`, `staging` y `main` al cerrar `E2E-CI-b`; `ADR-080` anotado en este PR; decisiones `[DERIVADA]` (a)-(f) confirmadas. Desbloquea `E2E-CI-b`. Solo documentación.

## 2026-11-18 · `docs`: `SECURITY.md` 0.3.18 (el repositorio es público; reporte privado desactivado) (issue #744)

- Corrige la premisa de `§1` («privado»). El propietario activó el reporte privado de vulnerabilidades de GitHub el 2026-11-18 (verificado con la API); queda pendiente la revisión de las demás medidas con `security-reviewer` (#744).

## 2026-11-18 · `docs`: los anexos de ADR no llevan número propio (issue #760)

- Decisión del usuario (2026-11-18): el anexo de `ADR-090` sigue como parte del ADR, sin renumerar; `docs/adr/README.md` fija la regla. Solo documentación.

## 2026-11-17 · `fix(web)`: «Asignar profesorado» espera a las asignaturas del grupo (issue #741)

- **Causa** (del E2E real `CA-ACAD-135`, intermitente en `develop`: 2 de 5 secuencias): `TeachingSection.vue` mostraba «Asignar profesorado» sin esperar a que se cargaran las asignaturas del grupo (`onMounted`). Si el diálogo y su `Select` se abrían antes, el `Select` se montaba sin opciones, Reka UI 2.11.0 (`SelectItemAlignedPosition.js:40`: exige `selectedItem` y `selectedItemText`) no lo colocaba y nada lo recolocaba al llegar las opciones: lista sin coordenadas y fuera de pantalla («element is outside of the viewport»).
- **Arreglo**: el botón lleva `:disabled="!ready"`. Sin cambios en permisos (`canAssign` manda) ni textos.
- **Pruebas**: Vitest en `TeachingSection.spec.ts` (botón deshabilitado hasta que llegan las asignaturas) y, en `acad-timetable.spec.ts`, una `page.route` permanente que retrasa 1,5 s `GET /groups/*/subjects` antes del `reload`, de modo que el E2E real deja de depender del azar.
- **Demostrado que detectan el fallo**: sin el arreglo, el test de Vitest falla (`expected false to be true`) y el E2E real falla 2 de 2 en solitario (con el retraso, también 2 de 2 sin tocar el *spec* original). Con el arreglo, Vitest 10/10 y E2E 4 de 4 en solitario (una repetición por un fallo de entorno de Garage, #758) y **tres secuencias completas seguidas en verde** (7 suites, `EXIT=0`).
- **Verificado**: web completo en el host (`eslint`, `lint:i18n`, `vue-tsc -b`, Vitest 161 ficheros y 2.245 tests); revisión de seguridad sin Críticos ni Altos.
- **No verificado**: otros `Select` con opciones asíncronas (p. ej. «Asignación docente» y «Aula» del diálogo de sesiones); la comprobación en el CI de GitHub (el E2E real no corre allí). Seguimientos: #757 (estado de carga accesible, error de API, otros `Select`) y #758 (Garage `Invalid new layout version`).

## 2026-11-17 · `docs`: `ADR-091` (E2E real en el CI), `PROPUESTA`

- `ADR-091` (`docs/adr/`): job de CI condicionado por diff, agregador «E2E real (API)» como único *check* requerido y pila efímera con `docker` en el *runner*; extiende `ADR-089 §2`, punto 3, con una excepción declarada y **propone sustituir en parte `ADR-080 §5.3` punto 4 y `OPEN-STG-11`**, solo para el camino del E2E real (hoy: «con `docker`, mejor esfuerzo y sin trabajo de CI»). `ADR-080` queda sin tocar hasta aceptarse `ADR-091` (precedente de `ADR-060`/`ADR-089`). Preguntas abiertas `OPEN-091-01` a `-03` (`-03`: confirmar las decisiones derivadas, entre ellas `infra/lib/**` y `.env.example` en las rutas del job `cambios`).
- `docs/proceso/e2e-real-ci.md`: puesta al día tras #751 (`playwright.config.ts` ya no reintenta). `REQUISITOS` 3.2.37 (solo el índice de la §18), `PLAN-IMPLEMENTACION.md` 2.3.30.
- Dato que el ADR recoge: `ci-api.yml` (job de conformidad del almacén) ya lanza `bash infra/garage/init.sh` con `CONTAINER_CLI=docker` (el guion ejecuta `docker exec`), así que la premisa «sin trabajo de CI para docker» ya no era del todo exacta.
- **No implementado**: nada. **No verificado**: el comportamiento de `docker compose` en `ubuntu-26.04` (montajes `:Z`, propietario de ficheros del montaje de `apps/api`, arranque de servicios con perfil al nombrarlos), el tiempo de construcción de la imagen `dev` en CI y el comportamiento de un *check* requerido ante una promoción por avance rápido.

## 2026-11-17 · `feat(infra)`: `0.10e-b` nivel 1 del runtime (`CONTAINER_RUNTIME`); `CLAUDE.md` 2.17.0

- `infra/lib/container-runtime.sh`: `resolve_container_runtime` (`CONTAINER_RUNTIME` → alias `CONTAINER_CLI` → `podman`; lista cerrada `podman|docker`; aborta si ambas difieren o el valor no es válido). Aplicado a `e2e-real-{api,prl,alum}.sh`, `landing-shots.sh`, `lib/e2e-purge.sh`, `lib/e2e-garage.sh`, `infra/garage/init.sh` y, en TypeScript, `apps/web/e2e/curso-rollover.spec.ts` (`scripts/container-runtime.ts`, espejo con la misma lógica). Sin cambio de comportamiento por defecto. Las guardas (`E2E_ALLOW_DESTRUCTIVE`, prefijo `plataforma-*`, `APP_ENV`) no se tocaron.
- Pruebas: `ContainerRuntimeTest` (Pest, 19) y `container-runtime.spec.ts` (Vitest, 10); ambas demostradas en rojo al romper la validación (Pest: 14 fallan; Vitest: 5 fallan).
- `PLAN-IMPLEMENTACION.md` 2.3.31: `0.10e-b` marcada IMPLEMENTADA.
- Documentación: `SYSADMIN.md §2c` (fila de la variable) y `CLAUDE.md §1`, fila «Contenedores» (ya no dice «ningún guion lo lee»; 2.17.0, `ADR-080 §11`).
- **Fuera de alcance, por decisión del usuario**: hook `format-on-edit.sh`, `.mcp.json`, permisos de `.claude/settings.json`, `compose.prodlike.yaml`. `CONTAINER_CLI` sigue en `ci-api.yml:412` y se retira en una entrega posterior.
- **Cambio de comportamiento**: `infra/garage/init.sh` aceptaba antes cualquier nombre de comando que cumpliera una expresión regular (p. ej. `CONTAINER_CLI=/ruta/podman`); ahora solo `podman` o `docker`. Los guiones de E2E, que ignoraban `CONTAINER_CLI` salvo en `ensure_garage`, ahora lo respetan como alias.
- **Verificado** (rama `chore/0.10e-b-runtime-agnostico`): suite completa de la API 2.393 pasados y 25 omitidos, más `Concurrency` 70 pasados y 1 omitido (`EXIT=0`); `composer lint` y `analyse` limpios; web: `eslint`, `lint:i18n`, `vue-tsc -b` y Vitest (161 ficheros, 2.244 tests) en verde; revisión de seguridad sin Críticos ni Altos. E2E real con `CONTAINER_RUNTIME` sin definir (`CS-03`): `:prl` 3 y `:alum` 16 + 20 en verde, y la orden completa en verde (7 suites, `EXIT=0`) solo en el segundo intento de la última tanda: **ver la salvedad de `acad-timetable` en la línea siguiente**.
- **Salvedad del E2E**: `acad-timetable` falló en la secuencia completa 3 de 4 veces en esta rama y pasó 1 de 1 en `develop`; en solitario pasa en ambas. Se trata en #741, no se da por resuelto. Los 25 tests omitidos de la suite (incluidos los 19 de `ContainerRuntimeTest`) se saltan en el contenedor de desarrollo porque la raíz del repositorio no está montada; los ejercita el CI.
- **No verificado**: nada se ha ejecutado con `docker` real; `docker` sigue «sin verificar» hasta que lo ejerza el CI de `E2E-CI-b` (`ADR-091`, `PROPUESTA`). `curso-rollover.spec.ts` se ejerció contra `podman` (valor por defecto) y no con `E2E_QUEUE_COMMAND`. Hallazgos preexistentes abiertos: #752 (`E2E_QUEUE_COMMAND` sin validar) y #753 (`purge_tenant_rows` sin guardas en `prl` y `alum`).

## 2026-11-17 · `fix(web)`: Playwright sin reintentos en CI (issue #749)

- `apps/web/playwright.config.ts`: `retries: 0` (antes `process.env.CI ? 2 : 0`) y `trace: 'retain-on-failure'` (antes `on-first-retry`, que sin reintentos nunca grababa). Un test que falla y pasa al reintentar ya no se da por bueno en silencio: contradecía la norma de intermitentes (`docs/proceso/e2e-real-ci.md` D5).
- **Verificado**: E2E simulado con `CI=true`: 57 pasados, 53 omitidos (los *specs* reales se saltan sin `E2E_REAL_API`), 0 fallos. Un test temporal que solo pasa al reintentar falla con la configuración nueva y pasa como `flaky` con la antigua (borrado después). **No verificado**: el job de CI en GitHub con la configuración nueva (se verá en este PR) y el E2E real.

## 2026-11-17 · `docs`: especificación del E2E real en el CI (#737), `APROBADA`; paso `E2E-CI` en el plan

- `docs/proceso/e2e-real-ci.md`: job de CI condicionado por diff con agregador «E2E real (API)» (patrón de `ADR-089`), piloto con la suite `core`, plan de medición previo a paralelizar, matriz flujo × rol × cobertura (plantilla y método), política visual y relación con `CS-17`. El usuario resolvió las 15 preguntas `OPEN-E2ECI-01` a `-15` en la opción recomendada el 2026-11-17.
- `PLAN-IMPLEMENTACION.md` 2.3.29: paso `E2E-CI` (`[ ]`) con `E2E-CI-a` a `-e`. `E2E-CI-b` depende de `0.10e-b` y de un ADR previo.
- Hallazgo: `apps/web/playwright.config.ts` tiene `retries: process.env.CI ? 2 : 0`, que reintenta en silencio en el job simulado de hoy (contradice la norma de intermitentes); se trata en el issue #749 (`OPEN-E2ECI-07`).
- Revisión documental (primera ronda: 0 Críticos, 0 Altos, 7 Medios, 8 Bajos, todos corregidos): `web` no tiene perfil en `compose.yaml`, arranca con cualquier `up` sin nombres y chocaría con el servidor de Playwright (se levantan solo los servicios nombrados); un verde exige tests ejecutados (el agregador no basta); con `--retries=0` Playwright no graba trazas (`--trace=retain-on-failure` y *reporter* `json`); el ADR de `E2E-CI-b` debe enmendar `ADR-080 §5.3, punto 4` (con `docker` el soporte es «de mejor esfuerzo, sin CI»); clasificación crítico/ordinario unificada por entrega.
- **No implementado**: ningún subpaso. **No verificado**: lo listado en `§11` de la especificación (p. ej. Podman en `ubuntu-26.04`, tiempo de construcción de la imagen en CI, alcance de descarga de artefactos en repositorio público); la especificación se redactó sin `Bash` y nada se ha ejecutado.

## 2026-11-17 · `docs`: `CLAUDE.md` 2.16.0 (recorte, issue #426); skill `ahorro-de-cuota` y `docs/proceso/normas-detalle.md`

- `CLAUDE.md` pasa de 33.097 a 27.471 B (−17 %; ≈8.000 → ≈6.700 tokens). **El objetivo de ~20 KB no se alcanzó**: lo que queda son reglas duras; bajar más exige quitar reglas y requiere decisión del usuario (candidatos: §2 resumen de ahorro, §6.7, §9 staging, §3 «cierre entre pasos»).
- Texto íntegro movido, sin cambios de contenido, a la skill `ahorro-de-cuota` (ahorro de cuota y caché de prompt) y a `docs/proceso/normas-detalle.md` (colas, PDF, contenedores, Codex, restauración, relanzamiento, suite, E2E, promociones de git). `CLAUDE.md` conserva la regla y la remisión por ancla. Regla 0 y protocolo de arranque de §3 intactos.
- Citas por número a «Ahorro de cuota» repuntadas a la skill en `README` de la landing, `REQ-COM`, `REQ-ALUM`, `REQ-PRL`, `REQ-ACAD` y dos skills. Siguen con la numeración antigua, por ser históricos, `docs/proceso/casos-reales.md` y `docs/proceso/recorte-trazabilidad.md`.
- Versiones `2.14.0` y `2.15.0` de `CLAUDE.md` (#738 y #743) no tienen entrada propia en este fichero: se registran aquí. 2.14.0: skill `espera-e2e` y norma «los E2E deben existir». 2.15.0: correcciones de vigencia (#680).
- **No verificado**: ninguna prueba ejecutable (solo documentación); anclas y citas comprobadas con `grep`.

## 2026-11-17 · `docs`: ADR-090 (parcheo de vulnerabilidades y ventana de mantenimiento), `ACEPTADA`; paso `0.10g` en el plan

- `ADR-090` y su anexo (`docs/adr/`): política de versiones y vulnerabilidades, escaneo de imágenes, parcheo del VPS y ventana semanal de staging (miércoles 20:00-21:00). Aceptada por el usuario el 2026-11-17 resolviendo `OPEN-090-01` a `-12` (todas con la opción recomendada, salvo `OPEN-090-11`: sin instantáneas del proveedor; copia cifrada de **solo los secretos** a S3, sin datos). Pendientes: `OPEN-090-13` a `-19` (entrega E1) y `-20` a `-25` (copia de secretos). Dato verificado: el compromiso de `aquasecurity/trivy-action` (19-20 de marzo de 2026) es real y `v0.36.0` **no** está afectada.
- `ADR-080 §3.3` habla de copias de **datos del producto**; la copia de secretos no lo contradice (la frase «en staging no se ensayan copias» era de `CLAUDE.md §9`, precisión propuesta para 2.15.0 en el PR #743, pendiente de mezcla).
- `PLAN-IMPLEMENTACION.md` 2.3.28: paso `0.10g-a` a `-g` (`[ ]`) y actualización de `1.11d` (`1.11d-b` ya mezclada, #438 cerrado con la opción C). `REQUISITOS` 3.2.36 (fila de `ADR-090`).
- **No implementado**: ningún subpaso de `0.10g`. **No verificado**: lo marcado «NV» en `§7` del anexo (versiones de `dnf` en AlmaLinux 10.2, `cloud.cfg`, instantáneas y consola del proveedor, `buildx` con `push` y `load`, `--ignore-policy` de Trivy, `schedule` fuera de la rama por defecto, protección real de ramas).

## 2026-11-17 · `ci`: suite Pest en 4 shards, `Concurrency` aparte y agregador `Tests (Pest)` (issue #714)

- `ci-api.yml`: el job `Tests (Pest)` pasa a una matriz (`Pest shard 1/4` a `4/4` y `Pest concurrencia`, `fail-fast: false`) y un agregador `Tests (Pest)` (`needs`, `if: always()`) falla si la matriz no termina en `success`.
- `apps/api/composer.json`: script nuevo `test:shard` (`--shard=$PEST_SHARD`, obligatoria); `test:paralelo` y `composer test` no cambian. `apps/api/phpunit.xml` fija `memory_limit=-1` porque Pest no admite `--passthru-php` junto a `--shard` (falla en `--list-tests`).
- `ADR-089` (`ACEPTADA`): sustituye en parte a `ADR-060 §4.1.7` y `CA-060-09` (solo la topología de CI). `SYSADMIN.md` 0.9.7.
- **No verificado**: el tiempo real y el comportamiento del agregador solo se ven en el CI del PR.

## 2026-11-16 · `infra`: `DefaultInstance=1` en `api@.container` para que la API arranque con el host (issue #707)

- **Fix #707 (Alto)**: sin `DefaultInstance=`, Quadlet no generaba `api@1.service` en `default.target.wants` y tras reiniciar el host la API no arrancaba. Comprobado con el generador real (Podman 5.7).
- `infra/test-install-env.sh`: con el generador, `default.target.wants` debe contener `api@1` y el resto de la pila; falla si se quita `DefaultInstance=1`.
- `SYSADMIN.md §4c` y `RUNBOOK.md §3b.9`: qué esperar tras un reinicio y cómo comprobarlo.
- **No verificado**: no desplegado ni reiniciado el host con este cambio.
- Versiones: `SYSADMIN.md` 0.9.5, `RUNBOOK.md` 0.3.29.

## 2026-11-16 · `infra`: SELinux desactivado solo en Traefik para leer el socket de Podman bajo `enforcing`, provisional hasta `0.10e-d` (issue #705)

- **Fix #705**: con SELinux en `enforcing`, Traefik no se conecta al socket de Podman (`permission denied while trying to connect to the docker API`) y no descubre routers; con `permissive` funcionaba (comprobado a mano el 2026-11-16, antes de este cambio; este cambio no está desplegado ni verificado). `infra/quadlet/traefik.container` añade `SecurityLabelDisable=true` (el generador de Quadlet emite `--security-opt label=disable`). Solo Traefik; el resto sigue confinado. Añade también `NoNewPrivileges=true` y `DropCapability=ALL` (**no verificados con Traefik real**; si no arranca o no descubre routers, se retiran antes de tocar nada más) y quita `,Z` del montaje del socket. Provisional hasta el proxy de socket de `0.10e-d`. Decisión del usuario, 2026-11-16.
- `infra/test-install-env.sh`: comprueba que solo `traefik.container` lleva la opción y, con generador, que solo el `ExecStart` de `traefik.service` lleva `label=disable`.
- `ADR-088 §5.3` (riesgo y mitigación), `SYSADMIN.md §4c` y `RUNBOOK.md §3b.9`.
- **No verificado**: no desplegado; falta comprobar en el VPS con `enforcing` que Traefik descubre los routers.
- Versiones: `SYSADMIN.md` 0.9.4, `RUNBOOK.md` 0.3.28; `ADR-088` sigue en `PROPUESTA`.

## 2026-11-16 · `infra`: reglas de los routers sin espacios ni barra invertida, que Quadlet descartaba (issue #701)

- **Fix #701 (Alto)**: el generador de Quadlet (Podman 5.8) descarta en silencio un `Label=` con espacios o `\.` y trunca en el primer espacio, así que los routers `plataforma-web` y `plataforma-api` de los centros no existían. Reglas reescritas con `&&` sin espacios y `[.]`; `__TENANCY_BASE_DOMAIN_ESCAPED__` genera `centros[.]adagiox[.]eu` (el nombre del *token* no cambia).
- `infra/test-install-env.sh`: comprobación estática de `Label=`, texto exacto de las tres reglas renderizadas y, si hay generador de Quadlet, `--dryrun` que exige las reglas completas en el `ExecStart`.
- `OPEN-088-06` en `ADR-088`, **cerrada como prevista**: `panel.<dominio>` solo tiene *router* para `/api/platform`; el de su SPA (fila 4 de `REQ-BO/operacion.md §0.2`) es del paso de interfaz, `apps/backoffice`, y el *backoffice* se opera solo por API hasta `1.7`/`1.9` (`OPEN-BO-08`).
- **No verificado**: la parte con Traefik real hasta desplegar.

## 2026-11-16 · `infra`/`docs`: lista blanca de IP también para las rutas de los centros, cerrada por defecto (issue #693, `OPEN-STG-09`)

- **Fix #693 (Media)**: la lista blanca de Traefik solo protegía el *backoffice*. Nuevo *token* `__TENANT_ALLOWED_IPS__` (variable `TENANT_ALLOWED_IPS`, 12.º de `install.sh`) y un middleware propio por unidad: `tenant-ipallowlist` en `plataforma-api` (`api@.container`) y `tenant-ipallowlist-web` en `plataforma-web` (`web.container`), para que la web no dependa de `api@`; el del *backoffice* no cambia.
- **Cerrada por defecto** (`INV-002`, decisión del usuario del 2026-11-16): `install.sh` aborta si la variable falta o está vacía, y valida IP/CIDR (IPv4 e IPv6) como la del *backoffice*. Producción debe fijarla a `0.0.0.0/0,::/0` de forma explícita.
- `infra/test-install-env.sh` comprueba la sustitución, el aborto por ausencia, vacío y CIDR inválido, y que los routers de los centros y el del *backoffice* llevan cada uno su middleware.
- Revisión: validador de listas de IP endurecido en bash (rechaza `:`, `::::`, `a:b`, comas vacías, más de un `::`, grupos fuera de 1-4 hex); la redirección `:80`→`:443` responde antes de la lista blanca (aceptado en staging, `ADR-088`).
- **No verificado**: no desplegado ni probado con Traefik real (web cerrada con `api@` parada, IP real del cliente, 200/403).
- Versiones: `SYSADMIN.md` 0.9.3, `RUNBOOK.md` 0.3.27, `README.md` 2.6.56 (sin cambio propio); `ADR-088` sigue en `PROPUESTA`.

## 2026-11-16 · `infra`/`docs`: ayuda de `install.sh` con `restart` de migrate y `start` de unidades generadas; `CS-08` repetido (issues #698, #695, #696)

- **Fix #698 (Alto)**: `plataforma-migrate` es `oneshot` con `RemainAfterExit`; ya activa, `systemctl --user start` no ejecuta el contenedor y las migraciones del tag nuevo no correrían. La ayuda de `install.sh`, `SYSADMIN.md §4c` y `RUNBOOK.md §3b.2`/`§3b.9` indican ahora `daemon-reload`, `restart plataforma-migrate.service` y comprobar `Result=success` antes de reiniciar API y *workers*.
- **Fix #695 (Baja)**: las unidades generadas por Quadlet no admiten `enable`; la ayuda usa `start` (incluida `mailpit.service` con `--with-mailpit`). `infra/test-install-env.sh` comprueba que la salida no contiene `enable --now` ni `start plataforma-migrate` y sí `restart plataforma-migrate`.
- **#696 desplegado**: con `pcntl` en la imagen, parada de `worker` en 0,6 s y de `worker-long` en 0,9 s (antes 130,9 s y 620,8 s).
- **`CS-08`, 2.ª ejecución** (VPS de staging, verificado a mano): reversión `sha-5072b79` → `sha-ba00db4` en 23,2 s y avance en 27,2 s; corte en los *backends* ~2,9 s y ~2,8 s, a través de Traefik ~6,1 s y ~3,1 s; un trabajo encolado por la versión anterior lo procesó la nueva (`jobs=0`, `failed_jobs=0`). **Salvedades** en `RUNBOOK.md §3b.9`: el trabajo es un *closure* consumido con `queue:work --once`, no por el *worker* de systemd; ambas versiones comparten esquema y casi todo el código; sin migraciones pendientes (no se probó una migración real); los *workers* del destino de reversión (sin `pcntl`) se pararon con `SIGKILL` a mano; sondeo desde el propio VPS.
- **No ejecutado**: `CS-17`, `CS-19` y `CS-02` completo; #693 sigue abierto.
- Versiones: `SYSADMIN.md` 0.9.1, `RUNBOOK.md` 0.3.25, `README.md` 2.6.56 (sin cambio propio).

## 2026-11-16 · `infra`/`docs`: staging en un VPS con Podman sin privilegios, `0.10e-c` tramos 1-3 (`ADR-080`, `ADR-087`, `ADR-088`; issues #685, #690, #693)

- **Tramo 1** (#689, mezclado) y **tramo 2** (#692, mezclado): `install.sh --user`, rutas por modo, migraciones con `--database=pgsql_owner`, plantillas de unidades con sustitución de tokens y Traefik en red `host` con *backends* en `127.0.0.1` (la IP real del cliente para la lista blanca del *backoffice*). Staging promocionado por avance rápido a `a1f27d2`.
- **Tramo 3** (rama `chore/0-10e-c-t3-cierre`): Mailpit opcional (`install.sh --with-mailpit`, `ADR-087`, `ACEPTADA` contra la recomendación de `architect`; interfaz solo por túnel SSH, no cierra `CS-19`); `ADR-088` (`PROPUESTA`: red `host`, tokens de `install.sh`, dominios `centros.adagiox.eu` y `panel.adagiox.eu`); documentación: `SYSADMIN.md §4c`, `RUNBOOK.md §3b.9`, `ARCHITECTURE.md §4.1b` (entornos), `CLAUDE.md §9` y `§11` (staging, datos sintéticos).
- **Verificado a mano el 2026-11-16 en el VPS** (sin prueba automatizada): siete contenedores `healthy` con `sha-a1f27d2`, 130 migraciones, S3 real del proveedor, lista blanca del *backoffice* (200/403), corte del conjunto API + web + Traefik al redesplegar de unos 26 s, y `CS-01` (por el usuario). Los certificados son de **pruebas**.
- **No ejecutado**: `CS-02` completo, `CS-08`, `CS-17` y `CS-19`; la unidad de Mailpit no se ha arrancado con Quadlet real (sin probar el envío ni la interfaz por túnel); #693 (lista blanca de los centros) abierto.
- **No ejecutado**: `CS-02` completo (`main` sigue en `12a9834`), `CS-08` (reversión medida), `CS-17` (E2E real), `CS-19` (relay SMTP real); `CS-05`, `CS-06`, `CS-07` y `CS-09` sin evidencia registrada. El estado de datos es de 0 centros y 0 usuarios (`demo:seed` es de `1.15b`).
- **Hallazgo abierto #693**: la lista blanca de IP solo cubre el *backoffice*, no los routers de los centros (`OPEN-STG-09`).
- Versiones: `CLAUDE.md` 2.13.1, `README.md` 2.6.56, `ARCHITECTURE.md` 2.5.14, `SYSADMIN.md` 0.9.0, `RUNBOOK.md` 0.3.24, `REQUISITOS` 3.2.35. Los ADR son inmutables y no se tocan.

## 2026-11-16 · `ci`/`docs`: preparación del flujo `develop` → `staging` → `main`, `0.10e-a` (`ADR-080 §4`; issue #686)

- **Gancho** `.claude/hooks/block-protected-branch.sh` reescrito: `staging` pasa a ser rama protegida para `commit`; bloquea `push` forzado (`--force`, `-f`, `--force-with-lease`, refspec con `+`), `--mirror`, `--all`, destinos con comodín o expansión y todo destino `develop`, `staging` o `main` que no sea `<sha de 40 hex>:refs/heads/<rama>`; une continuaciones de línea, reconoce opciones globales de `git` y el cambio de rama dentro del mismo comando. Arnés de pruebas nuevo `.claude/hooks/test-block-protected-branch.sh` (105 casos; `CS-01`). Límites conocidos documentados en `RUNBOOK.md §3c`.
- **Skills** `espera-ci` y `pr-check`: nunca *squash* con base `staging` o `main`, nunca borrar la rama de origen de un PR cuyo origen sea `main` o `staging`; la reconciliación y los arreglos urgentes se mezclan a mano con *merge commit*.
- **CI**: `staging` solo en `pull_request.branches` de `ci-api`, `ci-web`, `ci-landing`, `dependency-scan` y `build-images`. **Retención de imágenes** (`ADR-080 §4.5`, que el ADR decía «no cambia» y la retención se especifica aquí, según su propio §4.5): `actions/delete-package-versions` aplicaba `ignore-versions` al digest y no a las etiquetas, así que no protegía nada, tampoco las `vX.Y.Z` (defecto anterior a este paso); se sustituye por `.github/scripts/purgar-imagenes.sh` (`gh api` + `jq`), que conserva las 10 versiones más recientes, las `vX.Y.Z`, los `sha-<7>` de `staging` y `main` y los manifiestos hijos sin etiqueta creados a menos de 120 s de una versión conservada, con prueba en `--dry-run` (15 casos). **Sin verificar contra GHCR real**: permisos de `GITHUB_TOKEN` y endpoint.
- **Reconciliación** `main` → `develop` (PR #687, *merge commit*): `main` ya no tiene nada que `develop` no tenga.
- **Documentación**: `CLAUDE.md` 2.13.0 (§4 con las tres ramas, promociones, arreglo urgente y gancho; la fila de runtime pasa a `0.10e-b` y `ADR-080` figura como `ACEPTADA`), `CONTRIBUTING.md`, `RUNBOOK.md §3c` (promoción y arreglo urgente), `SYSADMIN.md`.
- **Revisión**: Codex no estuvo disponible (cuota de OpenAI agotada hasta el 2026-12-02); revisó `security-reviewer` (régimen de respaldo de `ADR-050`): sin Críticos ni Altos; 3 Medios (continuaciones de línea, `--mirror`/comodines, retención) y 2 Bajos corregidos; 1 Bajo rechazado (`B-3`, comprobar en el gancho que el `sha` está en `develop`: ya es un paso del procedimiento).
- Versiones: `CLAUDE.md` 2.13.0, `PLAN-IMPLEMENTACION.md` 2.3.25, `README.md` 2.6.50, `SYSADMIN.md` 0.8.27, `RUNBOOK.md` 0.3.18, `CONTRIBUTING.md` 0.3.4, `REQUISITOS` 3.2.34 (corrección menor). `ADR-080 §4.5` es inmutable y no se edita: su «`build-images.yml` no cambia» se refiere a la construcción de imágenes, y el propio §4.5 deja la retención «a especificar en 0.10e»; el cambio queda registrado aquí.
- **Sin dueño aún**: `ADR-080 §11` pide que `CLAUDE.md §9` y `§11` nombren también staging (solo datos sintéticos, destruible) y `ARCHITECTURE.md` (entornos); se asigna a `0.10e-c`, tramo 3.
- **Pendiente**: crear la rama `staging` (por avance rápido desde `main`, tras crear el usuario las reglas de protección en GitHub; el *token* actual da 403) y verificar `CS-01` y `CS-02` contra el remoto.

---

## 2026-11-14 · `docs`: ronda de decisiones de la ola 1 (ADR-078, 079, 080, 082, 083 aceptadas; S-2, REQ-CALIF, REQ-INF y REQ-ACAD §1.13-a/-b aprobados)

- **ADR aceptados** (siguen abiertas sus preguntas no bloqueantes y las condiciones jurídicas antes de datos reales): `ADR-078` (motor PDF; `OPEN-PDF-03` = P1), `ADR-082` (firma por niveles; `OPEN-FIRMA-02` y `-15`), `ADR-083` (S3 en producción; `OPEN-STO-03` = un bucket con prefijo por centro, sin cuenta de prueba por ahora, P-15 y P-16 no son condición), `ADR-080` (staging; AlmaLinux o Rocky, Podman sin privilegios, lista blanca de IP) y `ADR-079` (notificaciones; `OPEN-079-02`, `-05`, `-06` y `-09`).
- **Especificaciones aprobadas**: `REQ-CORE/almacen-objetos.md` (`S-2`), `REQ-CALIF` (`OPEN-CALIF-01` a `-09`, `-12`, `-20` a `-24` y `-26`), `REQ-INF` (`OPEN-INF-01` a `-11` y `-22`; `ADR-085` encargado, sin escribir), `REQ-ACAD/asistencia.md` solo `1.13-a` y `1.13-b` (`1.13-c` parado hasta `ADR-084`, aplazado). `REQ-COM`: bloqueantes de arquitectura decididas (`OPEN-COM-03`, `-04`, `-06`, `-13`, `-14`, `-18`, `-20`), aprobación pendiente. `1.15a-b`: `OPEN-UI-03` y `-04`.
- `REQUISITOS §5.5` y `§5.50`: dependencias corregidas (`OPEN-CALIF-01`, `OPEN-INF-02`).
- **Sin decidir**: `ADR-077`, `ADR-081`, `REQ-SEED` (`OPEN-SEED-04`), `OPEN-COM-28` (técnica), `ADR-084`, `ADR-085`, `OPEN-ACAD-56` (revisión de `architect`).
- Ningún cambio de código ni de infraestructura; no se contrata nada.

---

## 2026-11-14 · `feat(web)`: capa visual de la interfaz, `1.15a-a` (`REQ-CORE`, `ADR-064`; issues #431 y #674)

- **T1 (tokens y radio)**: `--radius` de 2 px y toda la escala `--radius-xs` a `-4xl` igual a `var(--radius)`; tokens `--shadow-auth-panel`, `--scrim-auth`, `--on-scrim`, `--auth-panel-width` y `--auth-visual-min-height`. Los componentes vendorizados de `components/ui/` y las vistas que llevaban sombra se ajustan a la escala de radios y a la lista cerrada de sombras (`RN-UI-16`, `RN-UI-17`). Tests de arquitectura (`CA-UI-001` a `-008`, `-023`) y de contraste del velo.
- **T2 (pantalla «Panel»)**: `PublicAuthShell.vue` pasa a la disposición «Panel» (`RN-DS-26`, `RN-DS-27`): región visual a la izquierda con imagen del centro o ilustración SVG original (`public/auth/illustration.svg`) y bienvenida genérica sobre un velo; panel de 360-460 px con sombra desde `md`; en móvil, franja superior sin sombra. Selector de idioma público en el pie. Claves `auth.shell.*` y `auth.login.lead` en los cuatro idiomas.
- **Idioma de las pantallas públicas** (`RN-UI-15`, amplía `CA-AUTH-063`, `OPEN-UI-12` = A): elección guardada si es un idioma activo → navegador ∩ activos → idioma por defecto. La resolución automática no persiste `plataforma.locale` (`applyLocale`; solo la elección explícita usa `setLocale`, #674).
- Documentación: `docs/design-system.md` (§4, §10.7, §11, §13, §22 y nuevo §23, registro de recursos gráficos), `docs/i18n.md`, `docs/modulos/REQ-AUTH/funcional.md §1.6`.
- Pendiente de `1.15a-b` (texto de bienvenida personalizable, crítico) y de la imagen `sign-in` de la landing (`CA-UI-025`).

## 2026-11-14 · `docs(landing)`: U6 revisada, programa de startups de Anthropic (issue #579)

- `ADR-072 §11` U6: anotado el estado del programa (cohorte llena, sin requisitos publicados, créditos solo en la API de primera parte, vía VC). Sin cambios en la landing ni en ninguna decisión.


## 2026-11-14 · `fix(landing)`: primer despliegue real de la landing (issues #663 y #666; PR #660, #664 y este)

- **Primer despliegue real hecho el 2026-11-14**: `adagiox.com` sirve la landing (en inglés en `/` y en `/es/`, `/de/`, `/fr/`) con las cabeceras de `ADR-072 §4.4`, y `www`, `.es`, `.eu` y `.org` redirigen con 301 por reglas de zona. El primer intento falló por reglas de nombre de host en `_redirects` (#663, corregido en #664); el segundo se completó pero su smoke test dio un 404 transitorio (#666).
- `deploy.sh`: la primera petición del smoke test se reintenta (10 intentos, 6 s). `wrangler.jsonc`: `preview_urls: false`.
- Fuera del repositorio: *Always Use HTTPS* activado en la zona `adagiox.com`.
- `build-images.yml` (#668, PR #669): el gate `require-ci-green` contaba sus propios check runs en curso y bloqueaba toda etiqueta `v*`; ahora los excluye por `run_id`. **Primera etiqueta `v0.1.0` (2026-11-14, sobre `main` `12a9834`)**: gate en verde y publicadas `plataforma-api` y `plataforma-web` en GHCR. La primera `v0.1.0` (sobre `5a8586a`) falló en el gate y se borró y recreó sin haber publicado nada.
- Fuera del repositorio (detalle en `apps/landing/README.md` y `ADR-086 §4`): DMARC `p=quarantine` en `.com`; MX nulo, SPF `-all` y DMARC `p=reject` en `.es`, `.eu` y `.org`; CAA con `iodef` en las cuatro zonas; *Always Use HTTPS* y TLS mínimo 1.2; 2FA en Arsys, Cloudflare y GitHub; reversión del Worker probada a nivel de API.
- **Sin hacer** (lista canónica en `memory.md`): el DS de DNSSEC en Arsys (ticket abierto) y después DNSSEC en `.es`, `.eu` y `.org`; `npx wrangler rollback` con el token de CI; el HSTS a un año (hacia el 2026-11-21); DMARC de `.com` a `reject`; `security.txt` (diferido por `ADR-073`); y, del usuario, el bloqueo de transferencia de los dominios y *Certificate Transparency Monitoring*.

## 2026-11-14 · `docs(landing)`: DNS en Cloudflare, dominio del ápice y `ADR-086` (issue #579; PR #660 y este)

- `ADR-086` (`ACEPTADA`): se mantiene Cloudflare pese a los bloqueos de LaLiga (riesgo aceptado, salida a Netlify documentada), cuarto dominio `adagiox.org` en lugar de `.net`, estado del DNS y permisos del token. Sustituye en parte a `ADR-072 §4.7`/`OPEN-072-02` y a `§1.1`/`§4.3` (`.net`).
- `apps/landing/wrangler.jsonc`: `custom_domain` del ápice `adagiox.com` (PR #660); `README.md` con los registros y servidores de nombres previos para la reversión y con las redirecciones por reglas de zona; `SYSADMIN.md §4b` corregido (permisos del token con los roles actuales de Workers, `.org`, DNSSEC pendiente del DS).
- Cambios fuera del repositorio, ya hechos: las cuatro zonas dadas de alta en Cloudflare; `adagiox.com` y `adagiox.eu` `active` y con las redirecciones 301 comprobadas con `curl`; `adagiox.es` y `adagiox.org` con la regla creada pero **sin comprobar** (esperaban la propagación de los servidores de nombres); DNSSEC activado en `.com` en `pending`.
- **No desplegado ni probado**: el despliegue sigue apagado; la asociación del dominio, el `rollback` y el DS de DNSSEC en Arsys no se han verificado.

## 2026-11-13 · `docs(proceso)`: ola 1 de arquitectura y especificación, solo documentación (`ADR-077` a `ADR-083`; PR #636 a #649)

- **Solo documentación: no hay código, migraciones ni cambios de comportamiento, y nada de lo que sigue está decidido, aceptado ni implementado.** Catorce ramas con su PR, abiertos y sin mezclar al escribir esto: siete ADR en `PROPUESTA`, cada uno en su PR (#636 a #642), siete especificaciones en `PROPUESTO` (#643 a #649) y esta rama de ficheros compartidos. Guion: `docs/proceso/ola1-arquitectura-2026-11.md`.
- ADR en `PROPUESTA`: `ADR-077` purga física de tenant (#636); `ADR-078` motor de renderizado PDF, WeasyPrint en servicio propio (#637); `ADR-079` notificaciones y comunicaciones (#638); `ADR-080` staging, rama y *runtime* de contenedores (#639); `ADR-081` pasarela de pago y SEPA (#640); `ADR-082` firma digital y apoderado (#641); `ADR-083` proveedor S3 de staging y producción y expediente de cumplimiento `docs/cumplimiento/` (#642). `ADR-084` (asistencia sin conexión) y `ADR-085` (datos de categoría especial de 0-3) quedan **reservados, sin redactar**.
- Especificaciones en `PROPUESTO`: `S-2` almacén de objetos (#643); `1.13` asistencia (#644); `1.15a` capa visual (#645); `1.15b` `REQ-SEED` (#646); `1.16`-`1.17` `REQ-CALIF` (#647); `1.18` `REQ-INF` (#648); `1.19` `REQ-COM` (#649). Ninguna está aprobada ni lista para `implementer`.
- Ficheros compartidos de esta rama: `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` 3.2.31 (solo el índice de `§18`, «Decisiones abiertas vivas», cabecera e historial; el cuerpo de requisitos no se toca), `PLAN-IMPLEMENTACION.md` 2.3.23 (pasos nuevos y particiones `1.13-a1`..`-c`, `1.15a-a`/`-b`, `1.15b-a`..`-c`, `1.16-a`..`-d`, `1.17-a`/`-b`, `1.18-a1`..`-e2`, `1.19a-1`..`1.19g`, `1.23b-a`..`-c`, `0.10e-a`..`-e`, pasos `P` y `C-2`), `README.md` 2.6.47 y `memory.md`. `ARCHITECTURE.md`, `SYSADMIN.md`, `RUNBOOK.md`, `SECURITY.md`, `PRIVACY.md`, `CLAUDE.md` y `.claude/` **no se modifican**: se actualizarán al implementar o aceptar cada ADR.
- Correcciones de cifras en el plan: `S-2` son 13 llamadas directas al disco (no 16) y `1.23b` son 66 tablas con `tenant_id` y 261 claves foráneas (no 31 y 85). Marcas de `1.11` y `1.14` alineadas con `memory.md`.
- Decisiones del usuario recogidas (2026-11-12/13): asistencia partida en cuatro entregas; `1.15a-a` y `1.15a-b` antes de `1.15b`; cada módulo trae su bloque de `REQ-SEED`; cola `calif-pdf` en último puesto tras `notify-bulk`; `EnrollmentRoster` y el registro único de vetos de `alum` se construyen en `1.13-a1`.
- Proceso: Fable 5.2 se quedó sin créditos durante la ola; las especificaciones B6 (`REQ-INF`) y B7 (`REQ-COM`) y los correctores se hicieron con Opus.
- **Sin comprobar**: ninguna cifra o afirmación de los ADR sobre proveedores, licencias o rendimiento se ha ejecutado o verificado en esta rama; cada documento lista lo suyo en su apartado de fuentes y hallazgos.

## 2026-11-12 · `feat(files)`: S-1b, E2E contra Garage y retirada de MinIO (`ADR-076`; cierra #38 y #613, resuelve #625)

- Retirados MinIO (servicio y volumen `minio-data` de `compose.yaml`, `infra/quadlet/minio-data.volume`, variables `MINIO_ROOT_*`) y el servidor S3 falso `e2e-fake-s3.php`. `api` y `worker` apuntan a Garage y `compose` exige `GARAGE_ACCESS_KEY_ID`, `GARAGE_SECRET_ACCESS_KEY` y `GARAGE_BUCKET` sin valor de reserva (issue #613, credencial `minioadmin`). Quien tuviera MinIO sigue el procedimiento de migración de `SYSADMIN.md` (el borrado del volumen local lo ejecuta cada desarrollador).
- Firma de URL de marca, exportaciones e informes de importación por `PrivateObjectStore` (endpoint de firma, tope de 15 minutos, aislamiento por centro): resuelve #625.
- Los scripts de E2E real y `landing-shots.sh` levantan e inicializan Garage solos (`apps/web/scripts/lib/e2e-garage.sh`); los specs descargan las URL firmadas sin reescribir el *host*.
- E2E nuevo de la fotografía del alumno (`alum-photo-real.spec.ts`): imagen sintética, descarga de Garage, bytes reprocesados, firma alterada `403`, sustitución y borrado. La descarga del CSV de las exportaciones se comprueba de verdad (`alum-enrollments-real`, `alum-screens-real`, `alum-group-change-real`); desaparecen las ramas «no probada». Cubre lo que dejó pendiente `1.15-d`.
- Decisión de la pregunta 4 de `ADR-076 §10`: el test de conformidad del almacén corre en todo PR (como ya hace el job `Conformidad del almacén (Garage)`).
- Documentación viva: `ARCHITECTURE.md`, `RUNBOOK.md`, `SYSADMIN.md`, `apps/landing/README.md` y `operacion.md` de `REQ-PRL`, `REQ-FAM-UNIT` (con `files.signed_url_max_ttl_minutes`), `REQ-ALUM`, `REQ-CORE`, `REQ-AUTH` y `REQ-PERM`; `CA-ALUM-072` en `REQ-ALUM/funcional.md`. Aprobados por el usuario el 2026-11-12 (`ADR-076 §7.2`, sustitución mínima de MinIO por Garage): `CLAUDE.md §1` y `§3` (versión 2.11.4), `.claude/agents/verificador.md` y `.claude/skills/frontend-spa/SKILL.md`.
- **No cubierto por Garage** (`ADR-076 §2.3`): TLS, versionado, *Object Lock*, cifrado en servidor, ciclo de vida y límites del proveedor; se verifican en *staging*.
- Guarda de entorno en `ensure_garage` (`apps/web/scripts/lib/e2e-garage.sh`): aborta con código 2 si el `APP_ENV` de `plataforma-api` no es `local` ni `testing`, sin tocar nada; el E2E de alumnado deja `api` y `worker` recreados con `FILESYSTEM_DISK=s3` hasta el siguiente `compose up` sin esa variable.
- **Cambio de flujo de desarrollo**: `compose` exige en todos los perfiles, también el reducido, las cinco variables `GARAGE_*` (`GARAGE_RPC_SECRET`, `GARAGE_ADMIN_TOKEN`, `GARAGE_ACCESS_KEY_ID`, `GARAGE_SECRET_ACCESS_KEY` y `GARAGE_BUCKET`). Quien tenga un `.env` sin ellas rompe el arranque de `compose` en todos los perfiles hasta que las añada.
- Recuento de E2E real de alumnado: `alum-photo-real` (5 tests HTTP); los HTTP de alumnado son 16 (3 + 8 + 5) y los de navegador 14.

## 2026-11-11 · `feat(files)`: S-1a, Garage, URL firmadas y test de conformidad (`ADR-076`)

- Servicio `garage` (perfil `full`, imagen `v2.5.0` fijada por digest), `infra/garage/garage.toml` e `init.sh` idempotente; MinIO y el servidor S3 falso siguen hasta `S-1b`. Experimento previo: `docs/proceso/experimento-garage-s1a.md`. **Cambio de flujo de desarrollo**: `compose` exige ahora `GARAGE_RPC_SECRET` y `GARAGE_ADMIN_TOKEN` en `.env` (véase `.env.example`), también en el perfil reducido; quien tenga un `.env` anterior debe añadirlas o `podman compose` falla en todos los perfiles.
- Disco `s3`: sumas de verificación `when_required`; `AWS_URL_SIGNING_ENDPOINT` (firma con el *endpoint* del navegador, operación con el interno) y tope global `FILES_SIGNED_URL_MAX_TTL_MINUTES` (15) en `PrivateObjectStore`. En `production` y `staging`, si `AWS_URL_SIGNING_ENDPOINT` se define debe ser `https://`; si no, `PrivateObjectStore` lanza `RuntimeException` (falla en cerrado). **Limitación conocida (#625)**: el tope y el *endpoint* de firma solo cubren `PrivateObjectStore`; tres llamadas directas a `Storage` (`DataExportsController`, `UserImportResource`, `BrandingAssetUrlSigner`) siguen sin ellos hasta `S-1b`/`S-2`.
- Test de conformidad `tests/StorageConformance` (grupo `storage-conformance`, `composer test:conformance`, fuera de `composer test`, se salta sin `STORAGE_CONFORMANCE_ENABLED=1`) y job `Conformidad del almacén (Garage)` en `ci-api.yml` (todo PR y `develop`; no *check* requerido). Renovate sube juntos el digest de `compose.yaml` y el de CI.
- Discrepancia con `ADR-076 §5.4`: Garage responde `400` (no `403`) a una URL caducada; el test acepta ambos.
- Documentación: `SYSADMIN.md`, `ARCHITECTURE.md §2` y `§4.1`, `RUNBOOK.md §2.1`. Los manuales y `operacion.md` de módulo que mencionan MinIO se actualizan en `S-1b`.

## 2026-11-11 · `feat(alum)`: 1.15-d pantallas y E2E de alumnado (`REQ-ALUM-001`; criterios `CA-ALUM-070`, `-071` y `-072`)

- SPA `alum` (módulo web nuevo): T1 listado de alumnado con filtros en la URL, ficha y fotografía; T2 matrículas en la ficha (alta, baja con fecha y motivo, anulación), lista de clase con exportación y solicitudes de cambio de grupo (solicitar, aprobar, rechazar con nota obligatoria, cancelar; la propia solicitud no se aprueba). Vínculos de tutor y consentimientos de imagen se piden bajo demanda porque su lectura se audita. Con el curso de solo lectura no hay acciones de escritura y se puede exportar (`RN-ACAD-42`). Textos en es-ES, en, de y fr.
- T3 E2E de navegador contra la API real: `alum-screens-real` (8) y `alum-group-change-real` (6), 14 tests de navegador, más 11 HTTP de `alum-students-real` y `alum-enrollments-real`; `npm run test:e2e:real:alum` en dos invocaciones de Playwright.
- **No probado**: la descarga del CSV desde S3 (la exportación se acepta con `202`, el fichero no se descarga) y el E2E de la fotografía; aplazados a la entrega `S-1b` de `ADR-076`, cuando exista un S3 real con firma.
- Documentación: `REQ-ALUM` (`funcional.md` cabecera, §10, §11.8 y §15; `api.md §1`; `permisos.md`; `operacion.md §9`), manuales de secretaría, docente y dirección, `SYSADMIN.md` y `README.md`. Contradicción corregida antes (issue #614): la ficha no lleva `guardians[]` ni `emergency_contact`, se leen de `fam_unit`.
- Tests: `CA-ALUM-070` (Vitest), `-071` (foco en diálogos en navegador real; 320 px en navegador real solo en `/alumnado`, `/alumnado/listas` y `/alumnado/cambios-de-grupo`: la ficha y los diálogos de matrícula no se comprueban a 320 px en E2E y no hay comprobación automática tipo axe) y `-072`.
- **Límites**: no hay pantalla para asignar el primer grupo a una matrícula sin grupo (issue #621); sin curso resuelto no hay acciones ni exportación y las pantallas avisan. Correcciones de revisión: la lista de clase envía el curso efectivo (`GET /enrollments` lo exige), la foto se retira a los 5 minutos como máximo y la ficha recarga al cambiar de alumno.

## 2026-11-11 · `docs(almacenamiento)`: ADR-076 almacenamiento de objetos (`ACEPTADA`)

- `ADR-076`: la API S3 es el contrato único (Flysystem S3 tras el almacén privado); Garage, fijado por versión y digest, sustituye a MinIO y al servidor S3 falso solo en desarrollo, CI y E2E (nunca en servidores); `TenantObjectStore` en `App\Support\Files` con el prefijo del centro impuesto por la implementación y test de arquitectura; endpoint de firma, sumas de verificación `when_required` y test de conformidad; inventario de limpieza. Concreta `ADR-013` y `ADR-068 §5.3`; sustituye en parte a `ADR-030`, `ADR-037` y `ADR-033 §9` (solo el mecanismo `TenantStorage`; la regla del prefijo se mantiene). Proveedor de producción y cumplimiento, fuera (expediente aparte). Requisitos 3.2.30.

## 2026-11-11 · `feat(alum)`: 1.15-c, tramo T2b, fotografía del alumno (`REQ-ALUM-001`)

- `alum`: `StudentPhotoService` (subir/sustituir, baja y URL firmada) y tres endpoints `/students/{id}/photo` (`PUT` y `DELETE` con `alumno.actualizar`, `GET` con `alumno.leer` acotado por ámbito); `ImageSanitizer` solo JPEG y PNG, errores `422 alum.photo.*`, `recordRead` con alias `alum_student_photo`, límite de 300 lecturas por hora, `config/alum.php` clave `photo`.
- La ficha devuelve solo `has_photo` (decisión del usuario 2026-11-11); la baja del alumno purga su foto viva. Sin job de huérfanos (pendiente, `operacion.md`).
- `AR-10` ampliado a `StudentPhoto` y `StudentPhotoService`; textos en es-ES, en, de y fr; OpenAPI (22 operaciones de `alum`).
- Documentación: `REQ-ALUM` (`api.md §1` y `§4`, `funcional.md §4.6`, `operacion.md`, `permisos.md`).
- Corrección `d64f996` y posterior: el objeto de una foto sustituida o dada de baja se borra tras confirmar la transacción (`DB::afterCommit`) y `purgeLive` registra el fallo de borrado (`alum.photo.object_delete_failed`, sin la clave).
- Tests: `CA-ALUM-018c`, `-056` a `-058` (`StudentPhotosApiTest`), `-063` (22 rutas).

## 2026-11-11 · `feat(alum)`: 1.15-c, tramo T2a, solicitudes de cambio de grupo (`REQ-ALUM-003`)

- `alum`: `GroupChangeService` y seis endpoints `/group-change-requests` (listado, alta, detalle, aprobación, rechazo, cancelación; `matricula.leer`/`actualizar`/`aprobar`); `EnrollmentService::moveToGroup()` como único camino sancionado para cambiar el grupo de una matrícula (`RN-ALUM-43`); resolutores `grupo` (por la matrícula) y `unidad_familiar` (vacío, explícito) de `matricula` también para `GroupChangeRequest` (`RN-ALUM-46`). `decision_note` obligatoria al rechazar.
- Veto (`RN-ALUM-47`, decisión del usuario 2026-11-11 = B): un grupo con solicitudes `pendiente` de origen o destino no se borra (`acad.dependents.group_change_requests`).
- Textos en es-ES, en, de y fr; OpenAPI (19 operaciones de `alum`); `AR-10` ampliado a `GroupChangeRequest` y `GroupChangeService`.
- Documentación: `REQ-ALUM` (`RN-ALUM-47`, `api.md §3`, `operacion.md`), `REQ-ACAD` (`RN-ACAD-21`, `§7.2`, `api.md`).
- Tests: `CA-ALUM-018c`, `-037` a `-039`, `-050` a `-055`, `-063` (19 rutas) y el veto (`GroupChangeRequestDeletionVetoTest`).

## 2026-11-11 · `feat(alum)`: 1.15-c, tramo T1, datos de cambio de grupo y fotografía (`REQ-ALUM-003`, `#602`)

- `alum`: `UNIQUE (tenant_id, academic_year_id, id)` en `enrollments` (`CONCURRENTLY` + `USING INDEX`, #602); tablas `group_change_requests` (FK compuestas a matrícula y grupos del mismo curso académico, `decided_by` con FK compuesta, `CHECK` de estado, decisión y no autoaprobación, único parcial de pendiente por matrícula, disparador `academic_year_write_guard`) y `student_photos` (una viva por alumno, `image/jpeg` e `image/png`); modelos `GroupChangeRequest` y `StudentPhoto` (política `Selective`, alias `alum_group_change_request` y `alum_student_photo`) y sus factorías. Sin servicios, rutas ni interfaz (T2).
- `docs/modulos/REQ-ALUM`: `OPEN-ALUM-08` = A (decisión del usuario, 2026-11-11): la fotografía entra en `1.15-c`; se retira «condicionada».

## 2026-11-11 · `feat(alum)`: 1.15-b, cierre de la matrícula, vetos y acotación por `matricula.leer` (`REQ-ALUM-002`, `#598`, `#599`, `#601`)

- `acad`: vetos de `GroupDirectory` y `TeachingMembership::groupIdsFor` (T1a) y `CourseDirectory`.
- `alum`: `EnrollmentService`, resolutores `grupo` y `unidad_familiar`, endpoints de matrícula y `enrollments[]` y `enrollment` del listado acotados por `matricula.leer`; `GET /students` responde `403 filter_forbidden` a los filtros `course`, `group` y `enrollment_status` sin `matricula.leer` (M1); `enrollment` es `null` sin filtro de curso o año.
- Concurrencia: grupo y curso de etapa vivos bloqueados con `FOR SHARE` (`lockAliveForShare`, `RN-ALUM-26`) (M2); fallo en cerrado sin `public_id` del centro.
- Base de datos: índice redundante quitado de `enrollments`; `findManyById` para las lecturas por lotes (#601).
- `core`: tope de filas de exportación `core.export_max_rows` y `404` sin `curso_historico.leer` en las escrituras y lecturas de curso cerrado (#598, #599).
- Infraestructura: `QUEUE_CONNECTION=database` fijado en `api` y `worker` de `compose.yaml` en desarrollo, porque un `redis` heredado del `.env` encolaba sin consumidor.
- Tests: `CA-ALUM-040` (recuento de consultas de la lista de clase sin N+1) y la suite de matrícula de T1a a T2c.
- **E2E real 11/11** (`npm run test:e2e:real`, 2026-11-11).

## 2026-11-11 · `feat(alum)`: 1.15-b, tramo T2c, exportación de matrículas y cierre de la API (`REQ-ALUM-002`)

- `alum`: `POST /enrollments/exports` (`matricula.exportar`, solo `todos`): `202`, en cola `default` (`GenerateEnrollmentsExport`, permiso y módulo recomprobados al ejecutar) sobre `data_exports` con `kind = alum_enrollments`; CSV de esquema cerrado (`api.md §6`, sin documento de identidad), auditado como `exported` con los filtros; `422 alum.validation.export_query_not_allowed` con `q`. Límite de tasa por centro y usuario (`config/alum.php`, 10 por hora; `429` con `Retry-After`; patrón de `ConsentRateLimit`, decisión del usuario del 2026-11-11). Ruta declarada antes de las paramétricas.
- `EnrollmentService`: consulta común del listado y la exportación (`filteredQuery`), `assertExportable()` y `exportBatches()` (lotes de 500 por id). OpenAPI: `exportEnrollments` con `404`, `422` y `429`. Claves `alum.validation.export_query_not_allowed` y `.status_invalid` y `alum.errors.export_rate_limited` en es/en/de/fr.
- Documentación: `REQ-ALUM` (`api.md §6`, `operacion.md`, estado y `CA-ALUM-041`/`-042`; `CA-ALUM-030` con el prefijo de `api.md §2`), `REQ-ACAD §7.2` (`CourseDirectory`, y `code`/`name` en `GroupSummary`, aditivo).
- Tests (`EnrollmentsExportTest`): `CA-ALUM-041`, `-042`, `-018b`, 429, cola `default`, fallo en cerrado por permiso o módulo retirados.

## 2026-11-10 · `feat(alum)`: 1.15-b, tramo T1b, datos y permisos de matrícula (`REQ-ALUM-002`, `#382`)

- `alum`: tabla `enrollments` (FK compuestas a curso de etapa del mismo curso académico y a grupo del curso de etapa, `CHECK` de estado y baja, único parcial de matrícula activa, disparador `academic_year_write_guard`), modelo `Enrollment` (alias `alum_enrollment`, política `Full`), `EnrollmentFactory`, y los dos vetos de borrado de `alum` sobre grupo y curso de etapa (`RN-ALUM-26`, `CA-ALUM-027` en lo que ejecuta `acad`).
- Permisos: catálogo `matricula.*` (diez códigos de `alum`), `grupo` como ámbito de `alumno.leer`, siembra por rol (`docente` y `tutor_grupo` con `grupo`) y `alum:grant-permissions` ampliado. `core`: `kind` `alum_enrollments` en el `CHECK` de `data_exports`.
- **Cifra de #382 / `CA-ALUM-060`** (`AcademicYearWriteGuardOverheadTest` sobre la tabla real `enrollments` frente a una tabla de control sin disparador; 3 corridas, mediana de 5 repeticiones, 20.000 filas por sentencia y 1.000 sentencias): inserción masiva **+40,5 %, +58,6 % y +54,2 %** (con disparador 1,56 s, 1,32 s y 1,29 s; sin él 1,11 s, 0,83 s y 0,83 s); fila a fila **-9,0 %, +5,0 % y -1,5 %** (ruido). Por debajo de `1.10` (+182 % a +195 %) y de `CA-ACAD-023`: no hay hallazgo que abrir.

## 2026-11-10 · `feat(landing)`: rediseño, tramo T4, carrusel con script propio (`ADR-075`, #579)

- `apps/landing`: `src/js/carousel.js` (≈ 5 KiB, sin dependencias): flechas, puntos sincronizados con el scroll, avance automático cada 6 s con vuelta, botón de pausa cuya etiqueta alterna Pausar/Reanudar, sin `aria-pressed` (refinamiento de accesibilidad del detalle de ADR-075 §2: la APG desaconseja combinarlos) (WCAG 2.2.2), pausa con puntero, foco de teclado y pestaña oculta, sin avance con `prefers-reduced-motion: reduce`, compatible con `dir="rtl"`. La pantalla de acceso (`sign-in`) pasa a ser la primera diapositiva y la imagen sin `loading="lazy"`. Cinco claves `home.carousel.{prev,next,goto,pause,resume}` y `home.carousel.hint` reescrita, en los cuatro idiomas. La landing deja de ser «sin JavaScript» para ser «sin JavaScript necesario».
- CSP: `script-src 'self'` (sin `'unsafe-inline'` ni `'unsafe-eval'`). `check.mjs`: solo `<script src="/js/…" defer>` propio; prohibidos scripts en línea, de otro origen, `on*=` y `javascript:`; CSP exacta; `dist/js/` solo con `carousel.js`; el script sin `eval`/`new Function`/`document.write`/`innerHTML`/red/almacenamiento, sin literales visibles y ≤ 6 KiB; etiquetas `data-*` del carrusel por `{{t:…}}`. Pruebas de comportamiento del script con una maqueta de DOM, sin dependencias nuevas.

## 2026-11-10 · `docs(landing)`: ADR-075 script propio del carrusel (`ACEPTADA`, #579)

- `ADR-075`: carrusel con avance automático, puntos, flechas y pausa por mejora progresiva; CSP `script-src 'self'`; la pantalla de acceso como primera diapositiva; sustituye en parte a `ADR-072` (`§4.1`, `§4.4`) y `ADR-074 §4.5`, con la discrepancia registrada en su `§5`. Requisitos 3.2.29.

## 2026-11-09 · `feat(landing)`: rediseño, tramo T2d, fondo de acceso sintético e imágenes aprobadas (`ADR-074`, #579)

- `apps/web/e2e/fixtures/login-background.svg` y `login-background.png`: fondo sintético del login del escaparate, usado por `landingShowcase.ts` y `landing-shots.spec.ts`, que comprueba que se descarga. Ocho capturas aprobadas por el usuario el 2026-11-09 en AVIF/WebP a 640/1024/1600 px (48 variantes, 1,3 MB frente al tope de 2,5 MB, `manifest.json`). Verificado: 129/129 `node --test`, `landing:shots` 5/5.

## 2026-11-10 · `feat(landing)`: rediseño, tramo T3, diseño y contenido (`ADR-074`, #579)

- `apps/landing`: portada nueva con identidad propia de AdagioX (tokens índigo con variante oscura), cabecera con estado «In development», carrusel de las ocho pantallas (`ul` de `figure`, `scroll-snap`, sin JavaScript ni avance automático, marco de ventana en CSS), siete bloques de detalle, «And also», «Coming next», línea «Developed with Claude Code» y contacto por `mailto:`; efectos de scroll solo con `transform` bajo `@supports (animation-timeline: view())` y `no-preference`; fondo `hero-bg.svg`. Claves `home.*` nuevas en en y es-ES (redactadas por la sesión, pendientes de validación) y, con el texto en inglés y `_pending_translation`, en de y fr (`check:publish` falla hasta que `traductor` los complete). Se eliminan las claves `home.f1`-`f9`.
- `check.mjs`: reglas de carrusel (`tabindex`, `role="region"`, `aria-label`, sin `aria-roledescription`) y de efectos (`animation-timeline` solo en `@supports` y `no-preference`, keyframes ligados al scroll solo con `transform`, sin `::scroll-button`/`::scroll-marker`), cada una con caso bueno y malo. README de la landing con la tabla afirmación → paso → PR.

## 2026-11-09 · `feat(landing)`: rediseño, tramo T2c, ajuste de capturas (`ADR-074`, #579)

- `apps/web`: `e2e/landing-shots.spec.ts` y `e2e/fixtures/landingShowcase.ts`: `hero-schedule` pasa a la rejilla limpia de 1.º ESO A; el diálogo con el conflicto de profesor es la nueva `schedule-conflict`; se añade `sign-in` (acceso sin sesión); `role-permissions` muestra el módulo Academic management con `deny` explícito; `audit-log` da de alta cambios de negocio antes de capturar. Salen `year-rollover` y `academic-structure` (tope de ocho imágenes). Claves `core.audit.entity.timetable_session` y `.facility` en los cuatro idiomas.
- `apps/landing`: claves `img.<id>.alt` actualizadas en los cuatro idiomas.

## 2026-11-09 · `feat(landing)`: rediseño, tramo T2b, capturas de las ocho pantallas (`ADR-074`, #579)

- `apps/web`: `e2e/landing-shots.spec.ts` captura las ocho pantallas (`hero-schedule`, `academic-structure`, `role-permissions`, `audit-log`, `year-rollover`, `family-unit`, `pickup-door`, `school-branding`) como PNG maestros 1440 × 900 a DPR 2 en `apps/landing/tools/images/masters/` (ignorado por Git), falla si falta una o hay un 4xx/5xx inesperado o texto no publicable (correo no `@example.com`, marca E2E, URL de desarrollo, documento). `apps/landing`: claves `img.<id>.alt` en los cuatro idiomas; los tests de la landing parten de un sitio sin `src/img`. Las imágenes finales se commitean aparte, tras la revisión humana (`§4.3`).

## 2026-11-09 · `feat(landing)`: rediseño, tramo T2a, escaparate de datos y arnés de capturas (`ADR-074`, #579)

- `apps/web`: `npm run landing:shots` (`scripts/landing-shots.sh`) crea el centro de escaparate «Colegio Ejemplo Los Álamos (ficticio)» por la API real con el *fixture* fijo `e2e/fixtures/landingShowcase.ts` y lo retira siempre (`trap`); `e2e/landing-shots.spec.ts` (solo con `E2E_LANDING_SHOTS=1`) hace la comprobación de humo en inglés, 1440 × 900 a doble densidad. `purge_tenant_rows` pasa a `scripts/lib/e2e-purge.sh`, compartido con `e2e-real-api.sh` sin cambio de comportamiento.
- `apps/api/tests/Support/e2e-real-tenant.php`: modo `showcase` (slug `demo`, `fam_unit`/`prl`/`alum`, tres docentes activos y administrador de datos fijos) que conserva las tres garantías; `teardown` solo retira un escaparate si coinciden slug, nombre fijo y su administrador. Test sin base de datos de las dos primeras salvaguardas.
- **No hecho** (T2b/T3): capturas de las ocho pantallas e imágenes; diseño y contenido.

## 2026-11-09 · `feat(landing)`: rediseño, tramo T1, idiomas, comprobaciones y pipeline de imágenes (`ADR-074`, #579)

- `apps/landing`: `LANGS` (código, *slug*, `dir`) como única lista; `DEFAULT_LANG`/`BASE_LANG` = `en`, `LEGAL_LANG` = `es-ES`; `/` en inglés y `/es/`, `/de/`, `/fr/`; `x-default` → `/`; plantillas (cabecera, `head-links`, 404) sin idiomas escritos; 404 en inglés; `<html dir>`; `_pending_translation` prohibido también en `en`.
- `check.mjs`: reglas de idiomas (locale y autónimo de cada idioma, URL en `.lighthouserc.json`, *slug* único, `dir`), texto legal solo de `es-ES`, y las reglas de imagen de `ADR-074 §4.6` (alt/width/height contra el manifiesto, una sola imagen LCP, `srcset` existente y del mismo origen, `url()` local y sin `data:`, topes de 120 KB por fichero y 2,5 MB, bloque `prefers-reduced-motion`). `.lighthouserc.json`: LCP ≤ 2,5 s, CLS ≤ 0,05, imágenes ≤ 300 KB y total ≤ 450 KB.
- `build.mjs` copia `src/img/` y emite `<picture>` AVIF/WebP con `{{img:id}}`; sin imágenes todavía. `tools/images/` (herramienta aislada, `sharp` 0.35.5 exacta, Apache-2.0, no se instala en CI; maestros PNG fuera de Git).
- **No hecho** (T2/T3): capturas, diseño, carrusel y contenido.

## 2026-11-09 · `docs(landing)`: ADR-074 rediseño de la landing (`ACEPTADA`, #579)

- `ADR-074` (`ACEPTADA`): inglés en `/` y resto de idiomas bajo `/es/`, `/de/`, `/fr/`; `DEFAULT_LANG`, `BASE_LANG` y `LEGAL_LANG` (es-ES) separados; capturas reales del demo con datos sintéticos; AVIF/WebP con `sharp` aislada; carrusel y efectos solo con CSS; `OPEN-074-01` a `-07` resueltas con la recomendación (usuario, 2026-11-09). Requisitos 3.2.28.

## 2026-11-09 · `feat(landing)`: datos legales y correo de la landing (`ADR-073`, #579)

- `ADR-073` ACEPTADA: titular persona física sin NIF ni domicilio publicados; `founders@adagiox.com` en Arsys (sustituye `OPEN-072-03`); publicación sin asesor (sustituye `U4`); discrepancia registrada en su `§5`. Requisitos 3.2.27.
- `apps/landing`: `/legal/` sin filas de NIF ni domicilio, encargados (Cloudflare, Inc. y Arsys Internet, S.L.U.), garantía de la transferencia (Decisión 2023/1795 y cláusulas tipo 2021/914), plazo de conservación y tratamiento de los correos recibidos; `wrangler.jsonc` con `observability.enabled: false`. `check:publish` pasa sin marcadores. Tests de la puerta #582 sobre copias con un marcador reintroducido.
- Sincronización documental: `apps/landing/README.md`, `SYSADMIN.md §4b`, `PLAN-IMPLEMENTACION.md` (entrada L), `README.md` y `ARCHITECTURE.md` alineados con `ADR-073`: publicación apagada hasta `LANDING_DEPLOY_ENABLED`, paso previo de correo, *environment* `landing-production` obligatorio y `observability.enabled: false`.
- `CLAUDE.md` 2.11.3: regla de no escribir nunca el NIF/DNI ni la dirección física del usuario en Git (`§11`).

## 2026-11-09 · `feat(landing)`: CI, Lighthouse y despliegue de la landing (`T2`, `ADR-072`, #579, #582, #583)

- `.github/workflows/ci-landing.yml` (`paths`; jobs `build`, `check`, `lighthouse`, `deploy`). `deploy` solo en `push` a `main`, con `needs` de los tres y el interruptor de repositorio `LANDING_DEPLOY_ENABLED == 'true'` (decisión de sesión: `ADR-072` prohíbe publicar antes de la puerta legal).
- `apps/landing`: `@lhci/cli` 0.16.0 y `wrangler` 4.159.0 (fijadas, solo `devDependencies`, uso en CI), `package-lock.json`, `.lighthouserc.json` (móvil, cuatro portadas y una página legal; accesibilidad = 1, resto >= 0,95), `wrangler.jsonc` (Worker `adagiox-landing`, sin rutas), `scripts/deploy.sh` (puerta `check:publish`, `--dry-run`, smoke test de cabeceras contra la URL real).
- **No probado**: despliegue real, reversión real y smoke test contra Cloudflare (sin cuenta autenticada). No se publica nada.

## 2026-11-09 · `feat(landing)`: estructura, contenido y traducción de la landing (`T1`, `ADR-072`, #579)

- `apps/landing`: plantillas con marcadores `{{t:clave}}`, cuatro idiomas (es-ES, en, de, fr; los textos legales y de privacidad solo en es-ES, `OPEN-072-05`), `build.mjs` y `check.mjs` sin dependencias, 65 tests con `node --test`. `check --publish` bloquea mientras queden marcadores del titular o traducciones pendientes (también en `dist/`).
- Revisiones: `security-reviewer` (0 Críticos/Altos; los Bajos corregidos; dos Medios para T2: el despliegue debe ejecutar `check:publish` y las cabeceras dependen del proveedor) y `doc-precheck` y `doc-reviewer` (0 Críticos/Altos/Medios; tres Bajos corregidos).
- **No se publica nada.** Falta T2 (`ci-landing.yml`, Lighthouse, despliegue; bloqueado por `OPEN-072-08`), titular y aviso legal revisado, proveedor y DNS, búsqueda de marca.

## 2026-11-09 · `docs(landing)`: `ADR-072` aceptada, landing pública `adagiox.com`

- `docs/adr/ADR-072-landing-publica-del-producto.md` (`ACEPTADA`): sitio estático propio en `apps/landing`, hosting estático gestionado, cuatro idiomas, sin cookies ni analítica; `OPEN-072-01` (B) a `-07` con la recomendación de `architect`.
- `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` 3.2.26 (fila en `§18` e historial) y `README.md`.
- No se publica hasta tener titular legal, aviso legal revisado y búsqueda de marca. Sin código todavía.

## 2026-11-09 · `docs(alum)`: `ADR-071` aceptada, grupo opcional en la matrícula (`1.15-b`, `REQ-ALUM-001`)

- `docs/adr/ADR-071-grupo-opcional-en-la-matricula.md` (`ACEPTADA`): formaliza `OPEN-ALUM-11` = B (curso de etapa obligatorio, grupo opcional); `OPEN-071-01` = A, `-02` = A, `-03` = sí.
- `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` 3.2.25: `§16.1`/`§16.2`, fila en `§18`, `§5.6` e índice (`REQ-ALUM` depende de `CORE, CURSO, ACAD, FAM-UNIT`). `README.md`: versión del documento y `CLAUDE.md` 2.11.2.
- `REQ-ALUM` (`funcional.md`, `datos.md §6`): «antiguo alumno» como derivación (issue #565).

## 2026-11-09 · `feat(alum)`: alumnado, ficha de alumno y ámbito `unidad_familiar` (`1.15-a` T1+T2, `REQ-ALUM-001`)

- **T1**: módulo `Alum` (`AlumServiceProvider`, catálogo de cuatro permisos `alumno.*`), tabla `students` (faceta de `people`, único parcial de una faceta viva por persona) y modelo `Student` con el alias `alum_student` en el *morph map*. Ampliación aditiva de `Core\Domain` (`OPEN-ALUM-19` = A): `PersonDirectory::birthDatesByIds()`/`PersonBirth` y `PersonRegistrar::correctPerson()`/`PersonDataCorrection`. Siembra `ProvisionTenantDefaults::ALUM_PERMISSION_GRANTS` (y la de `tutor_legal` con `unidad_familiar`), comando `alum:grant-permissions` y entrada de `Student` en el mapa cerrado de `AR-10`.
- **T2**:
  - `Modules/Alum`: `StudentService` (único acceso a `Student`, `AR-10`, vía `ScopedQuery`), `StudentsController` y los seis *endpoints* de `api.md §1` (`GET`/`POST /students`, `GET`/`PATCH`/`DELETE /students/{publicId}`, `POST /students/{publicId}/restore`), con `Idempotency-Key` obligatoria solo en el alta (`RN-ALUM-27`). Alta transaccional: persona por `Core` (documento comprobado antes con `findByDocument`: `422 person_exists`, `RN-ALUM-09`), fecha de nacimiento e idioma por `correctPerson`, faceta y, con `family_unit`, pertenencia por `FamilyUnitStudents` (exige además `familia.actualizar`, `OPEN-ALUM-31` = A). `PATCH` por `correctPerson` con o sin usuario; las claves de cuenta son `422 field_not_editable`. La ficha lleva nombres por partes, fecha de nacimiento e idioma, y el documento **enmascarado**.
  - Resolutor `unidad_familiar` sobre `alumno` (`AlumnoUnidadFamiliarScopeResolver`, vínculos activos por `FamilyMembership`, sin caché, `RN-ALUM-62`/`-63`). Aditivo en `Core`: `PersonContact::$locale` (lo lee la ficha).
  - OpenAPI `openapi/paths/alum.yaml`; claves `alum.validation.*` y `alum.conflict.*` en es/en/de/fr; tests de endpoints, ámbito, aislamiento entre centros, módulo descontratado y OpenAPI; `ScopedQueryConfinementTest` completo. Correcciones de texto en `api.md` (ámbito `grupo` solo desde `1.15-b`, nombres de campo) y `permisos.md` (`{public_id}`).

---

## 2026-11-07 · `fix(proceso)`: reglas `allow` de Codex que nunca coincidían (#555)

- `.claude/settings.json`: las cuatro reglas `allow` de `codex-companion.mjs` (`review`, `adversarial-review`, `status`, `result`) mezclaban un `*` en la ruta con el sufijo antiguo `:*`, de modo que Claude Code las trataba como prefijo literal y no coincidían nunca (cada revisión de Codex pedía aprobación a mano). Pasan a la sintaxis ` *` y **con la versión del plugin fijada (`1.0.6`)**: un comodín en la ruta también casaría con opciones intercaladas y las aprobaría sin preguntar. Las reglas `deny` conservan el comodín (un patrón más amplio es lo seguro). **Al actualizar el plugin hay que cambiar `1.0.6` en las cuatro reglas**; si no, vuelven a pedir aprobación (falla hacia lo seguro). Comprobado: `claude -p` ya no emite ningún aviso de permisos.
---

## 2026-11-07 · `chore(proceso)`: `pr-check` y `espera-ci` invocables por la sesión y por `janitor` (`CLAUDE.md` 2.11.1)

- Las dos skills dejan de ser solo de usuario: descripciones con disparador («SIEMPRE antes/después de `gh pr create`»). `janitor` las lleva cargadas (`skills:`); `pr-check` distingue sesión (delega la suite en `verificador`) de subagente (solo comprueba el `Verificado` del último commit y devuelve el encargo). `CLAUDE.md §4` y la skill `asignacion-de-modelos` lo recogen.
- Comprobado con la primera mezcla real por `espera-ci` (#552) y con el hook de rama protegida activo en vivo (commit directo en `develop` bloqueado sin reiniciar la sesión).
---

## 2026-11-07 · `chore(proceso)`: mods del proyecto, línea de estado y panel «Paso activo» (#551)

- `.claude/skills/linea-estado/` y `.claude/skills/paso-activo/`: dos plugins (mods) que Claude Code carga solos al abrir una sesión en este proyecto (`<nombre>@skills-dir`), sin instalación ni variables de entorno. `linea-estado`: rama (aviso en `develop`/`main`), PR y CI (`gh pr view`), % de contexto (aviso desde el 50 %, `CLAUDE.md §2.5`) y límites de uso de 5 h y 7 d (aviso desde el 80 %, `§3`). `paso-activo`: panel lateral con el estado, el trabajo en curso y el siguiente paso de `memory.md`; se abre con `/paso-activo` si la terminal es estrecha. Lógica pura en `lib/` probada con Node; carga comprobada con el log de depuración de una sesión nueva.
---

## 2026-11-07 · `chore(proceso)`: hooks de rama protegida y de formato, skills `pr-check` y `espera-ci` (#551)

- `.claude/hooks/block-protected-branch.sh` (PreToolUse·Bash): bloquea `git commit` y `git push` en `develop`/`main` y los push con destino a ellas (`CLAUDE.md §4`); permite el commit si el mismo comando crea antes la rama. `.claude/hooks/format-on-edit.sh` (PostToolUse·Edit|Write): Pint en el contenedor `plataforma-api` para `apps/api/**/*.php` y `eslint --fix` en el host para `apps/web`; sin contenedor o `node_modules` no hace nada y los worktrees de agentes se ignoran. Cableados en `.claude/settings.json`.
- Skills de solo usuario `pr-check` (lista previa al PR; delega la suite en `verificador`) y `espera-ci` (espera el CI en segundo plano y mezcla solo sin `fail` ni `pending`). `espera-ci` no es un hook: la espera dura minutos y mezclar es una decisión.
---

## 2026-11-06 · `i18n`: textos [NT] de `fam-unit` y `prl` en en/de/fr (`REQ-FAM-UNIT-005`, #548)

- Propuestas en/de/fr de `REQ-FAM-UNIT §23.8` aplicadas a las 16 claves [NT] (`CA-FAM-UNIT-143` cerrado); `useNtLang` solo marca el protocolo de la alerta.
---

## 2026-11-06 · `1.15`: especificación de `REQ-ALUM` aprobada (`REQ-ALUM-001`..`-003`, rama `docs/req-alum-especificacion-1-15`)

- Nueva especificación `docs/modulos/REQ-ALUM/{funcional,datos,api,permisos,operacion}.md` (`RN-ALUM-01..65`, `CA-ALUM-001..072`, `OPEN-ALUM-01..31`), paso **crítico**, partido en `1.15-a`..`-d`. Aprobada por el usuario con la recomendación en las ocho bloqueantes: `-01` A, `-02` A, `-03` A, `-11` B, `-13` A, `-16` A, `-19` A, `-28` A. Corregida tras `doc-reviewer` (1 Alto, 7 Medios, Bajos; nueva `OPEN-ALUM-31`). `OPEN-FAM-UNIT-45` no se cierra en `1.15` ni en `1.14b-d2` (exige ADR que sustituya un punto de `ADR-032`); nota del plan corregida. `-11` B exigirá un ADR antes de `1.15-b`.
---

## 2026-11-06 · `chore(proceso)`: E2E real, correcciones textuales y briefing a Haiku; asignación de modelos en una skill (#545)

- `CLAUDE.md` 2.10.2 → 2.11.0. `verificador` (Haiku) ejecuta el E2E real (`npm run test:e2e:real[:prl]`) y devuelve el resultado literal; `implementer` conserva escribir y depurar los specs. `janitor` aplica correcciones textuales de documentación solo con hallazgo cerrado. `explorer` entrega un briefing de tramo (experimental hasta 5 tramos medidos).
- Nueva skill `.claude/skills/asignacion-de-modelos`: tablas tarea→modelo y agente→modelo y criterios para tareas nuevas; `CLAUDE.md §2` conserva las reglas absolutas y el puntero.
- Sin cambios de código de aplicación; no se ejecutaron tests.

## 2026-11-05 · `fix(fam-unit)`: nombre y apellidos en el detalle de la persona de recogida y lista local descartada (#509, #512, #522)

- #509: `PickupPerson` devuelve además `given_name`, `family_name_1` y `family_name_2` (cambio aditivo; solo a quien ya ve a la persona; misma auditoría de lectura). `PersonContact` de Core gana tres campos de nombre opcionales. El diálogo de edición precarga los nombres y solo envía lo que cambia.
- #512: tras retirar una autorización o quitar una foto, la lista de recogida local se descarta sin pedir nada al servidor (`funcional.md §23.4.2`, UI-2).
- #522: sin traducciones pendientes. Las claves `famUnit.pickup.*` que siguen en es-ES en en/de/fr son las 7 [NT] de `OPEN-FAM-UNIT-59` B y `list.empty`; las tres coincidencias de fr (`kind.permanente`, `channel` ×2) son palabras idénticas en francés.

## 2026-11-05 · `docs`: Bajos documentales de `REQ-PRL` y `REQ-FAM-UNIT` (#529, #511, #479, #531)

- `docs/modulos/REQ-PRL/operacion.md §12.6b`: ficha con el razonamiento de las entradas no bloqueadas al registrar un movimiento (`ModuleAvailability`, `delivered_by`/`OPEN-PRL-03`, zona horaria, oráculo de tiempo 503/422); `OPEN-PRL-03` pasa a A cuando `Core` permita comprobar el permiso de otro usuario (#529).
- `docs/modulos/REQ-FAM-UNIT/operacion.md §14`: el documento de `GET /pickup-persons` no queda hoy en ningún registro de acceso (Traefik sin `--accesslog`, `frankenphp php-server` sin `--access-log`, sin middleware de registro); qué configurar si se activan (`accesslog.fields.queryParameters.defaultMode=drop`) y riesgo residual con acción pendiente de despliegue (#511).
- `docs/modulos/REQ-FAM-UNIT/datos.md §9`: ventana sin `CHECK` de `data_exports.kind` aceptada y patrón correcto (añadir el nuevo con otro nombre antes de retirar el antiguo) (#479).
- Nuevo `docs/manual-usuario/conserjeria.md` (es-ES, sin capturas ni traducciones, pendientes) y enlaces desde `direccion.md` y `secretaria.md` (#531).

## 2026-11-05 · `fix(fam-unit)`: orden de bloqueo canónico de la revocación de vínculos (#537)

- `GuardianLinkService::revoke` bloquea ahora tutor (`FOR SHARE`) → unidad (`FOR UPDATE`) → vínculo, el orden de `GuardianService::delete`; antes bloqueaba vínculo → unidad y, contra una baja de tutor, podía acabar en `40P01` (500). Sin cambio de semántica de la revocación (`REQ-FAM-UNIT-002`). Prueba de concurrencia `CA-FAM-UNIT-147` (reproduce el `40P01` con el código anterior). `docs/modulos/REQ-PRL/operacion.md §12.6b` actualizado.

## 2026-11-05 · `fix(fam-unit)`: `ADR-070`, texto legal del consentimiento como texto plano (#481)

- `ADR-070` (ACEPTADA, complementa `ADR-066`): `title` y `body` de `terms_versions` son texto plano. `TermsVersionService` rechaza el marcado HTML en `create`, `update` y `publish` (`422 fam_unit.terms.markup_not_allowed`, sin limpiar; las entidades se admiten, `OPEN-070-01`); los diálogos del texto legal usan `whitespace-pre-line`. `CA-070-07` (escapado en el PDF) queda como obligación heredada de `1.22`. Documentación: `api.md`, `funcional.md §26`, OpenAPI.

## 2026-11-05 · `fix`: Bajos de `1.14b` y evidencia del consentimiento de imagen

- PR #538 (Bajos del grupo A): `Cache-Control: no-store` en las lecturas de pickup (#510); `VITE_API_URL` en los scripts E2E (#530); margen en la hora de llamada (#521); `Checkbox` shadcn-vue (#520); `CA-PRL-027` por fichero `.release` (#532); bases de test (#533); logs `prl.lock.*` (#528); orden de bloqueo de `GuardianService::delete` y `CA-PRL-038` (#527). Abierto #537 (cruce `revoke`/`delete`).
- PR #539 (`REQ-FAM-UNIT-004`, `ADR-066`): disparadores de inmutabilidad y de no-borrado en `terms_versions` (#482), `occurred_at` y `legal_guardian_verified_at` a `timestamptz(6)` con cast propio (#483), `trustProxies` con `TRUSTED_PROXIES` (#484; variable aún no en los `.env.example`), `CHECK` de 512 en `user_agent` (#480 punto 1; la supresión queda para `1.23b`). Documentación en `datos.md`, `api.md`, `operacion.md §13`, `SYSADMIN.md §2c` y `RUNBOOK.md §3b.8`.
- #535: segundo test de recuento de consultas intermitente (`TermsAcceptanceWallTest` CA-067-08), endurecido igual; causa común sin confirmar.

## 2026-11-04 · `feat(prl)`: `1.14b-d1`, bloqueos de la puerta y alertas cerradas inmutables

- La puerta de entrega de menores recomprueba la lista de autorizados con bloqueo de fila `FOR SHARE` (`PersonDirectory::lockLiveByPublicIds`, `AuthorizedPickupList::grantForLocked`) en `StudentMovementService` y `PickupAlertService::raise()`: cierra `OPEN-FAM-UNIT-51` (carrera TOCTOU). Espera acotada (`prl.lock_timeout_ms`, 3000 ms), hasta 3 intentos ante interbloqueo y `503 prl.errors.busy` con `Retry-After: 1`.
- Migración *expand* reversible: `REVOKE DELETE` y disparador que impide modificar una alerta cerrada (todos los roles), `CHECK` de motivo y `off_schedule` y FK compuesta de corrección del mismo alumno (`OPEN-FAM-UNIT-53`, puntos 2-4). `delivered_by` queda como estaba (`OPEN-PRL-03`, C).
- `1.14b-d2`..`-d4` (salida autónoma, avisos, alumno no recogido) siguen bloqueadas por `1.15`, `1.19`, `1.13` y #453.

## 2026-11-04 · `feat(prl)`: `1.14b-c2`, pantallas de conserjería

- SPA `prl` (módulo web nuevo): buscador de alumno, lista de recogida (T1), entrega de salida y registro de entrada fuera de horario, apertura de alerta, registro de la llamada y cierre (T2), con `Idempotency-Key` por intento y claves `prl.*` en es/en/de/fr (las [NT] y los textos de seguridad solo en es-ES, `OPEN-FAM-UNIT-59` B).
- API (T1b): `PickupAlert` añade `student_display_name`, `raised_by_display_name` y `resolved_by_display_name` (compatible hacia atrás, sin N+1, `INV-007`); la SPA usa el filtro `date` del listado (existía desde `1.14b-b`, `3270007`).
- Auditoría del listado de alertas (decisión del usuario del 2026-11-04, enmienda de `DP-11`): `GET /pickup-alerts` deja fila `read` sin valores (finalidad `puerta_alerta`, solo con resultados) y consume el cupo de lectura de `prl`, como `GET /student-movements`; documentado en `REQ-PRL` (`funcional`, `api`, `permisos`).
- T3: E2E real `CA-PRL-012` y `-013` contra la API real (S3/MinIO real no probado). #518 corregido (la hora de llamada propuesta no precede a la apertura). Hallazgos B-1 y B-2 de la revisión: la memoria de nombres se vacía al cerrar sesión y no se reintroducen nombres suprimidos.
- Revisión: **sin Codex (cuota agotada)**; `security-reviewer` completo. Manuales de secretaría y dirección (sección «Conserjería») y rutas de configuración corregidas en `REQ-PRL/operacion.md` y `RUNBOOK.md`.

## 2026-11-03 · `chore(proceso)`: descripción de la skill `aislamiento-tenant` y estado de `1.14b-c1`

- `aislamiento-tenant`: descripción optimizada con el bucle de `skill-creator` (validación 6/6 frente a 3/6 de la original, muestra pequeña de 16 consultas). `permisos-y-roles` e `i18n-cuatro-idiomas` se dejan como estaban: el bucle no mejoró su descripción original (5/6 y 3/6 en validación).
- `1.14b-c1` consta como mezclada (PR #513) en README, PLAN y `memory.md`.

## 2026-11-03 · `feat(fam-unit)`: `1.14b-c1`, sección «Personas autorizadas» en la ficha de familia

- SPA `fam-unit`: lectura (tabla y lista de recogida), asistente de alta (persona → autorización → fotografía), diálogos de vigencia, foto y persona, retirada; permisos desde `/me`; claves en es/en/de/fr (las [NT] solo en es-ES, `OPEN-FAM-UNIT-59` B).
- E2E real contra la API `CA-FAM-UNIT-142` (`E2E_ONLY=fam-unit`, validado en `e2e-real-api.sh`); no se probó S3/MinIO real.
- Revisión: Codex en tres rondas (1 Alto de búsqueda obsoleta y 1 de carrera en la respuesta tardía, 2 Medios) y `security-reviewer` (2 Bajos y 1 observación, issues #510, #511 y #512). Manual de secretaría, SYSADMIN, operaciones y excepción de `CA-CORE-192` documentados; `list.empty` queda en es-ES en en/de/fr hasta la revisión humana (§24).

## 2026-11-02 · `chore(proceso)`: `CLAUDE.md` 2.10.2, especificación de UI de `1.14b-c` y revisión de skills

- `CLAUDE.md` 2.10.2: `OPEN-069-01` confirmada por el usuario, régimen de `ADR-069` activo.
- `REQ-FAM-UNIT/funcional.md §23`: especificación de interfaz de `1.14b-c` **aprobada** (crítico), partida en `1.14b-c1` (`fam-unit`) y `1.14b-c2` (`prl`).
- Skills: nuevas `frontend-spa`, `auditoria` y `colas-y-workers`; corregidas `i18n-cuatro-idiomas`, `modulo-nuevo`, `cierre-de-sesion`, `migracion-segura` y `depuracion`.

## 2026-11-02 · `chore`: estado de `1.14b-c` y seguimientos en `memory.md`

- `memory.md`: la especificación de `1.14b-c` no está cerrada (primero `spec-writer`), tramos propuestos, PR de Renovate para después de `1.14` y seguimiento de seguridad `php2shell`/`node2shell`. Sin cambios de código.

---

## 2026-11-02 · `1.14b-b`: puerta y entrega de menores, módulo `prl` (`REQ-PRL-004`, rama `feature/REQ-PRL-1-14bb-puerta-entrega-menores`)

- **Implementación** (`ADR-068`): módulo `prl` con `student_movements` (solo anexar) y `pickup_alerts`, 9 *endpoints*, permisos `entrega_menor.*` y `alerta_entrega.*` con siembra, ampliación aditiva `AuthorizedPickupList::grantFor`/`PickupBasis::$referenceId` (DP-1, aprobada), auditoría y cupo de lectura en alertas y movimientos (DP-11), documentación trasladada a `docs/modulos/REQ-PRL/`. Corrige un fallo latente de Backoffice (#501).
- **Decisiones del usuario (2026-11-02)**: DP-1 aprobada; DP-9 (carrera TOCTOU) aceptada y diferida a `1.14b-d` (`OPEN-FAM-UNIT-51`); auditar y limitar las lecturas de alertas y movimientos; el disco local solo falla en cerrado en `production` y `staging`.
- **Revisiones**: `db-reviewer` (4 Bajos), `security-reviewer` (2 Medios corregidos), `doc-reviewer` (3 Medios corregidos) y **primera revisión real con Codex** (`ADR-069`, procedencia `/codex:adversarial-review`): 1 Medio, tratado en `OPEN-FAM-UNIT-51`.
- **Verificado**: suite completa en el contenedor (2154 + 55 Pest en verde, `85790d2`); E2E real contra la API en verde; tras el último ajuste, 338 tests afectados y CI.
- **No probado**: S3/MinIO real, reversión en servidor, planificador (#453). Abiertas `OPEN-FAM-UNIT-51` a `-53` y `-40`.
- **Documentación**: `REQ-PRL/*`, `REQ-FAM-UNIT/{funcional,datos,permisos,operacion}.md`, `ARCHITECTURE.md`, `SYSADMIN.md`, `RUNBOOK.md`, `SECURITY.md`, `PRIVACY.md` (§2.13). Despliegue: migrar, `platform:sync-registry`, contratar `prl`, `fam_unit:grant-permissions`.

---

## 2026-11-02 · `chore`: regla de traducciones pequeñas (`CLAUDE.md` 2.10.1)

- Punto 9 de «Ahorro de cuota»: hasta ~15 claves nuevas no legales las traduce la sesión orquestadora; con más, `traductor`. Los textos legales, de consentimiento, de privacidad y de seguridad no se traducen automáticamente. Aprobada por el usuario.

---

## 2026-11-02 · `chore`: aplicación de `ADR-069` (Codex como primer revisor; `CLAUDE.md` 2.10.0)

- `CLAUDE.md` 2.10.0: sección 2, párrafo de Codex y punto 3 de «Ahorro de cuota» al régimen de `ADR-069`. **Condición `OPEN-069-01` confirmada por el usuario el 2026-11-02** (entrenamiento desactivado en su cuenta; declaración no verificable): régimen de `ADR-069` activo; interruptor en la skill.
- Skill `revision-con-codex` reescrita (reparto de la lista de comprobación, clasificación crítico/ordinario, segunda ronda por Codex, lanzamiento por `Bash` solo con `review` y `adversarial-review`, respaldo `ADR-050`) y nuevo `contexto-codex.md`.
- Agentes: `security-reviewer` (modo acotado), `db-reviewer` (recibe hallazgos de Codex), `spec-writer` (campo «Clasificación del paso»).
- `PLAN-IMPLEMENTACION.md` 2.3.19 (anexo A), `SECURITY.md` 0.3.17 (§2.2), `PRIVACY.md` 0.3.12 (§2.12), requisitos 3.2.24 (sección 20.2).
- Pendiente fuera de esta entrega: `.claude/settings.json` (permisos de `review`/`adversarial-review`, `deny` del resto) y tabla «Codex» de `docs/metricas-agentes.md`.

---

## 2026-11-02 · `chore`: recorte de contexto fijo (`CLAUDE.md` 2.9.0)

- `CLAUDE.md` 2.9.0 (de 29 783 a ~25 000 bytes): relatos de «caso real» movidos a `docs/proceso/casos-reales.md` (con referencia `Motivo:` de una línea), restauración de la configuración del 08/10 a `docs/proceso/restauracion-configuracion.md`, frases reescritas sin cambiar reglas. Nuevos puntos 7 (tamaño de entrega, ≤3 tramos de `implementer`) y 8 (`doc-precheck` siempre antes de `doc-reviewer` y sustituto en segunda ronda sin Críticos, Altos ni Medios) en «Ahorro de cuota».
- `memory.md` (de 51 196 a ~16 000 bytes): solo estado vigente; el original íntegro en `docs/proceso/memoria-archivo.md`.
- `docs/proceso/recorte-trazabilidad.md`: tabla original → destino para revisar que no se perdió ninguna regla.

---

## 2026-11-02 · `chore`: normas de ahorro de cuota y E2E contra la API real (`CLAUDE.md` 2.8.0)

- `CLAUDE.md` 2.8.0: sección 2 «Ahorro de cuota» (tramos secuenciales de `implementer`, prompt mínimo por tramo, revisiones acotadas con segunda ronda solo si hay Críticos, Altos o Medios, métricas por subagente, contexto principal pequeño, salidas cortas) y sección 3 «E2E contra la API real» (se permite recrear el demo).
- Nuevo `docs/metricas-agentes.md` con las mediciones de `1.14b-a`.

---

## 2026-11-02 · `1.14b-a`: autorizados de recogida en `fam_unit` y ampliaciones de `Core` (`REQ-FAM-UNIT-005`, rama `feature/REQ-FAM-UNIT-1-14ba-autorizados-recogida`)

- **Implementación** (`ADR-068`): `App\Support\Files` (reprocesado de imágenes sin metadatos, almacén privado con URL firmada), `AuditRecorder::recordRead`, `PersonRegistrar`, ampliación de `PersonDirectory`, tablas `pickup_photos` y `pickup_authorizations` (3 migraciones con RLS), `kind` `autorizacion_recogida`, lista calculada con el predicado de `isAccessRevoked()` (resuelve #473), `AuthorizedPickupList`, 13 *endpoints*, 4 permisos `autorizado_recogida.*`, barrido de fotos huérfanas, OpenAPI.
- **Decisiones del usuario (2026-11-02)**: orden de alta persona → autorización → foto (`OPEN-FAM-UNIT-48`); dependencia `league/flysystem-aws-s3-v3` (D-67); límite de frecuencia y auditoría de lectura en `/pickup-persons` (D-66, enmienda de `RN-FAM-UNIT-92`); `no_vigente` para toda causa sin `revocacion_tutor.leer`. Abiertas `OPEN-FAM-UNIT-49` y `-50`.
- **Revisiones**: `db-reviewer` (1 Medio corregido: índices completos de las FK a `people`), `security-reviewer` (6 Medios corregidos y N1 de la 2.ª ronda), `doc-reviewer` (8 Medios corregidos).
- **Verificado (suite completa, contenedor, `e9c28b0`)**: 2145 Pest en verde (2093 Unit+Feature, 52 Concurrency), 7 omitidos; Pint y Larastan limpios.
- **No probado**: ciclo real contra S3/MinIO, reversión en servidor, planificador (#453).
- **Documentación**: `REQ-FAM-UNIT/{funcional §22,datos,api,permisos,operacion}.md`, `REQ-CORE`, `ARCHITECTURE.md`, `SYSADMIN.md`, `SECURITY.md`, `PRIVACY.md`, `RUNBOOK.md`. Despliegue: reconstruir la imagen `api` y configurar S3; reversión = versión anterior (las migraciones se niegan con filas).

---

## 2026-10-29 · `1.14b`: especificación aprobada y `ADR-068` con ampliaciones aprobadas (`REQ-FAM-UNIT-005`, `REQ-PRL-004`, rama `chore/spec-1-14b-autorizados-entrega`)

- **Especificación `REQ-FAM-UNIT/funcional.md §21` APROBADA** por el usuario (2026-10-29, con ajustes finales el 2026-10-30). **Solo están aprobadas** las preguntas `OPEN-FAM-UNIT-26`, `-27`, `-28`, `-29`, `-30`, `-34`, `-35`, `-36` (esta, condición previa a datos reales), `-44` y `OPEN-068-01` a `-08`. **Siguen abiertas**, con su recomendación, `-31` a `-33`, `-37` a `-43`, `-46` y `-47`; `-45` queda pendiente para transporte.
- **Confirmación explícita** (2026-10-29) de `OPEN-FAM-UNIT-34` (la puerta responde igual ante «no figura» y «excluido») y `-35` (recogida no prevista solo con autorización puntual registrada por personal con `autorizado_recogida.crear`), y *endpoint* `PATCH /pickup-persons/{person}` para `PersonRegistrar::correctUnaccounted` (`OPEN-068-07`, `CA-FAM-UNIT-130`).
- **Aprobaciones del 2026-10-30**: el canal `telefono` entra ya en `1.14b-a` (`CHECK` de canal `('presencial','telefono')`, solo con autorizaciones puntuales; `RN-FAM-UNIT-85`, `CA-FAM-UNIT-131`); `document_type`/`document_number` no son editables en el `PATCH` (`422`); y las tres precisiones del `PATCH` (`404` si la persona tiene usuario, sin límite de frecuencia propio, «al menos un campo»).
- **Correcciones de revisión** (`doc-reviewer`): pregunta de aprobación obsoleta de `§21.14`; `ADR-068` (`§5.2`, `§5.3`, `§7`, `§8`); `permisos.md §8.3`; `operacion.md §12.1` (clave `files.disk`) y `§12.4` (`conserjeria_pas`).
- **`ADR-068` ACEPTADA, con todas las ampliaciones aprobadas**: `L1` (`AR-10` 5 a 6), `L2` (`terms_versions.kind` 3 a 4), `L5` (`PersonDirectory::findByDocument`/`contactDetailsByIds`), `L7` (9 permisos nuevos), `L8` (extensiones `gd` y `exif`), `L9` (siembra de roles) y `L10` (*morph map*).
- **Correcciones de la especificación** por las discrepancias del ADR: la imagen del contenedor no tiene extensión de imagen; `Core` no tiene camino para crear, corregir ni suprimir personas sin usuario (`PersonRegistrar::correctUnaccounted`, `RN-FAM-UNIT-89`, caso límite de `§21.9`); `AuditRecorder::recordRead`; `PersonDirectory` sin teléfono ni documento; `AuthorizedPickupList` sin parámetro de instante y consulta `studentsMatching` (`§21.8`).
- **Documentación**: `REQ-FAM-UNIT/{funcional §21,datos §8,api §8,permisos §8,operacion §12}.md`, `ADR-068`, `REQUISITOS` 3.2.23, `README.md` 2.6.41. Sin código: lo implementa `1.14b-a`.

---

## 2026-10-28 · `1.14-d`: pantallas de personal de `fam_unit` (`REQ-FAM-UNIT-001`, rama `feature/REQ-FAM-UNIT-1-14d-pantallas-personal`)

- **Implementación** solo en la SPA (sin cambios de API): rutas `/familias`, `/familias/:publicId`, `/familias/consentimientos` y `/configuracion/condiciones-de-uso`, y entradas de menú «Familias» y «Condiciones de uso» en la sección `administracion`.
- **Decisiones de detalle** `funcional.md §20` (D-41 a D-51), a revisar. Traducciones en/de/fr hechas (`faf8d92`); quedan en es-ES `famUnit.termsWall.accept` (decisión del usuario, #488), `famUnit.links.form.legalHint` y `famUnit.links.confirmRevoke.description` (revisión humana, #488).
- **E2E `CA-FAM-UNIT-084` con API simulada, no contra la API real.**
- **Duda abierta, pendiente de decisión del usuario**: la secretaría no tiene `revocacion_tutor.crear` por defecto, lo que contradice el redactado de `CA-FAM-UNIT-084` (la secretaría revoca el vínculo).
- **Documentación**: `REQ-FAM-UNIT/{funcional §20,operacion §11}.md`, `manual-usuario/{secretaria,admin}.md`, `SYSADMIN.md`, `RUNBOOK.md`, `README.md`. Despliegue: sin cambios, reversión = versión anterior de la web.

---

## 2026-10-28 · `1.14-c`: condiciones de uso, aceptaciones y muro de condiciones (`REQ-FAM-UNIT-003`, rama `feature/REQ-FAM-UNIT-1-14c-condiciones-muro`)

- **Implementación** de `1.14-c` sobre `ADR-067`: registro de muros de sesión en el núcleo (`SessionWall`, `SessionWallRegistry`) y *middleware* único `RequireSessionWalls`, que sustituye a `RequireMfaEnrollment`; el muro de MFA pasa a ser uno registrado sin cambiar su comportamiento observable; muro de condiciones de `fam_unit` (solo tutores, una consulta por petición, sin caché entre peticiones). Tabla `terms_acceptances` (solo anexar), `condiciones_uso` gestionable en `/terms-versions`, `GET /terms-acceptances`, `GET /me/terms` y `POST /me/terms-acceptances` (35 *endpoints* en el módulo), permiso `aceptacion_condiciones.leer`, `session_walls` en `GET /me` y `POST /auth/session`, y la pantalla `/condiciones-de-uso`.
- **Decisiones de detalle** `funcional.md §19` (D-29 a D-40), a revisar: auditoría `Selective` de `TermsAcceptance` (D-29), semántica de `GET /me/terms` (D-30), aceptación solo de la versión publicada (D-31), `GET /terms-acceptances` por cursor (D-32), retirada de `fam_unit.terms.kind_not_available` (D-33), registro de muros sin pasar por el contenedor (D-34), `session_walls` en el presentador (D-35), SPA con `wall-required` (D-36), pantalla del muro (D-37), traducciones pendientes de `traductor` (D-38), E2E contra la API simulada (D-39) y ausencia de claves `errors.*.mfa-enrollment-required` (D-40).
- **Hallazgo**: `errors.title.mfa-enrollment-required` y `errors.detail.mfa-enrollment-required` no existen en `lang/*/errors.php` (los cuatro idiomas); el `403` del muro de MFA responde con la clave sin traducir. No se corrige en `1.14-c` (`ADR-067 §5.6`); seguimiento en el issue #486.
- **Documentación**: `REQ-FAM-UNIT/{funcional §19,datos,api,permisos,operacion §10}.md`, `REQ-AUTH/funcional.md` y `REQ-BO/api.md` (referencias a `RequireMfaEnrollment`), manual de usuario (`familia.md` nuevo, `admin.md`, `secretaria.md`), `PRIVACY.md` 0.3.11, `SECURITY.md` 0.3.16, `RUNBOOK.md` 0.3.15, `SYSADMIN.md` 0.8.22, `ARCHITECTURE.md` 2.5.10, `README.md` 2.6.38.
- **No probado**: el E2E contra la API real (`D-39`) y la reversión sobre un servidor (`OPEN-11`).

---

## 2026-10-28 · `ADR-067`: registro de muros de sesión (`REQ-FAM-UNIT-003`, rama `chore/adr-067-muros-de-sesion`)

- **`ADR-067` ACEPTADA**: registro `SessionWall` en el núcleo y un único *middleware* `RequireSessionWalls` que sustituye a `RequireMfaEnrollment`; el muro de MFA pasa a ser uno más sin cambiar su comportamiento; muro de condiciones de `fam_unit` (solo tutores). Resuelve el diseño de `OPEN-FAM-UNIT-12`. Aprobadas las ampliaciones L1 (`AR-07a` 35→37), L2 (rutas `[]` de la SPA 7→8), L3 (6 rutas exentas), L5 (error en el catálogo de `ADR-038`), L6 (orden de muros) y `OPEN-067-01..06`.
- **Documentación enmendada**: `REQ-FAM-UNIT`, `REQ-AUTH`, `REQ-CORE` (`session_walls` en `GET /me`), `REQ-BO` (`CA-BO-011`), `ARCHITECTURE.md` 2.5.10, `REQUISITOS` 3.2.22. Sin código: lo implementa `1.14-c`.

---

## 2026-10-27 · `1.14-b`: implementación del consentimiento de imagen y los textos legales (`REQ-FAM-UNIT-004`, rama `feature/REQ-FAM-UNIT-1-14b-implementacion`)

- **Implementación** de la entrega `1.14-b` de la especificación aprobada: tablas `terms_versions` (con `kind` desde su creación, solo los dos tipos de imagen) e `image_consent_decisions` (solo anexar, FK `RESTRICT` al texto), **sin** tabla de estado: el estado vigente se calcula en origen (`ADR-066 §5.2`, `RN-FAM-UNIT-45`, `-72`). 11 *endpoints* nuevos (32 con los de `1.14-a`): estado, histórico por cursor, registro de decisiones por portal y presencial, informe CSV en cola, `GET /image-consent-texts` (`RN-FAM-UNIT-75`) y gestión de versiones `/terms-versions`. Interfaz pública `ImageConsentPolicy` (`isPublishable`/`blockingAmong`, en cerrado, lista vacía = excepción, sin caché). Permisos `consentimiento_imagen.*` y `texto_legal.*` con siembra (`secretaria` con `texto_legal.leer`) y resolutor `unidad_familiar`; mapa de `AR-10` ampliado.
- **Cambios en `Core`** (`INV-007`): `kind image_consents` de `data_exports` (migración *expand*), interfaz `ExportJobLifecycle` para el trabajo en cola de otro módulo y su permiso en `GET /data-exports/{id}`.
- **Hallazgo**: la premisa de `RN-FAM-UNIT-74` no se cumplía en el código (`GuardianLinkService` ya solo verificaba en la transición `false`→`true`): `RN-FAM-UNIT-74` pasa a regla confirmada y ya cumplida, cubierta por un test de regresión que pasa antes y después (`funcional.md §18`, D-14).
- **Tanda de correcciones tras las revisiones (2026-10-27, decisiones del usuario)**: (A, M2) por `portal` el cliente envía la versión del texto que el tutor vio y, si ya no es la publicada, `409 text_version_outdated` (`RN-FAM-UNIT-69`, `CA-FAM-UNIT-107`); (B, M1) límite por centro y usuario en `POST /image-consent-decisions` y `POST /image-consents/exports` (`RN-FAM-UNIT-76`, `config/fam_unit.php`, `429`) y una decisión idéntica a la vigente responde `200` sin fila ni auditoría (`RN-FAM-UNIT-77`, `CA-FAM-UNIT-108` a `-110`); (C) **ampliación de `Core` ratificada** (`ExportJobLifecycle`, `kind image_consents` de `data_exports`, permiso en `DataExportsController`), documentada en `REQ-CORE/{datos,api,funcional,permisos}.md`; (D, `db-reviewer`) la FK `student_person_id` de `image_consent_decisions` ya no crea un índice redundante y el `down()` de `image_consent_decisions` y `terms_versions` lanza una excepción si hay filas (migraciones editadas: aún no estaban mezcladas); (E, `doc-reviewer`) `PRIVACY.md` 0.3.10 (informe CSV), `ARCHITECTURE.md` 2.5.9 (`AR-10`), `README.md` 2.6.36 y reformulación de `RN-FAM-UNIT-74`.
- **Decisiones de detalle** `funcional.md §18` (D-14 a D-24), a revisar. Textos de error y etiquetas de recurso en los cuatro idiomas.
- **Documentación**: `REQ-FAM-UNIT/{funcional §18,datos,api,permisos,operacion §9}.md`, `REQ-CORE/{funcional,permisos}.md`, `PRIVACY.md` 0.3.9, `SECURITY.md` 0.3.14, `RUNBOOK.md` 0.3.14, `SYSADMIN.md` 0.8.21, `ARCHITECTURE.md` 2.5.8, `README.md` 2.6.35.
- **Verificado** (suite completa, tras la tanda de correcciones): 1978/1978 Pest Unit+Feature y 51/52 Concurrency (1 omitido); Pint y Larastan en verde (ESLint, `lint:i18n` y `vue-tsc` en verde en la entrega anterior: sin cambios de frontend).
- **Condiciones previas a cargar datos reales** (sin cambio): validación jurídica de `OPEN-FAM-UNIT-08`, criterio sobre 14 y 18 años y respuesta a `OPEN-066-02`.

---

## 2026-10-27 · `1.14-b`: `ADR-066` y especificación del consentimiento de imagen (`REQ-FAM-UNIT-004`, rama `feature/REQ-FAM-UNIT-1-14b-consentimiento-imagen`)

- **`ADR-066` ACEPTADA** (fuente única del consentimiento de imagen, `fam_unit`; estado calculado en origen sin la tabla `image_consents`; interfaz `ImageConsentPolicy`; unanimidad de representantes legales para `autorizo`, `OPEN-066-01..05` resueltas). Dos niveles de imagen, `web` y `redes_sociales`, confirmados por el usuario (sin separar por red social).
- **Especificación de `1.14-b` enmendada y aprobada por el usuario** (solo documentación; nada implementado): 27 cambios de `ADR-066 §9`, `RN-FAM-UNIT-67..75`, `CA-FAM-UNIT-086..106`, `OPEN-FAM-UNIT-22..25` resueltas, recurso de permisos `texto_legal` (antes `condiciones_uso`), `terms_versions` adelantada de `1.14-c`, endpoint `GET /image-consent-texts`, corrección de duplicados de numeración (`RN-40`, `CA-050`, dos secciones 14).
- **Cambia código de `1.14-a`** (`RN-FAM-UNIT-74`): `legal_guardian_verified_at` solo se fija en la transición `false`→`true`; se implementa en `1.14-b` con test de regresión.
- **Condiciones previas a cargar datos reales**: validación jurídica de `OPEN-FAM-UNIT-08`, criterio sobre 14 y 18 años (`OPEN-FAM-UNIT-18`) y si un texto nuevo invalida los `autorizo` anteriores (`OPEN-066-02`).
- **Versiones**: `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` 3.2.21, `README.md` 2.6.34.

---

## 2026-10-27 · Bajas de `1.14-a` (issues #472 y #469; rama `fix/REQ-FAM-UNIT-bajas-1-14a`)

- **#472**: `GuardianLinkService::find()` (PATCH, DELETE y revocación) aplica la misma regla que el listado y el detalle (`RN-FAM-UNIT-40`): sin `revocacion_tutor.leer`, un vínculo revocado es `404` indistinguible de uno inexistente; el levantamiento queda exento. `CA-FAM-UNIT-049`.
- **#469**: migración aditiva `2026_10_27_100100_add_principal_guardian_same_unit_foreign_key` (único `(tenant_id, family_unit_id, id)` en `guardians`, FK compuesta de `family_units` y su índice; `CONCURRENTLY`, `NOT VALID` + `VALIDATE`, `MATCH SIMPLE` para que el principal `NULL` siga permitido): el motor garantiza `RN-FAM-UNIT-02`. Requiere `db-reviewer`. `datos.md §1.1`.
- **#470 resuelta parcialmente** (decisión del usuario, 2026-10-27): contador al estilo `RolloverRateLimit` (`RevocationRateLimit`, `config/fam_unit.php`, 30 intentos por hora por centro y usuario, un cubo por acción, `429` con `Retry-After` y texto en los cuatro idiomas) **solo** en revocar y levantar la revocación (`RN-FAM-UNIT-66`, `CA-FAM-UNIT-050`). Lecturas y demás escrituras, sin límite; `api.md` ya no promete un `429` general. El limitador global de la API es un paso transversal aparte.
- **Revisión de `db-reviewer` de la migración #469**: `up()` reintentable y no destructivo, `lock_timeout` de 5 s con restablecimiento, tests de recuperación (`VALIDATE` fallido sobre fila infractora, índice `INVALID` residual). Seguimiento propuesto: matizar `AR-16` (el índice `family_units (tenant_id, id, principal_guardian_id)` existe solo para cumplirla, `datos.md §7`). Deuda de *contract*: la FK antigua del principal y su índice se retiran dos versiones después.

---

## 2026-10-26 · `1.14-a`: implementación de unidades familiares, tutores, vínculos y revocación (`REQ-FAM-UNIT-001`/`-002`, rama `feature/REQ-FAM-UNIT-1-14a-unidades-tutores`)

- **Implementación** de la entrega `1.14-a` de la especificación aprobada, sin recortar ni ampliar alcance: módulo `fam_unit` (`apps/api/app/Modules/FamUnit/`), cuatro tablas con RLS y claves foráneas compuestas (`family_units`, `guardians`, `family_unit_students`, `guardian_student_links`), 21 *endpoints* (`api.md §2.1` a `§2.5`), revocación por custodia con efecto inmediato y sin caché, resolutor del ámbito `unidad_familiar` por vínculos activos (`familia` y `vinculo_tutor`, entran en el mapa cerrado de `AR-10`), interfaces públicas `FamilyMembership`, `GuardianRecipients` y `FamilyUnitStudents`, once permisos con su siembra (`FAMILY_PERMISSION_*`, comando `fam_unit:grant-permissions`) y `PersonDirectory` en `Core\Domain` (`OPEN-FAM-UNIT-03`). Fuera de esta entrega: consentimiento de imagen (`1.14-b`), condiciones de uso y muro (`1.14-c`), detalle de custodia (espera ADR) y **todas las pantallas** (`funcional.md §15`, D-9).
- **Decisión nueva del usuario (2026-10-26)**: `PATCH /guardians/{id}` no cambia de unidad (`RN-FAM-UNIT-14`, `CA-FAM-UNIT-009`). Cerrados los huecos de `funcional.md §14` salvo `RN-FAM-UNIT-63` (es de `1.14-c`): `CA-FAM-UNIT-038` (`RN-FAM-UNIT-35`), `-039` (`RN-FAM-UNIT-37`) y `-029` (`RN-FAM-UNIT-38`).
- **Decisiones de detalle** (`funcional.md §15`, D-1 a D-13), a revisar: código de unidad opcional y generado `UF-000001`; filtros `status=revocado` e `include_deleted` con `403`; `isAccessRevoked()` independiente de la contratación y solo sobre vínculos vivos (**riesgo para `1.14b`**, D-10); tres servicios sancionados para `familia` en `AR-10`.
- **Decisiones del usuario sobre el informe (2026-10-26)**: D-10 resuelta con `RN-FAM-UNIT-39` y `CA-FAM-UNIT-027` (un vínculo revocado no se da de baja, ni directo ni por la baja del tutor: `409 fam_unit.link.revoked_not_deletable`); D-9 resuelta: pantallas de personal y `CA-FAM-UNIT-084` pasan a la entrega `1.14-d`.
- **Documentación**: `REQ-FAM-UNIT/{funcional (§14 y §15),datos,api,permisos,operacion (§6 y §8)}.md`, `REQ-CORE/funcional.md` (`PersonDirectory`), `SYSADMIN.md` 0.8.20, `RUNBOOK.md` 0.3.13, `ARCHITECTURE.md` 2.5.7 (patrón de ámbito por relaciones activas, `AR-10`), `README.md` 2.6.33, OpenAPI (`fam-unit.yaml`, `components.yaml`).

---

## 2026-10-26 · `1.14`: especificación de `REQ-FAM-UNIT` (rama `feature/REQ-FAM-UNIT-1-14-unidad-familiar`)

- **Especificación aprobada por el usuario** (solo documentación; nada implementado): `docs/modulos/REQ-FAM-UNIT/` con `RN-FAM-UNIT-01..65`, `CA-FAM-UNIT-001..085` y `OPEN-FAM-UNIT-01..21`, todas aceptadas con su recomendación. Nueve tablas, resolutor de ámbito `unidad_familiar` por vínculos activos, interfaces en `FamUnit\Domain` (`FamilyMembership`, `GuardianRecipients`, `ImageConsentPolicy`, `FamilyUnitStudents`). Partición en `1.14-a` (unidades, tutores, vínculos, revocación), `1.14-b` (consentimiento de imagen) y `1.14-c` (condiciones de uso).
- **Condiciones que quedan**: ADR de custodia como categoría especial (`OPEN-05`); `architect` diseña el registro de «muros de sesión» antes de `1.14-c` (`OPEN-12`); ADR corto de fuente única del consentimiento de imagen antes de `1.14-b` (`OPEN-09`); validación jurídica de la unanimidad (`OPEN-08`) antes de datos reales; restauración de copias vs. revocaciones, a `1.26` (`OPEN-21`).
- **Plan**: versión 2.3.15. `README.md` 2.6.32 (corrige además el estado de `1.12b` y de las Bajas de `1.12`, que figuraban por mezclar).

---

## 2026-10-21 · `1.12b`: implementación del rollover del curso (`REQ-CURSO-002`, rama `feature/REQ-CURSO-1-12b-rollover`)

- **Implementación** de la especificación aprobada, sin recortar ni ampliar alcance: ampliación de `Core\Domain\UserDirectory::activeIdsAmong()` (I-19); contrato `AcademicYearRolloverParticipant` + registro + objetos de valor en `Curso\Domain` y generalización del filtro por módulo (`ModuleScopedContribution`); tablas `year_rollovers` y `year_rollover_items` (disparador de `ADR-057`, auditoría de cada ítem, `OPEN-CURSO-37` = b); servicios de solicitud, ejecución, reversión y cancelación (transiciones condicionales, actor del solicitante, transacción `REPEATABLE READ` con reintento de `40001`); dos trabajos en la conexión `database_long`/cola `long` (`tries = 1`, `timeout = 600`, `retry_after = 900`); 7 *endpoints* bajo `/academic-year-rollovers`, recurso de permisos `apertura_curso_academico` (`leer`, `crear`, `eliminar`; siembra solo en `administrador_centro`) y comandos `curso:grant-rollover-permissions` y `curso:rollover-reset`; el `409 rollover_in_progress` de la activación; participante `AcadRolloverParticipant` (12 elementos, casilla `copy_teaching_assignments`).
- **Infraestructura** (**ratificada por el usuario el 2026-10-21**, `REQ-CURSO/funcional.md §16.1` D-1): **segundo proceso de cola** `worker-long` (`compose.yaml`, `infra/quadlet/worker-long.container`, `infra/install.sh`): `queue:work database_long --queue=long --tries=1 --timeout=600`. Unidad aparte y no una cola más del *worker* de #128 porque el `retry_after` es de la conexión con la que se lee la cola (900 s frente a 180 s). `QueueWorkerTest` cubre las colas de ambos procesos.
- **Web**: asistente de cuatro pasos (origen, elementos con requisitos y aviso textual, simulación, confirmación), detalle de la copia con consulta de espera creciente (2-30 s, tope 10 min, «Comprobar de nuevo»), «Revertir copia» y «Cancelar copia», sección «Copia de estructura» en la ficha del curso, «Abrir curso siguiente» en el listado, enlace a la copia en el `409` de la activación y aviso en el diálogo de reapertura; claves es/en/de/fr (en/de/fr son textos de partida pendientes de `traductor`).
- **Medición `CA-CURSO-149`** (centro de 40 grupos: 3 etapas, 12 cursos de etapa, 40 grupos, 10 subgrupos, 120 asignaturas, 400 asignaturas de grupo, 9 períodos, 3 escalas, 6 marcos; y, en la otra serie, 400 asignaciones, 40 tutorías y 1.200 sesiones; tres corridas, mediana; `tests/Concurrency/RolloverMeasurementTest.php`, opt-in con `ROLLOVER_MEASURE=1`, PostgreSQL 18 de desarrollo): **sin la casilla, copia 4,0 s (4,1 / 3,9 / 4,0) y reversión 1,8 s (1,8 / 1,8 / 1,8); con la casilla, copia 13,6 s (13,1 / 13,6 / 14,2) y reversión 6,7 s (6,4 / 6,7 / 6,8)**. Mediana × 3 ≪ 600 s: `timeout = 600` y `retry_after = 900` se mantienen (`REQ-CURSO/operacion.md §1`). La cifra no se ajusta.
- **Verificado** (local, sobre el estado de esta rama): Pest de la apertura del curso (`RolloverContractTest`, `AcadRolloverTest`, `AcadRolloverTeachingTest`, `RolloverOpenApiTest`, `QueueWorkerTest`, `UserDirectoryActiveTest`), 5 de `tests/Concurrency/RolloverConcurrencyTest.php` (`CA-CURSO-131`, `-132`, `-158`, con procesos reales), 1753 Vitest, ESLint, `vue-tsc`, `lint:i18n`, Pint y Larastan; la suite completa (`composer test`) se registra en el último commit de la rama.
- **Documentación**: `REQ-CURSO/{funcional (§16: decisiones de implementación),datos,api,permisos,operacion}.md`, `REQ-ACAD/funcional.md §21.9`, `REQ-CORE/funcional.md` (`UserDirectory`), `docs/manual-usuario/admin.md` («Abrir el curso siguiente»), `SYSADMIN.md` 0.8.18, `RUNBOOK.md` 0.3.11, `ARCHITECTURE.md` 2.5.6 (patrón «contrato síncrono por módulo + trabajo en cola del llamador»), `README.md` 2.6.29, OpenAPI (`curso.yaml`, `components.yaml`).
- **Revisiones independientes de `1.12b` y su corrección** (2026-10-21): `db-reviewer` (índices redundantes `withIndex: false`, motivo real del índice de tres columnas, ancla `timetables` fuera de la foto `REPEATABLE READ` con salida `target_changed`, bloqueos del participante antes de repetir `checkRevert()` con `RolloverBlockedException`; `year_rollover_items.public_id` queda como deuda aceptada); `security-reviewer` (límite por centro de las dos solicitudes que encolan trabajos largos, entorno de `worker-long` sin `DB_OWNER_*` ni `DB_PLATFORM_*`, `core:queue-health --queues` con un `HealthCmd` por proceso, sin `v-html` con test; la no revalidación del permiso al ejecutar y el ámbito `todos` documentados en `permisos.md §7.2`); `doc-reviewer` (estado y tiempos verbales de las dependencias resueltas). Las traducciones en/de/fr de `curso` ya las había revisado `traductor` (`4c5752e`). Documentos raíz: `PLAN-IMPLEMENTACION.md` 2.3.12, `README.md` 2.6.30, `SYSADMIN.md` 0.8.19, `RUNBOOK.md` 0.3.12.
- **Defecto hallado por el E2E real `CA-CURSO-147`** (2026-10-21): la columna «Elemento» de «Resultado por elemento» pintaba el código crudo (`acad.education_levels`). `AcademicYearRolloverResource` añade `label` a cada elemento de `result.elements` (traducido al leer, con la misma clave que la simulación y buscado en el registro entero, de modo que una copia de un módulo después descontratado conserva su etiqueta); tipos TS, OpenAPI y `api.md` actualizados, y la columna usa `row.label`. Tests: Pest en cuatro idiomas y Vitest de la vista. El spec E2E espera al heading «Nuevo curso», comprueba la URL y busca la etiqueta como `rowheader`.
- **Suite completa tras las correcciones** (`composer test`, 2026-10-21): 1764/1764 Pest Unit+Feature (26.306 aserciones) y 41/42 Concurrency (1 omitido: la medición opt-in `ROLLOVER_MEASURE=1`); Vitest 1756/1756 en 127 ficheros; ESLint, `lint:i18n`, `vue-tsc`, Pint y Larastan limpios.
- **Sin ejecutar**: el E2E `CA-CURSO-147` (`apps/web/e2e/curso-rollover.spec.ts`, enlazado en `scripts/e2e-real-api.sh`): `npm run test:e2e:real` recrea el centro `demo` y exige permiso expreso. Tampoco se ha probado el arranque de `worker-long` por `podman compose` ni como unidad Quadlet en un servidor.

---

## 2026-10-21 · `1.12b`: especificación del rollover del curso (`REQ-CURSO-002`, rama `chore/REQ-CURSO-1-12b-spec`)

- **Especificación aprobada por el usuario** (solo documentación): `REQ-CURSO` `RN-CURSO-61..86`, `CA-CURSO-123..158`, `OPEN-CURSO-28..37`; participante de `acad` en `REQ-ACAD §21` (`RN-ACAD-145..157`, `CA-ACAD-142..153`). `OPEN-CURSO-37` resuelta con la opción b (auditar cada ítem; premisa de `ADR-040 §4.5` corregida). Precondición de implementación: #128 mezclado.

## 2026-10-20 · Worker de colas desplegable (issue [#128](https://github.com/pirexia/plataforma-educativa/issues/128), rama `fix/REQ-CORE-128-worker-colas`)

- **Infraestructura**: servicio `worker` en `compose.yaml` (perfil `worker`/`full`, misma imagen que `api`, sin puerto, `HealthCmd` = `core:queue-health`) y `infra/quadlet/worker.container` (`Wants=`+`After=`, sin `Requires=`/`BindsTo=`, `StopTimeout=130`). Comando: `php artisan queue:work database --queue=auth-mail,core-mail,bo-mail,default,auth-maintenance,core-maintenance,backoffice-maintenance,core-exports,core-imports --tries=3 --backoff=30 --timeout=120 --sleep=3 --max-time=3600 --max-jobs=1000` con `DB_QUEUE_RETRY_AFTER=180`. **Horizon no se adopta** (`OPEN-BO-23`, `CLAUDE.md §1`): sin dependencias nuevas.
- **Código**: `core:queue-health` (`QueueHealthCommand`, módulo `core`) falla (salida 1) si hay un trabajo disponible sin tomar desde hace `core.queue_health_max_age_minutes` (5 por defecto, `CORE_QUEUE_HEALTH_MAX_AGE_MINUTES`). Tests: `tests/Feature/Core/QueueWorkerTest.php` (8), incluido un guarda que exige que `compose.yaml` y la unidad Quadlet listen toda cola que el código usa con `->onQueue()`.
- **Documentación**: `SYSADMIN.md` 0.8.16 (§2 y «Pendiente»), `RUNBOOK.md` 0.3.10 (§2.1, nuevo §2.8, drenado de `auth-mail` con el *worker* real, 3b.4), `REQ-CORE/operacion.md` y `REQ-BO/operacion.md` (las filas que daban por ausente el *worker*), `README.md` 2.6.27, `ARCHITECTURE.md` 2.5.5.
- **Prueba real (desarrollo, 2026-10-20)**: se encoló `PurgeExpiredIdempotencyKeys` (cola `core-maintenance`); `core:queue-health` dio `ok queue=core-maintenance pending=1 oldest_age_min=0` (salida 0); envejecido 10 min dio `STALE queue=core-maintenance pending=1 oldest_age_min=10` (salida 1); el comando de worker de arriba (con `--max-time=12`) registró `PurgeExpiredIdempotencyKeys … core-maintenance RUNNING` y `… 17.09ms 34MB DONE`, y terminó con `Worker STOPPED Maximum run time exceeded` (salida 0); `jobs` quedó a 0 y `core:queue-health` volvió a salida 0.
- **Revisión independiente (correcciones)**: `MailEnvironmentGuard` (`app/Support/Mail`, lanzada desde `CoreServiceProvider::boot()`) aborta API, worker y comandos con `MAIL_MAILER` en `log`/`array` fuera de `local`/`testing` (A-1; `MAIL_*` y `QUEUE_CONNECTION` añadidos a `plataforma.env.example` y `MAIL_MAILER=smtp` a `compose.prodlike.yaml`); fichero de entorno propio `plataforma-worker.env.example` (M-1; **lleva `DB_OWNER_*` a propósito**: tres purgas de `auth-maintenance` borran por `pgsql_owner`, decisión pendiente del usuario); `SendMfaChallengeCodeEmail`/`SendMfaEnrollmentCodeEmail` con `retryUntil()` y descarte si el código ya caducó, tolerantes a trabajos de la versión anterior (B-1); `NoNewPrivileges`/`DropCapability=ALL` y `cap_drop`/`no-new-privileges` (B-2, comprobado: el generador Quadlet emite `--cap-drop all --security-opt=no-new-privileges` y el worker y `core:queue-health` funcionan con las capacidades retiradas); `infra/install.sh` y RUNBOOK arrancan, paran y reinician también `worker.service`; frases falsas sobre el planificador corregidas enlazando [#453](https://github.com/pirexia/plataforma-educativa/issues/453).
- **`CLAUDE.md` 2.7.2** (aprobado por el usuario): la fila «Colas» de §1 pasa de «sin ningún worker desplegado» a «consumidas por `queue:work` (servicio `worker`, issue #128, resuelto)»; Redis + Horizon sigue «elegido y no instalado».
- **No probado**: arranque del servicio `worker` por `podman compose` ni de la unidad Quadlet en un servidor (el bloqueo de permisos de `RUNBOOK.md` 3b.2); sí se validó en seco el generador de Quadlet (salida 0) y que `podman compose --profile worker config` lista el servicio. **Pendiente, hallazgo relacionado**: tampoco hay servicio para el planificador (`schedule:work`), pese a que `routes/console.php` y `REQ-BO/operacion.md` dicen que corre en su propio contenedor.

---

## 2026-10-20 · Bajas de `1.12-a` y de `1.12-b` (#446, #450, #451; rama `fix/REQ-ACAD-446-450-451-bajas`)

- **#446 db** (`REQ-ACAD-002`): (a) y (b) `2026_10_18_100100` con `lock_timeout` y reintento acotado e idempotencia por tabla (editada en su sitio: solo afecta a instalaciones nuevas); (c) migración `2026_10_20_100100` que retira cinco índices `(tenant_id, academic_year_id)` redundantes (medido con `EXPLAIN`; se conservan los de `facility_bookings` y `timetables`); (d) migración `2026_10_20_100200` con el único parcial `(tenant_id, time_slot_id, teaching_assignment_id) WHERE deleted_at IS NULL` en `timetable_sessions`.
- **#446 seguridad**: B-1 decisión consciente documentada (`datos.md §9.6`, `permisos.md §10.5`) y test de que `acad` no expone ids internos; B-2 riesgo aceptado por escrito; B-3 un usuario borrado se muestra como `acad.staff.removed` y nunca con su nombre (`UserDirectory`/`StaffDirectory`, `ActiveUserRef::removed`); B-4 nota en `permisos.md`. Hallazgo nuevo: #455 (`GET /audit-logs` expone claves foráneas internas, sistémico).
- **#446 documentación y textos**: `SECURITY.md` 0.3.12, `PRIVACY.md` 0.3.7 (§2.7), `README.md` 2.6.27 (cifra «53 módulos» verificada: 53 secciones 5.1-5.53 del documento de requisitos; 5 contextos implementados); término alemán unificado «Unterrichtsstunde».
- **Revisión de #446**: migraciones en dos fases con reutilización del índice válido y comprobación de parejas repetidas antes del único; tests HTTP con usuario borrado (tutores, sesiones, reservas), aislamiento de `UserDirectory` y no exposición de ids internos ampliada; criterios propios `CA-ACAD-154` a `-159`; cabeceras de estado de `REQ-ACAD`, manuales de usuario y `SYSADMIN.md` al día.
- **#450**: `exact: true` en las opciones de Select de los E2E de `acad` (`Trimestre` coincidía con `Cuatrimestre`). **#451**: `CA-CORE-247` con una única página simulada de 1.000 filas (≈15 s → ≈2,5 s) y timeout explícito de 15 s.

---

## 2026-10-19 · `1.12-b`: marcos especiales y reservas (rama `feature/REQ-ACAD-1-12b-marcos-especiales-reservas`)

- **`acad`** (`REQ-ACAD-002`, `RN-ACAD-110` a `-111`, `-124`, `-125`, `-140` a `-144`, `CA-ACAD-136` a `-141`): marcos horarios **especiales** (jornada intensiva) con `valid_from`/`valid_to` dentro del curso (`AcademicYearSharedLock`), sin solape con otro especial de la etapa (`frame_outside_academic_year`, `frame_overlap`, `frame_dates_invalid`) y su efecto en la detección de conflictos (`FrameCoexistence`: el especial sustituye al ordinario de su etapa y coexiste con las demás); el cambio de fechas con sesiones se rechaza con `timetable_conflict` si hace coexistir sesiones en conflicto. Desaparece el `422 frame_type_invalid` para `especial` de `1.12-a`. **Reservas** de aulas y recursos: tabla `facility_bookings`, 4 *endpoints* (sin `PATCH`), `booking_conflict` contra otras reservas y contra las sesiones del marco vigente ese día, `booking_outside_academic_year`, todo bajo el ancla `FOR UPDATE` de `timetables`; un espacio con reservas vivas en un curso en planificación o activo no se borra.
- **Permisos** (`OPEN-ACAD-42`): recurso `reservas` (`leer`, `crear`, `eliminar`), con `eliminar` de ámbito `todos` o `propios`; resolutor (`propios`, `reservas`) registrado por `acad` y **ampliación aprobada del mapa cerrado de `AR-10`** (`reservas`); siembra `docente`/`tutor_grupo` con `propios` (`ProvisionTenantDefaults::STRUCTURE_PERMISSION_PROPIOS_GRANTS`, `acad:grant-structure-permissions`).
- **Web**: `/academico/reservas` (listado con filtros, alta con el conflicto nombrado como texto, cancelación con confirmación), tipo y vigencia de marcos especiales en la ficha de etapa y de marco, selector «Marco horario» en la vista de grupo y vigencia en texto de las sesiones de una jornada especial.
- **`core`**: `UserDirectory::refsByIds()` confirmada por el usuario el 2026-10-19 (`REQ-CORE/funcional.md`, `REQ-ACAD/funcional.md §19.1` I-1).
- **No incluido**: `TeachingMembership` (`OPEN-ACAD-43` = A); PDF, importación, festivos y exámenes (`OPEN-ACAD-37` a `-39`).
- **Documentación**: `REQ-ACAD/funcional.md §20` (decisiones I-8 a I-18), `api.md §12.8`, `datos.md §9.2`, `permisos.md §10`, `operacion.md §12.5 bis`, manuales de administración, dirección, secretaría y profesorado, `SYSADMIN.md`, `RUNBOOK.md`, `ARCHITECTURE.md` 2.5.4, `SYSADMIN.md` 0.8.15, `RUNBOOK.md` 0.3.9, `README.md` 2.6.26.
- **Revisiones**: `db-`, `security-` y `doc-reviewer` hechas y corregidas, y `traductor` aplicado. Cierre de la revisión: `booking_conflict` sin identificadores ajenos, rechazo del cambio de fechas del curso que deje fuera marcos especiales o reservas (`RN-ACAD-144`, `CA-ACAD-141`), índice redundante de `facility_bookings` retirado, aviso `acad.booking.cancel.out_of_scope`.
- **Pendiente**: `PLAN-IMPLEMENTACION.md` y `memory.md` (los actualiza la sesión orquestadora). El E2E `CA-ACAD-135` ya tiene su especificación en `apps/web/e2e/`; su ejecución contra la API real la decide la sesión orquestadora.

---

## 2026-10-18 · `1.12-a`: horarios y asignación docente (rama `feature/REQ-ACAD-1-12-horarios-spec`)

- **`acad`** (`REQ-ACAD-002`, `RN-ACAD-90` a `-128`, `CA-ACAD-107` a `-134`): los 21 *endpoints* de `1.12-a` — espacios (5), marcos horarios ordinarios con franjas (5), asignación docente (4; sin `PATCH`, `405`), tutores de un grupo (2) y sesiones de horario con vistas semanales por grupo, profesor, aula o asignatura (5). Detección de conflictos de profesor, aula y grupo (`timetable_conflict` con `params.conflicts`) bajo `FOR UPDATE` del ancla `timetables` del curso (`RN-ACAD-125`, `TimetableAnchor`); `409 has_dependents` ampliado a tutores, asignaciones, marcos y sesiones (`RN-ACAD-96`).
- **`core`**: `UserDirectory` ampliada con `findActiveByPublicId()`, `displayNamesByIds()` (aprobadas) y `refsByIds()` (añadida al implementar, a confirmar).
- **Web**: sección «Profesorado» en la ficha de grupo, `/academico/horarios` con rejilla CSS Grid (semántica de tabla, teclado, lista por día a 320 px), diálogo de sesión con el conflicto nombrado, `/academico/espacios` y editor de franjas; textos en es/en/de/fr.
- **No incluido**: marcos especiales y reservas (`1.12-b`); interfaz de pertenencia `TeachingMembership` (`OPEN-ACAD-43` = A, con su primer consumidor); PDF e importación (`OPEN-ACAD-38`, `-39`).
- **Documentación**: `REQ-ACAD/funcional.md §19` (decisiones I-1 a I-7), `api.md §12.7`, manuales de administración, dirección, secretaría y profesorado, `SYSADMIN.md` 0.8.14, `RUNBOOK.md` 0.3.8 (reversión), `ARCHITECTURE.md` 2.5.3 (dos patrones).
- **Pendiente**: Playwright `CA-ACAD-135`; revisiones `db-reviewer`, `security-reviewer` y `doc-reviewer`; `PLAN-IMPLEMENTACION.md` y `memory.md` (los actualiza la sesión orquestadora).

---

## 2026-10-17 · `1.11c`: reapertura de un curso cerrado (rama `feature/REQ-CURSO-1-11c-reapertura`)

- **`curso`** (`ADR-059`, opción B; `RN-CURSO-40` a `-48`, `CA-CURSO-087`, `-100` a `-107` y la mitad de reapertura de `CA-CURSO-121`): `POST /academic-years/{public_id}/reopen` con permiso propio `reapertura_curso_academico.actualizar` (`estado_curso_academico.actualizar` no basta) y motivo obligatorio; `AcademicYearTransitions::reopen()` toma `FOR UPDATE` sobre la fila del curso y comprueba, en orden, curso `cerrado`, ningún otro `activo`, es el cerrado más reciente y ninguna validación de reapertura falla (`409` `invalid_transition`, `active_exists`, `reopen_not_latest`, `reopen_checks_failed`); cambia `status` y después inserta la fila de `academic_year_reopenings` en la misma transacción. Sin cambios en `app.assert_academic_year_writable()`, el disparador ni `YC001` (probado con el *hash* de la función). Auditoría sin evento nuevo: `updated` del curso y `created` de la reapertura.
- **Esquema**: tabla *append-only* `academic_year_reopenings` (migración del módulo, RLS forzada, `REVOKE UPDATE, DELETE`, disparador de curso, FK sin acciones referenciales, `created_by NOT NULL`), modelo `AcademicYearReopening` (`AppendOnlyModel`, auditable con política `Full`, alias `academic_year_reopening`).
- **Registro de validaciones de reapertura** (`AcademicYearReopenRegistry`/`Check`/`Failure`), vacío y con el filtro por módulo contratado de `RN-CURSO-60`; evento `AcademicYearReopened` emitido tras el *commit*, sin el motivo.
- **Siembra**: constante `ProvisionTenantDefaults::ACADEMIC_YEAR_REOPEN_PERMISSION_GRANTS` (centros nuevos) y comando `curso:grant-reopen-permission` (centros existentes, `OPEN-CURSO-24` = b), que concede **solo** el permiso nuevo.
- **Web**: acción «Reabrir curso» en la ficha (`reapertura_curso_academico.actualizar`, solo en `cerrado`), diálogo con motivo obligatorio y los tres avisos, `409` con su motivo y el curso `cerrado` en pantalla; el diálogo de cierre explica la ventana. Textos en los cuatro idiomas (en/de/fr completados en el commit `2df1b6d`).
- **Documentación**: `REQ-CURSO` (`funcional.md §4.6` «Implementación en `1.11c`», `datos.md`, `api.md`, `permisos.md`, `operacion.md §3.1`), manual de administración, `SYSADMIN.md` 0.8.13 (nota de despliegue de `1.11c`), `README.md` 2.6.24.
- **Divergencias respecto a la especificación** (documentadas en `funcional.md §4.6`): el modelo extiende `AppendOnlyModel` y no `TenantModel` (la tabla no tiene `updated_by` ni `deleted_at`); límite del motivo de 1000 caracteres; `AcademicYearReopened` se emite aunque `OPEN-CURSO-18` difiera `AcademicYearActivated`/`Closed`.
- **Verificación** (ficheros afectados, no suite completa): Pest `tests/Feature/Curso`, `ProvisionTenantDefaultsTest` y `tests/Concurrency/CursoConcurrencyTest` 184/184; además `tests/Feature/{Architecture,Perm,Core,I18n,Authorization,Modules,Support,Audit,Tenancy,Acad}`, `tests/Unit` y dos de `Backoffice` (926 en verde tras ajustar tres tests que contaban permisos o listaban modelos: `CoreModelsTest`, `RolesModulesEndpointsTest`, `IsolationBatteryTest`); Pint y Larastan en verde; Vitest de `src/modules/curso` 76/76 y Pest `tests/Feature/I18n` 34/34 tras las traducciones (commit `2df1b6d`, ficheros afectados); ESLint, `vue-tsc -b` y `lint:i18n` en verde. La suite completa (`composer test`) la ejecuta el `verificador` antes del PR; su resultado no consta aquí.

---

## 2026-10-17 · `1.11b`: generador `php artisan make:module` (rama `feature/REQ-ARQ-1-11b-make-module`)

- **Comando** `make:module` (`apps/api/app/Console/Commands/MakeModuleCommand.php`, lógica en `apps/api/app/Support/Modules/Scaffolding/`, plantillas en `apps/api/stubs/module/`, mensajes por traducción en `lang/*/make-module.php`): valida nombre, código, los cuatro nombres, entidad y política de auditoría **antes** de escribir y no toca nada si falla (`CA-056-30`, `-33`); sin `--entity` genera las piezas 1-5 de `ADR-056 §3.5` sin capas vacías (`CA-056-31`); las dos ediciones de ficheros compartidos son idempotentes (`CA-056-32`); con `--entity` añade migración, modelo `Auditable`, alias de *morph map*, factoría en `database/factories/<Nombre>/` y test de aislamiento a nivel de modelo.
- **Prueba de extremo a extremo** (`CA-056-34`, `-35`): `apps/api/scripts/verify-make-module.sh` y job `make-module` de `ci-api.yml` (genera con y sin `--entity`, `php -l`, migrate/rollback, grupo `arch`, tests generados, Larastan, y descarta). Los tests de `tests/Feature/Modules/MakeModuleCommandTest.php` prueban comportamiento, no texto de plantilla.
- **Endurecimiento tras revisión**: `--entity` se rechaza antes de escribir si su tabla derivada ya existe en alguna migración (módulos y `database/migrations`) o es de framework, o supera 63 caracteres; cualquier ruta que el plan vaya a crear y ya exista hace fallar `validate()` y `apply()`; los regex de nombre, código y entidad usan `\z` (sin salto de línea final); `verify-make-module.sh` aborta si `DB_DATABASE` no termina en `_test`; el comentario de `migration.stub` cita `tenantForeignId` (ADR-057), `translatableColumn` y el particionado (ADR-029).
- **Divergencias entre el ADR y la forma real de `Curso`/`Acad` resueltas de detalle** (sin cambiar alcance): `routes.php` usa `RequireAuthenticatedUser` + `module-enabled:` (el ADR solo nombraba `module-enabled:`; `AR-07`/hallazgo del E2E de `1.11-b`); el modelo declara `newFactory()` (la factoría vive fuera del espacio que Laravel supone); sin `@mixin IdeHelperX` en lo generado (no hay bloque en `_ide_helper_models.php` y el procedimiento de `CONTRIBUTING.md §3.1` lo añade a mano); `phase` fijo a `'1'` como los cinco módulos; el comando rechaza además un código cuyo fichero `lang/es/<código>.php` ya exista, un alias de *morph map* ya usado y `--audit-policy` sin `--entity`.
- **Documentación**: skill `modulo-nuevo`, `apps/api/app/Modules/README.md`, `ARCHITECTURE.md` 2.5.2 (`§3.4`: fila del generador y disparador de revisión), `CONTRIBUTING.md` 0.3.2 (`§4.2`), `SYSADMIN.md` 0.8.12 (`§4`: nuevo job y nueve *required checks*), `README.md` 2.6.23.
- **Verificación** (ficheros afectados, no suite completa): 18/18 Pest de `tests/Feature/Modules`; `verify-make-module.sh minimal` y `entity` en verde dos veces cada uno (grupo `arch` 210/210 con el módulo generado presente, tests generados 2/2 y 5/5, Larastan sin errores); Pint sobre lo tocado.
- **Pendiente**: el job `make-module` aún no se ha ejecutado en CI (solo en local); marcarlo como *required status check* en la protección de ramas es manual.

## 2026-10-17 · `1.11d-b`: escalas de calificación (rama `feature/REQ-ACAD-1-11d-b-escalas`)

- **`acad`**: tablas `grading_scales` y `grading_scale_values` (disparador de curso, FK de cuatro columnas que arrastra el tipo de escala, `CHECK`s de coherencia por tipo, unicidad de código parcial; migraciones `2026_10_17_100200` y `100300`), modelos `GradingScale` y `GradingScaleValue` auditables, `GradingScaleService` (alta, `PATCH` con `values` como conjunto completo sincronizado por instancia y en una transacción, borrado lógico de la escala con sus valores) y `GradingScaleValidator` (reglas `RN-ACAD-70` a `-89` sobre el estado resultante, decimales en centésimas enteras), 5 *endpoints* (`/grading-scales`) con OpenAPI y claves en los cuatro idiomas. Contrato nuevo documentado: campo `errors.<campo>` de cada error de escala (`REQ-ACAD/api.md §11.7`).
- **Web**: entrada de menú «Escalas de calificación», lista con filtro por tipo, alta y edición en página propia con editor de valores o tramos (Subir/Bajar por teclado con región viva, «Aprobado/Suspenso» con texto), ficha con borrado confirmado, cliente de la API y textos (seis claves nuevas fuera de la tabla de la especificación, ahora recogidas en `funcional.md §10.5.5`).
- **Documentación**: `REQ-ACAD` (`funcional.md §17`/`§17.4` con las decisiones de implementación que la especificación no fijaba, `api.md §11.7`, `datos.md`, `operacion.md`, `permisos.md`), manuales de administración, dirección, secretaría y profesorado, `SYSADMIN.md §2g`, `README.md`, `PLAN-IMPLEMENTACION.md` y `CONTRIBUTING.md §3.1` (el formato de `ide-helper:models --nowrite` ya no coincide con el fichero commiteado).
- **Verificación** (suite completa sobre `47865f1`): 1527/1527 Pest (1500 Unit+Feature y 27 Concurrency), 1584 Vitest (3 omitidos), Pint, Larastan, ESLint, `lint:i18n` y `vue-tsc` en verde.
- **Versiones de cabecera**: `CONTRIBUTING.md` 0.3.1 y `SYSADMIN.md` 0.8.11 (parche, 2026-10-17; coherencia tras la revisión de documentación).
- **Pendiente**: ejecución del E2E `CA-ACAD-101` (requiere permiso expreso); `GradingScaleDirectory` sigue «escrita, no construida». Bajas y Medio diferido en #438.

---

## 2026-10-17 · Retirada del volumen de PostgreSQL 17 (rama `chore/retirar-volumen-pg17`)

- Decisión del usuario (`ADR-061`, volumen conservado una semana): se borran el volumen `plataforma-educativa_postgres-data` y el respaldo de la migración de desarrollo; `compose.yaml` deja de declarar `postgres-data`; `SYSADMIN.md` y `RUNBOOK.md` lo reflejan. `ADR-061` no se modifica. **Sin cambios de código.**

---

## 2026-10-17 · `1.11d-a`: períodos lectivos y trabajo asociado en `curso` (rama `feature/REQ-ACAD-1-11d-a-periodos`)

- **`acad`**: permiso `configuracion_academica.*` (8 códigos de `acad` en total; administrador con las cuatro acciones, los otros cinco roles con `leer`; `acad:grant-structure-permissions` ampliado), tabla `academic_periods` (disparador de curso, FK de tres columnas, `CHECK`s, índices cubrientes; sin `EXCLUDE`), `AcademicPeriodService` con la secuencia de bloqueos curso (`FOR SHARE`) → etapa (`FOR UPDATE`) de `RN-ACAD-54`, 5 *endpoints* `/academic-periods` y OpenAPI, `409 has_dependents` al borrar una etapa con períodos (`RN-ACAD-61`) y la validación `acad.conflict.periods_outside_academic_year` registrada en `curso`.
- **`curso`**: punto de extensión de validaciones del cambio de fechas (`AcademicYearDateChange{Check,Failure,Registry}`; el `PATCH /academic-years/{id}` pasa a transacción con `FOR UPDATE`; `409 curso.conflict.date_change_checks_failed`), `AcademicYearSharedLock::lockForShareById` y filtro por módulo contratado (`ModuleScopedChecks`, `moduleCode()` en `AcademicYearClosureCheck`); la edición del curso en la web muestra el `409`.
- **Web**: sección «Períodos lectivos» en la ficha de etapa (tabla, alta, edición y borrado con confirmación, errores junto al campo, curso de solo lectura), cliente de la API y textos en los cuatro idiomas.
- **Verificación**: suites completas en verde (cifras en el último commit de cada fase y en `memory.md`); concurrencia con procesos reales (`CA-CURSO-115`, `-120`, `-122`, sin `40P01`); un test comprobado por mutación (sin el `FOR SHARE` del curso fallan 4 de 9 tests de concurrencia). **`CA-ACAD-101` (E2E real de períodos) escrito y enlazado en `e2e-real-api.sh`, sin ejecutar.** `CA-CURSO-121` solo en su mitad de cierre.
- **Revisiones**: `db-reviewer` y `security-reviewer` (backend) sin Crítico/Alto/Medio; Bajas en el issue #434.
- **Pendiente**: `1.11d-b` (escalas de calificación) — implementada después, ver la entrada anterior.

---

## 2026-10-17 · Especificación de `1.11d` (períodos lectivos y escalas) y ampliación de `REQ-CURSO` (rama `feature/REQ-ACAD-1-11d-periodos-escalas`)

- **`REQ-ACAD`** (`docs/modulos/REQ-ACAD/`, **APROBADA** por el usuario el 2026-10-16): reglas `RN-ACAD-50` a `-89` y criterios `CA-ACAD-063` a `-106` (los `-103` a `-106` añadidos en la revisión, solo cobertura de reglas ya aprobadas); tres tablas nuevas (`academic_periods`, `grading_scales`, `grading_scale_values`, valores como filas hijas con clave foránea de cuatro columnas), diez *endpoints* (37 en el módulo), recurso de permiso `configuracion_academica` (administrador con las cuatro acciones, los otros cinco roles con `leer`). «Sin solape» y «un solo tipo por etapa» los valida el servicio bajo bloqueo de la etapa (el motor no los impone; se descartó `EXCLUDE` con `btree_gist`, coherente con `ADR-034 §4`). `OPEN-ACAD-24` a `-31` resueltas con las recomendaciones; implementación en dos entregas, `1.11d-a` (períodos y lo común) y `1.11d-b` (escalas). Nada implementado.
- **`REQ-CURSO`** (ampliado, aprobado como parte de `OPEN-ACAD-24` = B): punto de extensión de validaciones del cambio de fechas de un curso (`AcademicYearDateChangeCheck`, `RN-CURSO-49` a `-54`, `409 curso.conflict.date_change_checks_failed`), lectura con bloqueo compartido `AcademicYearSharedLock::lockForShareById` (`RN-CURSO-55` a `-59`, `OPEN-CURSO-25` = B: cambia `RN-ACAD-54` y `-57`) y filtro por módulo contratado en los tres registros (`RN-CURSO-52` y `-60`, `OPEN-CURSO-26` y `-27` = A). Criterios `CA-CURSO-108` a `-122`. Corrige `§7.1` (`AcademicYearSummary` ya incluía `startsOn` y `endsOn`).
- **Verificación**: la propiedad de PostgreSQL de la que depende la ausencia de interbloqueo (un `FOR SHARE` nuevo no espera tras un `FOR UPDATE` ya en cola) se comprobó a mano en PostgreSQL 18 con tres sesiones reales; `CA-CURSO-122` la fija como test de concurrencia con tres procesos. Revisión `doc-reviewer`: sin Crítico/Alto; 5 Medios y 8 Bajos resueltos (residuos de estado, parámetro de mensaje, ficha de etapa que envía siempre `academic_year`, criterios de concurrencia y de cobertura).
- **Plan** 2.3.11: `1.11d` en curso. **Sin cambios de código.**

---

## 2026-10-16 · `ADR-064` y paso `1.15a` (capa visual de la interfaz) en el plan (rama `chore/capa-visual-plan-adr`)

- **`ADR-064`** (ACEPTADA, issue #431): pantalla de acceso por centro en disposición «Panel» (imagen del centro a la izquierda, panel de acceso estrecho a toda altura a la derecha, con logo y nombre del centro arriba y la plataforma solo en el pie), sombra marcada direccional del panel sobre la imagen como única excepción a la regla de sombras de `§22`, `--radius` a 2 px y velo de contraste para el texto sobre imagen. Decidido por el usuario sobre una maqueta navegable tras cinco iteraciones; complementa `ADR-052` sin cambiar sus decisiones.
- **`docs/design-system.md §22`**: reglas `RN-DS-25` a `-29`, **aprobadas y pendientes de implementar** en `1.15a`.
- **Plan** 2.3.11: paso nuevo `1.15a · Capa visual de la interfaz` [OPUS + SONNET], antes de `1.15b`. `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` 3.2.19 (índice de la sección 18).
- **Contexto** (sin código): el centro `demo` de desarrollo recibió color de marca e imagen de acceso original; la alerta Dependabot nº 1 (`decode-uri-component`, solo desarrollo vía la CLI de `shadcn-vue`) se descartó como riesgo tolerable con seguimiento en #430; Bajas de la revisión de #427 en #428.

---

## 2026-10-16 · Corrección: login de la SPA con sesión anónima en caché (#427, rama `fix/REQ-AUTH-login-sesion-anonima`)

- **#427** (Alta, `RN-AUTH-21`, `RN-CORE-28`, `CA-CORE-090`): tras un `POST /auth/session` con `200`, la SPA se quedaba en `/entrar` si antes un `GET /me` había dado `401` (entrada por `/` sin sesión) o tras cerrar sesión sin recargar: `ensureSessionLoaded()` no repite `GET /me` con el estado ya resuelto en `anonymous` y el *guard* devolvía al login. Ahora cada camino que crea una sesión llama a `reloadSession()` antes de navegar: login (`LoginView`), desafío MFA superado (`MfaChallengeStep`), resultado `alta_mfa_requerida` de los *callbacks* de Google y SSO, y salida del muro de alta de MFA (`MfaEnrollmentWallView`). Ni el *guard* ni `useSession` cambian. Los E2E no lo veían porque empiezan en `/entrar`. Tests de regresión en Vitest (`LoginView`, `GoogleCallbackResultView`, `SsoCallbackResultView`) y comprobación en Chromium contra la API real entrando por `/`.

---

## 2026-10-13 · Issues Baja de `1.11` (rama `chore/issues-baja-1-11`): #393, #378 B4/B5, #376, #424

- **#393** (`INV-003`, `ADR-035 §5`, `ADR-057 §5.7` punto 3): confirmado contra el código que `AuditRecorder::record()` no escribía `audit_logs.context` (la columna existía y el modelo la tenía en `$fillable`). Ahora acepta `array $context = []` y lo persiste (`NULL` si vacío). Criterio de `ADR-035 §5` (identificadores y códigos, nunca valores de atributos): solo se admiten escalares (`string`, `int`, `bool`, `null`) anidados en *arrays* y el mismo tope de tamaño que `changes` (`audit.max_value_length`); un `context` que no cumple lanza `InvalidArgumentException` en vez de truncarse. Test de regresión `AuditRecorderContextTest`. Desbloquea `1.11c`.
- **#378 B4** (`AR-06`): nuevo comprobador contra el esquema real: ningún modelo concreto de `app/` sobre una tabla con `tenant_id` extiende `Model` directamente. No exige que toda tabla con `tenant_id` tenga modelo (pivotes y tablas de sondeo de tests, falsos positivos). Control negativo permanente con un esquema de control y dos *fixtures*.
- **#378 B5** (`AR-08`): viable sin falsos positivos (mismos seis ficheros que antes); el escáner pasa de `hasStringLiteral()` a `stringValues()` y busca el código como subcadena. Límite que queda declarado: lo que depende de una variable. Controles negativos y positivos permanentes. **#378 sigue abierto** solo por lo que resta de B3 (rutas `platform/v1` y rutas fuera de `App\Modules`); B1 y B2 se resolvieron en #395-#398, la comprobación del código `permission:` en `1.11-a`.
- **#376**: `roleLiterals.spec.ts` vigila como literal 12 de los 16 códigos de rol; se excluyen `direccion`, `tutor_legal`, `docente` y `estudiante` (los cuatro con homónimo de dominio que cita `ADR-056 §3.3`). La decisión por `.code` sigue prohibida para los dieciséis. `REQ-CORE/funcional.md` (`RN-CORE-23`, `CA-CORE-102`) actualizado.
- **#424**: `docs/design-system.md §22` «Guías de composición visual» y remisión desde `CLAUDE.md §1`. `CLAUDE.md` 2.7.1, `ARCHITECTURE.md` 2.5.1 (`§3.4`, `AR-06` y `AR-08`).
- **Revisión de #393**: `AuditRecorder` calcula el tope con `JSON_THROW_ON_ERROR` (un fallo de serialización, p. ej. UTF-8 inválido, ya no devuelve `""` y elude el tope: lanza `InvalidArgumentException`) y limita el `context` a 3 niveles de anidamiento. Un `context` inválido lanza dentro de la transacción de negocio en curso y la **revierte** (documentado en el docblock de `record()`). Tests ampliados (anidado válido, modo plataforma y sin tenant, NAN/INF/enum/`Stringable`, límite exacto por `mb_strlen`, UTF-8 inválido, profundidad); `AR-06` exige además `RecordsAuditTrail` (hoy sin violaciones). `design-system.md §22` reformulado para no contradecir `§12.2`. Restringir claves y patrones del `context` queda pendiente de decisión.
- **Endurecimiento del `context` (hallazgo M1 de seguridad, #393, decidido por el usuario)**: `AuditRecorder::record()` exige que las claves de los mapas cumplan `^[a-z][a-z0-9_]*$` (las listas indexadas se admiten) y que los valores string sean un código `^[a-z0-9_.-]+$` o un ULID `^[0-9A-HJKMNP-TV-Z]{26}$`; `int`, `bool` y `null` siguen admitidos. Cualquier otra cosa (texto libre, nombres propios, correos) lanza `InvalidArgumentException` sin escribir fila, antes de las ramas de modo plataforma y sin tenant; se mantienen el tope y los 3 niveles. Ningún llamador actual pasa `context` (comprobado por `grep`). Tests de `AuditRecorderContextTest` con controles negativos y positivos.
- **Plan**: nuevo paso `1.23b · Purga física de tenant (#371)` en el Bloque G (obligatorio antes de datos reales e importador), que adelanta el candidato `2.x`.

---

## 2026-10-12 · `REQ-ACAD-001` entrega `1.11-b`: módulo `acad`, estructura académica (rama `feature/REQ-ACAD-1-11b-modulo-acad`)

- **Módulo `acad`** (no esencial, `depends_on ['curso']`): seis tablas de tenant (`education_levels`, `courses`, `groups`, `subgroups`, `subjects`, `group_subjects`) con RLS, `public_id`, borrado lógico, claves foráneas de tres columnas hacia el padre del mismo curso académico y las **primeras tablas reales con el disparador `academic_year_write_guard`** (`AR-13` gana la aserción de no vacuidad sobre el esquema real, `CA-ACAD-021`). Nombres traducibles con `translatableColumn()` y **`AR-16`** (toda columna `*_translations` es `jsonb NOT NULL` con su `CHECK`). Permisos `estructura_academica.{leer,crear,actualizar,eliminar}` (ámbito `todos`), siembra en `ProvisionTenantDefaults` y comando **`acad:grant-structure-permissions`** (comprueba `retired_at`, #387 B-5).
- **API**: 27 *endpoints* (`docs/modulos/REQ-ACAD/api.md`), cadena autenticación → `module-enabled:acad` → `permission:`, `PATCH` de nombres por fusión de idiomas, curso cerrado: `404` en lectura sin `curso_historico.leer` y `409 academic-year-closed` en escritura (`RN-CURSO-33`). OpenAPI en `openapi/paths/acad.yaml`. `AR-07a` sigue en **35** excepciones (las 27 rutas llevan `permission:`).
- **Web**: cinco pantallas, selector visual de curso académico (en la URL, #409) y componente de campo traducible (`ADR-062 §5.7`); `README` de módulos web actualizado (#408).
- **Cifra de #382 / `CA-ACAD-023`** (medida, `AcademicYearWriteGuardOverheadTest` sobre la tabla real `subjects` frente a una tabla de control idéntica sin disparador; 3 corridas, mediana de 5 repeticiones, 20.000 filas por sentencia y 1.000 sentencias): inserción masiva **+104,3 %, +102,5 % y +85,0 %** (con disparador 1,15 s, 1,22 s y 1,11 s; sin él 0,56 s, 0,60 s y 0,60 s); fila a fila **+4,6 %, +12,0 % y +0,3 %** (0,67-0,77 s frente a 0,64-0,68 s). Por debajo de la sonda de `1.10` (+182 % a +195 % masiva; ruido fila a fila): no hay hallazgo que abrir.
- **#407** (inventario tras `1.11`, criterio «cubriente» de `#412`: índice válido, `btree`, no parcial, sin expresiones, que empieza por `(tenant_id, columna)`): de **110** claves foráneas compuestas, **72** sin índice cubriente, **66** de ellas de autoría (`created_by`/`updated_by` a `users`, en todas las tablas de tenant, por convención sin índice) y **6** de otras columnas (`account_lockouts.unlocked_by` y `.user_id`, `saml_auth_requests.linking_user_id`, `user_identities.identity_provider_id`, `user_mfa_exemptions.revoked_by`, `user_sessions.ended_by`). Ninguna de `acad` salvo la autoría. Sin arreglar aquí (decisión del usuario: informar).
- **Revisiones y correcciones** (`db-`, `security-reviewer` y traductor): `RPERM-013` **acotada** en `Core` (`PermissionResolver::canGrant()`: al asignar o clonar un rol que ya contiene permisos de un módulo no contratado, no se exige poseerlos —son inertes—, salvo `deny` explícito del asignador; introducir uno nuevo en un rol exige poseerlo, S-1); texto simple (`code`, `name`) sin NUL, controles ni UTF-8 inválido (S-2, `acad.validation.invalid_characters`); `academic_year` y padres del cuerpo de un curso cerrado ilegible responden como inexistentes (`422`, S-3); índices no parciales que cubren las FK de `group_subjects` (BAJO-1); **#420**: `ModuleSubscriptionsService::missingDependenciesOf` ya no cuenta una dependencia esencial (`acad` → `curso`) como incumplida.
- **Hallazgo del E2E contra la API real** (`CA-ACAD-053`): el alias `auth` de Laravel se ordena antes de `resolve-tenant` y daba `500` con una cookie real (los tests con `actingAs()` no lo veían); las rutas usan `RequireAuthenticatedUser` y un test comprueba la pila ordenada. `e2e-real-api.sh` prepara un centro limpio por suite, con `acad` contratado.
- **Documentación**: `docs/modulos/REQ-ACAD/` (estado de implementación y desviaciones en `funcional.md §16`), manuales de administración, dirección, secretaría y docente, `SYSADMIN.md` 0.8.10 (contratar `acad`, comando de siembra, reversión), `ARCHITECTURE.md` 2.5.0 (`§3.4`), `README.md` 2.6.20, `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` 3.2.18, `docs/i18n.md` y `apps/api/app/Modules/README.md`.

---

## 2026-10-12 · `REQ-ACAD-001` entrega `1.11-a`: infraestructura compartida (`ADR-062`, rama `feature/REQ-ACAD-1-11a-infraestructura-compartida`)

- **`TenantMigration`**: `translatableColumn()` añade `<campo>_translations jsonb NOT NULL` con su `CHECK` generado (`ADR-062 §5.1`, `CA-ACAD-014`; el valor no objeto falla con `23514`, no con un error de operador; la comprobación de valores usa modo `strict` porque en el laxo `$.*` desenvuelve arrays). `tenantForeignId()` crea además el índice `(tenant_id, <columna>)` con nombre explícito de a lo sumo 63 bytes (`{tabla}__{columna}_tenant_idx`, #407, `CA-ACAD-038`); **no retroactivo**: las tablas ya migradas no lo ganan. Docblock huérfano corregido.
- **`App\Support\I18n`**: `Locales`, `TranslationsValidator` (alta y `PATCH` por fusión), `TranslationResolver` (caída de `ADR-062 §5.3`) y códigos comunes `translations.*` en los cuatro idiomas (`CA-ACAD-009`, `-010`, `-012`; la parte HTTP se prueba en `1.11-b`).
- **Auditoría**: `AuditChangeBuilder` desglosa `*_translations` por idioma (`ADR-062 §5.5`, `CA-ACAD-013`).
- **`curso`**: `AcademicYearDirectory::findById()`/`findManyById()`, memoizadas por petición y centro (`CA-ACAD-042`); `GET /academic-years/selectable` (autoservicio, #409, `CA-ACAD-043`; **`AR-07a` pasa de 34 a 35 rutas**, la cifra de 34 se comprobó contra el test antes de ampliarla); OpenAPI y `docs/modulos/REQ-CURSO/` actualizados. `curso:grant-year-permissions` comprueba `retired_at IS NULL` (#387 B-5, `CA-ACAD-041`).
- **Reglas de arquitectura**: `AR-07a` valida que el código de cada `permission:` esté declarado (#378 B3, `CA-ACAD-039`); nueva regla de que solo las migraciones usan `TenantMigration` (`CA-ACAD-040`); `AR-14` escanea además `database/`, `routes/` y `bootstrap/` (#387 B-4).
- **Correcciones de las revisiones de `1.11-a`**: el validador rechaza NUL y controles C0 con `translations.invalid_characters` (seguridad M-1; PostgreSQL lanzaba `22P05`); `translatableColumn()` lanza fuera de `tenantTable()`/`tenantTableAppendOnly()` y el estado pendiente se limpia siempre (`db-reviewer`); `AcademicYearDirectory` no memoiza la inexistencia (B-3); se documenta que el motor no garantiza cadenas no vacías, el escapado obligatorio al presentar (B-2) y que las claves `name_translations.es-ES` de `changes` no son columnas (B-7).
- `ARCHITECTURE.md` 2.4.4 y `README.md` (tabla de versiones) actualizados.
- **Correcciones posteriores pedidas por el usuario** (rama de `1.11-a`): las tablas de prueba de `1.11-a` se borran siempre y se comprueba que no dejan ninguna (`ProbeTables`; causa: el propietario crea y altera fuera de la transacción del test); nombre de índice y de CHECK con separador `__` (`{tabla}__{columna}_tenant_idx`, #415); `TranslationsValidator` exige `maxLength`, acota los errores por claves desconocidas y añade `translations.too_long` (#413); test de cookie de un centro en el host de otro en `/academic-years/selectable` (#416); `PhpScanner` ve concatenación, heredoc, `use` agrupado, `namespace` con llaves, `parent::`/`static::` e invocables por literal, con `DatabaseCapabilitiesTest` (`plataforma_app` no crea objetos ni tablas temporales: `TEMPORARY` revocado a `PUBLIC` en `01-tenancy.sql.tpl` y `bases-test-paralelo.sh`, `pg_temp` al final del `search_path`; bases existentes: `SYSADMIN.md §2b`) (#414); revisión de seguridad del escáner (escapes, mayúsculas, `array()`, `DB_OWNER`, exención acotada a clases de migración, `ProbeTables` solo en bases de test); migración `2026_10_12_100000_add_tenant_foreign_key_indexes` que crea 18 índices de clave foránea donde ningún índice no parcial la cubre (4 ya cubiertas; `tenantForeignId()` gana `withIndex: false`, aplicado en 4 migraciones antiguas para que una instalación nueva converja con una migrada; reverificación final y `--isolated`; #412, `REQ-ACAD/operacion.md §6.2`; **aplicar con `php artisan migrate`**, `CONCURRENTLY`, sin bloqueo).
- **Fuera de esta entrega** (`1.11-b`): módulo `acad`, `AR-16`, componente web, selector visual, README de módulos web (#408), `acad:grant-structure-permissions`.

---

## 2026-10-10 · Actualización de PostgreSQL 17 a 18 (`ADR-061`, rama `chore/postgres-18`, PR de Renovate [#347](https://github.com/pirexia/plataforma-educativa/pull/347))

- **`ADR-061` (aceptado)**: la imagen oficial `postgres:18` cambia `PGDATA` a `/var/lib/postgresql/18/docker` y se niega a arrancar con el montaje antiguo o con datos de 17, así que el PR de Renovate solo no era desplegable. `compose.yaml`, `infra/compose/compose.prodlike.yaml` e `infra/quadlet/postgres.container` pasan a `postgres:18` con un volumen nuevo `postgres-cluster` montado en `/var/lib/postgresql` (`postgres-cluster.volume` sustituye a `postgres-data.volume`; en `compose.yaml` `postgres-data` sigue declarado sin montar como camino de vuelta). `ci-api.yml` usa `postgres:18` en sus tres servicios. Sustituye solo una fila de `ADR-037`.
- **`CA-058-02`** (`AcademicYearWriteGuardTest`): lista de clases de `SQLSTATE` de PostgreSQL 18 (añade la clase `10`) y versión mayor esperada 18.
- **Documentación**: `RUNBOOK.md §2.7` (procedimiento `pg_dump`/`pg_restore --create`, prueba de reversión, reversión y producción) y síntoma nuevo en `§2.2`; `SYSADMIN.md §2`, `§2b` y tabla de CI; `README.md`, `ARCHITECTURE.md` («PostgreSQL 18») y `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` 3.2.16.
- **Ejecutado en desarrollo el 2026-10-10** (`ADR-061 §4.2`): inventario idéntico antes y después (`CA-061-04`), `server_version` 18.6 y `data_checksums` on (`CA-061-03`), 0 contraseñas MD5 (`CA-061-05`), `plataforma_test_1..6` recreadas, 0 migraciones pendientes, `composer test` 1105/1105 en verde y reversión probada arrancando un 17 desechable sobre el volumen antiguo (`CA-061-08`). El volumen `plataforma-educativa_postgres-data` y el respaldo se conservan al menos una semana tras mezclar; su borrado lo decide el usuario.

---

## 2026-10-10 · Pest 5 y PHPUnit 13 (#346, rama `chore/deps-pest-5`)

- `pestphp/pest` `^5.0` (5.3.1), `pestphp/pest-plugin-laravel` `^5.0` (5.0.1), `phpunit/phpunit` `^13.0.0` (13.4.1), con `pest-plugin-arch` 5.0.0 y `laravel/boost` 2.10.3 (Pest 5.3.1 exige `boost >= 2.6.0`, lo que bloqueaba a Renovate). Sin cambios en tests, `phpunit.xml`, `composer.json` (scripts) ni `bootstrap.php`: 1105 tests en verde, igual que antes.

---

## 2026-10-10 · Suite de tests en paralelo y norma de ejecución (`ADR-060`, rama `chore/tests-paralelos`)

- **Implementación de `ADR-060` (aceptada)**: `composer test` ejecuta `Unit` + `Feature` en paralelo (una base `plataforma_test_N` y una base Redis de caché por proceso; 6 procesos en desarrollo, 4 en CI, `PEST_PROCESOS`) y después `Concurrency` en serie; `test:paralelo`, `test:concurrencia` y `test:serie` (camino de vuelta). Script idempotente `infra/containers/postgres/bases-test-paralelo.sh N [--recrear]`; `tests/bootstrap.php` con guarda (`^plataforma_test_[0-9]+$` y `APP_ENV=testing`, aborta antes del primer test); paso de bases en `ci-api.yml` antes de `artisan serve`. Las guardas de `Concurrency` no cambian.
- **Arreglos de la suite (`§4.2`)**: los *helpers* `bo*()` pasan de ficheros de test a `tests/Support/BackofficeTestHelpers.php`. Causa del `TypeError` de Collision (`AfterLastTestMethodErrored`): los **dos** `afterAll()` del repositorio (`AdminActionLogsTest`, `PlatformSchemaGrantsTest`; el «4» del ADR contaba también dos comentarios) llamaban a `DB::connection()` con la aplicación ya destruida (`Target class [config] does not exist`); ahora usan `Tests\Support\StandaloneDatabase`. En serie nunca se manifestó.
- **Trabajo no repetido (`§4.3`)**: `Tests\Support\TestPasswordHash` memoriza bcrypt coste 12 por proceso (`RN-AUTH-03` intacto, coste sin tocar); `platform:sync-registry` una vez por proceso (`syncRegistryOnce()`), con restauración explícita en `SyncModuleRegistryTest` y `FeatureFlagsTest` (sincronizan con proveedores de prueba y retiraban los permisos reales) y sincronización explícita en `CA-PERM-134` (recorre el catálogo entero).
- **Hallazgo propio, `#199`**: cada test reconstruía la aplicación y dejaba abiertas las conexiones de la anterior (tres roles) hasta el recolector de basura; con 6 procesos, el primer intento de paralelo agotó `max_connections=100` (481 fallos). `TestCase` cierra ahora las conexiones al destruir la aplicación (`beforeApplicationDestroyed`, tras el *rollback* de `DatabaseTransactions`): pico medido de **17 conexiones de 100** en `composer test`. No se cierra el issue desde esta rama.
- **Cifras medidas** (contenedor `plataforma-api`, 6 CPU): `composer test` = 1105 tests (1096 `Unit`+`Feature` y 9 `Concurrency`), **136-146 s** de pared en cinco ejecuciones seguidas, todas en verde; `composer test:serie` sobre el mismo código = 1105 tests, **388 s** (antes de esta rama: 1084 tests de `Unit`+`Feature` en 465 s, sin `Concurrency`). Relación paralelo/serie ≈ 36 % (media de las cinco: 141 s; `CA-060-03` exige ≤ 50 %).
- **Revisión de seguridad**: el script de bases solo acepta la plantilla `plataforma_test` (M-1); el bootstrap en paralelo exige `DB_HOST` local o el contenedor `postgres` (M-2); `StandaloneDatabase` lanza excepción si `DB_DATABASE` no es una base de test (B-1).
- **Comando parcial**: `CONTRIBUTING.md` y `SYSADMIN.md` usan `php -d memory_limit=-1 vendor/bin/pest <ruta>`, igual que `CLAUDE.md §3` y `verificador` (issue #106); `ADR-060 §4.1.6` y `§9` dicen `php artisan test <ruta>` y, como el ADR es inmutable, prevalece esta nota.
- **#401**: `ci-api.yml`, `ci-web.yml` y `build-images.yml` declaran `permissions: contents: read` a nivel de workflow (los jobs que escriben ya tenían los suyos). `.claude/settings.json` autoriza `composer test`. #199 cerrado (cierre de conexiones en `TestCase`).
- `SYSADMIN.md` 0.8.8, `CONTRIBUTING.md` 0.3.0 y `README.md` 2.6.18. `CLAUDE.md` 2.7.0 (`§3`: cuándo se ejecuta la suite, alcance del `Verificado`) y agentes `implementer`, `test-writer`, `verificador` (modos **afectados**/**completa**) y `security-reviewer`/`db-reviewer`/`doc-reviewer` (no relanzan la suite completa sin justificarlo), según `ADR-060 §4.4`.

---

## 2026-10-10 · Cobertura de las reglas de arquitectura `AR-01`, `AR-02` y `AR-08` (`INV-007`, `ADR-056`, #378 B1 y B2)

- **B1, control negativo permanente**: fixtures en `apps/api/tests/Fixtures/Architecture/` que violan a propósito la frontera de módulo (`Infrastructure` y `Domain\Models` de otro módulo) y un fixture que solo usa el `Domain` permitido (control positivo, para que la regla no pase por lanzar siempre). `AR-01` y `AR-02` comprueban con `toThrow` que `not->toUse(...)` muerde; la parte `arch()` de `AR-08` (Pest no escanea `Tests\`) lo comprueba aplicando `toOnlyBeUsedIn` con una lista deliberadamente estrecha. Un cambio de Pest que vacíe las reglas ya no pasa desapercibido.
- **B2, `AR-01` invertida**: `ArchitectureModules::forbiddenFor()` calcula lo vedado por sistema de ficheros (todo lo que cuelgue de la raíz de otro módulo salvo `Domain`, más `Domain\Models`); una carpeta o clase nueva (`Console`, `Support`, `Listeners`…) queda vedada sin tocar el test. Sin violaciones reales hoy. `AR-02` no se modifica (B3-B5 y la inversión de `AR-02` fuera de alcance).
- `ARCHITECTURE.md` 2.4.2 y `README.md` actualizados.

---

## 2026-10-10 · Test de la migración de `public_id` sin estado residual (`ADR-056 AR-05`, `CA-056-06`, #377)

- **`FeatureFlagsPublicIdMigrationTest` (#377 B-1, B-2)**: `down()`, `up()` y la fila de prueba corren dentro de una transacción de `pgsql_owner` que siempre termina en `ROLLBACK` (el DDL de PostgreSQL es transaccional). Un `kill` del proceso ya no deja las columnas en `text` ni la fila `test.migration.short_public_id`.
- **#377 B-3**: no se implementa; `SYSADMIN.md` 0.8.7 anota que los *workers*/Octane, cuando existan (#128), deben reiniciarse tras migraciones que cambien el tipo de una columna. `README.md` actualizado a `SYSADMIN.md` 0.8.7.

---

## 2026-10-08 · `AR-02` sin excepciones (#375, `INV-007`)

`EnforceSessionIdleTimeout` y `VerifySessionTenant` cierran la sesión por `App\Support\Sessions\ActiveSessionCloser` (implementación `Auth\Infrastructure\EloquentActiveSessionCloser`); `SyncModuleRegistry` invalida la caché por `App\Support\FeatureFlags\FeatureFlagCatalogInvalidator` (lo implementa `FeatureFlagCatalogCache`). `CoreBoundariesTest`: lista de excepciones vacía y test de resolución de las interfaces. Sin cambio de comportamiento. `ADR-056 §3.3`, `OPEN-056-03` y `CA-056-03`/`CA-056-15` quedan superados en esta parte (el ADR no se edita).

---

## 2026-10-08 · `ADR-059`: reapertura de un curso cerrado (`OPEN-CURSO-08`, `REQ-CURSO`)

- **`ADR-059` ACEPTADA**: opción B (reapertura por la API del centro, acotada por hechos: ningún otro curso activo y solo el cerrado más reciente), permiso propio `reapertura_curso_academico.actualizar`, motivo obligatorio en la tabla *append-only* `academic_year_reopenings`, registro vacío de validaciones de reapertura. No toca el disparador ni `YC001`. Resuelve `OPEN-CURSO-08`; `OPEN-059-05` y `-06` siguen abiertas.
- **Especificación de `REQ-CURSO`** ampliada (`RN-CURSO-40..48`, `CA-CURSO-087` y `-100..-107`, `OPEN-CURSO-24`), `SYSADMIN.md` 0.8.6, manual de administración y `REQUISITOS` 3.2.14. **Solo documentación: la reapertura aún no está implementada.**

---

## 2026-10-08 · Redistribución de modelos entre Haiku, Sonnet y Opus (`CLAUDE.md` 2.6.0)

- **Copia de seguridad previa**: etiqueta de Git `config-claude-2026-10-08` (commit `0ecd3a2`, publicada) con `CLAUDE.md`, `.claude/agents/`, `.claude/skills/`, `.claude/settings.json` y la tabla de agentes de `PLAN-IMPLEMENTACION.md` tal como estaban. Procedimiento de vuelta atrás en `CLAUDE.md §2`.
- **`CLAUDE.md §2`**: plan Pro con límite de 5 horas y Sonnet como modelo por defecto de la sesión principal (`"model": "sonnet"` en `.claude/settings.json`); se elimina la mención contradictoria a "la sesión corre vía API". Tabla de agentes con su modelo; reglas para no heredar Opus en `fork`/`general-purpose`/`Plan` en trabajo de ejecución; alias de modelo en vez de ID de versión.
- **Agentes nuevos en Haiku**: `verificador` (suite y linters con informe literal, sin corregir), `traductor` (en/de/fr a partir de es-ES, excluidos textos legales y de consentimiento) y `doc-precheck` (pasada mecánica previa a `doc-reviewer`, que sigue siendo obligatorio).
- **Agentes ampliados**: `janitor` (issues de hallazgos ya clasificados, PR, borrado de ramas mezcladas, entrada de `CHANGELOG.md`; nunca decide severidad ni escribe `memory.md`), `explorer` (`Bash` con lista cerrada de órdenes de consulta de Git y GitHub). `implementer`, `doc-reviewer` y las skills `cierre-de-sesion` e `i18n-cuatro-idiomas` ajustadas al nuevo reparto. Revisores y `test-writer` siguen en Sonnet.

## 2026-10-08 · `AR-15`: escrituras masivas sobre modelos auditables (`INV-003`, #380)

- **`AR-15` (#380)**: nueva regla de arquitectura (grupo `arch`) que prohíbe en `app/` la escritura masiva por modelo (`Modelo::query()->where()…->update()/delete()/forceDelete()/upsert()…`) sobre modelos `Auditable`, porque una sola sentencia SQL no dispara el *observer* y no deja rastro en `audit_logs`. Alcance acotado por decisión del usuario (2026-10-08) respecto al enunciado original del issue: **no** cubre `DB::table()`/SQL crudo. Lista de excepciones cerrada de cuatro jobs de purga física por retención, con motivo y *ratchet*, más control negativo. Medido: 8 ficheros / 9 sitios de escritura masiva sobre modelos auditables.
- **Corregidos cuatro fallos reales de auditoría** (borrado lógico masivo sin rastro): `MfaRecoveryCodeService::regenerate`, `MfaResetService::reset`, `MfaFactorRemovalService::remove` (códigos de respaldo) y `MfaEnrollmentService` (alta pendiente anterior), ahora por instancia. Cada código o factor borrado deja su fila `deleted` en `audit_logs` (un lote de códigos genera una fila por código). Test de regresión `BulkDeleteAuditTest`.
- `docs/modulos/REQ-CURSO/funcional.md §6` corregida: describe `AR-15` y su alcance real; el DML crudo sobre tablas de curso sigue cubierto solo por el disparador. `ARCHITECTURE.md §3.4`, `Modules/README.md` y la skill `modulo-nuevo` documentan la regla.

## 2026-10-08 · Cierre de pendientes previos a `1.11` (`REQ-CURSO-001`, #383, #381, #385, #382, `OPEN-057-03`)

- **`AR-14` (#383)**: nueva regla de arquitectura que confina la conexión `pgsql_owner` en tiempo de ejecución a una lista cerrada de cinco ficheros (`SyncModuleRegistry`, `TenantMigration`, `PurgeLoginAttempts`, `PurgeSamlAuthRequests`, `PurgeSamlConsumedAssertions`) y comprueba en el esquema que ninguna función `SECURITY DEFINER` del propietario menciona una tabla con `academic_year_id`. Medido: las acciones referenciales (`ON DELETE CASCADE`) corren como propietario de la tabla hija y saltan el disparador (hallazgo documentado en `ARCHITECTURE.md §3.4`).
- **Auditoría de la obligación MFA (#381, `INV-003`)**: `MfaEnrollmentService` y `MfaExemptionService` cerraban `user_mfa_obligations` con `query()->update()`, sin auditoría; ahora actualizan por instancia (`MfaObligationAuditTest`).
- **Endurecimientos (#385)**: `guardAcademicYearWrites()` con `lock_timeout` de 5 s e idempotencia explícita; `curso:grant-year-permissions` comprueba `platform:sync-registry`; `encodeURIComponent` en `academicYears.ts`; reintento `40P01` documentado en `REQ-CURSO/operacion.md`.
- **`OPEN-057-03` resuelta**: `RN-CURSO-33`, criterio de lectura denegada de curso cerrado obligatorio en toda especificación con datos por curso (plantilla, skill `modulo-nuevo`, `ARCHITECTURE.md §3.4`).
- **#382**: `1.11` y `1.15` en `PLAN-IMPLEMENTACION.md` heredan la obligación de repetir `AcademicYearWriteGuardOverheadTest` con la primera tabla real.
- **Pendiente, parado** (#380): la regla de DML crudo de `ADR-034 §3` no se ha implementado; la medición da 38 sitios de escritura masiva en 31 ficheros más 30 ficheros con `DB::`, por encima del umbral de 15 fijado para el paso.

---

## 2026-10-08 · Paso 1.10: el `SQLSTATE` propio pasa de `CY001` a `YC001` (`REQ-CURSO-001`, #384)

`ADR-058` cambia el `SQLSTATE` del bloqueo de escritura de cursos cerrados de `CY001` a `YC001` (decisión del usuario, opción A de #384); `ADR-057` es inmutable y conserva el valor antiguo en su texto. Se sustituye en código, migración, tests, OpenAPI, documentación del módulo y documentos raíz. El valor vive en una sola constante (`AcademicYearClosedTranslator::SQLSTATE`) que usan los tests. Nuevo test `CA-057-11`: la clase `YC` no está en los rangos reservados (0-4, A-H) ni coincide con ninguna clase de PostgreSQL. La migración aún no estaba en ningún entorno desplegado; en las bases locales `plataforma` y `plataforma_test` se reemplazó la función a mano (`CREATE OR REPLACE`, mismo cuerpo).

---

## 2026-10-07 · Paso 1.10: correcciones de la revisión de `doc-reviewer` y `db-reviewer` (`REQ-CURSO-001`)

- **Base de datos**: la migración de la función comprueba `has_schema_privilege(current_user, 'app', 'CREATE')` y, si falta, aborta con el comando exacto (`RUNBOOK.md` paso 0 de `§3b.2`); la función fija `SET search_path = pg_catalog, pg_temp`; `AR-13` gana la vigilancia «ninguna tabla con el disparador carece de `academic_year_id`» (con control negativo) y un test de que `plataforma_app`/`plataforma_platform` no tienen `CREATE` sobre `app`. `DROP TRIGGER` antes de `DROP COLUMN` documentado en `datos.md`, `operacion.md` y las skills `migracion-segura`/`modulo-nuevo`.
- **Documentación**: `funcional.md` acota el `409 invalid_transition` a destinos `activo`/`cerrado` (otro destino es `422`, `api.md §2`) y retira los «propuesta» obsoletos; firma real de `tenantForeignId(Blueprint $blueprint, …)`; `curso:grant-year-permissions` vive en Core; `PLAN-IMPLEMENTACION.md` recoloca la línea de boletines bajo 1.17; `SECURITY.md` 0.3.10 (bloqueo por disparador, `curso_historico.leer`, excepción `AR-07a`), `PRIVACY.md` 0.3.6 (`OPEN-057-04`), `RUNBOOK.md` 0.3.4, `SYSADMIN.md` 0.8.5, `ARCHITECTURE.md` 2.4.1, `PLAN-IMPLEMENTACION.md` 2.3.7, `docs/REQUISITOS-...` 3.2.13 (`ADR-057`, errata `RDB-012`), `README.md` 2.6.17.

---

## 2026-10-07 · Paso 1.10 implementado: ciclo de vida del curso académico y bloqueo de escritura de cursos cerrados (`REQ-CURSO-001`, `ADR-057`)

Implementa `REQ-CURSO-001` y el contrato transversal según la especificación aprobada (`docs/modulos/REQ-CURSO/`, `ADR-057` aceptada). Rama `feature/REQ-CURSO-1-10-ciclo-vida-curso`; pendiente de `db-reviewer`, `security-reviewer` y `doc-reviewer`.

- **Módulo `curso`** (esencial, `depends_on []`, `OPEN-CURSO-01`): `AcademicYear` y `AcademicYearStatus` pasan de `App\Models` a `Curso\Domain` (mismo alias `academic_year` en el *morph map*, `audit_logs` no cambia); seis endpoints (`GET/POST /academic-years`, `GET /academic-years/current`, `GET/PATCH /academic-years/{id}`, `POST /academic-years/{id}/status`) y OpenAPI; permisos `curso_academico.*`, `estado_curso_academico.actualizar`, `curso_historico.leer` y su siembra (`ProvisionTenantDefaults` + comando `curso:grant-year-permissions` para centros existentes).
- **Bloqueo por el motor**: única migración, `app.assert_academic_year_writable()` (primera función PL/pgSQL del proyecto, `SECURITY INVOKER`, exención del propietario real de la tabla, `FOR SHARE` sobre el curso, `SQLSTATE YC001`); `TenantMigration::tenantTable()`/`tenantTableAppendOnly()`/`guardAcademicYearWrites()` enganchan el disparador `academic_year_write_guard`; regla **`AR-13`** (lista de excepciones vacía) en `ARCHITECTURE.md §3.4`. `Curso` traduce `YC001` a `409 urn:pge:error:academic-year-closed` (catálogo de `ADR-038 §6.2` ampliado). Contrato en `Curso\Domain`: `AcademicYearContext`, `AcademicYearDirectory`, `AcademicYearWriteGuard`, `AcademicYearReadAccess`, registro de validaciones de cierre (vacío). Cierre con `FOR UPDATE` del curso antes que cualquier otro bloqueo (`RN-CURSO-32`).
- **Web**: listado, alta/edición y ficha (activar/cerrar con `ConfirmDialog`) en `apps/web/src/modules/curso/`, cuatro idiomas; `CA-CURSO-086` contra la API real (`npm run test:e2e:real`).
- **Decisiones y desviaciones a revisar**: (1) la migración exige `GRANT CREATE ON SCHEMA app TO plataforma_owner` (añadido a `01-tenancy.sql.tpl`; aplicar a mano en bases existentes, `SYSADMIN.md`); (2) `CA-CURSO-023` y `api.md §2` se contradicen sobre `status` ∈ {`planificacion`,`archivado`} en `POST …/status` (409 frente a 422): se implementó `api.md` (422); (3) `ApiException` gana `titleKey`/`academicYearClosed()` y `notFound()` admite `errors` (aditivo); (4) `AR-07a` pasa de 33 a 34 rutas (`GET /academic-years/current`, ampliación aprobada).
- **Sobrecarga del disparador (`CA-057-09`)**: inserción masiva de 20.000 filas **+182 % a +195 %** (≈ 16 µs por fila; 0,50 s frente a 0,17 s); fila a fila (1.000 sentencias) entre −1,7 % y +4,0 %, dentro del ruido. Supera el +1,24 % de RLS de `0.8.12` en escritura masiva: registrado como issue [#382](https://github.com/pirexia/plataforma-educativa/issues/382) (Baja), sin ajustar la cifra.
- **Verificación**: Pest **1062/1062**, Vitest 1337 (+3 omitidos), Pint, Larastan, `vue-tsc`, ESLint y `lint:i18n` limpios; `npm run test:e2e:real` (`CA-CURSO-086` y `CA-PERM-133`) en verde.
- **Tests**: `tests/Feature/Curso/` (escrituras por catorce caminos con `YC001`, paridad SQL↔PHP, exención del propietario, `TRUNCATE`, HTTP en cuatro idiomas, endpoints, contrato, OpenAPI), `AR-13` en `tests/Feature/Architecture/`, concurrencia real en `tests/Concurrency/CursoConcurrencyTest.php` (alta simultánea, activación simultánea y cierre frente a escritura en las dos órdenes) y Vitest del módulo web.

## 2026-10-07 · Paso 1.7b cerrado y mezclado (PR #379): reglas de arquitectura comprobadas por test (`ADR-056`, `INV-007`, `RNF-MANT-003`)

Implementa las piezas 1 a 8 de `ADR-056` Anexo A (el generador `make:module` y su *job* de CI se difieren al paso nuevo `1.11b`). Rama `feature/REQ-ARQ-1-7b-estandarizacion-modulos`; **revisión independiente hecha (`db-reviewer`, `security-reviewer` y `doc-reviewer`, sin Crítico ni Alta; Bajas en #377 y #378) y mezclado en el PR #379.** Issue [#163](https://github.com/pirexia/plataforma-educativa/issues/163).

- **Doce reglas, todas nacidas en verde** (`AR-01` a `AR-12`; `apps/api/tests/Feature/Architecture/` y `apps/web/src/modules/architecture.spec.ts`; catálogo con el nombre de su test en `ARCHITECTURE.md §3.4`): frontera entre módulos y del núcleo, convención de `ServiceProvider`, `ADR-029` en el esquema real (`pg_catalog`), forma de `public_id`, `Auditable` en todo modelo de tenant, `permission:` y `module-enabled:` en toda ruta de `api/v1`, confinamiento de `Role` y de dos códigos de rol, cable trampa de categoría especial, `ScopedQuery`, frontera y registro de los módulos web, y paridad de los cuatro idiomas. Cada excepción es una lista cerrada y nominal dentro del test, solo puede reducirse y falla si una entrada sobra (`CA-056-15`). Cada regla tiene un control negativo (se comprobó que falla al introducir una violación y que vuelve a verde al revertirla). Un único escáner de tokens compartido (`tests/Support/PhpScanner.php`) con casos fijos (`CA-056-14`).
- **Corrección de la medición de `ADR-056 §3.3` (`CA-056-01`).** Medidas todas las cifras con tests reales antes de escribir ninguna regla, coincidieron todas **salvo `AR-05`**: el ADR decía 0 violaciones en 30 tablas con `public_id` y eran **2** (`feature_flags.public_id` y `feature_flag_rules.public_id` eran `text`, migración de `1.6e`). El ADR dice además que el paso no lleva migraciones; **lleva una**. Decisión del usuario (2026-10-07): corregirlas, no registrar una excepción. `ADR-056` es inmutable (`ACEPTADA`), así que la corrección vive aquí y en `ARCHITECTURE.md §3.4`.
- **Migración nueva** `2026_10_07_100100_narrow_feature_flags_public_id_to_char26`: `text` → `character(26)` en las dos columnas, con comprobación previa de que ninguna fila tiene longitud distinta de 26 (aborta si la hay) y `down()` que restaura `text`. Conserva el índice único de una sola columna, los privilegios de tabla y de columna de `plataforma_platform`/`plataforma_app` y el `NOT NULL`; transaccional. Desviación consciente de «no cambiar el tipo sin columna intermedia» (`migracion-segura`): tablas de catálogo diminutas, reescritura instantánea, escritores que ya generan ULID de 26 caracteres. Test `FeatureFlagsPublicIdMigrationTest` (tipo, `NOT NULL`, índice único y privilegios tras migrar y tras `down()`, y el aborto). `AR-05` nace **sin excepciones**.
- **Corrección de `AR-01`**: `BackofficeServiceProvider` retira el enlace redundante de `MfaVerifier`/`TotpProvisioner` y el `use` de `Auth\Infrastructure` (`AuthServiceProvider` ya los enlaza); test explícito de que el contenedor sigue resolviéndolos a `Google2FaTotpVerifier`. Es el único cambio de código de aplicación, aparte de la migración.
- **Dos trampas descubiertas y ya tenidas en cuenta**: `expect([A, B])->not->toUse(...)` con varios objetivos **pasa en vacío** en Pest `4.7.8` (se escribe un `arch()` por objetivo), e `information_schema` solo muestra las tablas sobre las que el rol de la conexión tiene privilegios (24 de 30 tablas con `public_id` para `plataforma_app`; se usa `pg_catalog`). La consulta de `timestamp` sin zona usa `like 'timestamp%without time zone'` porque Laravel crea `timestamp(0)`.
- **Documentación**: `ARCHITECTURE.md §3.4` (forma real, reglas con su test, referencias por patrón y el disparador de revisión al cerrar `1.11`; `§3` añade `Database/`), `apps/api/app/Modules/README.md`, `apps/web/src/modules/README.md`, la skill `modulo-nuevo` (reescrita contra la realidad: tests en `tests/Feature/<Modulo>/`, factorías en `database/factories/`, cinco ficheros de documentación, las dos ediciones de ficheros compartidos y la parte web), los siete desfases de `docs/modulos/_PLANTILLA/` de `ADR-056 §3.7` con la regla que vigila cada casilla, y la comprobación 12 de `doc-reviewer` (rutas citadas en `ARCHITECTURE.md §3.4`). Las cabeceras de versión de `ARCHITECTURE.md` y la tabla de `README.md` no se han tocado: las sube el cierre de fase.
- **Issues** (`CA-056-24`): [#373](https://github.com/pirexia/plataforma-educativa/issues/373) (skill y README de módulos, corregido en este paso), [#374](https://github.com/pirexia/plataforma-educativa/issues/374) (comentarios desfasados de `IsolationBatteryTest`), [#375](https://github.com/pirexia/plataforma-educativa/issues/375) (tres dependencias del núcleo hacia módulos, `AR-02`) y [#376](https://github.com/pirexia/plataforma-educativa/issues/376) (`roleLiterals.spec.ts`).
- **Tiempo del grupo `arch`** (`CA-056-13`): medido con `./vendor/bin/pest --group=arch` en tres ejecuciones consecutivas, **82 tests y 415 aserciones en 6,08 s, 6,14 s y 6,35 s** (≈ 6 s en total, incluidos los casos fijos y los controles negativos; sin carga adicional). Se ejecutan también en `composer test` (suite completa). Si con decenas de módulos el coste de `AR-01` (un `arch()` por módulo) se volviera un problema, pasa al escáner de tokens compartido, que recorre `app/` una sola vez (`ADR-056 §5`).
- Verificación: `apps/api`: Pest **950/950** (13.227 aserciones, 487 s), Pint y Larastan limpios (`phpstan analyse`, 0 errores). `apps/web`: Vitest **1.281/1.281**, `vue-tsc -b`, ESLint, Prettier (`src/modules/README.md` reformateado; `test-results/` es un artefacto ignorado) y `lint:i18n` limpios. `db-reviewer` pasa a ser obligatorio en este paso (migración nueva).

## 2026-10-06 · `CA-PERM-133` completo y ejecutable contra la API real (`REQ-PERM-005`)

- El test de `apps/web/e2e/core-roles.spec.ts` solo cubría login, alta del rol y una concesión. Ahora recorre el criterio entero contra la API real: alta de «Revisión propia», `auditoria.leer` con «Propios», asignación a un usuario desde su ficha, permisos efectivos con «Permitido», «Propios» y procedencia, `rol_datos_especiales.actualizar` con «Permitir · Todos» y `special_data_access` deshabilitado en la edición del rol (comprobado con un control negativo: con `toBeEnabled()` el test falla).
- Nuevo `apps/api/tests/Support/e2e-real-tenant.php` (`setup`/`teardown`): crea el centro sintético `demo` con `TenantProvisioner`, activa al administrador con contraseña aleatoria y una excepción de MFA viva (`REQ-AUTH-003`) y añade un usuario `@example.com`. Exige a la vez CLI, `E2E_ALLOW_DESTRUCTIVE=1`, `APP_ENV` `local`/`testing`, base `plataforma`/`plataforma_test` y un slug válido; `teardown` se niega a tocar un centro que no creó él. Está excluido de la imagen de producción (`apps/api/.dockerignore`).
- Nuevo `npm run test:e2e:real` (`apps/web/scripts/e2e-real-api.sh`): prepara el centro, ejecuta el test y lo retira al terminar, también si falla. **El borrado de un centro no es en cascada** (31 tablas con `tenant_id`, 85 claves foráneas entre ellas, ninguna `ON DELETE CASCADE`, y el rol de plataforma no puede borrar de las tablas de solo anexar): el script purga las filas del tenant con el superusuario del contenedor de PostgreSQL de desarrollo. La purga física de un tenant real sigue pendiente (`REQ-PRIV-006`).
- Revisión de `security-reviewer` aplicada: guarda de CLI y bandera explícita, validación del slug, `trap` antes de `setup`, credenciales por stdin y no por argumentos, y limpieza de las filas huérfanas que dejaban las primeras ejecuciones.

## 2026-10-06 · Correcciones de seguridad menores de `POST /roles`: #359 (`REQ-PERM-005`)

- **#359**: con `clone_from`, los `422` `permission_retired`, `permission_not_found`, `scope_not_applicable`, `scope_resolver_missing` y `clone_requires_special_data_access` ya no llevan `params` ni nombran el código, el ámbito ni el atributo `special_data_access` del rol origen: mismo `code` estable, campo `errors.clone_from`, mensaje genérico traducido (claves `core.validation.clone_source_*`) y una sola entrada por `code`. Con `permissions` propias en el cuerpo, sin cambio. Alcanzables hoy con un origen real: retirado, ámbito no aplicable, ámbito sin resolutor y `special_data_access`; `permission_not_found` no (clave foránea). Tests `CloneRoleValidationLeakTest`. `REQ-PERM/api.md §8.4`, `funcional.md` (`RN-PERM-24`), `permisos.md` y OpenAPI.

## 2026-10-06 · Correcciones tras la revisión de 1.5b: #356, #349, #351, #353 (`REQ-PERM-005`, `REQ-CORE-001`)

- **#356**: el `403` de `POST /roles` con `clone_from` ya no lleva `errors.grant[0].params` ni nombra código/ámbito (reutiliza `cannot_grant_unheld_role_permission`, como #352). `POST /roles` con concesiones propias y `PUT /roles/{id}/permissions`, sin cambio. `REQ-PERM/api.md §8.4`, `funcional.md` (`RN-PERM-24`), `permisos.md` y OpenAPI.
- **#349**: `RN-CORE-07` (`SchoolAdministratorGuard`) se vuelve a comprobar dentro de `AdministrationCapacityGuard::protect()`, con el bloqueo por tenant tomado y sobre lecturas frescas, en `DELETE /users/{id}`, `POST /users/{id}/status` y `PUT /users/{id}/roles`; el orden de errores y el contrato público no cambian. Test de regresión determinista (`SchoolAdministratorSerializationTest`). `REQ-CORE` (`permisos.md`, `api.md`, `operacion.md`) y `REQ-PERM` actualizados.
- **#351**: nueva carpeta `apps/api/tests/Concurrency` (suite `Concurrency` de `phpunit.xml`, base `ConcurrentTestCase` sin transacción envolvente) con un test de concurrencia real de `RN-PERM-47` y `RN-CORE-07`: dos procesos PHP solapados, sincronizados con `pg_locks`. `REQ-PERM` (`permisos.md §12.4`, `CA-PERM-049`) dice con exactitud qué cubre.
- **#353**: medido el coste de `AdministrationCapacityGuard` bajo el bloqueo (lineal, ≈6 ms por titular del ancla; 8,5 s con 1000 titulares sintéticos, 36 ms con 5). Un único `PermissionResolver` por fase de evaluación (−14 % a −20 %), mismo resultado (`AdministrationCapacityResolverTest`); sin más optimización. Medición en `REQ-PERM/operacion.md` y en el código.

---

## 2026-10-05 · Corrección tras la revisión de 1.5b: #352 y hueco residual de #350 (`REQ-PERM-005`)

- **#352**: el `403` de `RPERM-013` en `PUT /users/{id}/roles` y `POST /users` con `role_ids` ya no lleva `errors.grant[0].params` ni nombra el código o el ámbito en `detail` (clave nueva `core.authorization.cannot_grant_unheld_role_permission`, cuatro idiomas); se mantienen el `403` y `errors.grant[0].code`. `PUT /roles/{id}/permissions`, `POST /roles` y la clonación, sin cambio. Documentado en `REQ-PERM/api.md §8.4`, `funcional.md` (`RN-PERM-24`, `CA-PERM-042`), `permisos.md` y OpenAPI.
- **#350 (hueco residual)**: `asignacion_rol.eliminar` se recalcula dentro de `protect()` sobre los roles releídos con el bloqueo (`RPERM-013`, `RN-PERM-20`), con test de regresión determinista en `ConcurrentSnapshotTest`.

---

## 2026-10-05 · Paso 1.5b cerrado y mezclado (PR #354) (`REQ-PERM-005`)

Interfaz de roles y permisos efectivos de `REQ-PERM` y tres cambios de servidor, en la rama `feature/REQ-PERM-ui-roles`. **Pendiente de revisión independiente y de merge: no se declara cerrado.** Sin migraciones, sin permisos nuevos y sin dependencias nuevas.

### Servidor (`apps/api`)
- **S-PERM-1**: `users_count` en `GET /roles/{public_id}`.
- **S-PERM-2**: `resource_label` (traducido por el servidor) en cada permiso del detalle de rol y de los permisos efectivos.
- **`RN-PERM-47`**: `409 core.validation.administration_capacity_lost` si una escritura dejaría al centro sin ningún usuario activo con la capacidad completa de administración (cinco rutas; `CA-PERM-046` a `-049`). Comprobación y escritura serializadas por tenant con `pg_advisory_xact_lock`. `CA-PERM-049` cubre el mecanismo del bloqueo y una escritura secuencial, no dos transacciones solapadas reales.
- **#170**: se mantiene el comportamiento estricto de `ReplaceRolePermissions` (estrechar a un ámbito no poseído responde `403`, sin cambio de código de producción); `CA-PERM-045` lo fija con un test y se corrige la redacción de `api.md §5.4`.
- **Corrección de contrato**: los datos de los errores `403 grant`, `409 role` y `409 administration_capacity` van en `errors[].params`, como define `ADR-038 §6.3`, y no en un `params` de primer nivel que el servidor nunca emitió (`api.md §9.2.1`); `ApiException::forbidden()`/`conflict()` aceptan `errors`.

### Interfaz (`apps/web`)
- Pantallas de roles (listado con alta y enlaces, ficha con concesiones, matriz recurso × acción × ámbito) y permisos efectivos de un usuario con procedencia y acción en su ficha (`RN-PERM-25`, `-26`, `-41` a `-45`).
- **Modo `local` del componente de tablas** (ampliación aditiva de `src/data-table/`, `RN-PERM-44`): primer consumidor, sobre campos de un recurso ya cargado.
- **Segunda lista de `RN-CORE-53`**: rejillas de edición, aprobada expresamente por el usuario; contiene solo `RolePermissionMatrix.vue` (`REQ-PERM/funcional.md §20.12`).
- Dos claves nuevas de `localStorage`: `plataforma.table.core.role_grants` y `plataforma.table.core.effective_permissions` (solo ids de columna; `PRIVACY.md`).

### Documentación y hallazgos
- Cabeceras y contenido de `docs/modulos/REQ-PERM/`, `REQ-CORE` (`RN-PERM-47` junto a `RN-CORE-07`; `RN-CORE-75` y `CA-CORE-240` sustituidos), `README.md` 2.6.15, `SECURITY.md` 0.3.8, `ARCHITECTURE.md` 2.3.5, `PRIVACY.md` 0.3.5 y `RUNBOOK.md` 0.3.3.
- Issues abiertos derivados: [#348](https://github.com/pirexia/plataforma-educativa/issues/348) (`PUT /roles/{id}/permissions` permitía dejar al centro sin forma de administrar roles; lo cubre `RN-PERM-47`) y [#349](https://github.com/pirexia/plataforma-educativa/issues/349) (`SchoolAdministratorGuard` de `RN-CORE-07` no serializa).

---

## 2026-10-05 · Cierre de #62 (`SESSION_LIFETIME`)

`apps/api/.env.example` y `apps/api/.env` pasan de `SESSION_LIFETIME=120` a `480` (`RN-AUTH-30`, `SessionEnvironmentGuard`), de modo que un entorno nuevo ya no tumba el contenedor `api` al arrancar. Se retira de `compose.yaml` el parche temporal. Verificado recreando la pila (`down` + `up -d`, sin `-v`): los cuatro contenedores `healthy`, `GET /api/health` 200 y `SESSION_LIFETIME=480` dentro de `api`. `SYSADMIN.md` actualizado.

---

## 2026-10-05 · Correcciones #339 y #340 (`REQ-CORE-003`, `REQ-CORE-005`)

`ValidateUserImport` falla el lote (`fallido`) si quien lo subió ya no resuelve (#339, `CA-CORE-299`) y `GenerateUserExport`/`GenerateAuditLogExport` fallan (`fallida`) si el solicitante perdió el permiso `*.exportar` antes de ejecutarse el trabajo (#340, `CA-CORE-298`), ambos por `INV-002`. Sin migración ni cambios de contrato. Pest `Core` 211/211. Detalle en `funcional.md §14.27`.

---

## 2026-10-05 · Batida de issues posterior a `1.9f` (`REQ-CORE-002`, `REQ-CORE-005`)

Tanda de correcciones y cierres del 2026-10-04/05. Sin migración, sin permisos ni dependencias nuevas. Los cambios de código van en la rama `fix/REQ-CORE-ajustes-security-1-9e-1-9b` (los issues #280, #323 y #324 se cierran al mezclarla).

### Corregido
- **#280 (`INV-002`)**: `GenerateUserExport` y `GenerateAuditLogExport` ya no exportan todo el centro si el solicitante no se resuelve al ejecutarse el trabajo: la exportación queda `fallida` con `core.export.generation_failed`, sin fichero (`CA-CORE-296`/`-297`, `REQ-CORE/funcional.md §14.27`, `operacion.md`). Pest `Core` 209/209.
- **#323**: `SettingsView` conserva el resto de `mfa_allowed_methods` que devuelve el servidor y solo alterna `email`.
- **#324**: `SettingsView` no envía enteros inválidos en `session_timeout_minutes` ni `mfa_grace_period_days`; error de cliente `core.settings.errors.notInteger` en es/en/de/fr, el rango sigue en el servidor (`funcional.md §14.9`). Vitest 1043/1043.
- Mezclados antes ese mismo día: PR #335 (`1.9f`), #336, #337 (cierra #331, #253, #322, #239) y #338 (cierra #276 y #326). #332, corregido en #335.

### Cerrados por ya resueltos
#90, #259, #327, #300, #302, #303, #293, #321, #248, #251, #263 y #275.

### Reabierto
- **#62** se cerró por error y está **reabierto**: conserva 4 tareas pendientes reales en su sección «Pendiente». Lección: no cerrar un issue por su título.

### Hallazgos (Baja, abiertos)
- [#339](https://github.com/pirexia/plataforma-educativa/issues/339): `ValidateUserImport` pasa un actor nulo al validador de filas.
- [#340](https://github.com/pirexia/plataforma-educativa/issues/340): una exportación termina `completada` con 0 filas si el solicitante pierde `*.exportar` antes de ejecutarse el trabajo.

### Revisión
`security-reviewer`: sin Crítico/Alto. Pint, Larastan, eslint, `vue-tsc` y `lint:i18n` limpios. Versiones: `README.md` 2.6.14, `PLAN-IMPLEMENTACION.md` 2.3.5, `ARCHITECTURE.md` 2.3.4.

### Documentación
`memory.md` archiva el detalle de 1.9b-1.9f en `docs/historial/1.9b-1.9f-interfaz-core.md`. `PLAN-IMPLEMENTACION.md` y `memory.md` dejan preparado `1.5b`: sin especificación de interfaz todavía, empieza con `spec-writer`.

---

## 2026-10-04 · `1.9f` · migración de las tres tablas de `REQ-AUTH` (`REQ-CORE-002`)

Implementa el sub-paso `1.9f` (`funcional.md §14.13`, `RN-CORE-84`, `-94`, `-95`, `-96`; `OPEN-CORE-54`, `-55` y `-56` = A, A, A, decisión del usuario 2026-10-04). Solo SPA: sin migración, sin cambios de servidor, sin permisos ni dependencias nuevas. **Cierra la serie 1.9b-1.9f de `REQ-CORE`** (interfaz completa).

### Añadido
- **`apps/web/src/data-table`**: filtro `enum` de selección única (`multiple: false`) con valor `initial` de reposo (`RN-CORE-94`, ampliación aditiva de `DataTableEnumFilter`): grupo de opciones exclusivas con «Todos», disparador que reutiliza `dataTable.filters.booleanTrigger`; con `initial`, «sin filtrar» es el valor de reposo (`OPEN-CORE-54`); con `urlState` se ignora `initial` y se avisa por consola (`OPEN-CORE-55`).
- **Migración de las tres vistas** de `REQ-AUTH` al componente de tabla, con lo que la lista de excepciones de `RN-CORE-53` queda **vacía** (`CA-CORE-255`): `MfaExemptionsArea` (filtro de estado, `live` por defecto), `AdminSsoView` y `SessionsView` (tarjetas en pantalla estrecha, tabla en ancha). Acción por fila tras éxito con `refresh()` (`RN-CORE-96`); errores de carga del componente (`RN-CORE-95`), salvo el `401`, que sigue navegando a `login`.
- **Diálogo de confirmación común** (`ConfirmDialog`/`useConfirm`, `RN-CORE-64`) en revocar excepción, eliminar proveedor SSO y cerrar sesiones; nombra al elemento afectado y se cierra con `Esc`.
- Tras conceder una excepción, la tabla vuelve a «página 1, `live`» **re-montando con `key`**, sin `reset()` (`OPEN-CORE-56`).
- Textos en es/en/de/fr (`auth.sessions.*`, `auth.mfaAdmin.exemptions.*`, `auth.ssoAdmin.*`) y guardián `migration19f.i18n.spec.ts`.
- Documentación: `REQ-CORE/funcional.md §14.13` (spec propia de 1.9f, cobertura real), manual `admin.md`, `docs/i18n.md`, `docs/design-system.md`, `ARCHITECTURE.md`.

### Cambiado
- `AdminSsoView` pagina el catálogo de proveedores **de 25 en 25** (antes cargaba todo de una vez).

### Hallazgos
- **`§14.13.7` (Baja, abiertos)**: #330 (el foco cae en `body` tras retirar una fila, WCAG 2.4.3) y #331 (un fallo de `DELETE` muestra `auth.ssoAdmin.loadError`).
- **Revisión independiente (Baja, abiertos)**: #332 (nombre accesible del botón de revocar sin el texto visible en es/de, WCAG 2.5.3), #333 (`revokingId` único y `totalSessions` desfasado con revocaciones concurrentes) y #334 (doble navegación a `login` en `401`).
- **Resueltos para estas vistas**: #90 (guion literal en `SessionsView`) y #259 (`useI18n` directo en `SessionsView`). Avance en #120 (`MfaExemptionsArea.spec.ts` cubre el área de `CA-AUTH-176` en el cliente).

### Revisión
`security-reviewer`: sin Crítico/Alto/Medio. `doc-reviewer`: 3 Media de documentación desincronizada, corregidas. `db-reviewer` no aplica (sin migración). Versiones: `README.md` 2.6.13, `ARCHITECTURE.md` 2.3.4, `PLAN-IMPLEMENTACION.md` 2.3.4.

### Verificado
Vitest **1037/1037** y Playwright **28/28** (verificados por la sesión orquestadora).

---

## 2026-10-03 · `1.9e` · configuración del centro, marca, módulos y perfil propio (`REQ-CORE-002`)

Implementa el sub-paso `1.9e` (`funcional.md §14.9`, `§14.10`, `§14.10b`, `§14.10c`, `§14.26`; `OPEN-CORE-37` = B, `-45` = A). Solo SPA: sin migración, sin cambios de servidor, sin permisos ni dependencias nuevas.

### Añadido
- **`apps/web`**: pantallas `/administracion/centro` (grupos Regional, Fiscal, Paleta y Seguridad —solo las claves `security.*` que `/administracion/mfa` no edita, que son las tres—), `/administracion/marca` (logo, favicon y fondo de acceso), `/administracion/modulos` (solo los contratados, solo lectura) y `/cuenta/perfil` (`core-profile`, autoservicio por identidad; la lista cerrada de `RN-CORE-24` pasa de seis a siete rutas).
- `useSession().updateSessionProfile` (`RN-CORE-89`), catálogo de comunidades autónomas del cliente con test que lo contrasta con el PHP, textos en es/en/de/fr.
- Documentación: `REQ-CORE/{funcional §14.26, api §2, permisos}.md`, manual `admin.md`, `docs/i18n.md`, `ARCHITECTURE.md`.

### Revisión
`security-reviewer` y `doc-reviewer`: sin Crítico/Alto; los Medios documentales se corrigieron. Issues: #321 (Media, `api.md` decía `required_ratio`; corregido), #322, #323, #324 y #326 (Baja, abiertos; #326: pie de paginación de una sola página en `CA-CORE-267`, redacción alineada con el componente).

### Verificado
Vitest **996 pasan, 3 omitidos** (999; las 3 son lecturas cruzadas a PHP que el contenedor `web` no puede hacer; la de `CA-CORE-252` se comprobó aparte, 12/12); `eslint`, `lint:i18n` y `vue-tsc` limpios (reejecutados por la sesión orquestadora). Playwright 27/27 (informe del implementer).

---

## 2026-10-03 · `1.9d` · auditoría y roles de solo lectura (`REQ-CORE-005`, `REQ-CORE-004`)

Implementa el sub-paso `1.9d` (`funcional.md §14.7`, `§14.8`, `§14.25`; `OPEN-CORE-33` = C, `-34` = B, `-35` = A, `-36` = A). Sin migración, sin permisos nuevos ni dependencias nuevas.

### Añadido
- **Servidor**: `GET /audit-logs/facets` (S10, `auditoria.leer`; catálogo declarado en código, sin consultar `audit_logs`) y, en `GET /audit-logs` y `POST /audit-logs/exports`, valores múltiples de `actor_type` y `module` (parte de auditoría de S7; el cuerpo de la exportación los admite como *array* y sigue aceptando el escalar anterior). `AuditCatalog` es la única fuente de los valores filtrables.
- **`apps/web`**: pantalla `/administracion/auditoria` (modo `cursor`, filtros de fecha, operación, tipo de actor, usuario, módulo y entidad, panel «Ver cambios», exportación) y `/administracion/roles` (solo lectura, sin detalle); tipo de filtro **`entity`** en `src/data-table` (aditivo); acción «Ver su actividad» en la ficha de usuario; traducciones en `es`, `en`, `de` y `fr`; `e2e/core-audit.spec.ts`.
- Documentación: `REQ-CORE/{funcional §14.25, api, permisos, operacion}.md`, OpenAPI, manual `admin.md` («Roles del centro», «Consultar el registro de auditoría»), `docs/i18n.md`, `ARCHITECTURE.md`.

### Cambiado
- Los tipos de cliente `AuditEvent` y `AuditActorType` pasan a los nueve y seis valores de `ADR-039`.
- `e2e/shell.spec.ts`: se aplica el formato de Prettier (elimina el aviso preexistente).

### Verificado
Pest completo en el host (`php -d memory_limit=512M ./vendor/bin/pest`): **815 de 830** pasan; los **15 fallos son los mismos de SAML** de 1.9c (`SamlLoginTest` 10, `SamlAssertionValidationTest` 3, `SamlAcsTest` 1, `SamlCertificatesTest` 1; issue #291), ajenos a este diff. Las pruebas nuevas (`AuditLogFacetsTest`, `CA-CORE-245` en `AuditLogsEndpointsTest`) pasan. Vitest 926 pasan y 2 omitidos (928), Playwright **23/23** (ejecutado completo), ESLint sin avisos, `lint:i18n`, `vue-tsc -b`, `npm run build`, Pint y Larastan (con `SESSION_LIFETIME=480`, ver nota del informe) limpios. Reverificado en los contenedores de referencia: Pest `Core` 208/208, Vitest 926 + 2 omitidos, `vue-tsc`/ESLint/`lint:i18n`/Pint limpios. Revisión independiente (`security-reviewer`, `doc-reviewer`; sin Crítico/Alto, `db-reviewer` no aplica): 8 Media de documentación desincronizada corregidas; Baja abiertas #318 (catálogo de módulos incompleto) y #319 (validación de `module` y paridad GET/POST del export).

---

## 2026-10-03 · `fix/REQ-CORE-003-importacion-tope-y-roles` (#313, #314)

Correcciones Media de la importación de usuarios, preexistentes de 1.9b y detectadas en la revisión de 1.9c. Sin cambio de esquema ni de permisos.

### Corregido
- **#313**: el tope `core.import_max_rows` (20 000) se aplica al leer el CSV; por encima, lote `fallido` con `limite_filas_superado` (`CA-CORE-286`).
- **#314**: `rol_no_concedible` se reporta en la fase 1 cuando quien importa no puede conceder un rol (`RPERM-013`), en vez de descartar la fila en silencio al ejecutar (`CA-CORE-287`). `CreateUser::canGrant` comparte regla con `assertActorCanGrant`. Mensajes en los cuatro idiomas.

---

## 2026-10-02 · `feature/REQ-CORE-003-importacion-usuarios` (implementación de `1.9c`)

Implementa el sub-paso `1.9c` (importación de usuarios, `REQ-CORE-003`) y el **catálogo cerrado de tipos de documento de identidad** (`funcional.md §14.6.4`, aprobado el 2026-10-02; issues #292, #308, #309, #310 y #285). Con una migración **de datos** (sin cambio de esquema), sin permisos nuevos ni dependencias nuevas. Notas y desviaciones: `funcional.md §14.23`.

### Añadido
- **Catálogo cerrado `person.document_type`** (`RN-CORE-90` a `-93`): enumerado público `App\Modules\Core\Domain\DocumentType` (`dni`, `nie`, `pasaporte`, minúsculas, sin `otro`); par tipo-número completo; número normalizado al guardar (recorte y mayúsculas; en `dni`/`nie`, sin espacios ni guiones); revalidación del par resultante en `PATCH` (`PersonDocumentRules`, una sola vía para alta y edición). Formato del pasaporte `^[A-Z0-9]{1,32}$` sin dígito de control. Errores nuevos `core.validation.document_type_invalid` y `core.validation.document_incomplete`; en la importación, `tipo_documento_no_valido` y `documento_incompleto` (cuatro idiomas). `enum` de OpenAPI derivado del enumerado (`CA-CORE-279`).
- **Migración de datos** `2026_10_02_100200_normalize_people_document_to_catalog` (entrega N de `OPEN-CORE-52` = A, sin `CHECK`): normaliza tipo y número de las filas existentes; **aborta sin tocar nada** enumerando los `public_id` si hay un tipo sin correspondencia o duplicados creados por la normalización. Usa `pgsql_platform` (el rol propietario no ve filas por RLS `FORCE`).
- **`apps/web`**: pantallas `/administracion/importaciones` (subida, cabecera copiable, lista de tipos de documento admitidos, listado de lotes) y `/administracion/importaciones/:publicId` (seguimiento con la política de `RN-CORE-49`, ejecución con `Idempotency-Key` ULID estable por confirmación, incidencias con el componente de tablas, aviso de las 50 primeras, informe firmado con renovación, descartar); selector del catálogo en el formulario de usuario y etiqueta traducida en la ficha; constante `DOCUMENT_TYPES` con test cruzado contra el enumerado PHP; `apps/web/src/lib/ulid.ts` (ULID propio, sin dependencia).

### Cambiado
- **Cambio de contrato** (`ADR-038 §7`): `POST /users` y `PATCH /users/{id}` **dejan de aceptar texto libre** en `person.document_type` (`422`); incompatible en sentido estricto, sin más clientes que la SPA propia y sin producción. `GET /users`, `GET /users/{id}` y `GET /me` devuelven el código canónico.
- **S8**: `UserImportResource` devuelve `created_at` (`CA-CORE-238`) y, por decisión del usuario del 2026-10-03, `send_invitations` (aditivo; la confirmación de ejecutar lo lee siempre de la API, `CA-CORE-235`). **S9** (`OPEN-CORE-38` = A, #285): el `message` de las incidencias —en `error_summary` y en `report.csv`— sale en el idioma de quien subió el lote (`person.locale` si está activo en el centro; si no, `default_locale`), y el trabajo restaura el idioma del proceso al terminar.
- `UserImportRowValidator`/`ExecuteUserImport`: grafía tolerante del código en la hoja (`OPEN-CORE-50` = A), duplicados sobre el valor normalizado (dentro del fichero y contra la base de datos) y el código y número canónicos al crear.
- Se corrigen **F1 a F7** de `§14.6.4.8` (#308, #309, #310): duplicado por mayúsculas, `PATCH` sin revalidar, número sin tipo, importación que comparaba en crudo, minúsculas con la letra de control desactivada, formato de pasaporte inexistente y *docblock* erróneo de `DocumentNumberValidator`.
- **Revisión independiente de `1.9c` (2026-10-03, sin Crítico/Alto)**: `lockForUpdate()` en la migración de datos (D1), documentada su irreversibilidad a propósito y la excepción a `INV-003` (D2, D3), el `422` de tipo de documento no admitido deja de reflejar el valor recibido (S3), el enlace del informe exige `https:` salvo en desarrollo y lleva `rel="noreferrer noopener"` (S5); manual renombrado a «Importación de usuarios», cabeceras de estado y documentos raíz actualizados (`README.md` 2.6.12, `ARCHITECTURE.md` 2.3.3, `PRIVACY.md` 0.3.4 con §2.6, `SYSADMIN.md` 0.8.4 con §2e, `RUNBOOK.md` 0.3.2 con §3b.6). No se tocan S1 (tope de 20 000 filas) ni S2 (roles no concedibles en silencio), preexistentes de 1.9b.
- **Decisiones del usuario (2026-10-03) sobre `1.9c`**: `accept=".csv"` se mantiene sin excepción nueva en `CA-CORE-192`; sin enlace al manual (remite al apartado por nombre); aviso de las 50 primeras también cuando las entradas llegan al tope de 50 (`RN-CORE-74`); el `CHECK` del catálogo (entrega N+1) queda en el issue #312 y el `CHECK` de par ya existía desde 0.8. Spec corregida en `funcional.md §14.6.1`/`§14.6.2`/`§14.6.4.4`/`§14.11`/`§14.23`.
- `openapi/components.yaml`: cinco descripciones con YAML inválido entrecomilladas (impedían leer el fichero).
- Documentación: `REQ-CORE/{funcional §14.23, api, datos Parte E, permisos §13, operacion §14}.md`, manual `admin.md` (alta y edición, «Importar usuarios»), `docs/i18n.md`.

### Verificado
Pest completo en el host (`php -d memory_limit=512M ./vendor/bin/pest`): **807 de 822** pasan; los **15 fallos son todos de SAML** (`SamlLoginTest` 10, `SamlAssertionValidationTest` 3, `SamlAcsTest` 1, `SamlCertificatesTest` 1), preexistentes desde `1.9b` y ajenos a este diff (issue #291, causa sin diagnosticar). Core, OpenAPI (`CA-CORE-279`) y las 21 pruebas nuevas del paso pasan; las pruebas de OIDC/IdP necesitan el simulador SSO del contenedor `plataforma-api` (`http://localhost:8000`) arrancado. Vitest **879/879**, ESLint sin errores (1 aviso de Prettier preexistente en `e2e/shell.spec.ts`), `lint:i18n`, `vue-tsc -b`, `npm run build`, Pint y Larastan limpios. Playwright **no se ha ejecutado** (sin e2e nuevos). Revisión independiente hecha (`db-reviewer`, `security-reviewer`, `doc-reviewer`; sin Crítico/Alto, hallazgos corregidos arriba); **pendiente de mezcla**.

---

## 2026-10-02 · `feature/REQ-CORE-003-usuarios-invitaciones` (implementación de `1.9b`)

Implementa el sub-paso `1.9b` (usuarios e invitaciones, `REQ-CORE-003`; exportación de usuarios, `REQ-CORE-005`), sobre `docs/modulos/REQ-CORE/funcional.md §14` (aprobada el 2026-10-01). Con una migración *expand*, sin permisos nuevos ni dependencias nuevas. Notas y desviaciones: `funcional.md §14.22`.

### Añadido
- **`POST /api/v1/users/exports`** (S1, `RN-CORE-85`): exportación asíncrona de usuarios en cola (`GenerateUserExport`, `core-exports`) con `CsvWriter`. Fichero de **doce columnas** (`public_id,status,deleted_at,created_at,email,given_name,family_name_1,family_name_2,contact_email,contact_phone,locale,roles`), códigos técnicos y cabeceras sin traducir, iguales para todos los solicitantes (`ADR-055`, `CA-CORE-207` verificado con `CA-CORE-226`). **No contiene `document_type`, `document_number` ni `birth_date`** (`OPEN-CORE-32` = B, `INV-008`). Acepta exactamente los filtros de `GET /users` (como *array*); `q` ⇒ `422` (`core.validation.export_search_not_supported`); tope de filas `CORE_EXPORT_MAX_ROWS`.
- **Migración** `2026_10_02_100100_widen_data_exports_kind_for_users` (S2): `data_exports_kind_check` admite `users` (`NOT VALID` + `VALIDATE`, sin transacción).
- **Regla `InList`** (`App\Support\Api\Rules`): valida cada valor de un filtro de lista por comas (`ADR-038 §5.2`).
- **`apps/web`**: cinco pantallas en `core/shell.ts` (`/administracion/usuarios`, `/nuevo`, `/:publicId`, `/:publicId/editar`, `/administracion/invitaciones`); `alert-dialog` vendorizado y `ConfirmDialog`/`useConfirm` (`RN-CORE-64`); filtro de tabla de **dos estados** y opción `label` del filtro `enum` (ampliaciones aditivas de `OPEN-CORE-40` = A); asignación de roles en la ficha (`OPEN-CORE-43` = A). Textos en los cuatro idiomas.

### Cambiado
- **Cambio de contrato (S4, `OPEN-CORE-39` = A)**: `GET /data-exports/{id}` de una exportación `fallida` responde **`200`** con `status: "fallida"`, `error_code` y `download_url: null`, no `409` (`api.md §8` no cubría la fallida hasta 1.9b). Antes la SPA esperaba 10 minutos sin decir nada. Único cliente: la SPA; sin periodo de compatibilidad (no hay producción, `H0`).
- **`GET /data-exports/{id}` se autoriza por `kind`** (S3, `RN-CORE-86`): `audit_logs` → `auditoria.exportar`, `users` → `usuario.exportar`, otro → `403`; la ruta ya no lleva `permission:` fijo.
- `GET /users`: `sort` admite `-email` (S5) y `locale` admite varios valores por comas (S7). `GET /users/{id}?include_deleted=true` (S6, `CA-CORE-014`, exige además `usuario.eliminar`). `GET /invitations?status=` admite varios valores (S7); un valor fuera del vocabulario responde `422`.
- `README.md` 2.6.11, `ARCHITECTURE.md` 2.3.2, `PRIVACY.md` 0.3.3 (§2.5: la exportación de usuarios como tratamiento), manual `admin.md` (usuarios, invitaciones y la tabla de columnas del CSV), `docs/i18n.md`, `docs/design-system.md §12.3c`, `REQ-CORE/{funcional,api,datos,permisos,operacion}.md`.

### Verificado
Pest completo en el host: **786/801**; los 15 fallos son todos de SAML (`Signature validation failed`), ajenos a este diff, y esos tests pasan en el contenedor de referencia sobre `develop`. Tests nuevos del paso: 16 Pest (`UserExportEndpointsTest`). Vitest **799/799** (717 en `develop`), Playwright **19/19** (4 nuevos), Pint, Larastan, ESLint, `lint:i18n`, `vue-tsc -b` y `vite build` limpios. Pendiente: revisión independiente (`db-reviewer`, `security-reviewer`, `doc-reviewer`).

---

## 2026-10-02 · `fix/REQ-CORE-008-bucle-403-recarga-sesion` (issue #300)

### Corregido
- **Un `403` persistente de un recurso dentro del *shell* ya no entra en bucle** (`REQ-CORE-008`, `CA-CORE-270` nuevo, `funcional.md §12.6`/`§12.3.4`). `fetchMe` (`apps/web/src/session/useSession.ts`) pasaba siempre a `loading`, lo que hacía que `AppShellLayout` desmontara la vista y, al volver a `ready`, esta repitiera el `GET` que daba el `403` (otra recarga de `/me`, sin fin). Ahora una recarga con la sesión ya `ready` no pasa por `loading`; el arranque y la recuperación desde `error`/otros estados siguen mostrando la carga. Sin cambio de contrato.
- Test de regresión con la pila real: `apps/web/src/layouts/AppShellLayout.forbidden.spec.ts` (una petición al recurso, una recarga de `/me`, «Sin acceso» dentro del *shell*).
- **Dos regresiones del fix de #300 (issues #302, #303)**: si la recarga de `/me` tras un `403` responde `401`, la SPA navega ahora a `/entrar?redirect=` reutilizando `handleUnauthorized` (`CA-CORE-271`); y el `RouterView` del *shell* lleva una `:key` derivada de `public_id` y del conjunto de permisos, de modo que la vista se remonta si cambian identidad o permisos pero no en una recarga normal (`CA-CORE-272`).

---

## 2026-10-01 · `feature/REQ-CORE-1.9b-pantallas-de-gestion` (especificación de `1.9b`)

Especificación `REQ-CORE/funcional.md §14` (más `api.md §14`, `datos.md` Parte D, `permisos.md §12`, `operacion.md §13`) de las pantallas de gestión pendientes de `REQ-CORE` y la migración de las tres tablas exceptuadas de `RN-CORE-53`, redactada por `spec-writer`. **Aprobada por el usuario** con la división en cinco sub-pasos (1.9b a 1.9f; `OPEN-CORE-30`) y las respuestas a `OPEN-CORE-31`, `-39`, `-40`, `-42` y `-43`; `OPEN-CORE-32` = B (CSV de usuarios sin documento ni fecha de nacimiento, por minimización, `INV-008`); `OPEN-CORE-31` = B amplía 1.9e con módulos contratados (solo lectura) y perfil propio. `RN-CORE-60` a `-89`, `CA-CORE-208` a `-269`. Nueva pregunta abierta `OPEN-CORE-45` (filas de la pantalla de módulos contratados; bloquea solo 1.9e). Issues abiertos de pasada: #287 (Media), #288 (Media), #289 (Baja). Versiones: `README.md` 2.6.10, `PLAN-IMPLEMENTACION.md` 2.3.3. Solo documentación.

## 2026-10-01 · `docs/ratifica-ADR-055` (`OPEN-054-01`)

`ADR-055` (el CSV de datos como contrato técnico) pasa a **`ACEPTADA`**, ratificado entero por el usuario el 2026-10-01 (opción A ahora, C como ampliación posterior; incluye las precisiones de formatos y compatibilidad y la objeción de `§3.3`). `OPEN-054-01` resuelta: `REQUISITOS` 3.2.11 (índice de ADR y fila de `ADR-054` con remisión), `REQ-CORE/funcional.md §13` (`RN-CORE-59`, `CA-CORE-207` pendiente de test hasta el primer generador nuevo de `1.9b`), `api.md §8` y manual `admin.md`. El fichero del ADR y la fila 3.2.10 de `REQUISITOS` llegaron a `develop` por error dentro del PR #284 (dependencia) como `PROPUESTA`. Solo documentación; sin cambios de código. Versiones: `README.md` 2.6.9, `PLAN-IMPLEMENTACION.md` 2.3.2, `REQUISITOS` 3.2.11. Abierto de pasada: #285 (idioma de `report.csv`, Media).

## 2026-09-30 · `fix/REQ-CORE-005-auditoria-csv-rangos-y-filtros` (issues #266, #267, #270, #273)

Cuatro hallazgos de `REQ-CORE-005` (auditoría y exportación) resueltos en una sola rama, sobre `ADR-054 §8`-`§10` y `ADR-038 §5.2`. Sin migraciones ni permisos nuevos.

### Añadido
- **`App\Support\Csv\CsvWriter` y `CsvColumnType`** (`apps/api/app/Support/Csv/`, #270, `RN-CORE-47`/`48`): única vía de escribir CSV. Esquema tipado (texto, entero, instante; nunca inferido), neutralización de fórmulas solo sobre texto y cabecera con las dos condiciones de `ADR-054 §10.2` (incluido el espacio en blanco inicial seguido de `= + - @`), dialecto de `ADR-054 §10.3`. Test de arquitectura (`tests/Unit/Csv/CsvArchitectureTest.php`): ningún `fputcsv` fuera de ella.
- **`AuditLogFilter`** (`Core/Infrastructure`): los filtros de `audit_logs` en un único sitio, compartido por el listado y por el trabajo de exportación.

### Cambiado
- **Cambio de contrato, sin periodo de compatibilidad (#266)**: `GET /audit-logs` y el cuerpo de `POST /audit-logs/exports` renombran `from`/`to` a `occurred_at_from`/`occurred_at_to` (`ADR-038 §5.2`). Se hace un renombrado directo, sin *expand/contract*, porque no hay producción (`H0` abierto) y el único consumidor es la SPA (`apps/web/src/modules/core/api/auditLogs.ts`, actualizada). Los nombres antiguos se ignoran sin error.
- **`POST /audit-logs/exports` aplica ahora `actor_id`, `actor_type`, `auditable_id` y `module` (#267)**, además de los que ya aplicaba: valida con las mismas reglas que el listado (`IndexAuditLogsRequest::filterRules()`) y los aplica el mismo código. Antes los ignoraba en silencio y el CSV traía más filas que las filtradas en pantalla. El ámbito de `auditoria.exportar` y el tenant siguen acotando el fichero (test con otro tenant y con ámbito `propios`). `ExportAuditLogsPayload` de la SPA se amplía a la par.
- **Formato visible del CSV de auditoría (#270)**: el fichero gana BOM UTF-8 y fin de línea CRLF, y `occurred_at` pierde los milisegundos y pasa de `toJSON()` (`…T..:..:..000000Z`) a ISO 8601 con desfase (`DATE_ATOM`, `+00:00`). Cabeceras y códigos sin cambios (`OPEN-054-01` sigue abierta). Quien procese el fichero por programa debe saberlo.
- **`ValidateUserImport::writeReport` (`report.csv`)** escribe con `CsvWriter`: neutraliza por defensa en profundidad y gana BOM y CRLF.
- **Tope de filas (#267)**: `EloquentExportRequestService::assertWithinRowLimit` usaba las claves `from`/`to` antiguas y no contaba los filtros nuevos; ahora aplica `AuditLogFilter`, así que el `422 export_range_too_large` cuenta exactamente lo que se exporta.
- **Documentación**: `operacion.md §3` (fila «Redis») y `§8` (síntoma «Importación queda en `subido`») describen el *driver* `database` sin *worker* (#128) y Redis/Horizon como elegido, no instalado (#273); `api.md §8`, `funcional.md §13`, OpenAPI (`core.yaml`), `SECURITY.md` 0.3.7 (fila «Exportaciones generadas (CSV)») y `README.md` 2.6.8 (tabla de versiones) y `ARCHITECTURE.md` 2.3.1 (fila «Caché y colas»: Redis solo caché; colas `database` sin worker, #128; Redis + Horizon elegido, no instalado; también en `README.md`, #273).

### Verificado
784/784 Pest (con el servidor de simulación SSO en `:8000`, como en el contenedor de referencia) y 717/717 Vitest en verde; Pint, Larastan (`composer analyse`), ESLint (una advertencia `prettier` preexistente en `e2e/shell.spec.ts`, issue #263), `lint:i18n`, `vue-tsc -b` y Prettier sobre `src/modules/core/api` limpios.

---

## 2026-09-30 · `feature/REQ-CORE-008-tablas-de-datos` (implementación de `1.9`)

Implementa el paso `1.9` (Bloque B, tablas de datos, `REQ-CORE-008`), sobre `docs/modulos/REQ-CORE/funcional.md §13` y `docs/adr/ADR-054-tablas-de-datos-y-exportacion-de-listados.md`. Solo `apps/web`: ni un *endpoint*, ni un permiso, ni una migración, ni una dependencia nueva.

### Añadido
- **Componente de tabla de datos** (`apps/web/src/data-table/`, superficie pública `index.ts`): `@tanstack/vue-table` envuelto en un único fichero (`useTableModel.ts`, `RN-CORE-37`); paginación por página (25/50/100) y por cursor («Cargar más», sin desplazamiento infinito, tope `MAX_CURSOR_ROWS = 1000`, `RN-CORE-52`/`56`); orden de una columna y filtros (búsqueda `q` con espera de 300 ms, enumerado múltiple, rango de fechas, booleano) en servidor, con «solo gana la última respuesta» (`RN-CORE-39`-`42`); visibilidad de columnas con «Restablecer» en `localStorage` (`plataforma.table.<tableId>`, `RN-CORE-43`); vista de tarjetas por debajo de 768 px con desplazamiento interno opcional (`RN-CORE-55`); estado de la consulta en la URL, opcional y sin `q` ni `cursor` (`RN-CORE-54`); estados de carga/vacío/error reutilizando los de `§12.6`; valor vacío común `dataTable.emptyValue` (`OPEN-CORE-27`, issue #90 para las tablas); accesibilidad (`table` nativa, `aria-sort`, anuncios, foco).
- **Disparador de exportación asíncrona** (`RN-CORE-46`/`49`/`51`/`57`): solicita al *endpoint* del módulo dueño, consulta `GET /data-exports/{id}` (una en vuelo, 2 s → 30 s, parada a los 10 min), descarga por enlace firmado y avisa de que el enlace se pierde al salir de la vista; sin generar ficheros en el cliente.
- **Espacio de nombres `dataTable.*`** en los cuatro idiomas (`src/i18n/locales`) y dos claves de `REQ-AUTH` (`auth.mfaAdmin.compliance.tableCaption`, `.resetActionFor`).
- **Tests de arquitectura** (`src/data-table/architecture.spec.ts`): importación única de TanStack, frontera sin `@/modules`, toda tabla por el componente con lista cerrada de tres excepciones que solo puede reducirse (`RN-CORE-53`), `tableId` literal y único, sin ficheros de exportación en el cliente; `CA-CORE-083` (tipografía en `rem`) ampliado a `src/data-table/**`.
- **Playwright** (`e2e/data-table.spec.ts`, tabla de prueba en `e2e/fixtures/tableFixture.ts`): `CA-CORE-177`, `-178`, `-185`, `-203`.
- Documentación: `funcional.md §13.24` (comprobación de la dependencia y notas de implementación), `docs/manual-usuario/admin.md` (filtrar, ordenar, columnas y exportar), `docs/i18n.md`, `docs/design-system.md §12.3b`, `ARCHITECTURE.md §3.3` (2.3.0), `SECURITY.md` 0.3.6, `PRIVACY.md` 0.3.2, `README.md` 2.6.6.

### Cambiado
- **`MfaComplianceArea.vue` migrada** al componente, con paridad estricta (`OPEN-CORE-28`): mismas peticiones (`GET /mfa-compliance/users` con `state` por comas y `page`; ahora también `per_page=25`, el valor por defecto del servidor), columnas, emisión de `reset-user`, tratamiento del `403` y `refresh()`. Gana barra de filtros, paginador completo, tarjetas en móvil y nombres accesibles por fila («Restablecer MFA de Ana López»). Sin estado en la URL, sin corregir el issue #116. El `'—'` literal desaparece (issue #90 sigue abierto para el resto de vistas). Cierra en parte el issue #120.

### Verificado
713/713 Vitest y 15/15 Playwright (10 previos + 5 de 1.9) en verde; ESLint sin errores (una advertencia `prettier` preexistente en `e2e/shell.spec.ts`, issue #263), `lint:i18n`, `vue-tsc -b` y `vite build` limpios. Vitest, ESLint, `lint:i18n`, `vue-tsc` y `build` se ejecutaron en el contenedor de referencia (`localhost/plataforma-educativa_web`) con el *worktree* montado; Playwright con el Chromium del *host* sobre un servidor de Vite propio (la instancia del contenedor sirve la copia principal, no este *worktree*).

### Revisión independiente (2026-09-30)
`security-reviewer` y `doc-reviewer`: sin Crítico/Alto. Corregido en la rama: #275 (Media, `download_url` validada a http(s) en `useExportFlow.ts`, con test de regresión; `CA-CORE-190`). Documentados sin corregir: #276 (`formatDate` con fechas inválidas), #277 (preferencias de columnas sin aislar por usuario, `noreferrer`), #278 (`@tanstack/vue-table` 8.x sin releases desde 2025-04). Recuento final: 715 Vitest y 15 Playwright en verde.

### Hallazgos para el revisor
- **`@tanstack/vue-table` 8.x sin *releases* desde 2025-04-14**; la línea activa es la 9 (estable desde 2026-08-04) con API distinta. No se migra en 1.9; el coste de hacerlo queda acotado a `useTableModel.ts` (`funcional.md §13.24`).
- Dos usos preexistentes de `new Blob(`/`URL.createObjectURL(` en `modules/auth` (metadatos SAML, códigos de recuperación) que no son exportaciones de listados: excepciones nominales y justificadas de `CA-CORE-192`.

---

## 2026-09-30 · `feature/1.9-tablas-de-datos`

Especificación del paso `1.9` (tablas de datos, TanStack Table) y `ADR-054` (aceptada, ratificada por el usuario el 2026-09-30). **Sin código**: la implementación va en una sesión nueva.

### Añadido
- `docs/modulos/REQ-CORE/funcional.md §13` (`RN-CORE-37`-`58`, `CA-CORE-160`-`206`, `OPEN-CORE-18`-`29`) y secciones de 1.9 en `datos.md`, `api.md`, `permisos.md`, `operacion.md`.
- `docs/adr/ADR-054-tablas-de-datos-y-exportacion-de-listados.md` (ACEPTADA) y su alta en la sección 18 de `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` (3.2.9).
- `PRIVACY.md` 0.3.1: clave `plataforma.table.<tableId>` de `localStorage`. `SECURITY.md` 0.3.5: fila CSV alineada con `ADR-054`.

### Decisiones del usuario (2026-09-30)
Sin virtualización (tope de 1.000 filas acumuladas en modo cursor); tarjetas por debajo de 768 px; columnas configurables = visibilidad + restablecer; `OPEN-CORE-22`-`29` según recomendación.

---

## 2026-09-29 · `fix/REQ-CORE-005-neutralizar-formulas-csv-auditoria`

Corrige el issue [#268](https://github.com/pirexia/plataforma-educativa/issues/268) (severidad alta): la exportación CSV del registro de auditoría escribía con `fputcsv` valores controlados por usuarios (nombre del actor) sin neutralizar celdas que empiezan por `=`, `+`, `-`, `@`, tabulador o retorno de carro, que Excel/LibreOffice/Sheets abren como fórmula activa.

### Corregido
- `GenerateAuditLogExport::neutralizeCsvCell` antepone un apóstrofo a esas celdas, en cabecera y filas (`RN-CORE-36`, `CA-CORE-055`, `docs/modulos/REQ-CORE/funcional.md §4.6`).
- Dos tests de regresión en `AuditLogsEndpointsTest.php`.
- `SECURITY.md` 0.3.3 → 0.3.4 (`README.md` cruzado); `api.md` documenta el apóstrofo para consumidores del CSV.

### Verificado
744/744 Pest en verde. Revisión independiente: `security-reviewer` sin Crítico/Alta; `doc-reviewer` con 4 Media corregidas en esta rama. Cuatro hallazgos Baja (espacios iniciales, helper privado, `ValidateUserImport::writeReport`, robustez de tests) quedan en un issue aparte.

---

## 2026-09-23 · `feature/REQ-CORE-008-layout-navegacion-dashboards`

Implementa el paso `1.8` (Bloque B, *layout*, navegación y panel de inicio, `REQ-CORE-008`), sobre `docs/modulos/REQ-CORE/funcional.md §12` y `docs/adr/ADR-053-registro-de-navegacion-y-bloques-del-panel.md`. Solo `apps/web`: ni un *endpoint*, ni un permiso, ni una migración.

### Añadido
- **Tres regímenes de *layout*** por ruta (`src/layouts/{PublicLayout,AppShellLayout,BareLayout}.vue`), elegidos en `src/App.vue` a partir de `route.meta.layout`.
- **Registro de navegación** (`ADR-053`): `src/navigation/{types,sections,modules,registry}.ts`; cada módulo declara su `shell.ts` (superficie pública, junto a `api/`, `types/`, `locales/`) con `routes`/`navigation`/`dashboardBlocks`. Las 17 rutas de `auth`, antes en `src/router/index.ts`, se trasladan a `src/modules/auth/shell.ts` con `meta.layout`/`meta.permissions` explícitos; `core` aporta la entrada «Inicio».
- **Estado de sesión en memoria** (`src/session/useSession.ts`, singleton sin Pinia, mismo patrón que la capa B de 1.7): recarga deduplicada ante cualquier `403` que no sea el muro de MFA (`ADR-053 §6`, incluido `module-disabled`), nunca en `localStorage`/`sessionStorage`.
- **Guardas del *router*** (`src/router/{guard,redirect}.ts`): host sin tenant → «centro no encontrado» sin `GET /me`; `401` → `/entrar` con el destino saneado (`RN-CORE-28`, evita redirección abierta); *catch-all* de régimen dinámico según haya sesión o no.
- **Barra superior, navegación lateral/*drawer*/hamburguesa** (componente `sheet` vendorizado) según los *breakpoints* nuevos (`RN-CORE-29`: 768/1024/1440/1920), **miga de pan**, **menú de usuario** (`dropdown-menu` vendorizado: cuenta, selector de idioma, control de modo de color, cerrar sesión).
- **Panel de inicio** (`src/views/HomeView.vue`): bienvenida, aviso de segundo factor pendiente, accesos directos — sustituye la vista de 0.5 que llamaba a `/health` (issue [#86](https://github.com/pirexia/plataforma-educativa/issues/86)).
- **Estados de carga/vacío/error** de nivel de aplicación (`src/layouts/components/{LoadingState,EmptyState,ErrorState}.vue`, `src/layouts/errorState.ts`), con la correspondencia completa de `ADR-038 §6`.
- **`redirect` saneado tras el *login*** (`LoginView.vue`, único cambio funcional permitido a una pantalla de `REQ-AUTH` en este paso) y **`401` genérico centralizado** en `src/api/client.ts` (`CA-CORE-092`).
- **Objetivos táctiles** (`OPEN-CORE-14`, opción B): variante `any-pointer:coarse` en los ocho componentes base de 1.7, sin cambiar el escritorio con ratón.
- Token `--overlay` (`docs/design-system.md §4.9`) para el velo del panel de navegación.

### Verificado
561/561 Vitest, 10/10 Playwright (los cuatro criterios marcados `[Playwright]` de `§12.11` — `CA-CORE-080`, `081`, `084`, `087` — más los dos ya existentes de 1.7), verificados contra el contenedor de referencia (`plataforma-web`) tras fusionar la rama del `implementer`, reiniciando el servidor de desarrollo para descartar caché de Vite obsoleta. ESLint y `lint:i18n` limpios, `vue-tsc -b` y `vite build` sin errores.

### Hallazgo corregido: issue #260
`mfa-enrollment-wall` y el *catch-all* declaran `meta.permissions` vacía por diseño (alcanzables por cualquier usuario autenticado, sin permiso real que exigir sin inventarlo, `INV-002`). La prosa de `RN-CORE-24`/`CA-CORE-103` solo citaba cuatro rutas con esa forma, no las seis reales — corregido en el commit `b11e2c9` (issue [#260](https://github.com/pirexia/plataforma-educativa/issues/260), cerrado).

### Revisión independiente completa
`db-reviewer` no aplica (cero migraciones). `security-reviewer`/`doc-reviewer` sin hallazgos Crítico/Alto. Issue [#261](https://github.com/pirexia/plataforma-educativa/issues/261) (Media: contención de errores de bloques del panel, `ADR-053 §5.2.4` sin mecanismo de código) diferido a propósito por decisión del usuario (2026-09-24) al primer paso que aporte un `dashboardBlocks` real (candidato `REQ-COM`/1.19); [#262](https://github.com/pirexia/plataforma-educativa/issues/262) corregido en el mismo cierre; [#263](https://github.com/pirexia/plataforma-educativa/issues/263) (Baja) documentado sin corregir a propósito.

Detalle completo: `docs/modulos/REQ-CORE/funcional.md §12`.

---

## 2026-09-23 · `feature/1.7-design-system`

Implementa el paso `1.7` (Bloque B, *design system*), sobre la especificación aprobada de `docs/design-system.md` y `ADR-052`. Solo `apps/web`: ni una línea de `apps/api`.

### Añadido
- **Hoja de tokens** propia (`design-system/tokens.css`) en tres niveles (entrada de marca, semántico, utilidad), con los añadidos `success`/`warning`/`info` (y sus `-foreground`), `--primary-on-background` y las duraciones de movimiento de `RUX-005`.
- **Capa A** (`design-system/theme/brandPalette.ts`): aplica la paleta de marca del centro al documento por CSSOM, sin crear ningún `<style>` (compatible con CSP sin `'unsafe-inline'`).
- **Función pura de derivación de contraste** (`design-system/color/deriveOnBackground.ts`, con `color.ts`/`contrast.ts`/`surfaces.ts`): garantiza `--primary-on-background` ≥ 4,5:1 contra **todas** las superficies neutras del modo (`OPEN-DS-01` resuelta: opción A), no solo contra el fondo.
- **Capa B** (`tenant/useTenantBranding.ts`, `tenant/favicon.ts`): única llamadora de `GET /tenant/branding` en la SPA, caché local de los dos colores (nunca URLs), *favicon* del centro, `refresh()` deduplicado y `reportAssetError()` para URLs firmadas caducadas.
- **Modo oscuro** (`design-system/color-mode/useColorScheme.ts`): envoltorio único de `useColorMode` de `@vueuse/core`, tres estados (`system`/`light`/`dark`), persistencia local, ortogonal a la marca. El control visible queda para **1.8** (`OPEN-DS-03` resuelta).
- **Tests de arquitectura** (Vitest, leyendo ficheros con `node:fs`): prohibición de color de marca fuera de `*-primary-on-background`, prohibición de colores literales fuera de la hoja de tokens, frontera del *design system* (qué puede importar `design-system/**` y `components/ui/**`), puntos únicos de entrada (`useColorMode`, `getTenantBranding`, `--brand-`). Más el test de contraste de todos los pares semánticos estáticos en ambos modos.
- **Adaptación de los ocho componentes vendorizados** (`button`, `badge`, `input`, `textarea`, `radio-group`, `select`, `label`, `table`) a las reglas anteriores; `--input` pasa a cumplir 3:1 (`OPEN-DS-02` resuelta: sí, WCAG 1.4.11).
- **Migración de `PublicAuthShell`/`usePublicAuthScreen`** al mecanismo global: la tarjeta deja de recibir la paleta por *prop*/`:style` y hereda el tema del documento.
- **Colores fijos de marca de terceros**: el logotipo de Google en `GoogleSignInButton`/`IdentityProviderLoginList` pasa de hexadecimales literales a tokens `--google-*` (hallazgo no anticipado por el inventario inicial, mismo patrón que preveía §10.3 en abstracto).
- **`prefers-reduced-motion`** como regla global de movimiento.
- **`components.json`** (issue [#251](https://github.com/pirexia/plataforma-educativa/issues/251)): retirada la clave `font` (no usada, sin campo web-font en el proyecto).
- `scripts/check-i18n-literals.mjs` deja de excluir `src/components/ui` y cubre también `src/design-system`; sin claves nuevas de traducción (los componentes base no tienen literales propios, por construcción).

### Verificado
418/418 Vitest, 3/3 Playwright (incluidos los dos criterios que necesitan cálculo real de estilos, `CA-DS-009`/`CA-DS-036`, verificados contra un servidor de desarrollo servido desde el propio árbol de trabajo y no contra el contenedor de referencia — mismo cuidado que `1.6d` ante código servido por dos sitios distintos), ESLint y `lint:i18n` limpios, `vue-tsc -b` y `vite build` sin errores. 46 de los 50 criterios de aceptación (`CA-DS-001`-`050`) tienen test propio que los cita; los cuatro restantes (`CA-DS-047`-`050`) son de verificación procesal (suite completa en verde, `lint:i18n` sin hallazgos y sin claves nuevas, estado de `components.json`, contraste de `--input` — este último sí cubierto por el test de contraste general) y se confirmaron a mano contra el resultado real, no supuestos.

### Corregido (revisión independiente, `doc-reviewer`/`security-reviewer` en paralelo; sin `db-reviewer`, cero migraciones)
- **Media**: `PRIVACY.md` no catalogaba ningún dato en `localStorage` pese a que 1.7 añade dos claves nuevas (`plataforma.brand`, `plataforma.color-mode`) y `plataforma.locale` (0.9) tampoco lo estaba. Nueva §2.1b con las tres, con la clasificación de por qué ninguna es dato personal.
- **Baja**, corregida: cabecera de `ARCHITECTURE.md` sin bump de versión/fecha pese a recibir contenido sustantivo nuevo (§3.1). `README.md` actualizado en las dos filas que este cierre tocó (`ARCHITECTURE.md`, `PRIVACY.md`); el resto de la tabla de versiones cruzada queda fuera de este paso (issue [#255](https://github.com/pirexia/plataforma-educativa/issues/255), pre-existente).
- **Baja**, documentada sin corregir (política `CLAUDE.md §5`): issue [#253](https://github.com/pirexia/plataforma-educativa/issues/253) (`PublicAuthShell.vue`, URL de fondo sin comillas dentro de `url(...)`, no explotable), issue [#254](https://github.com/pirexia/plataforma-educativa/issues/254) (`favicon.ts` sin validar esquema antes de escribir, no explotable, dato ya de confianza), issue [#255](https://github.com/pirexia/plataforma-educativa/issues/255) (cabeceras de versión de documentos raíz desincronizadas de sus tablas cruzadas, tercera recurrencia, pre-existente).
- Sin hallazgos Crítico/Alto en ninguna de las dos disciplinas. Sin discrepancia código↔documento en el núcleo del paso (tokens, capas A/B, modo oscuro, componentes, migración de `PublicAuthShell`, `components.json`, i18n).

Detalle completo, catálogo de tokens y los 50 criterios: `docs/design-system.md`.

---

## 2026-09-22 · `feature/REQ-BO-005-feature-flags`

Implementa el sub-paso `1.6e` (`REQ-BO-005` puntos 1-2, motor de *feature flags*), último de los cinco sub-pasos de `REQ-BO`, sobre la especificación aprobada de `docs/modulos/REQ-BO/funcional.md §15.5`.

### Añadido
- **Evaluador en `REQ-CORE`** (`App\Support\FeatureFlags\{FeatureFlagEvaluator,FeatureFlagExplainer}`, implementación única `EloquentFeatureFlagEvaluator`), precedente literal de `ModuleAvailability`: único código de este sub-paso que corre en el camino de petición de todos los tenants, no solo del backoffice.
- **`FeatureFlagDecisionEngine`**: función pura, un solo algoritmo para evaluación en caliente y explicación administrativa, para que el `matched_by` que ve un operador sea siempre el motivo real.
- **Ocho *endpoints***: siete de gestión en el backoffice (`GET/PUT /feature-flags`, vista previa y reemplazo de reglas, designación de *early adopter*) más `GET /api/v1/feature-flags` en `REQ-CORE`, autorizado por identidad del sujeto.
- **Tres migraciones**: tablas `feature_flags`/`feature_flag_rules`, ampliación del `CHECK` de `admin_action_logs.action` con los valores `flag.*`, y `tenants.early_adopter_since`.
- **`ADR-051` aplicado**: las cuatro rutas de *flag* se direccionan por `key`, no por `public_id`, con registro único (`CatalogKeyRouteParameters`) y su propio test de arquitectura.
- i18n `bo.flag.*` en los cuatro idiomas; OpenAPI de los ocho *endpoints*.

### Corregido (revisión independiente, `db-reviewer`/`security-reviewer`/`doc-reviewer` en paralelo)
- **Alto**: `GET /api/v1/feature-flags` evaluaba sin comprobar sesión (`INV-002`) pese a que el propio código afirmaba seguir el *guard* de `MeController` — no lo tenía. Corregido, con test de regresión.
- **Media**: faltaba el `CHECK (length(btrim(reason)) > 0)` de `feature_flag_rules.reason` que `datos.md §9.3` exige "en el motor". Migración aditiva.
- **Media**: `PUT .../rules` devolvía `affected_tenant_id` como `bigint` interno en el JSON de respuesta (`ADR-029`). Retirado del payload HTTP, conservado solo para `admin_action_logs`.
- **Media**, documentada sin corregir (`OPEN-BO-27`): `rollout_unit: 'user'` deja la vista previa y el bloque `impact` ciegos a las reglas `percentage` — decisión de alcance, no de esta sesión.
- **Media**, sin decidir (issue [#238](https://github.com/pirexia/plataforma-educativa/issues/238)): el registro de `ADR-051` no puede cubrir `permissions.code` por el mismo mecanismo que cubre `modules.code` — `permissions.code` nunca es parámetro de ruta, y el test de arquitectura solo recorre rutas. Ambigüedad real de `ADR-051 §5.3`, comentada en el issue.
- **Baja**, sin corregir por política (issue [#239](https://github.com/pirexia/plataforma-educativa/issues/239)): comentario obsoleto en `routes.php` referenciando una clase inexistente.

741/741 Pest en verde (suite completa, verificada de forma independiente contra el contenedor de referencia — confirma que los 74 fallos vistos por el `implementer` en su *worktree* aislado eran el mismo problema de entorno ya visto en `1.6d`, no una regresión), Pint y Larastan limpios. Detalle completo en `docs/modulos/REQ-BO/funcional.md §15.5.1`.

---

## 2026-09-21 · `chore/cierre-1.6d-memoria-plan`

`ADR-050`: cierre de la prueba de Codex (`ADR-049 §8`). Los tres puntos de medición que fijaba `§8.2` (calibrado sobre PR #204 + `1.6c` + `1.6d`) ya están cerrados:

| Paso | Cobertura (≥2/4) | Precisión (≤1 descartado/aceptado) | Aportación diferencial (≥1) |
|---|---|---|---|
| Calibrado, PR #204 | **0/4 — no cumple** | 3 propuestos, 0 descartados | — |
| `1.6c` (PR #214) | No aplica | 3/3 aceptados, 0 descartados | Sí — issue #224 (Alta) |
| `1.6d` (PR #229) | No aplica | 3/3 aceptados, 0 descartados | No en este paso |

Como `§8.2` exigía las tres a la vez, **el resultado formal es fracaso** — la Cobertura falló en el calibrado y esa medición no se repite. `ADR-050` no declara superada la prueba: documenta el fracaso formal, argumenta por qué el umbral de Cobertura estaba mal diseñado desde el principio (medía "adivinar el pasado", con derecho de veto sobre dos tercios de la evidencia aún sin recoger) y sustituye la regla hacia delante, por decisión expresa e informada del usuario tras ver la tabla completa: *"No lo desinstalamos, lo utilizamos como herramienta extra de verificación"*.

`ADR-050` sustituye `ADR-049 §8` completo y `§8.3` punto 1; conserva `§9` (procedimiento de reversión) íntegro, ahora como retirada **ordinaria** y no como consecuencia de una prueba; no instituye revalidación periódica; deja el uso como permanente y opcional, sin autoridad de bloqueo. Punto abierto para el usuario, no resuelto por `architect`: la política de datos de la capa gratuita de ChatGPT se aceptó "para esta fase de prueba", que ha terminado.

De paso: cierre de `1.6d` en `memory.md`/`PLAN-IMPLEMENTACION.md`, archivado el bloque de `1.6c` a `docs/historial/1.6c-matriz-modulos.md`.

---

## 2026-09-16/21 · `feature/REQ-BO-1.6d-salud-metricas-plataforma`

Implementa el sub-paso `1.6d` (`REQ-BO-004`/`REQ-BO-006` reducidos a lo observable sin `REQ-SAAS`/`REQ-ALUM`/`REQ-SUP`) sobre la especificación aprobada de `docs/modulos/REQ-BO/funcional.md §15.4`. PR [#229](https://github.com/pirexia/plataforma-educativa/pull/229).

### Añadido
- **Ficha de salud del tenant** (`GET /tenants/{public_id}/health`): bloque de trabajos del centro, última incidencia de plataforma (`admin_action_logs` por `affected_tenant_id`, no `failed_jobs` — los trabajos del backoffice no llevan tenant activo, `RN-BO-90`), versión desplegada y migraciones (alcance global), `dependency_inconsistencies` reutilizado del servicio ya existente de `REQ-CORE`.
- **Listado y reintento de trabajos fallidos** (`GET .../failed-jobs`, `POST .../failed-jobs/{uuid}/retry`): nunca devuelven el *payload* ni la traza (`RN-BO-84`), sí el mensaje de la excepción (`OPEN-BO-22`, decisión explícita del usuario). Reintento con capacidad `job.reintentar` y reautenticación viva; `404` uniforme para trabajo inexistente/ajeno/ya reintentado.
- **Métricas de plataforma y de adopción por módulo** (`GET /metrics/platform`, `GET /metrics/module-adoption`): tenants por estado (incluye borrados lógicos, `RN-BO-91`), altas/bajas/eliminaciones como series separadas sin `churn` (`RN-BO-92`), adopción sobre el catálogo declarado (`RN-BO-93`). Ambas, obligatoriamente dentro de `runAsPlatform(BackofficeLectura, …)` — fuera de ese bloque, el agregado sale reducido al tenant activo en vez de fallar (`RN-BO-94`).
- **`bo:purge-failed-jobs`**: arregla el hallazgo Alta de la especificación — `queue:prune-failed` llevaba desde la `0.7` sin poder borrar ni una fila (apuntaba a la conexión sin privilegio `DELETE`), dejando sin aplicar la segunda capa del issue [#73](https://github.com/pirexia/plataforma-educativa/issues/73) (retención de 24h de tokens de un solo uso). Comando propio por `pgsql_platform`, sustituye al del framework en `routes/console.php`.
- `bo:retry-provisioning` corregido de paso: usaba la conexión sin privilegios y un filtro `LIKE` que nunca casaba contra el JSON del *payload* con las comillas escapadas.
- Tres capacidades nuevas en `PlatformCapability` (`salud.leer`, `job.reintentar`, `metrica.leer`).
- `apps/api/openapi.yaml` enlaza ahora las rutas de módulos de `1.6c`, que existían en `platform.yaml` pero nunca se habían indexado (hallazgo propio, corregido de paso).

### Corregido (revisión independiente + `/codex:review`, tercer paso de prueba real de `ADR-049 §8`)
- **P2, `/codex:review`** — `PlatformMetricsController`/`TenantHealthController` no validaban la forma de sus filtros de fecha antes de parsearlos: una fecha mal formada producía `500` en vez de `422`. Corregido con `ShowPlatformMetricsRequest`/`IndexFailedJobsRequest` (mismo patrón que `IndexAuditLogsRequest`).
- **P2, `/codex:review`** — `limit=0` en la paginación de `failed-jobs` producía una respuesta sin filas y sin cursor siguiente, paginación irrecuperable; valores negativos llegaban a la base de datos. Corregido con la regla `integer|min:1|max:200` de las mismas peticiones validadas.
- **Media, `security-reviewer`/`doc-reviewer`** — `docs/modulos/REQ-AUTH/operacion.md`, `docs/modulos/REQ-CORE/operacion.md` y `RUNBOOK.md` seguían describiendo `queue:prune-failed` como una mitigación de datos personales vigente, dos meses después de que dejara de estarlo. Corregido, junto con la vigencia de `SYSADMIN.md`/`SECURITY.md`/`PRIVACY.md`/`README.md` (`CLAUDE.md §6` regla 7).
- **Baja, `doc-reviewer`** — `api.md §5` contaba veinticuatro claves de error sin incluir `bo.metrics.invalid_period`, que el código sí introduce. Corregido a veinticinco.

### Declarado, no corregido en este PR
- **Media, `db-reviewer`** — `tenant_lifecycle_events` y `failed_jobs` sin índice que sirva las consultas nuevas de métricas y de la ficha de salud (*seq scan* completo, sin impacto con el volumen actual). Issues [#230](https://github.com/pirexia/plataforma-educativa/issues/230)/[#231](https://github.com/pirexia/plataforma-educativa/issues/231), migración futura.
- **Baja** — doble comprobación de reautenticación en `TenantHealthController::retry()` (issue [#232](https://github.com/pirexia/plataforma-educativa/issues/232)) y esquema OpenAPI del reintento menos preciso que sus hermanos (issue [#233](https://github.com/pirexia/plataforma-educativa/issues/233)).

Sin ninguna migración. 705/705 Pest de la suite completa en verde, Pint y Larastan (0 errores) limpios — verificado de forma independiente por la sesión orquestadora, no solo reportado.

---

## 2026-09-15/16 · `feature/REQ-BO-002-matriz-modulos-spec`

Implementa el sub-paso `1.6c` (`REQ-BO-002`, matriz de módulos) sobre la especificación aprobada de `docs/modulos/REQ-BO/funcional.md §5.8`/`§7.3.1`/`§13.3.1`.

### Añadido
- `Core\Domain\ModuleCatalog`/`ModuleContracting` (`ADR-045 §4.5`/`§4.8`, `OPEN-BO-18`): lectura del catálogo de descriptores (`depends_on`, `essential`) y escritura de `module_subscriptions` en dos fases (`apply()`/`publish()`, forzado por `ADR-046 §6.4`), implementadas por `DeclaredModuleCatalog` y `ModuleContractingService`. Eventos de dominio `ModuleContracted`/`ModuleDecontracted`, emitidos siempre por `REQ-CORE` (`RMOD-010`).
- `Backoffice\Application\ModuleSubscriptionsService`: capacidades, reautenticación (`OPEN-BO-17`), doble autorización de la descontratación masiva y `Idempotency-Key` de la masiva. Job `RunModuleRollout` (una transacción por centro, orden ascendente de `id`, un fallo no aborta el lote).
- Cinco *endpoints* nuevos del backoffice: `GET /modules`, `GET /tenants/{id}/modules`, `POST /tenants/{id}/modules/preview`, `PUT /tenants/{id}/modules/{code}`, `POST /module-rollouts` y su vista previa.
- `platform:sync-registry` gana tres validaciones que abortan el despliegue sin escribir nada: código de `depends_on` inexistente, ciclo en el grafo, y un esencial que dependa de uno no esencial (`RN-BO-64`).
- Migración de privilegios de `module_subscriptions` (`REVOKE`/`GRANT` de `datos.md §7`/`§7.7`, `OPEN-BO-19` resuelta: el centro no lee `reason`).
- `platform_idempotency_keys` (versión de plataforma de `idempotency_keys`, ver "Corregido" — issue [#216](https://github.com/pirexia/plataforma-educativa/issues/216)).

### Corregido
- **[#215](https://github.com/pirexia/plataforma-educativa/issues/215)** (Alta) — `TenantContext::runAsPlatform(BackofficeEscritura)` enmascaraba con su propio `RuntimeException` de cierre cualquier excepción de negocio lanzada dentro del bloque antes de escribir en `admin_action_logs` — convertía, por ejemplo, un `422` de módulo esencial en un `500` de plataforma. `after()` ahora sólo se invoca en el camino de éxito.
- **[#216](https://github.com/pirexia/plataforma-educativa/issues/216)** (Alta) — la instrucción de reutilizar `RequireIdempotencyKey`/`IdempotencyKey` para `POST /module-rollouts` resultó técnicamente inviable: esa primitiva es de tenant y el backoffice nunca tiene tenant activo. Se creó su versión de plataforma.
- `CloneTenant`/tests existentes ajustados a la conexión `pgsql_platform` para `module_subscriptions`, consecuencia directa de la migración de privilegios (`ModuleSubscriptionsSchemaTest`, `SyncModuleRegistryTest`, `TenantCloneAndIsolationTest`).
- La primera corrección de #215 revertía `ADR-046 §6.5` sin ADR nuevo (hallazgo Alta de `doc-reviewer`) — corregida sin reabrir el ADR: `after()` se sigue llamando siempre, pero su excepción nunca sustituye a la del `callback()`.
- **[#220](https://github.com/pirexia/plataforma-educativa/issues/220)** (Alta, `db-reviewer`) — faltaba `REVOKE DELETE` en `module_subscriptions` para `plataforma_app`, única migración de endurecimiento del repositorio que no lo hacía. Migración propia, no editada la ya desplegada.
- **[#221](https://github.com/pirexia/plataforma-educativa/issues/221)** (Media, `db-reviewer`) — faltaba `PurgePlatformIdempotencyKeys`, que el docblock de la migración de `platform_idempotency_keys` daba por existente. Añadido su comando y su programación diaria, mismo patrón que `PurgeExpiredIdempotencyKeys`.
- **[#223](https://github.com/pirexia/plataforma-educativa/issues/223)** (Media, `db-reviewer`) — faltaba un test *Feature* de extremo a extremo del `PATCH` de ajustes por el camino real de Eloquent.
- **[#224](https://github.com/pirexia/plataforma-educativa/issues/224)** (Alta, `/codex:review`, segundo paso de prueba de `ADR-049`) — `RunModuleRollout::dispatch()` corría dentro de la transacción de `DualAuthorizationService::execute()`, con las tres conexiones de cola en `after_commit => false`: si el `forceFill()->save()` o el `record()` posteriores revertían, el lote de descontratación masiva ya encolado se ejecutaba igual pese a que la autorización quedara `Fallida`. Corregido con `DB::connection('pgsql_platform')->afterCommit(...)`, mismo patrón que `RevokeTenantSessions`.
- **[#225](https://github.com/pirexia/plataforma-educativa/issues/225)** (Media, `/codex:review`, mismo paso) — `RunModuleRollout` contaba un tenant sin cambios reales como `applied` en el resumen del lote. Se cuenta aparte (`unchanged`).
- **[#218](https://github.com/pirexia/plataforma-educativa/issues/218)** (Media, `security-reviewer`) — en el camino de éxito de `runAsPlatform()`, si `after()` lanzaba, `platformMode` quedaba sin restaurar (mismo tramo, ahora en `try`/`finally`).
- **[#227](https://github.com/pirexia/plataforma-educativa/issues/227)** (Media, `db-reviewer`/`security-reviewer`, pasada final) — los arreglos de #224/#225 no tenían test de regresión propio; añadidos, junto con el de #218.

### Documentado, sin corregir (Baja, `CLAUDE.md §5`)
- **[#219](https://github.com/pirexia/plataforma-educativa/issues/219)** — `CloneTenant::cloneModuleSubscriptions()` escribe por `pgsql_platform` (`BYPASSRLS`) sin `runAsPlatform()`: la RLS queda inerte, solo protege el *scope* de Eloquent.
- **[#222](https://github.com/pirexia/plataforma-educativa/issues/222)** — `deleted_at` de más en el `GRANT UPDATE` de `module_subscriptions`, sin camino de escritura que lo alcance.

### Abiertos por error de diagnóstico, corregidos en la propia sesión
- **[#217](https://github.com/pirexia/plataforma-educativa/issues/217)** — se creyó que `updated_by` sobraba en un `GRANT UPDATE`; `db-reviewer` verificó que sí se escribe, por `PATCH /module-subscriptions/{publicId}` vía `RecordsAuthorship`.
- **[#226](https://github.com/pirexia/plataforma-educativa/issues/226)** — 13 tests fallando solo en ejecución conjunta, que parecían un problema de limpieza no acotada en un `afterEach`; era en realidad un *deadlock* real de PostgreSQL por dos *worktrees* de agente ejecutando la suite completa a la vez contra la misma base de test compartida. Lección de infraestructura, no bug de código.

### Segundo paso de prueba de Codex (`ADR-049 §8.2`)
`/codex:review` sobre el diff completo de la rama contra `develop` (65 ficheros, ~4.560 líneas), sin darle los hallazgos ya conocidos. 3 propuestos, 3 aceptados, 0 descartados: #224 (aportación diferencial real, ningún revisor humano lo había visto), #225, y un tercero coincidente con el ya conocido #221. Van dos pasos de prueba reales (calibrado sobre PR #204 + este); falta uno más antes de la evaluación combinada final. Detalle en `memory.md`.

### Documentación
- `docs/modulos/REQ-CORE/funcional.md §7`: `ModuleCatalog`/`ModuleContracting` añadidas a las interfaces públicas, con sus dos eventos.
- `docs/modulos/REQ-CORE/permisos.md`: `modulo.actualizar` documenta que su alcance (`settings`) lo respalda un privilegio de columna, no solo la validación del controlador.
- `SECURITY.md`, `SYSADMIN.md`, `CONTRIBUTING.md` actualizados (aislamiento de módulos por `REVOKE` — incluido `DELETE`—, procedimiento de despliegue, cómo declarar `depends_on`/`essential`).
- `docs/modulos/REQ-BO/datos.md §7`/`§7.2`/`§7.7`, `api.md §2.6.4`: sincronizados con las migraciones reales (`REVOKE DELETE`, `OPEN-BO-19` resuelta) y el campo `unchanged` del resumen de la masiva.

**Verificado**: 673/673 Pest de la suite completa del repositorio, Pint (799 ficheros) y Larastan (642 análisis) limpios.

---

## 2026-09-15 · `fix/REQ-BO-001-condiciones-de-carrera`

Cierra el hilo abierto por `chore/codex-plugin-integracion` (2026-09-14): los tres bugs reales de condición de carrera que `/codex:review` encontró sobre el diff ya cerrado de `1.6b` (issues #205, #206, #207), corregidos con revisión independiente completa.

### Corregido: tres condiciones de carrera en el ciclo de vida de tenants y la doble autorización
- **#205** — `DualAuthorizationService::approve()`/`reject()` comprobaban `guardResolvable()` solo sobre el modelo cargado en memoria, antes de abrir la transacción. Dos resoluciones concurrentes de la misma solicitud podían pasar la comprobación cada una por su lado; la que escribía en último lugar ganaba en silencio, pudiendo dejar una eliminación ya ejecutada marcada como rechazada. Corregido con `lockForUpdate()` + repetir la comprobación dentro de la transacción.
- **#206** — `CloneTenant::cloneModuleSubscriptions()` insertaba con `create()` en un bucle sin idempotencia. Un fallo a mitad del bucle dejaba las filas anteriores comprometidas, y un reintento de `bo:retry-provisioning` violaba `module_subscriptions_tenant_module_unique` sin posibilidad de recuperación. Corregido con `updateOrCreate()`.
- **#207** — `TenantLifecycleService::executeSimpleTransition()` no volvía a comprobar el estado del tenant dentro de su transacción. Dos transiciones concurrentes sobre el mismo tenant podían aplicarse las dos, dejando `tenant_lifecycle_events` con una fila que no partió del estado que dice partir. Corregido con `lockForUpdate()` + recomprobación.

Los tres tests de regresión reproducen el escenario exacto sin hilos reales (dos copias en memoria de la misma fila), y se confirmó explícitamente que cada uno falla sin su arreglo antes de darlo por bueno (revertido y reejecutado uno a uno).

### Corregido: dos condiciones de carrera más, encontradas por la propia revisión independiente
- **#209** (Crítica, `db-reviewer` y `security-reviewer` de forma independiente) — `TenantLifecycleService::executeApprovedDeletion()` tenía el mismo defecto que #207 pero en la ejecución real de la eliminación, el camino más sensible del módulo: leía el tenant sin bloqueo, así que un rescate (`en_baja → activo`) podía colarse entre la comprobación de `RN-BO-20` y el `save()`, ejecutando la eliminación sobre un tenant recién rescatado. Corregido con el mismo patrón `lockForUpdate()`.
- **#210** (Media, `db-reviewer`) — `ExpireDualAuthorizations::handle()` listaba las solicitudes vencidas sin bloquear ninguna fila; una resolución concurrente justo antes de que le tocara el turno quedaba sobrescrita con `caducada`, corrompiendo el rastro de auditoría de una acción destructiva. Corregido con `lockForUpdate()` por fila dentro de su propia transacción. Añadida su primera cobertura de test (no tenía ninguna).

No cubren la ventana exacta de estas dos últimas carreras con un test de regresión: a diferencia de las tres primeras, exigen dos transacciones solapadas de verdad (el defecto está en el hueco entre la lectura y la escritura de un único método, no en dos operaciones públicas independientes), y este arnés de tests no tiene la infraestructura para simularlo de forma fiable — dicho explícitamente en vez de fingir una prueba que no demuestra nada.

### Documentado, sin corregir (Baja, `CLAUDE.md §5`)
- **#211** — `CheckGracePeriodsCommand` tiene el mismo patrón de lectura sin bloqueo, pero su único efecto es un campo informativo sin consecuencia sobre el ciclo de vida real.
- Ausencia de `lock_timeout`/`statement_timeout` en las conexiones `pgsql`/`pgsql_platform` (preexistente, sistémico, no introducido por esta rama): si una transacción que sostiene un `lockForUpdate()` se queda colgada, una petición sobre la misma fila queda bloqueada indefinidamente. No bloquea este merge.

### Documentación: mecanismo de bloqueo de fila documentado por primera vez
`docs/modulos/REQ-BO/datos.md §3.3`/`§6.4` y `permisos.md` ganan la misma nota que ya existía para `RN-BO-11` («esto no se puede expresar con un `CHECK`, se implementa con bloqueo de fila») aplicada a `RN-BO-12`, `RN-BO-19` y `RN-BO-20` — el módulo ya tenía el precedente de documentar este tipo de mecanismo cuando protege una invariante, y no lo había hecho para estos tres.

**Verificado**: 88/88 Pest de `tests/Feature/Backoffice/` en verde, Pint limpio (773 ficheros), Larastan sin errores. Revisión independiente completa (`db-reviewer`/`security-reviewer`/`doc-reviewer`) sobre los tres arreglos originales; los dos adicionales (#209, #210) no pasaron una segunda ronda completa de revisión —se aplicó el mismo patrón ya validado por los propios revisores para el caso análogo—, dicho explícitamente.

---

## 2026-09-14 · `chore/codex-plugin-integracion`

Origen: instalar `openai/codex-plugin-cc` (plugin oficial de OpenAI, Apache-2.0) como segunda opinión de revisión contra la cuota de OpenAI, no la del plan Pro. `ADR-049` (nuevo, ACEPTADA) decide el mecanismo completo.

### Nuevo: `ADR-049` y skill `revision-con-codex`
Solo lectura (`/codex:review`, `/codex:adversarial-review`, `/codex:status`, `/codex:result`, `/codex:cancel`), sin autoridad de bloqueo, sin puerta de revisión automática, prueba acotada y reversible con criterio de éxito/fracaso medido de antemano (`ADR-049 §8`). `RNF-MANT-007` para una herramienta de desarrollo que no es librería queda zanjado: la interfaz propia es el protocolo documentado en la skill, no código.

### Corregido: dos afirmaciones de seguridad falsas, detectadas por el propio Codex
Un `/codex:adversarial-review` (disparado sin querer por un `--help` exploratorio, que resultó ser el propio hallazgo) encontró que `ADR-049 §5.1` y la skill afirmaban una barrera técnica inexistente: el *sandbox* de solo lectura **no impide que `/codex:rescue` escriba** si se invoca — `codex-companion.mjs` fija el modo de *sandbox* por invocación (`--write` → `workspace-write`), y el agente `codex-rescue` añade `--write` por defecto. Corregido en el ADR y en la skill: la única protección real es no invocar `rescue`/`transfer`, sin red técnica. Segundo hallazgo: `--help` no corta la ejecución en los comandos que pasan por `codex-companion.mjs` — dispara una revisión real. Norma nueva: nunca sintaxis exploratoria.

### Corregido: bug conocido de `openai/codex` que dejaba la protección en el papel
El `.codex/config.toml` de proyecto no se aplicaba (issue [#30001](https://github.com/openai/codex/issues/30001) de `openai/codex`, verificado con `codex doctor` y una comprobación de comportamiento real). Corregido con una réplica en `~/.codex/config.toml` (nivel de usuario), verificada.

### Corregido: dos `.claude/worktrees/agent-*` abandonados
Con copias completas del árbol, incluidos los tres `.env` reales y las claves de prueba SAML — triplicaban el material sensible en disco justo cuando se instalaba una herramienta cuyo *sandbox* no puede restringir lectura. Limpiados con permiso explícito del usuario, sin trabajo único (verificado con `diff -rq`, mismo procedimiento que el precedente de `1.6`).

### Hallado: 3 bugs reales de condición de carrera en `1.6b` (issues #205-#207)
Calibrado de `ADR-049 §8.1`: `codex review` sobre el diff ya cerrado de PR #204, sin darle la lista de incidencias conocidas. No encontró ninguno de los 4 hallazgos ya documentados (falla el umbral de cobertura), pero encontró y se verificaron contra el código real tres condiciones de carrera que ningún revisor humano había detectado: doble resolución concurrente de una `dual_authorization` sin bloqueo de fila (#205), `CloneTenant` no idempotente ante fallo parcial —bloquea `bo:retry-provisioning`— (#206), y transición de tenant sin `lockForUpdate()` (#207). Cumple el umbral de aportación diferencial de `ADR-049 §8.2` pese a fallar el de cobertura; evaluación combinada pendiente de los dos pasos de prueba siguientes. Issues abiertos, sin corregir en esta sesión (fuera de su objetivo).

---

## 2026-09-11/14 · Cierre de 1.6b (`REQ-BO-001`, ciclo de vida de tenants)

Segundo de cinco sub-pasos (`1.6c`/`1.6d`/`1.6e` pendientes). `REQ-BO-001` completo sobre el chasis de `1.6`: alta en dos fases, suspensión/reactivación, baja con gracia de 90 días, eliminación con doble autorización, clonación. Cierra el issue [#7](https://github.com/pirexia/plataforma-educativa/issues/7) (invalidación de caché de resolución de tenant al cambiar `status`).

### Nuevo: `ADR-048` — contrato síncrono `TenantProvisioner` en `REQ-CORE`
Decisión de `architect` sobre el código real (2026-09-11), ratificada por el usuario (2026-09-14): `REQ-CORE` declara en su `Domain` el contrato `TenantProvisioner` (`provision()` para el alta, `provisionFromTemplate()` para la clonación), dos objetos de valor (`TenantInitialSettings`, `TenantAdministrator`) y el enumerado `TenantProvisioningOutcome`, implementado por `ProvisionTenantDefaults` (que no se mueve ni se renombra). Descarta el evento de dominio porque el llamador necesita resultado y propagación de fallo. De paso corrige una violación de `INV-007` que la propia especificación de clonación no había nombrado (copiaba `tenant_settings`/`roles`/`permission_role` directamente desde `REQ-BO`).

### Esquema
Migración aditiva pura sobre `tenants` (`suspension_message`, `suspended_at`, `grace_period_ends_at`, `grace_period_expired_at`), ampliación del vocabulario de `admin_action_logs`, corrección de un `CHECK` de la migración de `1.6` (`dual_authorizations_approved_coherence_check` impedía conservar `approved_by` al pasar a `ejecutada`/`fallida`) e índice parcial nuevo en `tenants` para el filtro de período de gracia.

### Revisión independiente (una pasada) y correcciones — 2026-09-14
`db-reviewer`/`security-reviewer`/`doc-reviewer` sobre el diff completo contra `develop`. Un hallazgo **Alta**, coincidente en dos revisores: `POST /dual-authorizations/{id}/approval` y `/rejection` —el momento exacto en que se ejecuta la eliminación de un tenant— no exigían reautenticación pese a que `api.md §4` lo exige explícitamente; corregido añadiendo `require-platform-reauthentication` a ambas rutas, con test negativo nuevo (no existía cobertura, `INV-015`). Hallazgos Media corregidos: índice parcial ausente en `tenants` (issue [#200](https://github.com/pirexia/plataforma-educativa/issues/200)); `ADR-048`/`docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md`/`funcional.md §15.2` sin reflejar la ratificación del usuario; `docs/modulos/REQ-CORE/funcional.md` sin documentar la sexta interfaz pública (`TenantProvisioner`) ni las cinco opciones nuevas de `tenant:provision-defaults` —deuda que el propio `ADR-048 §11` ya declaraba—; código de estado equivocado en OpenAPI (`bo.tenant.name_mismatch` documentado como `409`, responde `422`); `README.md`/`PLAN-IMPLEMENTACION.md` desactualizados. Documentados sin corregir (Baja, `CLAUDE.md §5`): issue [#201](https://github.com/pirexia/plataforma-educativa/issues/201) (convención `NOT VALID`+`VALIDATE CONSTRAINT` para futuras migraciones de `CHECK`), [#202](https://github.com/pirexia/plataforma-educativa/issues/202) (un tenant eliminado puede cambiar de nombre/slug), [#203](https://github.com/pirexia/plataforma-educativa/issues/203) (posible hueco de contexto de tenant en `PurgeUnlockTokens`, ajeno a esta rama).

### Bugs reales encontrados y corregidos durante la implementación (issue [#196](https://github.com/pirexia/plataforma-educativa/issues/196))
Al ejecutar la suite completa por primera vez (cortada por límite de cuota antes de verificarse ni una sola vez): `TenantLifecycleService::create()`/`clone()` despachaban su job de fase 2 dentro de `runAsPlatform()` — con cola síncrona (tests) el job heredaba `platformMode=true` de `TenantContext` (singleton de proceso) y sus modelos resolvían a la conexión de plataforma en vez de la de tenant; sin impacto en producción (cola real `database`, *worker* en proceso separado), corregido igualmente moviendo el despacho fuera del bloque. `CloneTenant::cloneModuleSubscriptions()` sin `AuditActor::actingAs('console', ...)` — mismo patrón corregido en otros tres sitios (`ProvisionTenantDefaults`, `RevokeTenantSessions`, `IssueUserInvitation`) pero que se había quedado sin aplicar aquí, violando una FK compuesta. Tres bugs de test enmascarados en cascada por los anteriores: `module_code` inventado (`'comedor'`, no registrado en el catálogo), `early_adopter_since` usado antes de su migración de `1.6e`, comparación de historial sin `orderBy()` y *string* contra *enum*.

**Verificado**: 632/634 Pest en verde (los 2 restantes son `PlatformSchemaGrantsTest`, agotamiento de conexiones ajeno a esta rama — issue [#199](https://github.com/pirexia/plataforma-educativa/issues/199)), Pint limpio (773 ficheros), Larastan sin errores.

---

## 2026-09-08/10 · Cierre de 1.6 (`REQ-BO`, chasis de identidad, autorización y auditoría de plataforma)

Primer sub-paso de cinco (`1.6`/`1.6b`/`1.6c`/`1.6d`/`1.6e`, decisión del usuario del 2026-09-08). Este cierre es solo `1.6`: `REQ-BO-007` completo — identidad de plataforma, MFA propio, lista blanca de IP, sesión corta con reautenticación, auditoría de plataforma — más el trabajo de infraestructura que `ADR-046` exige para separar la superficie del backoffice del producto.

### Nuevo: segundo sujeto de autenticación, `App\Modules\Backoffice`
`platform_admins` (identidad de plataforma, sin `tenant_id`, `RN-BO-01`) y sus cuatro roles internos fijos (`soporte`, `operaciones`, `comercial`, `superadministrador`, declarados en código — `permisos.md §2`); MFA propio de solo TOTP, sin gracia ni exención (`platform_admin_mfa_factors`/`_recovery_codes`/`_challenges`); `platform_ip_allowlist` con tipo `cidr` nativo verificado por el motor; sesión de plataforma sobre `platform_sessions` (driver `database`, `REVOKE ALL … FROM plataforma_app`, `ADR-046 §5`) y `platform_admin_sessions` (dato de negocio, `session_id` sin FK a propósito — `ADR-047 §5.1`); `dual_authorizations` (mecanismo genérico de doble autorización, con su `CHECK` de aprobador distinto en el motor, `RN-BO-19` — sin *endpoint* propio todavía: la primera acción real llega en `1.6b`); `admin_action_logs` (auditoría de plataforma, categoría nueva "plataforma con visibilidad por tenant afectado" de `ADR-047`, `affected_tenant_id`, política `tenant_visibility`, `GRANT SELECT` de seis columnas enumeradas); `tenant_lifecycle_events` (tabla, pieza de esquema para `1.6b`).

Guard `platform` y provider `platform_admins` (`config/auth.php`), grupo de rutas `/api/platform/v1` hermano de `/api/v1` con pila de *middleware* propia y completa (`RequirePlatformHost`, `EnforcePlatformIpAllowlist`, `ConfigurePlatformSession`, `RequirePlatformSessionIdleTimeout`, `ResolvePlatformLocale`, `RequirePlatformMfa`, `RequirePlatformCapability` — ninguno de los tres de tenant). `GET /api/v1/platform-actions` (en `REQ-CORE`, no en `REQ-BO` — `INV-007`) y `GET /admin-action-logs`/`GET /tenants/{id}/admin-action-logs` (en el backoffice), con dos índices y dos codificadores de cursor distintos porque corren con privilegios distintos (`plataforma_app` sin `id` concedido, frente a `plataforma_platform` con `BYPASSRLS`).

### Nuevo: `App\Support\Tenancy` — `runAsPlatform(PlatformAccessPurpose, Closure)`
Cambio de firma de infraestructura compartida (`ADR-046 §6`), no código de `REQ-BO`: propósito declarado sin valor por defecto (`Mantenimiento`, `BackofficeLectura`, `BackofficeEscritura`), ausencia de tenant activo obligatoria con cualquier propósito, y comprobación delegada en `PlatformAccessCheck` (denegado por defecto hasta que `BackofficeServiceProvider` registra la implementación real). Un bloque `BackofficeEscritura` que no deja ninguna entrada en `admin_action_logs` lanza al cerrarse. `AuditRecorder` gana la rama de propósito: lanza con `Mantenimiento`, retorna en silencio con los dos de backoffice. Test de arquitectura ampliado con la aserción de que ningún propósito se calcula en tiempo de ejecución.

### Infraestructura: separación de superficie en `infra/quadlet` (`ADR-046 §4`)
Las reglas de Traefik pasan de `PathPrefix` a `Host(...) && PathPrefix(...)` en `web.container` y `api@.container`; router nuevo `plataforma-api-platform` bajo el host del backoffice, con su propio *middleware* `ipallowlist` — segunda capa de lista blanca, además de la de la aplicación. `install.sh` sustituye `TENANCY_BASE_DOMAIN`, `BACKOFFICE_HOST` y `BACKOFFICE_ALLOWED_IPS` con el mismo mecanismo de sustitución que `__TAG__`. El router de la SPA del backoffice queda para el paso de interfaz, posterior a `1.7`/`1.9` — no hay SPA que servir todavía.

### Esquema
Once migraciones aditivas puras, todas tablas nuevas (sin ciclo *contract*): siete tablas de plataforma pura del chasis; `platform_sessions`/`platform_admin_sessions`; `admin_action_logs`; `tenant_lifecycle_events`. Las once declaradas en `config('tenancy.shared_tables.platform')`. `TenantMigration` gana `platformTable()`/`revokeSequenceAndTable()` (recomendación de `ADR-047 §4.5`, tomada): centraliza el `REVOKE` de tabla y de secuencia que trece tablas escribiendo a mano habría arriesgado olvidar en una.

**Desviación deliberada de `datos.md §2.3`, declarada para revisión**: `platform_admin_mfa_factors` añade `last_used_step` (no listada en la tabla compacta del documento) porque el mecanismo reutilizado (`MfaVerifier`/`ADR-041`) la exige para el anti-repetición de `RN-AUTH-58`; sin ella, un código TOTP capturado sería válido varias veces dentro de su ventana, sobre la cuenta más peligrosa del producto.

### Revisión independiente (dos pasadas) y correcciones — 2026-09-09/10
**Primera pasada** (`db-reviewer`/`security-reviewer`/`doc-reviewer` sobre la implementación inicial): tres hallazgos Alta, corregidos antes de mezclar — (1) issue [#173](https://github.com/pirexia/plataforma-educativa/issues/173): no existía ningún mecanismo de alta de contraseña para `platform_admins` (`bo:create-admin` generaba una contraseña descartada); se añade `platform_admin_invitations` (token de un solo uso, solo su hash persistido), `IssuePlatformAdminInvitation`, `PlatformAdminInvitationRedemptionService` y el *endpoint* anónimo `POST /admin-invitation-redemptions` — no abre sesión, el administrador entra después por `POST /auth/session`; (2) issue [#174](https://github.com/pirexia/plataforma-educativa/issues/174): `RequirePlatformMfa` usaba una lista blanca cerrada de nombres de ruta, contradiciendo `OPEN-BO-13` — pasa a excepción declarada por parámetro (`require-platform-mfa:exento`) en cada ruta, mismo patrón que `RequirePlatformCapability`; (3) issue [#175](https://github.com/pirexia/plataforma-educativa/issues/175): 18 rutas/22 operaciones de `/api/platform/v1/*` sin documentar en OpenAPI (`apps/api/openapi/paths/platform.yaml` nuevo). Dos hallazgos Media corregidos de paso (issues [#176](https://github.com/pirexia/plataforma-educativa/issues/176)/[#177](https://github.com/pirexia/plataforma-educativa/issues/177): `datos.md` documentaba `platform_admin_id` cuando la migración usa correctamente `user_id`; cabeceras de versión de documentos raíz desincronizadas). Dos hallazgos Baja solo documentados (issues [#178](https://github.com/pirexia/plataforma-educativa/issues/178)/[#179](https://github.com/pirexia/plataforma-educativa/issues/179)).

**Segunda pasada**, centrada en la corrección de los tres Alta: un cuarto hallazgo Alta — issue [#180](https://github.com/pirexia/plataforma-educativa/issues/180): el *endpoint* anónimo de canje no tenía ningún límite de tasa, a diferencia del resto de *endpoints* anónimos de la aplicación; se añade límite por IP (`RateLimiter` inline, mismo criterio que `PlatformAuthenticationService::attempt()` — no se reutiliza `Auth\Application\RateLimitGuard` porque su clave exige tenant, y el canje corre sin él). Hallazgos Media: issue [#181](https://github.com/pirexia/plataforma-educativa/issues/181): `PlatformAdminInvitationRedemptionService` leía `config('auth-local.password_min_length')` directamente, incumpliendo `INV-007` — la interfaz `PasswordPolicy` gana `minLength()`; issue [#183](https://github.com/pirexia/plataforma-educativa/issues/183): faltaba `DELETE /api/platform/v1/auth/session` en OpenAPI (23 operaciones reales, no 22); issues [#184](https://github.com/pirexia/plataforma-educativa/issues/184)/[#185](https://github.com/pirexia/plataforma-educativa/issues/185): `SYSADMIN.md`/`SECURITY.md` y esta misma entrada seguían describiendo el chasis como si #173 no se hubiera corregido. Hallazgos Baja/no bloqueantes solo documentados: issue [#182](https://github.com/pirexia/plataforma-educativa/issues/182) (condición de carrera en el canje de un solo uso sin `lockForUpdate()`, patrón preexistente compartido con `Auth`/`Core`, no una regresión de este cierre) e issue [#186](https://github.com/pirexia/plataforma-educativa/issues/186) (ampliar el `CHECK` de `admin_action_logs` sin `NOT VALID` bloqueará en producción cuando la tabla tenga volumen — sin impacto en la migración ya aplicada, guía para la próxima ampliación).

607/607 Pest en verde, Larastan/Pint limpios sobre el estado final completo, tras aplicar las dos pasadas.

### Documentación
`infra/quadlet/plataforma.env.example` (tres variables nuevas), `phpunit.xml` (`BACKOFFICE_HOST` de pruebas). `docs/modulos/REQ-BO/*.md` actualizados con los hallazgos reales de implementación (mecanismo de invitación, orden de *middleware* de `SortedMiddleware`) tras el cierre.

---

## 2026-09-04/07 · Cierre de 1.5 (`REQ-PERM`, núcleo de autorización granular)

### Nuevo: motor de resolución multi-rol completo, sucesor del resolutor provisional de 1.1-1.4c
`App\Support\Authorization` (framework, no módulo — `ADR-044 §4.10`): `Scope` (enum PHP de los seis ámbitos cerrados), `ScopeResolverRegistry` + contrato `ScopeResolver` (un módulo propietario registra el resolutor de su entidad; el núcleo nunca sabe qué es un grupo), `PermissionDecision`/`PermissionSource` (procedencia y motivo de inercia), `ScopedQuery` (API sancionada única de acotación por ámbito) y `PermissionResolver` reescrito: algoritmo exacto de `RPERM-007` — deny ciego al ámbito veta el código entero, `allow` pasa cuatro filtros de inercia (catálogo retirado, módulo desactivado, categoría especial sin `special_data_access`, ámbito sin resolutor), unión de ámbitos supervivientes, `todos` absorbe, conjunto vacío deniega (`RPERM-011`). Memoizado por petición (`scoped()`), sin caché compartida (`ADR-044 §4.7`).

Único resolutor real probado de punta a punta (`ADR-044 §8`): `propios` sobre `auditoria` — un rol con ese ámbito ve solo sus propias entradas en `GET /audit-logs`, con detalle implícito por `auditable_id` (`404`, nunca lista vacía con `200`) y exportación acotada dentro del propio trabajo en cola (`GenerateAuditLogExport`, re-resuelve el ámbito con su propio contexto de tenant).

### Nuevo: CRUD completo de roles personalizados y concesiones, sobre `App\Modules\Core`
`POST /roles` (alta y clonación, `RPERM-005`/`006`), `PATCH /roles/{id}` ampliado (`name`, `special_data_access` con permiso propio `rol_datos_especiales.actualizar` + posesión del atributo), `DELETE /roles/{id}` (`409` si es `is_system` o tiene asignaciones vivas), `PUT /roles/{id}/permissions` (reemplazo completo, orden de validación fijo: forma antes que autorización, existencia del rol lo último). `RPERM-013` pasa a comparar pares (código, ámbito) con `todos` absorbiendo, en los cuatro puntos donde se concede algo (`POST /roles`, `PUT /roles/{id}/permissions`, `PUT /users/{id}/roles`, `POST /users` con `role_ids`).

Dos endpoints de permisos efectivos compartiendo un solo cálculo (`RPERM-009`): `GET /users/{id}/effective-permissions` (administración, permiso nuevo `permiso_efectivo.leer`, solo `administrador_centro`) y `GET /me/effective-permissions` (autoservicio, por identidad, sin permiso — decisión del usuario, 2026-09-04).

### Corregido: `PermissionRole` y `role_user` no dejaban rastro en `audit_logs` (issue [#165](https://github.com/pirexia/plataforma-educativa/issues/165), Alta)
`PermissionRole` pasa a `Auditable` (`Full`). El cambio de roles de un usuario (`PUT /users/{id}/roles`) audita `updated` sobre `user` con `changes.roles.{from,to}` mediante registro explícito (`sync()` no dispara eventos de modelo) — `User::$auditRecordedAttributes` gana `roles` para que no quede redactado como `identifier`.

### Corregido: hallazgo confirmado en `REQ-CORE/api.md §5` (issue [#165](https://github.com/pirexia/plataforma-educativa/issues/165))
`PUT /users/{id}/roles` documentaba desde 1.1 que retirar un rol exige también `asignacion_rol.eliminar`; la ruta solo declaraba `asignacion_rol.crear` y la comprobación no estaba implementada. Corregido en `ReplaceUserRoles`.

### Corregido: test de arquitectura para `TenantContext::runAsPlatform()` (issue [#6](https://github.com/pirexia/plataforma-educativa/issues/6), punto 1)
Mismo mecanismo que el ya existente para `withoutGlobalScope`: falla si `runAsPlatform()` aparece en código real de `apps/api/app/` fuera de tres excepciones verificadas una a una (`TenantContext.php`, `RunsPerTenant.php`, `PurgeExpiredIdempotencyKeys.php`). Los puntos 2 y 3 del issue quedan re-etiquetados a 1.6 (dependen de `platform_admins`/`admin_action_logs`, inexistentes hasta entonces).

### Esquema
Dos migraciones aditivas con tratamiento distinto según el riesgo (`ADR-044 §8`, `OPEN-PERM-06`): `permission_role.scope` a `NOT NULL` + `CHECK` de vocabulario, siete sentencias escalonadas sin bloqueo apreciable (tabla de tenant, RLS, escritura concurrente); `permissions.applicable_scopes` (`jsonb` anulable), `ADD COLUMN` simple (tabla de referencia de ~35 filas, un único escritor).

### Operación
Comando nuevo `perm:grant-role-administration` — el paso de despliegue que más fácil se olvida (mismo patrón que `auth:grant-lockout-permissions` de 1.2): concede a `administrador_centro`, en cada tenant existente, los cuatro permisos que `tenant:provision-defaults` ya siembra en los nuevos.

### Documentación desfasada por este cierre, corregida
`docs/modulos/REQ-CORE/permisos.md` (catálogo, matriz, siembra, la regla «todo es `todos`» reemplazada y no borrada), `docs/modulos/REQ-CORE/datos.md` (`PermissionRole` en el listado de modelos `Full`, `roles` en la lista de inclusión de auditoría de `User`), `docs/modulos/REQ-AUTH/permisos.md` (§5.6, §B.1, §C.7.6 marcadas como cerradas por 1.5), `SYSADMIN.md` (los cuatro pasos de despliegue), `SECURITY.md` (el modelo de autorización deja de ser «booleano por endpoint»).

---

## 2026-09-04 · `chore/alcance-declarado-subagentes`

Origen: se propuso configurar `.claudeignore` para aislar el contexto de agentes de backend y de frontend. Se descartó tras verificarlo empíricamente — `.claudeignore` no es una funcionalidad de Claude Code (solo una *feature request* abierta), y un fichero de prueba en la raíz no bloqueó ninguna lectura. La revisión del alcance realmente declarado de los nueve subagentes destapó lo que sigue.

### Corregido: gobernanza de subagentes
- Ninguno de los nueve declaraba `tools` ni `disallowedTools`, de modo que los nueve heredaban acceso completo. `explorer` decía "no modificas nada" en prosa mientras tenía `Write`, `Edit` y `Bash`; los tres revisores podían editar el código que debían auditar. Es la causa mecánica del issue [#150](https://github.com/pirexia/plataforma-educativa/issues/150) (`git reset`/revert no autorizado sobre trabajo ajeno, dos veces en 1.4c). Ahora: `explorer` solo `Read, Grep, Glob`; los tres revisores sin `Write`/`Edit` (conservan `Bash`: una revisión que no ejecuta nada es una revisión de memoria); `spec-writer` sin `Bash`; `implementer` y `test-writer` con `isolation: worktree`.
- Ninguno declaraba `skills`, así que las diez del proyecto solo se cargaban si al agente se le ocurría invocarlas. Precargadas donde corresponde.
- Ninguno declaraba ámbito de rutas ni recogía las reglas de `CLAUDE.md` §3 sobre relanzamiento tras corte de cuota. Añadidos a los nueve, junto con la prohibición de actuar sobre trabajo ajeno al encargo y de git destructivo.
- **`db-reviewer` apuntaba a `database/migrations`, ruta que no existe.** Son dos: `apps/api/database/migrations` y `apps/api/app/Modules/*/Database/migrations`, donde está el grueso. Añadidas comprobaciones de RLS, `public_id` ULID y convenciones de `ADR-029` que sus puntos 7 y 8 contradecían.
- `implementer` no citaba `INV-003` (auditoría de operaciones), distinto de los campos de auditoría de `INV-005`.
- `test-writer` exigía 80%/95% de cobertura que nadie mide: `ci-api.yml` corre con `coverage: none` en sus tres *jobs* y `vitest.config.ts` no la configura. Umbral retirado.
- `janitor.md` tenía el frontmatter con **YAML inválido desde su creación** (dos puntos sin comillas en `description`). Detectado al validar los nueve con un parser.

### Corregido: `_PLANTILLA` contra los ADR vigentes (issue [#162](https://github.com/pirexia/plataforma-educativa/issues/162), Media)
`docs/modulos/_PLANTILLA/` es del 2026-08-13 y no se había tocado desde entonces; `ADR-029` y `ADR-038` son posteriores. Su `datos.md` autorizaba *"importes en enteros de céntimos **o decimal exacto**"* y *"fechas en UTC"*, cuando `ADR-029` exige céntimos enteros y `TIMESTAMPTZ` — la misma redacción laxa que arrastraba `db-reviewer`, señal de que uno se copió del otro y el ADR posterior dejó obsoletos a los dos. Reescritas ambas plantillas; `doc-reviewer` gana una comprobación 11 para que las plantillas se revisen como el resto de la documentación.

### Corregido: causa raíz de un incidente de 1.2b
`worktree.baseRef` no estaba configurado y su valor por defecto (`"fresh"`) ramifica desde la rama por defecto **del remoto**, no desde el trabajo en curso. Es exactamente lo que ocurrió en 1.2b, cuando dos de tres agentes lanzados con aislamiento se crearon desde un commit de meses atrás y corrieron más de una hora así. Fijado a `"head"`. Añadido `.worktreeinclude` con los tres `.env`, sin los cuales un subagente aislado no puede arrancar la API ni ejecutar la suite.

### Anotado, no ejecutado
`1.7b` en `PLAN-IMPLEMENTACION.md` (issue [#163](https://github.com/pirexia/plataforma-educativa/issues/163), Baja): estandarización de módulos por tests de arquitectura con Pest `arch()` + generador `make:module`, en lugar de una plantilla de código maximalista. Deliberadamente posterior a 1.5 y 1.7, que definen la matriz de permisos y la forma del módulo de frontend.

Sin cambios en código de aplicación.

---

## 2026-09-02/04 · Cierre de 1.4c (`REQ-AUTH-004`, parte 2/2: SSO institucional SAML 2.0)

### Nuevo: SAML 2.0 como segundo protocolo del catálogo `identity_providers`
`architect` reevaluó en vivo, al abrir el paso, la comparación de bibliotecas SAML PHP que `ADR-043 §7.3` había dejado sin recomendación firme: dos de sus cuatro observaciones resultaron equivocadas (`litesaml/lightsaml` tuvo un salto de autenticación real por *XML Signature Wrapping* en 5.0.0 sin aviso publicado en Packagist ni GHSA; `simplesamlphp/saml2` v6 abandonó `xmlseclibs` por una biblioteca propia con escrutinio externo casi nulo). Recomendación resultante y decisión del usuario: **`SAML-Toolkits/php-saml` 4.x**, envuelta tras interfaz propia (`RNF-MANT-007`), nunca `OneLogin\Saml2\Auth` directamente.

Ocho decisiones más del usuario (2026-09-02, `ADR-043 §10.9`, todas siguiendo la recomendación): catálogo con discriminador `protocol` + tabla hija `saml_identity_provider_settings` (1:1, sin mover las columnas OIDC de 1.4b); excepción de CSRF acotada a un grupo de rutas propio solo para el ACS, nunca una lista global; **sin SSO iniciado por el IdP** (precondición de seguridad de esa misma excepción: sin petición previa que correlacionar, sería *login CSRF* sin mitigación); objeto de valor propio para la identidad SAML (no reutiliza `ExternalIdentity`, que depende de `email_verified`, inexistente en SAML); clave de firma del SP única de plataforma, por fichero montado y variable de entorno, nunca en base de datos; MFA propio nunca exento aunque el IdP declare su propio segundo factor; sin intermediario externo (Keycloak/Authentik). Siete preguntas más de `spec-writer` al detallar la especificación (`OPEN-AUTH-42`-`48`), todas resueltas por el usuario siguiendo la recomendación.

Correlación de la petición SAML en servidor (`saml_auth_requests`, consumo atómico de un solo uso), gestión y rotación de certificados de firma del IdP con retirada manual, obtención de metadatos por URL (reutilizando las cinco guardas SSRF de 1.4b) o XML pegado. Aprovisionamiento solo por emparejamiento, igual que OIDC — ya impuesto por el `CHECK` de `identity_providers.provisioning_mode` desde 1.4b, no una decisión nueva de este paso.

### Corregido
- **Media** (revisión independiente `db-reviewer`): `identity_provider_certificates_tenant_provider_fingerprint_unique` medía 65 caracteres — PostgreSQL lo habría truncado en silencio al límite de 63. Renombrado a `...tenant_provider_fp_unique`.
- **Media** (revisión independiente `db-reviewer`): el índice de purga de `saml_auth_requests` solo cubría la mitad de la condición real de la consulta (filas caducadas sin consumir); la rama de filas ya consumidas —es decir, todo login SSO SAML exitoso— se quedaba sin índice de apoyo hasta purgarse, mismo patrón que motivó los issues #118/#119 de `1.3b`. Añadido el índice que faltaba.
- **Alta** (revisión independiente `security-reviewer` y `doc-reviewer`, coincidente): el ACS —la única ruta sin CSRF de la aplicación— no tenía ningún test ejecutándolo de verdad, pese a que el código citaba varios criterios de aceptación como si estuvieran verificados. Issue [#152](https://github.com/pirexia/plataforma-educativa/issues/152).
- **Alta** (revisión independiente `doc-reviewer`): `SECURITY.md` remitía a una `§2.1` inexistente para la excepción de CSRF del ACS. Añadida.
- **Alta** (revisión independiente `doc-reviewer`): `apps/api/openapi.yaml` no registraba los cinco endpoints nuevos del paso (los esquemas existían en `openapi/paths/sso.yaml` pero no estaban enlazados). Corregido.
- **Media** (revisión independiente `doc-reviewer`): `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` seguía describiendo `REQ-AUTH-004` con aprovisionamiento por creación automática ("*Just-in-Time provisioning*"), contradiciendo la decisión de solo-emparejamiento tomada en `1.4b`.
- **Alta** (escribiendo los tests que pedía el hallazgo anterior, issue [#155](https://github.com/pirexia/plataforma-educativa/issues/155)): el IdP SAML simulado (`FakeSamlIdentityProviderController`) nunca firmaba el `<samlp:Response>`, solo la `Assertion` interna — ningún login SAML simulado podía completarse con éxito. Causa raíz añadida al investigar: el material de firma se cacheaba con `Cache::rememberForever()` bajo `CACHE_STORE=redis` forzado solo en `phpunit.xml`, pero el flujo cruza el proceso de Pest y el `artisan serve` persistente del contenedor, cada uno con su propia clave — mismo patrón de hueco de entorno que ya costó tres capas de fallo en CI durante `1.4b`. Corregido firmando también el `Response` y pasando el material de firma a un fichero compartido.
- **Alta** ([#156](https://github.com/pirexia/plataforma-educativa/issues/156)): `PATCH /identity-providers/{id}` nunca validaba ni aplicaba ningún campo exclusivo de SAML (`sign_authn_requests` incluido) — `UpdateIdentityProviderRequest::targetProtocol()` comparaba `is_string()` contra un valor que Eloquent ya devolvía convertido al enum `Protocol`, siempre falso. Corregido.
- **Media** ([#157](https://github.com/pirexia/plataforma-educativa/issues/157)): `datos.md §G.5` afirmaba que la huella del certificado del IdP sí se registraba en `audit_logs`, citando en la misma frase dos secciones de `ADR-043` que dicen justo lo contrario. Era `datos.md` el equivocado, no `funcional.md`/`RN-AUTH-127`. Corregidos el modelo (`fingerprint_sha256` a `$auditSecretAttributes`) y el texto de `datos.md`.
- **Media** (hallazgo de test, sin issue propio — infraestructura, no producción): `CA-AUTH-354` (vínculo de MFA pendiente) fallaba por `Illuminate\Session\DatabaseSessionHandler::$exists`, una bandera de instancia reutilizada entre peticiones de sesiones distintas dentro del mismo test, que convertía en silencio el `INSERT` de la sesión del ACS en un `UPDATE` de cero filas. Corregido con `resetSessionState()` en el *helper* de test, sin tocar producción.
- **Media** (segunda pasada `doc-reviewer`): cuatro de los cinco documentos de la Parte G (`datos.md`, `permisos.md`, `operacion.md`, `api.md`) seguían con la cabecera "especificada y pendiente de aprobación" desde el commit inicial de la especificación, pese a que `funcional.md` ya decía `APROBADA`. Alineadas las cuatro.
- **Media** (segunda pasada `doc-reviewer`): la nota de `memory.md` § "Trabajo en curso" afirmaba que los issues #152/#155/#156/#157 seguían sin cerrar cuando ya lo estaban. Corregida.
- **CI, tres hallazgos que ninguna ejecución local repitió** (mismo patrón que "pasa en local no es pasa en CI" de `1.4b`): `Análisis estático (Larastan)` con 131 errores porque `_ide_helper_models.php` se había regenerado sin `-M`/`--write-mixin` en algún commit anterior del paso, huérfanos las clases `IdeHelperX` que docenas de modelos ajenos al módulo referencian por `@mixin` — regenerado correctamente, 4 errores reales que quedaron (comprobaciones redundantes por tipos de PHPDoc, un `match` no exhaustivo sobre `email_claim`, ahora nullable desde este mismo paso) corregidos uno a uno. `Lint (Pint)` con 3 ficheros de test de `test-writer` que nunca se habían pasado por Pint completo. `Trivy` con las 5 CVE de `fast-uri`/`qs` (issue [#159](https://github.com/pirexia/plataforma-educativa/issues/159), transitivas de `shadcn-vue`) bloqueando el *check* obligatorio — resuelto de verdad (no solo documentado como Baja) moviendo `shadcn-vue` a `devDependencies`, que Trivy excluye por defecto.

### Diferido a propósito (issues abiertos)
[#153](https://github.com/pirexia/plataforma-educativa/issues/153) (Baja): nombre de FK de `1.4b` (`identity_provider_secrets`) también truncado a 63 bytes por PostgreSQL, hallazgo colateral de la revisión de `1.4c`, sin código de aplicación que lo referencie hoy · [#154](https://github.com/pirexia/plataforma-educativa/issues/154) (Baja): aviso de expiración de certificados SAML en el manual de administrador más vago que el resto del propio documento · [#158](https://github.com/pirexia/plataforma-educativa/issues/158) (Media, segunda pasada `security-reviewer`): la guarda anti-SSRF de `SsrfSafeFetcher` sí se repite en cada salto de redirección (verificado contra el código real, sin vulnerabilidad), pero `CA-AUTH-320` se queda sin test que lo ejerza, mismo hueco de cobertura ya existente desde `1.4b` para su hermano `CA-AUTH-263`.

### Revisión independiente
Dos pasadas de cada uno. **Primera pasada**: `security-reviewer` 1 Alta bloqueante (tests del ACS ausentes, issue #152, coincidente con `doc-reviewer`); `db-reviewer` 2 Media; `doc-reviewer` 3 Alta bloqueantes y 2 Media — la coherencia código↔documentación del propio módulo `REQ-AUTH` no tuvo hallazgos, todo lo bloqueante fue vigencia de documentos raíz y OpenAPI. Al escribir los tests que cerraban el hallazgo de #152, `test-writer` encontró y dejó documentados tres bugs reales más (#155, #156, #157, detalle arriba), corregidos por la sesión orquestadora. **Segunda pasada**, sobre el código ya corregido: `db-reviewer` sin hallazgos nuevos; `doc-reviewer` 2 Media (cabeceras y `memory.md`, detalle arriba); `security-reviewer` sin hallazgos Crítico/Alta, 1 Media no bloqueante (#158).

Backend: **506 tests Pest en verde** (`php -d memory_limit=512M ./vendor/bin/pest`, issue #106), incluidos los 56 que referencian `CA-AUTH-311` a `366` contra el ACS real. Frontend: dos pantallas ampliadas (`/administracion/sso`, `/administracion/sso/{public_id}`), ninguna nueva — **118/118 tests Vitest en verde**, `pint`/Larastan/`eslint`/`lint:i18n`/`vue-tsc` limpios, 14/14 *checks* de CI en verde. Mezclado a `develop` vía PR [#160](https://github.com/pirexia/plataforma-educativa/pull/160). Detalle completo en `docs/historial/1.4c-sso-institucional-saml.md`.

---

## 2026-09-01/02 · Cierre de 1.4b (`REQ-AUTH-004`, parte 1/2: SSO institucional OIDC y aprovisionamiento por emparejamiento)

### Nuevo: catálogo de proveedores OIDC por tenant, login institucional, aprovisionamiento por emparejamiento
`ADR-043` divide `REQ-AUTH-004` en dos pasos tras la evaluación previa de `architect`: SAML rompe a la vez el mecanismo de sesión del *callback* (`SameSite=Lax` no acompaña un `POST` entre sitios), el envoltorio de la dependencia (`ExternalIdentity` está construido sobre `email_verified`, que SAML no tiene), el perfil de riesgo (verificado contra Packagist: patrón recurrente de fallos de validación de firma en las bibliotecas PHP candidatas) y el ciclo de vida del certificado — ninguno de los cuales afecta a OIDC. `1.4b` construye el modelo completo (catálogo, aprovisionamiento, auditoría); `1.4c` (posterior) solo añade el protocolo SAML sobre él.

Catálogo `identity_providers` por tenant, en autoservicio del propio administrador del centro (Azure AD/Entra ID, Google Workspace con verificación del *claim* `hd`, o cualquier emisor conforme a OIDC) — sin ningún paso manual de operador, a diferencia de Google (1.4). Validación del documento de descubrimiento con cinco guardas contra SSRF (esquema, rango de IP privada/reservada, `CURLOPT_RESOLVE` para cerrar el TOCTOU de DNS, límite de redirecciones, *timeout*), revalidadas en cada salto. Credencial de cliente por tenant cifrada en tabla propia (`identity_provider_secrets`) con la clave de aplicación, con ventana de rotación sin corte de servicio y aviso de caducidad a 30 días. `user_identities` re-tecleada por proveedor concreto en vez de por protocolo (`ADR-043 §3.6`): la clave de `1.4` asumía que `provider` identificaba al emisor, falso en cuanto un centro puede tener más de un IdP institucional a la vez.

Tres decisiones del usuario (2026-09-01), las tres siguiendo la recomendación de la especificación: **aprovisionamiento solo por emparejamiento** con una `Person`/`User` ya existente en el censo, nunca crea cuentas nuevas — un directorio institucional contiene también alumnado, y crear automáticamente sin conocer la fecha de nacimiento incumpliría `INV-008` (`ADR-043 §4.1`, `OPEN-AUTH-38`); **credencial cifrada en tabla propia**, no en gestor externo (coherente con `ADR-037 §7`); **configuración del IdP en autoservicio del centro**, no del operador de la plataforma. Consecuencia aceptada y documentada: la tercera línea del requisito ("mapeo automático de atributos... a campos de usuario") queda cubierta solo en su mitad de identidad — el mapeo resuelve quién es la persona, no escribe sobre `people`, porque escribir encima de datos ya puestos por el centro es lo que `RN-AUTH-88` prohíbe desde 1.4.

Mismas comprobaciones que el login local, sin excepciones (`RN-AUTH-111`): bloqueo, estado de cuenta (`pendiente` no entra por SSO, decisión del usuario), `MfaPolicy` completo. 9 endpoints nuevos y 2 modificados, 4 permisos nuevos (`proveedor_identidad.*`, solo `administrador_centro`), 2 tareas programadas (refresco de descubrimiento, aviso de caducidad de credencial). Emisor OIDC simulado (`FakeOidcIssuerController`, dos barreras contra producción) para desarrollo y tests. Especificación aprobada en `docs/modulos/REQ-AUTH/*.md` Parte F.

Backend: 451 tests Pest en verde (`php -d memory_limit=512M ./vendor/bin/pest`, issue #106), incluidos 47 que referencian `CA-AUTH-260` a `310` contra el emisor simulado por HTTP real. Frontend: 5 pantallas (botones en `/entrar`, `/entrar/sso`, catálogo y alta/edición en `/administracion/sso`, bloque ampliado en `/cuenta/seguridad`), 106 tests Vitest en verde, `eslint`/`lint:i18n`/`vue-tsc` limpios. Verificado en navegador real (Playwright MCP) con el emisor simulado.

### Corregido
- **Alta** (revisión independiente `db-reviewer`): la migración de re-tecleado de `user_identities` (`2026_09_01_100500`) creaba los cinco índices y validaba la `FK`/los `CHECK` dentro de la transacción por defecto, bloqueando lecturas y escrituras sobre una tabla viva desde `1.4` durante todo el recorrido. Reescrita con `$withinTransaction = false` y el patrón `CREATE INDEX CONCURRENTLY`/`NOT VALID` + `VALIDATE CONSTRAINT` incondicional, igual que el precedente ya establecido en `2026_08_31_100100_add_purge_indexes_to_mfa_tables.php` (issues #118/#119).
- **Media** (revisión independiente `db-reviewer`): el nombre nuevo de dos índices insertaba un sufijo `_null` en medio del nombre antiguo, rompiendo la subcadena que `GoogleOAuthCallbackService` (código ya desplegado desde 1.4, sin cambios propios de este paso) usa para distinguir el motivo de un rechazo — durante la ventana de un despliegue continuo, una instancia antigua habría mostrado el mensaje equivocado. Corregido moviendo el sufijo al final del nombre, sin tocar código de aplicación salvo un comentario explicativo. El comentario de cabecera de la propia migración, que además contradecía a su propio `up()` sobre cuándo se retiraban los índices antiguos, también corregido.
- **Baja** (revisión independiente `db-reviewer`, defensa en profundidad): ningún `CHECK` impedía `link_method = 'fusion_automatica'` con `identity_provider_id` informado — solo lo evitaba el código de aplicación, contradiciendo la afirmación de `datos.md §F.8` de que nada vive solo en la aplicación. Añadido `user_identities_fusion_no_provider_check`, simétrico al ya existente para `google`.
- **Media** (issue [#147](https://github.com/pirexia/plataforma-educativa/issues/147)): las cinco pantallas nuevas o ampliadas (~1700 líneas) no tenían ningún test Vitest propio — mismo patrón débil ya documentado en 1.2/1.2b/1.3 (issues #116/#120), esta vez con mucho más código sin cubrir, y al menos `CA-AUTH-269` ("la pantalla no pinta ningún botón") solo verificado a nivel de contrato de API, no de pantalla. 60 tests Vitest nuevos, incluida paridad de traducciones en los cuatro idiomas.
- **Media** (issue [#148](https://github.com/pirexia/plataforma-educativa/issues/148), hallazgo al escribir los tests del punto anterior): seis de los trece mensajes del *callback* institucional reutilizaban literalmente las claves de `GoogleCallbackResultView.vue` y mencionaban "Google" explícitamente, aunque el usuario acababa de entrar por el proveedor de su centro. Nuevo juego neutro `auth.ssoCallback.*` en los cuatro idiomas, decisión del usuario: texto genérico, sin interpolar el nombre del proveedor.
- **Alta** (revisión independiente `doc-reviewer`): `CHANGELOG.md` sin la entrada de cierre de `1.4` (esta misma entrada, en el ciclo anterior) seguía describiendo su PR como "abierto, sin mezclar todavía" pese a estar mezclado desde `b19f29b` — recurrencia del patrón que motivó `CLAUDE.md §6.7`; corregida junto con la tabla de versiones de `README.md` (`docs/REQUISITOS-...md` en `3.1.2` cuando esta misma rama la subió a `3.1.3`) y el recuento de ADR (`32` cuando ya son `43`).
- **Alta** (revisión independiente `doc-reviewer`): `SECURITY.md` seguía listando SSO/OIDC como pendiente; `PRIVACY.md` sin el flujo de datos del IdP institucional (nuevo §2.3) y con una frase desactualizada sobre el aprovisionamiento automático; `docs/manual-usuario/admin.md` sin ninguna mención del autoservicio nuevo (`/administracion/sso`) pese a que el manual ya existe y cubre funciones de configuración de centro comparables.
- **Media** (revisión independiente `doc-reviewer`): `operacion.md §F.2.1` no listaba `AUTH_SSO_TOKEN_TIMEOUT_SECONDS`, pese a ser una variable real ya documentada en `SYSADMIN.md`; la entrada `OPEN-13` del índice de decisiones abiertas no mencionaba que `1.4b` también queda bloqueada por ella (fotografía del mapeo de atributos).

### Diferido a propósito (issues abiertos)
[#145](https://github.com/pirexia/plataforma-educativa/issues/145) (Baja): `people.locale` sin `CHECK` y con `DEFAULT` fuera del conjunto admitido — columna de `REQ-CORE`, detectada al escribir la especificación de este paso, no la agrava (`1.4b` no escribe sobre `people`) · [#146](https://github.com/pirexia/plataforma-educativa/issues/146) (Baja): `php artisan serve` de un solo hilo interbloquea el alta desde el navegador de un proveedor auto-referenciado al propio servidor de desarrollo — no afecta a producción (FrankenPHP) ni al uso real.

### Revisión independiente
`security-reviewer`: sin hallazgos Crítico/Alto, los doce puntos de atención verificados contra código real (SSRF, cifrado de credencial, aislamiento de tenant, sin creación automática, resolución de tenant desde sesión, restricción por dominio, MFA sin excepción, etc.). `db-reviewer`: 1 hallazgo Alta bloqueante y 2 Media, todos corregidos antes de mezclar (detalle arriba). `doc-reviewer`: 5 hallazgos Alta bloqueantes y 2 Media, todos corregidos antes de mezclar — la coherencia código↔documentación del propio módulo `REQ-AUTH` no tuvo ningún hallazgo; todo lo bloqueante fue vigencia de documentos raíz y manual de usuario.

---

## 2026-09-01 · Cierre de 1.4 (`REQ-AUTH-002`: login con Google y fusión de cuentas)

### Nuevo: login federado con Google, fusión, vinculación y desvinculación
OAuth2 con PKCE `S256`, seis endpoints (descubrimiento, arranque, *callback*, `GET /auth/mfa-challenges` sobre un recurso de 1.3, autoservicio de vínculos). Fusión automática de cuenta **solo** con `email_verified = true` normalizado por lista blanca estricta en un único punto (`SocialiteGoogleIdentityProvider`, `ADR-042 §4.4`); sin verificación, salida indistinguible de "no hay cuenta" (`RN-AUTH-87`, evita el oráculo de enumeración). Ningún usuario se crea a partir de un login federado — interpretación restrictiva decidida el 2026-08-31 (`RN-AUTH-99`, `OPEN-AUTH-31`), el aprovisionamiento automático queda para `1.4b`. El login federado pasa por las mismas comprobaciones que el local y en el mismo orden (bloqueo, estado de cuenta, `MfaPolicy` completo) sin saltarse ninguna. Ningún *token* de Google se persiste. Tres pantallas: botón "Continuar/Vincular con Google" (solo visible si el proveedor está configurado, `RN-AUTH-98`), `/entrar/google` (destino del *callback*, reutiliza el paso 2 de MFA ya existente), bloque "Cuentas vinculadas" en `/cuenta/seguridad`. `ADR-042` aprueba `laravel/socialite ^5.30` tras interfaz propia (`IdentityProvider`), único fichero autorizado a importar `Laravel\Socialite\*`. Proveedor simulado (`AUTH_OAUTH_DRIVER=fake`, dos barreras contra producción) para desarrollo y tests, necesario porque `0.10b` (dominio público) sigue pendiente y Google no admite *callbacks* sin TLS sobre un dominio registrable. Especificación aprobada en `docs/modulos/REQ-AUTH/*.md` Parte E. Los 49 tests Pest propios de `REQ-AUTH-002` (`GoogleLoginTest`, `IdentityLinkingTest`, `SocialiteGoogleIdentityProviderTest`, `AuthTranslationsParityTest`) en verde de forma repetida y estable; `pint`/`phpstan` limpios. Una ejecución completa de toda la suite del backend en esta sesión pasó limpia (406 tests); ejecuciones posteriores de la suite completa, en la misma sesión interactiva ya muy prolongada, resultaron inestables (fallos dispersos en ficheros sin relación con este paso, o el proceso terminado antes de completar) — no reproducible en los tests de este paso ejecutados solos, y compatible con presión de recursos de la propia sesión (contenedores recreados, decenas de conexiones `psql` manuales) más que con una regresión de código. Queda para que la ejecución de CI —entorno limpio en cada corrida— lo confirme antes de mezclar. Frontend (`eslint`/`lint:i18n`/`vue-tsc`+`build`/`vitest`, 39 tests) en verde. Verificado en navegador real (Playwright MCP) con el proveedor simulado: descubrimiento, fusión, vinculación con correo distinto, desvinculación (contraseña incorrecta y correcta), segundo factor, cancelado, sin cuenta — todo confirmado contra base de datos real, no solo la pantalla. Rama `feature/REQ-AUTH-002-google-login-fusion-cuentas`, PR [#143](https://github.com/pirexia/plataforma-educativa/pull/143) (*squash*, mezclado a `develop` en `b19f29b`).

### Corregido
- **Alta** (revisión independiente `doc-reviewer`): `RN-AUTH-99` —la regla que blinda la interpretación restrictiva de `OPEN-AUTH-31`— no tenía ningún test que la citara, y el caso central (`email_verified = true` **sin** ningún usuario local con ese correo) no estaba cubierto: el test más parecido (`CA-AUTH-207`) usa un correo con cuenta ya existente, así que prueba fusión, no ausencia de creación. Test nuevo que verifica `User::count()`/`Person::count()` sin cambios y que la sesión del *callback* sigue sin autenticar.
- **Alta** (revisión independiente `doc-reviewer`): `CHANGELOG.md` sin esta misma entrada — corregida la afirmación inicial (incorrecta, no contrastada contra `git log`) de que existía una convención del repositorio de diferirla a un commit posterior al *merge*; el patrón real, verificado, es incluirla en el propio cierre.
- **Media** (revisión independiente `doc-reviewer`, varios hallazgos): `label_key` en `GET /auth/identity-providers` documentaba un campo sin ningún consumidor real (retirado de backend, `oauth.yaml`, `api.md` y del tipo `IdentityProvider` del frontend, con una línea explicando por qué); `CA-AUTH-233`/`CA-AUTH-234` verificados a mano por el revisor sin regresión automatizada (añadidos: paridad de traducciones en los cuatro idiomas de `lang/*/auth.php`, y comprobación de que el logotipo de Google no carga ningún recurso externo); cinco cabeceras de la Parte E seguían diciendo "no implementada: es especificación previa" pese al cierre real (mismo criterio ya aplicado a las Partes B/C/D, issues #126/#127); tres referencias a que `ADR-042` estaba "en redacción" cuando ya está `ACEPTADA`; `SYSADMIN.md` documentaba solo 2 de las 3 guardas de arranque de `OAuthEnvironmentGuard` (faltaba la de HTTPS); `README.md`/`SECURITY.md`/`PRIVACY.md` sin reconciliar tras el cierre (estado del proyecto, tabla de versiones, "Google" todavía en "qué falta", flujo de datos de Google sin catalogar en el RAT).
- **Proceso**: `_ide_helper_models.php` conservaba una entrada obsoleta (`last_used_at` en vez de `last_login_at`, arrastrada de un renombrado de columna anterior a este cierre) que rompía `composer analyse` en cuanto la base de datos de desarrollo se reprovisionaba con el esquema correcto — corregida a mano, sin regenerar el fichero completo (la regeneración automática reformatea decenas de modelos no relacionados y corrompe *docblocks* existentes, comprobado y descartado). `MfaChallengeStep.vue` (extraído en un corte de cuota anterior) llamaba a una clave de traducción (`auth.mfaChallenge.loading`) que no existía en ningún idioma — activada por primera vez porque `/entrar/google` es el primer sitio que recupera un desafío de MFA sin datos iniciales; añadida en los cuatro idiomas.

### Diferido a propósito (issues abiertos)
[#141](https://github.com/pirexia/plataforma-educativa/issues/141) (Media): el `302` del *callback*, relativo y correcto para la topología de un solo origen de producción/*staging* (`ADR-028`), aterriza en el puerto de la API y no el de la SPA en el entorno de desarrollo de orígenes separados (`ADR-030`/issue #71) — verificado que el backend resuelve todo correctamente (base de datos), es un síntoma exclusivo de navegación manual en desarrollo. Dos propuestas de solución sin decidir cuál, mismo peso que el issue #71 original · [#142](https://github.com/pirexia/plataforma-educativa/issues/142) (Media, hallazgo de `db-reviewer`, sin relación con lo anterior): `RecordsAuditTrail` no excluye `last_login_at`/`last_used_at` de ninguno de los dos modelos que lo tienen, contradiciendo lo que ambos documentan.

### Revisión independiente
`security-reviewer` sin hallazgos. `db-reviewer` sin hallazgos bloqueantes (1 Media, #142, sin relación con este paso). `doc-reviewer`: 2 hallazgos Alta y varios Media, todos corregidos en la misma sesión antes de mezclar.

---

## 2026-08-31 · `chore/vigencia-documentacion-raiz`

### Nuevo: corrección de fondo para que la documentación no vuelva a quedarse desactualizada
El checklist de `doc-reviewer` solo cubría documentación de módulo, nunca documentos raíz (`SECURITY.md`, `README.md`, `PRIVACY.md`, `docs/REQUISITOS-...md`) ni el estado (`PROPUESTA`/`pendiente de aprobación`) de ADR y partes de módulo ya cerradas — llevaban desde 0.9/0.13 y desde cada cierre de fase respectivamente sin actualizarse. `.claude/agents/doc-reviewer.md` gana los puntos 9 y 10; `CLAUDE.md` §6 gana la regla 7 (v2.2.1→2.3.0).

### Corregido
- **Media** (issues [#111](https://github.com/pirexia/plataforma-educativa/issues/111)-[#114](https://github.com/pirexia/plataforma-educativa/issues/114)): `SECURITY.md`/`README.md`/`PRIVACY.md`/`docs/REQUISITOS-...md` describían un producto sin auth/MFA/permisos, con tabla de versiones desincronizada de 5 documentos, sin la fila `3.1.1` de su propio historial, y sin la cookie de sesión/`XSRF-TOKEN` en el RAT.
- **Media** ([#125](https://github.com/pirexia/plataforma-educativa/issues/125)): `CHANGELOG.md` sin las entradas de 1.2b y 1.3b.
- **Alta** ([#129](https://github.com/pirexia/plataforma-educativa/issues/129)): 11 de los 14 ADR en fichero propio (`028`-`038`) seguían `Estado: PROPUESTA` pese a estar implementados y ratificados de facto, incluido `ADR-033` (concreta la invariante crítica `INV-001`).
- **Media** ([#126](https://github.com/pirexia/plataforma-educativa/issues/126)/[#127](https://github.com/pirexia/plataforma-educativa/issues/127)): cabeceras de las Partes B/C/D de los cinco ficheros de `docs/modulos/REQ-AUTH/` seguían `pendiente de aprobación` pese a 1.2b/1.3/1.3b cerrados; `docs/modulos/REQ-CORE/funcional.md`/`datos.md` daban por pendiente el middleware `EnsureModuleEnabled` (ya implementado) y la aprobación de 1.1 (cerrado hace varias fases).
- **Alta** ([#128](https://github.com/pirexia/plataforma-educativa/issues/128), documentación corregida — infraestructura pendiente de decisión): ningún *worker* de colas (Horizon/`queue:work`) desplegado pese a 32 clases `ShouldQueue` reales y `QUEUE_CONNECTION=database` por defecto. `SYSADMIN.md`/`RUNBOOK.md` corregidos para reflejarlo con precisión; el despliegue del *worker* en sí queda para una decisión aparte (afecta a `ADR-028`/`ADR-037`).
- 13 issues cerrados por hallarse ya resueltos en código, dejados abiertos por descuido tras auditar la validez de los 49 issues abiertos: [#18](https://github.com/pirexia/plataforma-educativa/issues/18), [#36](https://github.com/pirexia/plataforma-educativa/issues/36), [#39](https://github.com/pirexia/plataforma-educativa/issues/39), [#49](https://github.com/pirexia/plataforma-educativa/issues/49), [#50](https://github.com/pirexia/plataforma-educativa/issues/50), [#52](https://github.com/pirexia/plataforma-educativa/issues/52), [#58](https://github.com/pirexia/plataforma-educativa/issues/58), [#66](https://github.com/pirexia/plataforma-educativa/issues/66), [#67](https://github.com/pirexia/plataforma-educativa/issues/67), [#70](https://github.com/pirexia/plataforma-educativa/issues/70), [#75](https://github.com/pirexia/plataforma-educativa/issues/75), [#95](https://github.com/pirexia/plataforma-educativa/issues/95), [#110](https://github.com/pirexia/plataforma-educativa/issues/110). [#62](https://github.com/pirexia/plataforma-educativa/issues/62) revisado y mantenido abierto: solo uno de sus cuatro puntos "Pendiente" está hecho.
- **Baja**: `ARCHITECTURE.md`/`CLAUDE.md` decían "52 módulos", el recuento canónico es 53.

### Diferido a propósito (issue abierto)
[#128](https://github.com/pirexia/plataforma-educativa/issues/128) (Alta) — desplegar el *worker* de colas en sí, decisión de infraestructura fuera del alcance de un `chore/` de documentación.

### Revisión independiente
`doc-reviewer` revisó el diff propio del chore (2 hallazgos, orden cronológico de `CHANGELOG.md` y una imprecisión de redacción, ambos corregidos) y auditó el resto de la documentación no tocada en la primera pasada (4 issues nuevos encontrados: #126-#129). Auditoría aparte de validez de los 49 issues abiertos del repositorio.

---

## 2026-08-31 · Cierre de 1.3b (`REQ-AUTH-003`: MFA — correo como segundo factor, excepciones temporales y administración)

### Nuevo: correo como 2FA, excepciones temporales y pantalla de administración
Partido de `1.3` por tamaño (`OPEN-AUTH-24`). Cuatro piezas: (1) correo como segundo factor de MFA con `DestinationMasker` (enmascarado determinista) y `MfaDeliveryCode` (hash SHA-256, comparación `hash_equals`); (2) excepciones temporales nominales a la obligatoriedad (`MfaExemptionService`, 3 endpoints, tope de 90 días, reapertura automática al caducar); (3) cuatro tareas de mantenimiento programadas (`PurgeMfaEnrollments`/`PurgeMfaFactors`/`PurgeMfaChallenges`/`MaterializeMfaObligations`+`ReopenExpiredMfaExemptions`), cierra issue [#109](https://github.com/pirexia/plataforma-educativa/issues/109); (4) pantalla `/administracion/mfa` (cumplimiento por rol, conmutador `mfa_required` con vista previa, restablecimiento ajeno, gestión de excepciones). Especificación aprobada en `docs/modulos/REQ-AUTH/*.md` Parte D. 288 tests Pest en verde, `pint`/`phpstan` limpios; frontend `eslint`/`vue-tsc`+`build`/`vitest`(20)/`lint:i18n` limpios. Verificado en navegador real (Playwright MCP). Mezclado a `develop` vía PR [#123](https://github.com/pirexia/plataforma-educativa/pull/123) (*squash*, commit `dd68f48`).

### Corregido
- **Media** (revisión independiente `db-reviewer`, [#118](https://github.com/pirexia/plataforma-educativa/issues/118)/[#119](https://github.com/pirexia/plataforma-educativa/issues/119)): `PurgeMfaChallenges`/`PurgeMfaFactors` filtraban sin índice de soporte — el índice de `1.3` quedó sobre la columna equivocada. Corregido con `CREATE INDEX CONCURRENTLY` el mismo día.
- **Media** (revisión independiente `doc-reviewer`, [#121](https://github.com/pirexia/plataforma-educativa/issues/121)/[#122](https://github.com/pirexia/plataforma-educativa/issues/122)): `funcional.md` afirmaba "ninguna dependencia nueva" — sin documentar el primer uso real de `@tanstack/vue-table` (ya en el stack aprobado) ni la dependencia genuinamente nueva `@vueuse/core`, ambas traídas por la pieza 3 — y `admin.md` citaba una pantalla inexistente. Ambos corregidos el mismo día.
- **Proceso**: issue [#110](https://github.com/pirexia/plataforma-educativa/issues/110), `Route::getController()` cacheaba el controlador entre peticiones simuladas de un mismo test Pest con dependencia `scoped()` — corregido en `tests/Pest.php`, no explotable en producción.
- De paso, cerrado en GitHub el issue [#115](https://github.com/pirexia/plataforma-educativa/issues/115) (403 de autorrestablecimiento sin `detailKey`): ya resuelto desde la pieza 2, había quedado abierto por descuido.

### Diferido a propósito (issues abiertos)
[#116](https://github.com/pirexia/plataforma-educativa/issues/116) (Baja) tabla de cumplimiento visible antes de elegir rol · [#117](https://github.com/pirexia/plataforma-educativa/issues/117) (Baja) `/mfa-exemptions` sin *rate limit* propio, no explotable · [#120](https://github.com/pirexia/plataforma-educativa/issues/120) (Baja) pantalla sin test automatizado.

### Revisión independiente
`security-reviewer` sin hallazgos Crítica/Alta (1 Baja diferida). `db-reviewer`/`doc-reviewer`: 3 hallazgos Media, todos corregidos el mismo día. Detalle completo en `docs/historial/1.3b-mfa-correo-excepciones.md`.

---

## 2026-08-27 · Cierre de 1.3 (`REQ-AUTH-003`: MFA — TOTP, obligatoriedad por rol y restablecimiento)

### Nuevo: backend y frontend completos de MFA
TOTP con códigos de respaldo, login en dos pasos, obligatoriedad por rol (`MfaPolicy`, resolución multi-rol), período de gracia y muro de sesión restringida, `PATCH /roles/{public_id}` acotado a `mfa_required` (permiso nuevo `rol.actualizar` en `REQ-CORE`), listado de cumplimiento (agregado e individualizado), restablecimiento por administrador. 6 tablas nuevas + 2 modificaciones aditivas, 10 endpoints en `Auth` + 1 en `Core`, 4 pantallas (`/entrar` en dos pasos, `/cuenta/seguridad`, `/cuenta/seguridad/obligatorio`, `QrCode.vue`). `ADR-041` aprueba `pragmarx/google2fa ^9.1` (backend) y `uqr ^0.1.3` (frontend), ambas envueltas tras interfaz propia. Especificación aprobada en `docs/modulos/REQ-AUTH/funcional.md §C` (`OPEN-AUTH-18` a `26` resueltas). Correo como segundo factor y excepciones temporales nominales diferidos a `1.3b`. 320 tests Pest en verde, `pint`/`phpstan` limpios; frontend (`eslint`/`lint:i18n`/`vue-tsc`+`build`/`vitest`) en verde; `composer audit`/`npm audit` sin vulnerabilidades. Mezclado a `develop` vía PR [#107](https://github.com/pirexia/plataforma-educativa/pull/107) (*squash*, commit `cd13e8a`).

### Corregido
- **Media** ([#96](https://github.com/pirexia/plataforma-educativa/issues/96)): `compose.yaml` no fijaba `target: dev` en el *build* multi-etapa de `api`/`web` desde `0.9b` — cualquier reconstrucción rompía el entorno de desarrollo local.
- **Media** (revisión independiente `db-reviewer`, [#98](https://github.com/pirexia/plataforma-educativa/issues/98)): migración de `login_attempts` sin `NOT VALID`/`VALIDATE CONSTRAINT`, riesgo de bloqueo en despliegue con volumen.
- **Media** (revisión independiente `doc-reviewer`, 5 hallazgos, [#99](https://github.com/pirexia/plataforma-educativa/issues/99)-[#103](https://github.com/pirexia/plataforma-educativa/issues/103)): `funcional.md`/`SYSADMIN.md`/`RUNBOOK.md`/manual de administrador sin reconciliar tras la partición 1.3/1.3b; `QrCode.vue` sin implementar `fill="currentColor"` como fija `ADR-041`.
- **Baja** (2 hallazgos, [#104](https://github.com/pirexia/plataforma-educativa/issues/104)-[#105](https://github.com/pirexia/plataforma-educativa/issues/105)): convención de FK y cifra incorrecta en `operacion.md`.
- **Proceso**: un subagente `implementer` relanzado tras un corte de cuota recortó `GET /mfa-compliance/users` del alcance ya aprobado, sin autorización — corregido, y motivó una norma nueva en `CLAUDE.md §3` (v2.2.1): relanzar un subagente de ejecución no es licencia para decidir alcance.

### Diferido a propósito (issues abiertos)
[#106](https://github.com/pirexia/plataforma-educativa/issues/106) suite Pest completa agota el `memory_limit` de 128M del PHP CLI en local, no afecta a CI · `1.3b` (correo como 2FA, excepciones temporales, pantalla de administración) → paso propio posterior.

### Revisión independiente
`security-reviewer` sin hallazgos. `db-reviewer`/`doc-reviewer`: 8 hallazgos, todos corregidos en la misma sesión. Detalle completo en `docs/historial/1.3-mfa-obligatorio-por-rol.md`.

---

## 2026-08-26 · Cierre de 1.2b (`REQ-AUTH-005` puntos 2-4: sesiones activas, cierre remoto y detección de dispositivo)

### Nuevo: panel de sesiones activas y detección de dispositivo nuevo
Puntos 2-4 de `REQ-AUTH-005`, diferidos de `1.2` (issue [#59](https://github.com/pirexia/plataforma-educativa/issues/59)): listado de sesiones activas, revocación individual y masiva, detección de login desde dispositivo nuevo. 2 migraciones (`user_known_devices`, `user_sessions`, RLS desde el primer día), 3 endpoints de autoservicio, pantalla `/cuenta/sesiones`, 4 idiomas, OpenAPI completo. `ADR-040` (exclusión declarativa del *observer* de auditoría). No incluye geolocalización por IP (`OPEN-AUTH-13`, pospuesta) ni RLS en `sessions` del framework (issue [#81](https://github.com/pirexia/plataforma-educativa/issues/81), endurecimiento futuro). 279 tests backend (1576 aserciones), `pint`/`phpstan` limpios; frontend `eslint`/`vue-tsc`/`lint:i18n`/`vitest` (10/10) limpios. Mezclado a `develop` vía PR [#91](https://github.com/pirexia/plataforma-educativa/pull/91) (*squash*, commit `12fe917`).

### Corregido
- **Alta** (verificación en navegador real, issue [#85](https://github.com/pirexia/plataforma-educativa/issues/85)): `device_known` siempre daba `true`, ningún test unitario lo detectó.
- **Media**: gestión de foco de las confirmaciones de revocar sesión no cumplía WCAG 2.2 AA 2.4.3/2.4.7.
- **Media** (issue [#88](https://github.com/pirexia/plataforma-educativa/issues/88)): fix de `security-reviewer` sobre `Auth::guard('web')->logout()` quedó incompleto y sin verificar (fallo de entorno propio del agente) — reproducía la misma violación de FK por otra vía; corregido y verificado de verdad, junto con el test de regresión que lo enmascaraba.
- **Media** (`db-reviewer`): los tres jobs de retención no tenían test — añadido `AuthRetentionJobsTest.php`.
- **Media** (`doc-reviewer`, issue [#89](https://github.com/pirexia/plataforma-educativa/issues/89)): `SYSADMIN.md`/`PRIVACY.md` sin el inventario de cookies comprometido en la especificación.
- **Proceso**: dos de los tres agentes de revisión lanzados con `isolation: "worktree"` se crearon desde un commit muy antiguo, sin el código del módulo — detectado tras más de una hora, parados y relanzados sin aislamiento. Motivó la norma de verificar `git log --oneline -1` en todo *worktree* de agente antes de dar por buena una revisión.

### Diferido a propósito (issues abiertos)
[#81](https://github.com/pirexia/plataforma-educativa/issues/81) (Media) `tenant_id`/RLS en `sessions` del framework · [#89](https://github.com/pirexia/plataforma-educativa/issues/89) (Media) plantilla de despliegue incompleta, no bloquea (`OPEN-11`) · [#90](https://github.com/pirexia/plataforma-educativa/issues/90) (Baja) literal sin traducir, decisión de convención pendiente.

### Revisión independiente
`db-reviewer`/`security-reviewer`/`doc-reviewer`, con el incidente de *worktrees* descrito arriba. Todos los hallazgos corregidos y verificados antes de mezclar. Detalle completo en `docs/historial/1.2b-sesiones-activas.md`.

---

## 2026-08-25 · Cierre de 1.2 (`REQ-AUTH`: autenticación local y sesiones)

### Nuevo: backend y frontend completos de `REQ-AUTH` (10 endpoints, 6 pantallas)
Migraciones, dominio, infraestructura y capa HTTP de los 10 endpoints (login, logout, activación de cuenta, recuperación/restablecimiento/cambio de contraseña, desbloqueo de cuenta, `me`). Cliente TS (`api`/`types`/`i18n`/composables) y las 6 pantallas públicas correspondientes en `apps/web`, enrutadas. OpenAPI (`apps/api/openapi/paths/auth.yaml`) con paridad 1:1 contra `route:list`. Especificación aprobada previamente (`docs/modulos/REQ-AUTH/`, `ADR-039`). 241 tests en verde, `pint`/`phpstan` limpios; frontend (`eslint`/`lint:i18n`/`vue-tsc`+`build`/`vitest`/Playwright e2e) en verde. Mezclado a `develop` vía PR [#76](https://github.com/pirexia/plataforma-educativa/pull/76) (*squash*, commit `0d34587`).

### Corregido
- **Severidad Crítica** ([#62](https://github.com/pirexia/plataforma-educativa/issues/62)): `SessionEnvironmentGuard` (nuevo, corre en todos los entornos) tumbaba `plataforma-api` porque `apps/api/.env` traía `SESSION_LIFETIME=120` (valor del starter kit) frente al mínimo de 480 que exige `REQ-AUTH`. Parcheado en `compose.yaml`, pendiente de trasladar a `.env` real. Documentado en `SYSADMIN.md §2c`/`RUNBOOK.md §2.2`.
- **Severidad Alta** ([#63](https://github.com/pirexia/plataforma-educativa/issues/63)): `login` se auditaba con `actor_type='anonymous'` porque `AuditRecorder::record()` corría antes de `Auth::login()`.
- **Severidad Alta** ([#67](https://github.com/pirexia/plataforma-educativa/issues/67)): colisión entre *worktrees* de subagentes trabajando la misma rama revirtió parte de un commit del frontend; detectada y corregida por el propio subagente.
- **Severidad Alta** ([#71](https://github.com/pirexia/plataforma-educativa/issues/71)): el login por navegador daba `404`/`419` pese a que una verificación con `curl` lo daba por bueno — esa verificación golpeaba el host de tenant correcto, no el camino real del navegador, que ni siquiera puede leer una cookie fijada por un host distinto al de la propia página (`document.cookie`, ignora `SameSite`/CORS del todo). Corregido sirviendo la SPA desde el mismo host que la API (`CORS_ALLOWED_ORIGINS` + `apps/web/vite.config.ts` `server.allowedHosts`), verificado de extremo a extremo replicando la petición exacta del navegador y confirmado en un navegador real.
- **Severidad Alta** ([#72](https://github.com/pirexia/plataforma-educativa/issues/72)): `apps/web/node_modules` desincronizado de `package-lock.json` (faltaba `vue-i18n` y ~170 paquetes), la SPA no cargaba. `npm ci` dentro del contenedor.
- **Severidad Alta** ([#73](https://github.com/pirexia/plataforma-educativa/issues/73), hallazgo de la revisión de seguridad independiente): los tokens de restablecimiento/desbloqueo en claro persistían indefinidamente en `failed_jobs` si el correo agotaba sus 5 reintentos — vía real de *account takeover*. `ShouldBeEncrypted` en los dos *jobs* de correo, más `queue:prune-failed --hours=24` programado como segunda capa.
- **Severidad Alta** ([#74](https://github.com/pirexia/plataforma-educativa/issues/74), misma revisión): `GET /auth/csrf-cookie` era el único de los 6 endpoints anónimos sin límite de tasa, pese a tener el *bucket* ya definido y sin usar — vector de agotamiento de recursos. Corregido invocándolo.
- **Severidad Alta** ([#75](https://github.com/pirexia/plataforma-educativa/issues/75)): mismo hallazgo que #73 en `SendInvitationEmail` (`REQ-CORE`, 1.1 ya mezclado) — corregido de paso por ser trivial y de la misma naturaleza, con su propio test de regresión.
- **Severidad Media** ([#64](https://github.com/pirexia/plataforma-educativa/issues/64)): `actingAs()` no fijaba `pge_tenant_id`; `VerifySessionTenant` (nuevo en 1.2) rompía los ~20 ficheros de test de 1.1. Corregido sobrescribiendo `actingAs()` en `Tests\TestCase`, sin tocar tests de `REQ-CORE`.
- **Severidad Media** ([#66](https://github.com/pirexia/plataforma-educativa/issues/66)): faltaba la guarda de arranque de `AUTH_PASSWORD_MIN_LENGTH`/`AUTH_BCRYPT_ROUNDS ≥ 12` que `operacion.md` ya documentaba como existente.
- **Severidad Media** ([#68](https://github.com/pirexia/plataforma-educativa/issues/68)): faltaba `apps/api/config/cors.php` — sin él, Laravel aplicaba `allowed_origins: ['*']`/`supports_credentials: false`, incompatible con `credentials: 'include'` (usado en todas las peticiones desde `client.ts`). Nuevo fichero con orígenes explícitos vía `CORS_ALLOWED_ORIGINS` (`SYSADMIN.md §2c`).
- **Severidad Media** (7 hallazgos de la revisión de documentación independiente, todos corregidos): `ADR-039` sin aplicar del todo en `datos.md` de `REQ-AUTH`/`REQ-CORE` (vocabulario de `audit_logs`); cadena de *middleware* de `api.md §8` sin `EncryptCookies`; `auth:grant-lockout-permissions` sin nombre real en `operacion.md`; `VITE_API_URL`/#71 sin reflejo en `SYSADMIN.md`/`RUNBOOK.md`; `admin.md` sin las dos capacidades nuevas de `administrador_centro` (cuentas bloqueadas, tiempo de sesión); un comentario de código con el recuento de endpoints viejo.

### Diferido a propósito (issues abiertos)
[#59](https://github.com/pirexia/plataforma-educativa/issues/59) resto de `REQ-AUTH-005` → `1.2b` · [#60](https://github.com/pirexia/plataforma-educativa/issues/60) `ValidationErrorFormatter` antepone "core." fuera de su módulo · [#61](https://github.com/pirexia/plataforma-educativa/issues/61) reutilización de `UnlockReason::Correo` a falta de un 4º valor · [#65](https://github.com/pirexia/plataforma-educativa/issues/65) manuales de usuario sin las pantallas nuevas · [#69](https://github.com/pirexia/plataforma-educativa/issues/69) `CA-AUTH-060`-`063` sin test automatizado · [#71](https://github.com/pirexia/plataforma-educativa/issues/71) parche temporal fijado a un único tenant de desarrollo, decisión definitiva pendiente.

### Revisión independiente
`security-reviewer`/`doc-reviewer` lanzados dos veces (la primera tanda fue interrumpida por el usuario sin resultado, relanzada de cero). Sin hallazgos Crítico/Alto sin corregir al final. Aislamiento de tenant y autorización denegar-por-defecto verificados activamente (tests cruzados de tenant reales), no solo asumidos. Nota honesta pendiente, igual que en el PR #56 de 1.1: no se pudo verificar el resultado de `ci-api.yml`/`ci-web.yml` sobre el PR antes de mezclar (mismo límite de permisos del token de `gh`) — mezclado confiando en una verificación local más completa que la de 1.1 (incluye Playwright e2e y `npm audit`, que 1.1 no llegó a ejercitar). Detalle completo en `docs/historial/1.2-auth-local-sesiones.md`.

---

## 2026-08-22 · Cierre de 1.1 (`REQ-CORE`: tenants y usuarios)

### Nuevo: API completa de tenants y usuarios
Configuración de centro, usuarios, invitaciones, importación masiva con idempotencia (`RequireIdempotencyKey`, `ADR-038 §8`), roles/permisos/módulos de solo lectura, auditoría+exportación, activos de marca (validación de tipo real por contenido, saneado de SVG). Sin pantallas todavía (`OPEN-CORE-02`, se completan en 1.8). `ADR-038` (convenciones REST) escrito antes de implementar. 76 `CA-CORE-*` con test propio, 183/183 en verde. OpenAPI completo (`components.yaml` + `paths/core.yaml`, 33 operaciones), cliente TS (`apps/web/src/modules/core/`). Mezclado a `develop` vía PR [#56](https://github.com/pirexia/plataforma-educativa/pull/56) (*squash*, commit `d32e4e9`).

### Corregido
- **Severidad Alta**: fallo preexistente de `TenancyServiceProvider` ([#49](https://github.com/pirexia/plataforma-educativa/issues/49)) que vaciaba el contexto de tenant tras cualquier *job* con `QUEUE_CONNECTION=sync`.
- **Severidad Media** (revisión independiente `security-reviewer`/`doc-reviewer`): [#53](https://github.com/pirexia/plataforma-educativa/issues/53) faltaban tests de aislamiento cruzado entre tenants para `/user-imports/*` y `assets/{kind}`; cinco hallazgos de coherencia de documentación (ejemplo: `"total": 17` en vez de 16 tras corregir [#48](https://github.com/pirexia/plataforma-educativa/issues/48)).
- **Severidad Media** ([#50](https://github.com/pirexia/plataforma-educativa/issues/50)): `IdempotencyKey` estaba fuera de su bounded context (`App\Models` en vez de `App\Modules\Core\...`).
- **Severidad Media** ([#51](https://github.com/pirexia/plataforma-educativa/issues/51)): Larastan no reconocía las columnas reales de los modelos de tenant (`phpstan analyse` 234→0 con `barryvdh/laravel-ide-helper` + `@mixin` en los 15 modelos).
- **Severidad Media** ([#55](https://github.com/pirexia/plataforma-educativa/issues/55)): `TenantMigrationTest` fallaba en una base de datos recién provisionada; reescrito para probar el comportamiento correcto.
- **Diferido a 1.2 a propósito** ([#18](https://github.com/pirexia/plataforma-educativa/issues/18)): falta un `PasswordBrokerRepository` propio con tenant en la recuperación de contraseña.

`security-reviewer` no encontró hallazgos Crítico/Alto. Nota honesta pendiente: no se pudo verificar el resultado de `ci-api.yml`/`ci-web.yml` sobre el PR antes de mezclar (el token de `gh` de esta sesión no tenía permiso para leer *check runs*, 403) — se mezcló confiando en la verificación local exhaustiva. Detalle completo, subpaso a subpaso, en `docs/historial/1.1-core-tenants-usuarios.md`.

---

## 2026-08-19 · Cierre de 0.9b (portabilidad del despliegue)

### Nuevo: Containerfiles multi-etapa, `build-images.yml`, `infra/quadlet/`
Implementa `ADR-037`. `infra/containers/{api,web}/Containerfile` con etapas `base`/`dev`/`build`/`prod` (FrankenPHP en modo clásico para la API, nginx solo de estáticos para la SPA). `.github/workflows/build-images.yml`: publica en GHCR con etiquetado por `sha`/`develop`/`vX.Y.Z`, retención desde el primer commit, guarda `proxy_pass`, `quadlet-lint`, y gate de CI en verde para tags de versión. Diez unidades Quadlet en `infra/quadlet/` conformes a `ADR-028`. Banco de pruebas local `infra/compose/compose.prodlike.yaml`, instalador `infra/install.sh`, convención de secretos por `EnvironmentFile=` (dos ficheros: `plataforma.env.example` para la API, `plataforma-postgres.env.example` para PostgreSQL).

Las tres pruebas obligatorias de `ARCHITECTURE.md §4.3` verificadas de verdad en WSL2 con `compose.prodlike.yaml` (el arranque nativo con `systemctl --user` quedó bloqueado por un problema de permisos preexistente del host, documentado en `SYSADMIN.md §6.2` sin forzarlo).

### Corregido
- **Severidad Media** (revisión independiente de `doc-reviewer`): `build-images.yml` no exigía CI en verde para tags de versión pese a que `ADR-037 §5.3` lo fija como obligatorio. Añadido el job `require-ci-green`.
- **Severidad Media** (`doc-reviewer`): `plataforma.env.example` se anunciaba como plantilla completa y le faltaban `APP_URL`/`APP_NAME` — ambas usadas por Laravel con valores por defecto silenciosos (`http://localhost`, `"Laravel"`).
- **Severidad Media** (`doc-reviewer`): numeración rota en `SYSADMIN.md §6` (dos secciones "6.3", ninguna "6.2"). Renumerado y corregidas las referencias cruzadas en `RUNBOOK.md`.
- **Severidad Media** (`doc-reviewer`): `infra/install.sh` recomendaba `enable --now` sobre `plataforma-migrate.service`, una unidad sin sección `[Install]` — corregido a `start`.
- **Severidad Media** ([#35](https://github.com/pirexia/plataforma-educativa/issues/35), `security-reviewer`): sin `.containerignore` en los contextos de construcción — construir la imagen `prod` localmente desde un árbol de desarrollo real copiaría `.env`/claves/`vendor` a la imagen. Añadidos `apps/api/.containerignore` y `.containerignore` (raíz).
- **Severidad Media** ([#36](https://github.com/pirexia/plataforma-educativa/issues/36), `security-reviewer`): `postgres.container` recibía el `EnvironmentFile` completo de la API (`APP_KEY`, `DB_*_PASSWORD`) cuando solo necesita sus propias credenciales de arranque. Separado en `plataforma-postgres.env.example`.

### Diferido a propósito (issues abiertos, severidad Baja, `CLAUDE.md §5`)
[#37](https://github.com/pirexia/plataforma-educativa/issues/37) Redis sin autenticación · [#38](https://github.com/pirexia/plataforma-educativa/issues/38) `minio-data.volume` huérfano hasta `0.10d` · [#39](https://github.com/pirexia/plataforma-educativa/issues/39) (resuelto en este cierre, ver arriba) · [#40](https://github.com/pirexia/plataforma-educativa/issues/40) sin escaneo de vulnerabilidades a nivel de imagen del SO.

---

## 2026-08-18 · Cierre automático de sesión por límite de cuota

### `CLAUDE.md` → 2.1.0
El cierre de sesión por poca cuota (§3) dejaba de disparar hasta que el usuario avisara. Ahora se dispara solo, en cuanto el sistema emite el aviso de "usage limit approaching": termina el paso en curso, comitea/pushea, actualiza `memory.md`/`PLAN-IMPLEMENTACION.md`, y programa la vuelta. Mecanismo detallado en el skill `cierre-de-sesion`.

### `cierre-de-sesion` → 1.1.0
Nueva sección "Cierre automático por límite de cuota": no hay herramienta para consultar el porcentaje de cuota ni la hora de reset (hay que preguntársela al usuario si no se sabe); `ScheduleWakeup` programa la vuelta, encadenando tramos de máximo una hora si el reset queda más lejos.

### `CLAUDE.md` → 2.1.1 y `cierre-de-sesion` → 1.1.1
Investigado (subagente `claude-code-guide`) si el propio aviso de límite trae la hora de reset. Según fuentes de terceros, no confirmadas en documentación oficial de Anthropic, el aviso de **límite alcanzado** (distinto del de aproximación visto en esta sesión, que no la trae) sí la incluiría: `"...resets 3:45pm"` (5h) / `"...resets Mon 12:00am"` (semanal). Añadidos los patrones de extracción como primer intento; si no coinciden, se sigue preguntando al usuario.

### `CLAUDE.md` → 2.1.2 y `cierre-de-sesion` → 1.1.2
Corrección tras confirmación real del usuario (app Android): la hora de reset la muestra el **cliente**, en una tarjeta de interfaz propia, no un texto que llegue al modelo. Retirados los patrones de extracción de la versión anterior (no aplicables); la regla vuelve a ser preguntar siempre, salvo que el usuario ya la haya dado en la conversación.

---

## 2026-08-18 · Cierre de 0.13 (plantillas de documentación)

### Nuevo: `SECURITY.md`, `PRIVACY.md`, `RUNBOOK.md`, `CONTRIBUTING.md`
Los cuatro documentos raíz que exige `CLAUDE.md` §6 y que todavía faltaban. `docs/modulos/_PLANTILLA/` ya existía desde el paso 0.1. Cada documento describe lo que es cierto hoy (fase 0, sin datos reales) y marca explícitamente como pendiente lo que depende de un bloqueante todavía abierto (`OPEN-07` para `PRIVACY.md`, `OPEN-11`/`OPEN-10` para `RUNBOOK.md`, `OPEN-08` para el contacto de seguridad de `SECURITY.md`) en vez de rellenarlo con una suposición.

---

## 2026-08-18 · Cierre de 0.8 (modelo de datos núcleo)

### Nuevo: `docs/adr/ADR-034-modelo-de-datos-nucleo.md`
Diseñado por el subagente `architect` (Opus). `Person`/`User` como identidad y credencial separadas; esquema completo de `Role`/`Permission` desde ahora con el resolutor granular diferido a 1.5; `AuditLog` polimórfica append-only con redacción por modelo; `AcademicYear` con `academic_year_id` obligatorio-o-ausente, nunca nullable; `ModuleSubscription` con catálogo de módulos materializado desde el código. Dos preguntas abiertas sin resolver a propósito (`OPEN-12`, supresión frente a auditoría inmutable; `OPEN-13`, columnas definitivas de `Person`), ninguna bloqueante de 0.8.

### Nuevo: `apps/api` — siete tablas del núcleo, modelos y comando de sincronización
`academic_years`, `people`, `users` (rehecha), `roles`/`role_user`, `permissions`/`permission_role`, `modules`/`module_subscriptions`, `audit_logs`. `TenantMigration` gana `tenantTableAppendOnly()` y `tenantForeignId()`. `TenantModel` gana `SoftDeletes` y `RecordsAuthorship`; nuevo `AppendOnlyModel`. Modelos `Person`, `User`, `Role`, `Permission`, `AcademicYear`, `ModuleSubscription`, `AuditLog`, con *morph map* forzado. Comando `platform:sync-registry`, idempotente. 94 tests en `tests/Feature/Core/` y `tests/Feature/Tenancy/`, incluida una batería de invariantes de esquema generales (no hardcodeadas por tabla) que amplía la de `ADR-033` §10.

### Corregido
- **Seguridad, severidad Alta**: `password_reset_tokens` del starter kit de Laravel usaba `email` como clave primaria global — con `users.email` único *por tenant*, un token del centro A servía para la cuenta homónima del centro B (toma de control de cuenta entre tenants). Ahora clave primaria compuesta `(tenant_id, email)`.
- **Seguridad, severidad Alta** ([#17](https://github.com/pirexia/plataforma-educativa/issues/17)): las tablas append-only solo revocaban `UPDATE, DELETE` a `plataforma_app`; `plataforma_platform` (BYPASSRLS) conservaba privilegio completo, vaciando la garantía de inmutabilidad de `audit_logs` para la conexión de backoffice. Revocado también para `plataforma_platform`.
- **Severidad Media** ([#16](https://github.com/pirexia/plataforma-educativa/issues/16)): `tenants.slug` (0.7) con índice único no parcial — un tenant dado de baja bloqueaba su slug para siempre.
- **Severidad Media** ([#19](https://github.com/pirexia/plataforma-educativa/issues/19)), hallazgo de la revisión independiente de `db-reviewer`/`security-reviewer` tras el autoinforme del *fork* de implementación: el test que comprueba que las tablas de referencia no dan privilegios de escritura solo miraba `plataforma_app` — mismo punto ciego que dejó pasar el #17. Generalizado a los dos roles de aplicación.
- **Severidad Media** ([#20](https://github.com/pirexia/plataforma-educativa/issues/20)), mismo origen: `people_tenant_document_unique` no impedía dos personas del mismo tenant con el mismo `document_number` si `document_type` quedaba `NULL` en ambas (PostgreSQL trata cada `NULL` como distinto). `CHECK` nuevo que empareja la nulabilidad de las dos columnas.
- **Diferido a 1.2** ([#18](https://github.com/pirexia/plataforma-educativa/issues/18)): falta un `PasswordBrokerRepository` propio que filtre por tenant — hoy la corrección de `password_reset_tokens` depende solo de RLS. Fuera de alcance de "modelo de datos núcleo".

### Bugs propios encontrados y corregidos durante la implementación
Detalle completo, subpaso a subpaso, en `docs/historial/0.8-modelo-de-datos-nucleo.md`.

---

## 2026-08-17 · Tarde · Cierre de 0.7 (núcleo multi-tenant)

### Nuevo: `docs/adr/ADR-033-implementacion-del-aislamiento-multi-tenant.md`
Diseñado por el subagente `architect` (Opus), aprobado por el usuario. RLS de PostgreSQL como barrera primaria, scope de Eloquent como ergonomía secundaria, tres roles de base de datos sin `SUPERUSER`, claves foráneas compuestas `(tenant_id, id)`, veto a PgBouncer en modo *transaction*, suite de tests sobre PostgreSQL real.

### Nuevo: `apps/api` — infraestructura de tenancy completa
`app/Support/Tenancy/` (`TenantContext`, `Tenant`, `TenantModel`, `BelongsToTenant`, `TenantScope`, `TenantHost`, `TenantStorage`, `TenantMigration`, `RunsPerTenant`, `TenantStatus`), `app/Http/Middleware/ResolveTenant.php`, `app/Providers/TenancyServiceProvider.php`. Tres conexiones de base de datos (`pgsql`/`pgsql_owner`/`pgsql_platform`), `config/tenancy.php` (dominio base, registro de tablas compartidas), primeras claves de `lang/*/tenancy.php`. `infra/containers/postgres/init/` provisiona el esquema `app`, la función `app.current_tenant_id()` y los tres roles. 47 tests en `tests/Feature/Tenancy/`, incluida la batería completa de diez tests de `ADR-033` §10.

### Bugs propios encontrados y corregidos durante la implementación
No relacionados con el diseño de 0.7 en sí, pero descubiertos verificándolo:
- `apps/api/phpunit.xml` sin `force="true"` en `<env>`: la suite llevaba desde el paso 0.4 corriendo contra la base de datos de desarrollo real, no contra la configuración de test documentada.
- `infra/containers/api/Containerfile` sin `--no-reload` en `php artisan serve`: toda petición HTTP real devolvía 500 vacío sin log porque Laravel filtraba el entorno del proceso hijo del servidor embebido.
- `failed_jobs` tenía privilegios completos para `plataforma_app` pese a no tener `tenant_id`/RLS (fuga potencial entre tenants en los registros de fallos).
- `Queue::$createPayloadCallbacks` es estático de clase: se acumulaba en cada reconstrucción de la aplicación (cada test de Laravel, o un futuro Octane en producción).
- `PendingDispatch` envía el job en su `__destruct()`: si `dispatch()` es la expresión de retorno de un closure pasado a `TenantContext::runFor()`, el envío ocurre después de que el contexto se restaure.

Detalle completo del proceso, subpaso a subpaso, en `memory.md`.

---

## 2026-08-17 · Corrección de coherencia: `ADR-024`/`ADR-027`/`ADR-030`

### `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` → 3.1.1
Al preparar el diseño de 0.7 se detectó que la sección 18 (fuente de verdad canónica de `ADR-001` a `ADR-027`, `CLAUDE.md` §6.3) tenía la entrada de `ADR-024` desactualizada — seguía diciendo "Docker Compose sobre VPS europeo" sin reflejar que `ADR-027` lo sustituyó — y que **`ADR-027` no aparecía en ningún sitio del documento**, pese a ser canónico ahí por numeración. Añadida la entrada de `ADR-027` y anotada en ambas la cadena de sustituciones real: `ADR-024` → `ADR-027` (host inicial: VM RHEL 10/VMware, no VPS) → `ADR-030` (sustituye a `ADR-027` para la etapa de desarrollo E0: WSL2 en equipo personal; la VM VMware queda como candidata a preproducción).

### `ARCHITECTURE.md` → 2.0.1
Las entradas de `ADR-024` y `ADR-027` en el apéndice de ADR contradecían a la tabla de §4.2 del mismo documento (que ya reflejaba correctamente WSL2 en E0 desde el cierre de `ADR-030`). Sincronizadas ambas entradas con la cadena de sustituciones.

### `README.md` → 2.4.1
La fila "Host inicial: VM VMware" de la tabla de stack contradecía directamente a la fila "Desarrollo: WSL2 en equipo personal" dos filas por encima. Sustituida por "Alojamiento del piloto: pendiente de decidir (`OPEN-11`)".

### `memory.md`
Nota añadida en la fila de `ADR-027` de la tabla de decisiones señalando la sustitución por `ADR-030` en desarrollo.

---

## 2026-08-14 · Cierre de 0.3 y 0.5, MCP de Boost y Playwright

### Nuevo: `apps/web` (Vue 3 + TypeScript + Vite)
- Tailwind v4 + shadcn-vue inicializados (tema con variables CSS, sin la fuente de Google que trae la plantilla por defecto: llamada a un tercero en cada carga, cuestión de privacidad en un producto que trata datos de menores).
- `vue-router`, `AppLayout` + `HomeView`, `src/modules/` (espejo de `apps/api/app/Modules/`, vacío hasta 1.1).
- Cliente API propio (`src/api/client.ts`, `fetch` nativo sin librería) con `ApiError` tipado y `credentials: 'include'` ya previsto para la cookie de sesión (`ADR-025`).
- ESLint (flat config) + Prettier, Vitest (4 tests) y Playwright (1 e2e, verificado contra el servidor real) en verde.

### `compose.yaml` → 0.3.0
Servicio `web` añadido al perfil reducido (`infra/containers/web/Containerfile`), que queda con `postgres`+`redis`+`api`+`web` por defecto.

### `.mcp.json` (nuevo, raíz del repo)
Laravel Boost (`laravel/boost` en `apps/api`, `php artisan boost:install --mcp`) y Playwright (`@playwright/mcp`). El instalador de Boost escribió el comando envuelto en `wsl.exe`; corregido a mano porque Claude Code ya corre dentro de WSL2.

### `SYSADMIN.md` → 0.3.0
Documentado el servicio `web` y por qué `VITE_API_URL` no se sobrescribe dentro del contenedor (quien hace la petición es el navegador de Windows, no el contenedor).

---

## 2026-08-13 · Tarde · Cierre de 0.4

### Nuevo: `apps/api` (Laravel 13, PHP 8.4)
Primer código de aplicación del repositorio.
- `app/Modules/` con la convención de bounded context (`Domain`, `Application`, `Infrastructure`, `Http`, `INV-007`) y autodescubrimiento de `ServiceProvider` vía `App\Support\Modules\ModuleServiceProviderDiscovery`, sin registro manual en `bootstrap/providers.php`. Vacío hasta el paso 1.1.
- `GET /api/health`, documentado en `apps/api/openapi.yaml`.
- Pest configurado (4 tests, 8 aserciones) y Larastan nivel 6, ambos en verde.
- `routes/web.php` vaciado y `resources/views/welcome.blade.php` eliminada: backend puramente API (`INV-006`).

### `compose.yaml` → 0.2.0
Servicio `api` añadido al perfil reducido (`infra/containers/api/Containerfile`). Corregido un fallo propio de la imagen: purgar `libpq-dev`/`libzip-dev` con `--auto-remove` tras compilar las extensiones se llevaba las librerías compartidas en tiempo de ejecución (`libpq.so.5`, `libzip.so.4`) y `pdo_pgsql`/`zip` dejaban de cargar; el healthcheck no lo detectaba porque no toca la base de datos.

### `SYSADMIN.md` → 0.2.0
Documentado el servicio `api`: puerto, montaje de volumen, variables de entorno sobrescritas para resolución de nombres dentro de la red de contenedores.

---

## 2026-08-13 · Cierre de pasos 0.1, 0.2 y 0.3

### Nuevo: `LICENSE`
Propietaria, todos los derechos reservados. Titularidad jurídica definitiva pendiente de `OPEN-07`.

### Limpieza de 0.1
- Eliminado `SKILL.md` suelto en la raíz, duplicado de `.claude/skills/aislamiento-tenant/SKILL.md`.
- `.gitignore`: añadidos patrones de Python (`__pycache__/`, `*.pyc`, entornos virtuales) para `seed/`.

### `docs/SETUP-ENTORNO.md` → 1.3.0
Alta del MCP de GitHub con gestión segura del token (tres ámbitos de configuración, detección de token en claro en `~/.claude.json`), y cuatro pruebas de verificación del paso 0.2, incluida la prueba negativa de la Regla 0.

### Cierre de 0.2
Verificado con las cuatro pruebas de `docs/SETUP-ENTORNO.md` §7.4: MCP de GitHub confirmado creando y cerrando un issue de prueba. Pendiente sin resolver: `spec-writer` no aparece en la lista de subagentes disponibles de esta sesión pese a estar bien definido en `.claude/agents/spec-writer.md`.

### Nuevo: `compose.yaml`, `.env.example`, `SYSADMIN.md` → 0.1.0
Paso 0.3: perfil reducido (`postgres` + `redis` por defecto, `minio` tras `--profile full`), red externa `plataforma-net` sin destruir (`ADR-028`). Verificado arrancando ambos contenedores en estado `healthy`. `api`, `web` y el servicio de PDF quedan fuera a propósito: los dos primeros por los pasos 0.4/0.5, el tercero por no tener motor decidido.

---

## 2026-08-12 · Tarde

### `.gitignore` → corrección
- **Excluía `marketing/*.pdf`**, lo que habría dejado fuera del repositorio la propia presentación comercial. Ahora solo se ignoran los renders intermedios (`slide-*.jpg`) y `build/`.

### Nuevo: `docs/SETUP-ENTORNO.md` → 1.1.0
Guía completa de puesta en marcha: WSL2 con límite de recursos, claves SSH, GitHub, Podman con red externa, Node, PHP, Claude Code, repositorio con ramas protegidas, plugins y MCP. Con lista de comprobación y problemas frecuentes.
- **1.1.0**: punto 6.3 reescrito con el árbol completo de los 53 ficheros, tabla de qué no se sube y verificación de recuento.

### Nuevo: `marketing/`
Presentación comercial de 15 diapositivas. Nombre de marca **provisional**.

### `PLAN-IMPLEMENTACION.md` → 2.2.0
- Paso **0.10f** (presentación comercial) marcado como completado.
- Nuevo paso **0.11b**: web publicitaria.
- Nuevo paso **0.11c**: identidad de marca, bloqueante de la web.

### `README.md` → 2.1.0
- Índice ampliado con la guía de entorno, el generador y marketing.

---

## 2026-08-12

### `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` → 3.1.0
- **`ADR-032`**: fuente única de autorizaciones de recogida de menores. El concepto estaba definido dos veces —en `REQ-PRL-004` (fase 3) y en `REQ-TRAN-005` (fase 2)— con listas separadas que podían divergir.
- Nuevo **`REQ-FAM-UNIT-005`**: lista maestra de personas autorizadas, con foto y documento, en fase 1.
- `REQ-PRL-004` reducido al proceso operativo de entrega y **adelantado a fase 1**.
- `REQ-TRAN-005` pasa a consumir la lista maestra.

### `PLAN-IMPLEMENTACION.md` → 2.1.0
- Nuevo paso **1.14b**, marcado como crítico.

### Skills
- `datos-personales` → 1.1.0: sección de autorizaciones de recogida.

### `seed/`
- Generador de datos sintéticos ejecutable, con verificador. Tres centros generados.
- Autorizaciones de recogida trasladadas de la suscripción de transporte a la unidad familiar.

---

## 2026-08-11 · Tarde

### `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` → 3.0.0

Versión mayor: cambia el entorno de trabajo y se reordena una fase.

- **`REQ-TRAN` (transporte escolar) reescrito**: de 3 requisitos genéricos a 12. Reubicado de COULD/fase 4 a **SHOULD/fase 2** (`ADR-031`). Incorpora autorizaciones de recogida, registro de subida y bajada con alerta de discrepancia, acompañante de ruta, certificación negativa del RCDS con bloqueo, empresa como encargado de tratamiento e integración en la factura mensual.
- **Nuevo módulo `REQ-SEED`** (datos de demostración), MUST de fase 1: tres centros ficticios de régimen distinto, entre 300 y 1.200 alumnos, plantilla completa de personal, convención de datos sintéticos y bloqueo en producción.
- `ADR-030`: entorno de desarrollo en WSL2 y separación respecto al alojamiento.
- `ADR-031`: alcance y fase del transporte escolar.
- Cerrada `OPEN-06` (titularidad de la infraestructura). Abierta **`OPEN-11`**: dónde se aloja el piloto.
- Total: **53 módulos, 31 ADR**.

### `CLAUDE.md` → 2.0.0
- Desarrollo en WSL2 con perfil reducido.
- **Prohibición explícita de datos reales en desarrollo**, sin excepción.
- Convención de datos sintéticos de `REQ-SEED-005`.

### `ARCHITECTURE.md` → 2.0.0
- Etapa E0 pasa a WSL2; nueva etapa E0b para el piloto.
- Tabla de recursos de desarrollo con límite de `.wslconfig` y perfil reducido.
- Advertencia de que las mediciones de rendimiento en el equipo personal son orientativas.

### `PLAN-IMPLEMENTACION.md` → 2.0.0
- Paso 0.3 reescrito para WSL2.
- Paso 0.10 pasa a ser la decisión de alojamiento del piloto (`OPEN-11`).
- Nuevo paso **1.15b**: generador de datos de demostración.
- `REQ-TRAN` movido a fase 2, inmediatamente después del módulo económico.
- Fase 1: 17 módulos.

### `README.md` → 2.0.0
- Regla 0: ningún dato real en desarrollo.
- Tabla de versiones y bloqueantes actualizados.

---

## 2026-08-11 · Mañana

### `docs/REQUISITOS-PLATAFORMA-EDUCATIVA.md` → 2.6.0
- `ADR-028`: topología de red y dependencias entre contenedores.
- `ADR-029`: identificador público ULID y convenciones de tipos en PostgreSQL.
- Ambos en fichero propio, estrenando la regla de `ADR-026`.
- Nuevas decisiones abiertas `OPEN-06` a `OPEN-10`.

### `CLAUDE.md` → 1.2.0
- Podman en lugar de Docker.
- Reglas de red y dependencias de contenedores.
- Convenciones de esquema de `ADR-029`.
- ADR `001`-`027` canónicos en la sección 18; del `028` en adelante, fichero propio.

### `ARCHITECTURE.md` → 1.2.0
- `ADR-027`: Podman sobre RHEL 10 en VM VMware.
- `ADR-028`: red y dependencias.
- Sección 4.3 de red entre contenedores.
- Tabla de dimensionado para host único.

### `PLAN-IMPLEMENTACION.md` → 1.1.0
- Corregido el conteo de módulos de fase 1: son 16, no 9. Estimación revisada a 6-8 meses.
- Nuevos pasos 0.10b a 0.10e: dominio y DNS, correo transaccional, destino de copias, staging.
- Nuevos pasos 0.12 (marco legal del proveedor) y 0.13 (plantillas de documentación).

### `docs/SETUP-CLAUDE-CODE.md` → 1.2.0
- Evaluación de MCP: se adopta Context7; se descartan Filesystem, Laravel Codebase MCP y Figma; se aplazan Sentry y Kubernetes.
- Restricción de solo lectura y fuera de producción para el MCP de PostgreSQL.
- Adopción de `timescale/pg-aiguide`.
- 10 skills propias y regla de contención.

### `README.md` → 1.1.0
- Creado como punto de entrada e índice.
- Tabla de versiones de documentos.

### Skills
| Skill | Versión |
|-------|---------|
| `aislamiento-tenant` | 1.0.0 |
| `contenedores-y-red` | 1.0.0 |
| `migracion-segura` | 1.0.0 |
| `postgres-rendimiento` | 1.1.0 (convenciones de `ADR-029`) |
| `depuracion` | 1.0.0 |
| `permisos-y-roles` | 1.0.0 |
| `datos-personales` | 1.0.0 |
| `modulo-nuevo` | 1.0.0 |
| `i18n-cuatro-idiomas` | 1.0.0 |
| `cierre-de-sesion` | 1.0.0 |

---

## Anterior

- **2.5.0** · Stack cerrado: Laravel + Vue 3/TS + PostgreSQL. `ADR-023` a `ADR-026`. Cerradas `OPEN-01` a `OPEN-05`.
- **2.4.0** · MFA por rol, módulo de copias de seguridad, despliegue sin interrupción.
- **2.3.0** · Backoffice de Super Administrador.
- **2.2.0** · Primer ciclo de Infantil 0-3, régimen por etapa, cuatro idiomas.
- **2.1.0** · Segmento concertados de Madrid, posicionamiento frente a Raíces.
- **2.0.0** · Reorganización para implementación asistida por IA. 22 módulos nuevos.
- **1.2.0** y anteriores · Versiones iniciales del documento de requisitos.
