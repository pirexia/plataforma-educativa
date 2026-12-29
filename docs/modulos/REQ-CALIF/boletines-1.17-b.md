# REQ-CALIF · Boletines `1.17-b`: revisión de vigencia y detalle ejecutable

> **Estado**: **APROBADO** (2026-12-28, el usuario). `OPEN-CALIF-61` = A (`1.17-b2` espera a `1.22`); `OPEN-CALIF-62` = A. Contrasta `1.17-b` (`funcional.md §1.1`, `§4.8`, `RN-CALIF-59`/`-60`, `§10.1`, `§11.5`) con el código de `develop` tras `1.17-a`. No reabre `OPEN-CALIF-25` ni `-26`, ni `ADR-079`/`ADR-082`. Lo marcado **[DERIVADA]** se deduce de una regla vigente o del código y se aprueba con este documento.
>
> **Clasificación del paso: crítico** (`ADR-069 §4.2`): tabla nueva con RLS, permiso y resolutor de ámbito, *endpoints* de autorización, datos de menores y aviso a terceros.
>
> **Numeración**: los criterios van de `CA-CALIF-180` en adelante, porque `080`-`099` ya están usados en `interfaz-1.16-d.md` (`090`-`092` están además repetidos en `boletines-1.17.md`).

## 1. Requisitos previos

| Previo | Estado |
|---|---|
| Emisión y descarga (`1.17-a`), servicio `pdf` (`P`) | Implementados |
| Motor de avisos (`ADR-079`, `1.19a`) | Implementado: `Core\Domain\Notifier`, tipos declarados en el descriptor, cola `notify`. Precedente: aviso de faltas (`NotifyGuardiansOfUnjustifiedAbsences`) |
| Firma N1 (`ADR-082`) | Aceptado. No hay servicio común de evidencias: este paso guarda la suya con el contenido de `ADR-082 §4.5` |
| Reautenticación (`OPEN-FIRMA-06`) | **Decidida (2026-11-12)**: obligatoria solo en las filas marcadas de `ADR-082 §4.1` y configurable en el resto. La del boletín **no está marcada**: aquí no se exige ni se construye la opción; se registra `reauthenticated = false` |
| Pantalla de familia con boletines (`1.22`) | **No existe** (`OPEN-CALIF-61`) |

## 2. Qué existe y qué falta

| # | Pieza | Código actual | Falta |
|---|---|---|---|
| B1 | Ajuste `tutor_validation_required` | `report_card_settings` solo tiene `footer_translations`; `GET`/`PATCH` existen | Columna, petición, respuesta y servicio (hoy un `PATCH` sin pie no escribe nada) |
| B2 | `report_card_validations` | No existe | Tabla, modelo y auditoría |
| B3 | `boletin.firmar` | `CalifServiceProvider` solo declara `leer` y `crear` | Declararlo (`todos`, `grupo`); sembrarlo a `administrador_centro` (`todos`) y `tutor_grupo` (`grupo`), en `calif:grant-permissions` y en centros nuevos |
| B4 | *Endpoints* de validación (`api.md §5`) | No existen | Los dos |
| B5 | Freno a publicar | `publish()` y `publishPeriod()` solo miran el cierre | `409 calif.conflict.report_cards_not_validated` |
| B6 | Visibilidad familiar | El resolutor `unidad_familiar` mira cierre, publicación y fecha; no la validación | P1 |
| B7 | Evento `GroupEvaluationPublished` | `markPublished()` no emite nada | Evento y *listener* (`-b2`) |
| B8 | Tipo de aviso | El descriptor de `calif` no declara `notification_types` | `-b2` |
| B9 | Pantallas | Ninguna ruta, cliente ni tipo de boletines en `apps/web` | `calif-report-cards` y `calif-report-settings` |
| B10 | Campos para la interfaz | El boletín no trae nombre de grupo ni de evaluación, validación ni vigencia; la evaluación no dice si se puede emitir o validar | P9 |

**Otros módulos**: no hay que modificar `inf` ni `alum`; bastan los contratos existentes. Ficheros compartidos con posible conflicto de texto con otros hilos: `ProvisionTenantDefaults.php`, mapa de `AR-10`, `e2e-real-alum.sh` y `e2e-real-esperados.json`.

## 3. Huecos en las reglas aprobadas

1. **`RN-CALIF-59` se puede eludir.** Solo frena la publicación. Si se publica sin boletines emitidos, o se reemite después de publicar, la familia vería al momento un boletín sin validar. → P1.
2. **Activar la opción a mitad de curso** haría desaparecer boletines ya entregados. → P2.
3. **La validación no puede ir impresa en el PDF.** El contenido decidido en `OPEN-CALIF-23` preveía una línea de validación, pero la validación es posterior al PDF y este no se modifica (`RN-CALIF-59`, `ADR-082 §4.6`). → `OPEN-CALIF-62`.
4. **`calif-report-cards` con `boletin.leer`** (`§10.1`) dejaría entrar a las familias, que tienen ese permiso, en una pantalla del personal. Es el caso ya resuelto en `OPEN-CALIF-52`. → P8.
5. **El aviso lleva «enlace autenticado»** y no hay página a la que llevar a una familia. → `OPEN-CALIF-61`.

## 4. Precisiones [DERIVADA]

- **P1. La validación también condiciona la visibilidad.** Un boletín con `validation_required` y sin validación no lo devuelve el resolutor `unidad_familiar` (listado, detalle y descarga: `404`), aunque la evaluación esté publicada. El personal lo ve siempre.
- **P2. Instantánea.** `report_cards.validation_required` se fija al crear la emisión con el ajuste de ese momento. Cambiar el ajuste solo afecta a emisiones posteriores.
- **P3. Boletín vigente**: `generado` y `generated_at >= closed_at` de su evaluación `cerrada`. Solo se valida uno vigente con `validation_required`; si no, `409 calif.conflict.report_card_not_validatable`. Hay un boletín por idioma y cada uno se valida.
- **P4. Publicar.** Falla con `409 report_cards_not_validated` (`params.count`) si algún boletín vigente de la evaluación exige validación y no la tiene. **Sin boletines emitidos se puede publicar** (lectura literal de `RN-CALIF-59`: la condición es de los vigentes); los que se emitan después quedan ocultos por P1. La publicación por período no falla entera: omite esas evaluaciones y añade el recuento `not_validated`.
- **P5. Quién valida.** `boletin.firmar`; con solo `grupo`, exclusivamente los grupos de `tutoredGroupIdsFor` (tutor o cotutor), y fuera de ellos `404`. Un docente que da clase al grupo no valida. Basta **una** validación por boletín.
- **P6. Sin rechazo ni retirada.** Si el boletín está mal, se corrige y se reemite; el nuevo nace sin validar. Repetir la validación el mismo usuario devuelve `200` con la existente. En curso cerrado, `409` (`RN-CALIF-01`).
- **P7. Lote explícito.** La validación en bloque lleva la lista de `public_id` (1 a 100), todos de la evaluación de la ruta, para no validar nada que no estuviera en pantalla. Todo o nada: uno ajeno, `404`; uno no validable, `409`.
- **P8. Rutas de la SPA.** `calif-report-cards` exige `evaluacion.leer`; sin entrada de menú, se llega por el enlace «Boletines» de cada evaluación, visible solo con `boletin.leer`. Quien entre por URL sin `boletin.leer` ve el estado sin permiso y no se hace ninguna petición de boletines. `calif-report-settings` exige `configuracion_evaluacion.leer` y se enlaza desde `calif-config`.
- **P9. Campos aditivos de solo lectura.** Evaluación de grupo: `can_issue_report_cards` y `can_validate_report_cards`, calculados con la misma regla que aplica el servidor al escribir. Boletín, **solo para el personal**: `group_name`, `evaluation_period_name`, `current`, `validation_required`, `validated_at`, `validated_by_name`. A la familia no se le añade ninguno. Nunca se exponen la huella ni la clave del objeto.
- **P10. Efecto en el cierre de curso.** Una evaluación con boletines sin validar no se publica y, por `RN-CALIF-28`, impide cerrar el curso. Lo desbloquea administración, que valida con `todos`.
- **P11. Aviso** (`-b2`). Tipo `calif.boletin_disponible`, categoría `servicio_educativo`, prioridad `normal`, por aplicación y correo. Parámetro único: nombre de pila del alumno, que no va en el asunto. Sin notas, sin nombre de la evaluación y sin URL firmada. El enlace es una ruta interna de **listado**, nunca de un boletín concreto.
- **P12. Cuándo se avisa** (`-b2`). Cuando el boletín **pasa a ser visible** para la familia: al publicar, al terminar una emisión de una evaluación ya publicada o al validar después de publicar. Un aviso por tutor legal y alumno en cada publicación, aunque haya varios idiomas o se reemita; publicar de nuevo tras reabrir vuelve a avisar.
- **P13. Destinatarios** (`-b2`). Vínculo **activo** y representante legal, con usuario no retirado, releídos al ejecutar el trabajo; si la evaluación ya no está publicada, no se avisa. Sin `fam_unit` contratado, nadie. El fallo del aviso no revierte la publicación y su registro no lleva nombres.

- **P14. Vía de acceso de la sesión** **[DERIVADA]** (2026-12-28). `identification_method` sale de la sesión: el inicio de sesión guarda `pge_login_method` (`local`, `google`, `sso`) y `auth` lo expone a `calif` por el contrato `Auth\Domain\SessionLoginMethod` (`INV-007`). Una sesión abierta antes del despliegue no lo tiene: validar responde `409 calif.conflict.reauthentication_required` (volver a iniciar sesión) y no se registra ningún método inventado.
- **P15. Calidad y evidencia** **[DERIVADA]** (2026-12-28). `acting_as` es `tutor_grupo` si quien valida tutoriza el grupo, aunque tenga además `todos`; si no, `administracion`. `evidence_sha256` resume en JSON el centro y las columnas de la fila (salvo `id` y la propia huella), con el instante en UTC al segundo.
- **P16. Ajuste sin pie** **[DERIVADA]** (2026-12-28). `footer_translations` sigue `NOT NULL` y sin admitir `{}` (`ADR-062 §5.8`, `AR-16`): si la fila nace solo con el ajuste de validación, se guarda el idioma principal del centro vacío, que se lee como «sin pie».

## 5. Datos

**`report_card_settings`** (ampliación): `tutor_validation_required boolean NOT NULL DEFAULT false`.

**`report_cards`** (ampliación): `validation_required boolean NOT NULL DEFAULT false`. Los existentes quedan en `false`.

**`report_card_validations`** (nueva; sustituye a la propuesta de `datos.md §1.11`). Solo anexar, sin `updated_at` ni borrado lógico, RLS forzada, sin `UPDATE` ni `DELETE` para el rol de aplicación:

| Campo | Tipo | Nota |
|---|---|---|
| `id`, `public_id` | `bigint`, ULID | `public_id` único |
| `tenant_id`, `academic_year_id` | `bigint NOT NULL` | Con el disparador de curso cerrado del módulo |
| `report_card_id` | `bigint NOT NULL` | FK compuesta con `tenant_id` |
| `user_id`, `person_id` | `bigint NOT NULL` | Usuario y persona que validan |
| `acting_as` | `text NOT NULL`, `CHECK` | `tutor_grupo` o `administracion`: calidad en que actúa |
| `sha256` | `text NOT NULL` | Huella del PDF validado; la pone el servidor desde `report_cards` |
| `level`, `statement_version`, `locale` | `text NOT NULL` | `N1`; versión e idioma del texto aceptado |
| `identification_method` | `text NOT NULL` | Cómo se inició la sesión |
| `reauthenticated` | `boolean NOT NULL DEFAULT false` | Ver §1 |
| `ip_address`, `user_agent`, `request_id` | `inet`, `text` (≤ 512), `text` | Admiten nulo |
| `evidence_sha256` | `text NOT NULL` | Resumen de la propia evidencia (`ADR-082 §4.4`) |
| `occurred_at` | `TIMESTAMPTZ NOT NULL` | Instante del servidor |

- Único `(tenant_id, report_card_id, user_id)`, que sirve también para consultar por boletín.
- Auditoría `created` en la misma transacción, **sin** IP, agente de usuario ni huellas en los valores registrados (`changes`, `ADR-082 §4.10`); las columnas `ip_address` y `user_agent` de `audit_logs` las rellena la infraestructura como en cualquier entrada. Alias `report_card_validation`.
- Orden de bloqueo: curso → evaluación → boletín, el mismo que publicar y generar. Validar y reemitir a la vez no puede dejar validado un boletín sustituido.
- `AR-10`: se añaden el modelo y su servicio al mapa cerrado. **Aprobar esta especificación lo aprueba.**
- Migraciones *expand*: la versión anterior sigue funcionando. Conservación de IP y agente: `OPEN-FIRMA-08` (legal, antes de datos reales).

## 6. API

| Método y ruta | Permiso | Cuerpo | Respuesta |
|---|---|---|---|
| `POST /report-cards/{public_id}/validation` | `boletin.firmar` | `statement_version` | `201`; `200` si ya la había hecho |
| `POST /group-evaluations/{public_id}/report-card-validations` | `boletin.firmar` | `statement_version`, `report_cards[]` | `200` con `validated` y `already_validated` |
| `GET`/`PATCH /report-card-settings` | Los actuales | Añade `tutor_validation_required` | Añade el campo |

Errores: `403` sin permiso; `404` fuera de alcance; `409` de P3, `calif.conflict.report_cards_not_validated` y curso cerrado; `422` si `statement_version` no es la vigente o la lista no es válida; `429` con el límite de escrituras existente. OpenAPI y `api.md §5` se actualizan en la misma entrega.

**Texto de la acción** (es-ES, versión 1, tiene efecto jurídico): «He revisado este boletín y confirmo que puede entregarse a la familia.» Se traduce a en, de y fr con aviso al usuario (`ADR-097`) y queda pendiente de validación jurídica antes de datos reales.

## 7. Pantallas

Rigen las reglas de `interfaz-1.16-d.md §2`.

- **`calif-report-cards`** (de una evaluación de grupo):
  - **Emitir**: solo con `can_issue_report_cards`. Si ya hay boletines vigentes, la confirmación avisa de que se sustituyen y pierden su validación.
  - **Progreso**: recuentos de la emisión, consultados periódicamente solo mientras está abierta y la pestaña es visible.
  - **Lista** con `src/data-table`: alumno, idioma, estado, vigencia, validación (quién y cuándo) y motivo del fallo en texto traducido, no el código.
  - **Descargar**: petición por acción del usuario; la URL no se guarda ni se muestra. Cada descarga deja su registro de lectura.
  - **Validar** uno o los seleccionados: solo con `can_validate_report_cards`; el diálogo muestra el texto de la acción y el número de boletines. Si alguno exige validación y el usuario no puede validar, se explica quién puede.
- **`calif-report-settings`**: pie por idioma y opción de validación, con el texto «Se aplica a los boletines que se emitan a partir de ahora». Sin `configuracion_evaluacion.actualizar`, solo lectura.
- **Evaluaciones** (existente): enlace «Boletines»; al publicar, `409 report_cards_not_validated` muestra cuántos faltan y enlaza a la pantalla; al publicar un período se informa de `not_validated`.

## 8. Criterios de aceptación

`CA-CALIF-070` a `-073` siguen vigentes. Los que afecten al aviso se cumplen en `-b2`.

**`1.17-b1`**

- `CA-CALIF-180` — Dado un boletín que exige validación, emitido **después** de publicar, cuando el tutor legal lista, abre o descarga, entonces no aparece y obtiene `404`; tras validarlo, lo ve.
- `CA-CALIF-181` — Dado un boletín publicado con la opción desactivada, cuando el centro la activa, entonces la familia lo sigue viendo.
- `CA-CALIF-182` — Dado un docente que da clase al grupo sin tutorizarlo y tiene `boletin.firmar` en `grupo`, cuando valida, entonces `404` y no queda registro.
- `CA-CALIF-183` — Dado un lote con un boletín de otro grupo o no vigente, cuando se envía, entonces `404` o `409` y no se valida ninguno.
- `CA-CALIF-184` — Dado un boletín ya validado por el mismo usuario, cuando repite, entonces `200`, una sola fila y una sola entrada de auditoría.
- `CA-CALIF-185` — Dada una validación, cuando se consulta la auditoría, entonces consta el autor y en `changes` no aparecen IP, agente de usuario ni huellas (las columnas `ip_address` y `user_agent` de `audit_logs` son las comunes a toda entrada); y el rol de aplicación no puede modificar ni borrar la fila.
- `CA-CALIF-186` — Dado un período con una evaluación validada y otra no, cuando se publica en bloque, entonces se publica solo la primera y `not_validated` vale 1.
- `CA-CALIF-187` — Dado un boletín de otro centro, cuando se valida, entonces `404`.
- `CA-CALIF-188` — Dada una validación simultánea a una reemisión, cuando ambas terminan, entonces el boletín nuevo está sin validar y ninguna validación apunta a un boletín ya sustituido al registrarse (grupo `Concurrency`).
- `CA-CALIF-189` — Dado un usuario de familia con `boletin.leer`, cuando abre la URL de `calif-report-cards`, entonces no entra; dado personal sin `boletin.leer`, ve el estado sin permiso y no hay peticiones de boletines.
- `CA-CALIF-190` — Dado un usuario sin `can_issue_report_cards` o sin `can_validate_report_cards`, cuando abre la pantalla, entonces no se le ofrece esa acción.
- `CA-CALIF-191` — Dada una emisión abierta, cuando termina, entonces la lista se actualiza sola y cesan las consultas; con la pestaña oculta no se consulta.
- `CA-CALIF-192` — Dado un boletín `fallido`, cuando se muestra, entonces se lee un texto traducido y no el código interno.
- `CA-CALIF-193` — Dadas las dos pantallas en los cuatro idiomas, cuando se recorren con teclado y con la comprobación automática, entonces cumplen WCAG 2.2 AA y no hay literales sin traducir.

**`1.17-b2`**

- `CA-CALIF-194` — Dada una publicación con boletín visible, cuando se procesa, entonces cada tutor legal con vínculo activo recibe un aviso por alumno, sin notas ni URL firmada y sin el nombre en el asunto; un vínculo inactivo o no representante legal no recibe nada.
- `CA-CALIF-195` — Dado un boletín pendiente de validar, cuando se publica, entonces no se avisa; se avisa al validarlo. Reemitir después no repite el aviso.
- `CA-CALIF-196` — Dado un aviso recibido, cuando se sigue el enlace sin sesión, entonces se pide iniciar sesión y se llega al listado.
- `CA-CALIF-197` — Dada una evaluación reabierta antes de procesarse el trabajo, cuando se ejecuta, entonces no se avisa.

## 9. E2E real (suite `alum`) y su prueba de rotura

| *Spec* | Flujo | Debe fallar al romper |
|---|---|---|
| `alum-timetable-boletines-validacion-http-real.spec.ts` (`alum-http`, `-b1`) | Activar la opción; emitir; publicar da `409`; docente no tutor `404`; validar; publicar; la familia ve; reemitir y deja de ver hasta validar | (a) condición de validación del resolutor familiar; (b) comprobación al publicar; (c) `groupIdsFor` en lugar de `tutoredGroupIdsFor` |
| `alum-boletines-pantalla-real.spec.ts` (`alum-browser`, `-b1`) | El tutor abre desde Evaluaciones, emite, espera, descarga, valida y publica; ajuste desde su pantalla; la familia no entra | (d) ignorar `can_validate_report_cards`; (e) ruta con `boletin.leer` |
| `alum-timetable-boletines-aviso-http-real.spec.ts` (`alum-http`, `-b2`) | Publicar y comprobar aviso y correo del tutor legal; sin aviso a quien no lo es | (f) filtro de representante legal; (g) filtro de vínculo activo |

Condiciones: restaurar el ajuste del centro en `finally`. El *spec* existente de boletines agota el cupo de descargas del tutor legal compartido: el nuevo va antes o comprueba a la familia por listado y detalle. El de navegador va antes de `alum-group-change-real`, que cierra el curso. Respetar el límite de inicios de sesión por minuto. Registrar los *specs* en `e2e-real-alum.sh` y subir los recuentos de `e2e-real-esperados.json`. El S3 del proveedor no se prueba (`ADR-076 §2.3`).

## 10. Entregas y tramos

No cabe todo en tres tramos con el aviso incluido: se parte en dos entregas.

| Entrega | Tramo | Contenido | ¿Decisión pendiente? |
|---|---|---|---|
| `1.17-b1` | T1 | Migraciones, modelo, permiso y siembra, ajuste, instantánea, servicio y *endpoints* de validación, auditoría, `CA-182` a `-185`, `-187` | **No** |
| `1.17-b1` | T2 | Freno a publicar, resolutor familiar, campos de P9, OpenAPI, concurrencia, E2E HTTP, `CA-180`, `-181`, `-186`, `-188` | **No** |
| `1.17-b1` | T3 | Dos pantallas, cambios en Evaluaciones, traducciones, E2E de navegador, manuales, `CA-189` a `-193` | **No** |
| `1.17-b2` | T1 | Evento, tipo de aviso, *listener*, textos y E2E, `CA-194` a `-197` | **Sí: `OPEN-CALIF-61`** |

Con `OPEN-CALIF-61` = B, `-b2` necesita un segundo tramo. T1 no debe desplegarse sin T2: la opción podría activarse sin que frenara nada; van en el mismo PR.

**Despliegue de `-b1`**: migraciones, `platform:sync-registry` y `calif:grant-permissions`. Sin variables, colas ni tareas nuevas. **Reversión**: imagen anterior sin `migrate:rollback`; antes hay que comprobar si algún centro tiene la opción activa, porque la versión anterior **mostraría a las familias los boletines publicados y sin validar**.

## 11. Preguntas abiertas

### 11.1 Bloquea solo `1.17-b2`

**`OPEN-CALIF-61`. ¿A dónde lleva el enlace del aviso, si las familias no tienen pantalla de boletines hasta `1.22`?**

- **A (recomendada).** Aplazar `1.17-b2` hasta que `1.22` cree esa página. Hasta entonces no hay aviso. Es coherente con `OPEN-CALIF-52` y evita construir una pantalla que se rehará.
- **B.** Crear ahora una página mínima de familia (listar y descargar). El aviso sale completo ya, a cambio de un tramo más y de adelantar parte de `1.22`.
- **C.** Avisar sin enlace, como en las faltas. No cumple el «enlace autenticado» de `OPEN-CALIF-26` y avisaría de algo que la familia no puede abrir en la aplicación.

### 11.2 No bloquea

**`OPEN-CALIF-62`. ¿Dónde consta la validación del tutor, si no puede ir impresa en el PDF?**

- **A (recomendada, y lo que describe este documento).** En la plataforma, visible para el personal: quién y cuándo.
- **B.** Además, un justificante PDF aparte, cuando exista `REQ-DOC`. Es aditivo y se puede decidir después.
- **C.** Validar antes de generar el PDF para imprimirla. Cambia `RN-CALIF-59`: el tutor validaría datos, no el documento que recibe la familia.

## 12. No verificado

- Análisis por lectura del código; no se ha ejecutado ningún test, orden ni búsqueda global. Conviene confirmar con `grep` que `CA-CALIF-180`+ y `OPEN-CALIF-61`+ están libres.
- Que el inicio de sesión devuelva a la ruta pedida (`CA-CALIF-196`) y que la sesión permita conocer el método de identificación. Si no lo permite, `implementer` se detiene y lo reporta.
- Que el esquema de `Notifier` admita la clave de idempotencia por publicación, matrícula y destinatario de P12.
- La validez jurídica del texto de la acción y de la validación N1 (`ADR-082`, pendiente de asesoría antes de datos reales).

---

**¿Se aprueba esta especificación para pasar a implementación?** La aprobación de `1.17-b1` no necesita responder a las preguntas de §11.
