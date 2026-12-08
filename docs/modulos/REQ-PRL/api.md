# REQ-PRL · Puerta y entrega de menores · API

> **Origen del contenido.** Traslado **sin cambios de contenido** (salvo las secciones de implementación de `1.14b-b`, que son nuevas) de lo marcado `prl` en `docs/modulos/REQ-FAM-UNIT/` (especificación del paso `1.14b`, aprobada el 2026-10-29), tal como exige `ADR-068 §5.1`. La numeración de IDs (`RN-PRL-*`, `CA-PRL-*`, `OPEN-*`, secciones `§21.x`/`§8.x`) se conserva tal cual para que las referencias cruzadas existentes sigan siendo válidas. Las referencias a `§N` sin más indican la sección de `REQ-FAM-UNIT/funcional.md`, `datos.md`, `api.md`, `permisos.md` u `operacion.md` del fichero homónimo de ese módulo.

### 8.4 Puerta (`prl`, `1.14b-b`)

| Verbo y ruta | Permiso | Respuesta | Errores propios |
|---|---|---|---|
| `GET /door/students?q=` | `entrega_menor.leer` | 200 colección (máx. 20, sin paginar): `student_person`, `display_name`, `family_unit_code`. `q` de 2 a 100 caracteres | 422 |
| `GET /door/students/{studentPersonPublicId}/pickup-list` | `entrega_menor.leer` | 200 `{ data: [PickupListEntry], meta: { as_of, protocol_available } }`; lectura auditada con finalidad `puerta` y límite | 404, 429 |
| `POST /student-movements` | `entrega_menor.crear` | 201 `StudentMovement`; con `Idempotency-Key` repetida, la respuesta original | 422 `prl.movement.person_not_authorized`, `prl.movement.verification_requires_document`, `prl.movement.reason_required`, `validation.*`; 409 `idempotency_mismatch` |
| `GET /student-movements` | `entrega_menor.leer` | 200 colección, cursor `(occurred_at DESC, id DESC)`; filtros `student_person`, `date`, `direction`, `off_schedule` | 422 |
| `GET /student-movements/{id}` | `entrega_menor.leer` | 200 | 404 |
| `POST /pickup-alerts` | `alerta_entrega.crear` | 201 `PickupAlert` con `protocol` (texto del centro o mínimo del producto, `OPEN-FAM-UNIT-40`) y los teléfonos del principal y del contacto de emergencia | 404 (alumno), 422 |
| `GET /pickup-alerts` | `alerta_entrega.leer` | 200 colección (página); filtros `status`, `date`, `student_person` | 422 |
| `GET /pickup-alerts/{id}` | `alerta_entrega.leer` | 200 | 404 |
| `PATCH /pickup-alerts/{id}` | `alerta_entrega.actualizar` | 200: `principal_contacted_at`, y cierre con `resolution` (+ `resolution_notes`) | 404, 409 `prl.alert.closed` |

`POST /student-movements` cuerpo:

```json
{
  "student_person": "01JB…30",
  "direction": "salida",
  "picked_up_by": "01JB…50",
  "verification_method": "foto",
  "delivered_by": null,
  "off_schedule": false,
  "off_schedule_reason": null,
  "notes": null,
  "corrects": null,
  "correction_reason": null
}
```

El servidor resuelve `basis` y la referencia (vínculo o autorización) con `AuthorizedPickupList` **en la transacción** (`RN-PRL-02`); el cliente no los envía. `delivered_by` nulo = quien registra; si se indica, debe ser un usuario vivo y activo del centro.

**Representaciones**: `StudentMovement` = `public_id`, `student_person`, `direction`, `off_schedule`, `off_schedule_reason`, `notes`, `picked_up_by` (`person` + `display_name`), `basis`, `verification_method`, `delivered_by`, `recorded_by`, `corrects`, `occurred_at`. `PickupAlert` = `public_id`, `student_person`, `student_display_name`, `kind`, `presenter_description`, `status`, `raised_by`, `raised_by_display_name`, `raised_at`, `principal_contacted_at`, `resolution`, `resolution_notes`, `resolved_by`, `resolved_by_display_name`, `resolved_at`. **Enmienda 2026-11-03 (`1.14b-c2`)**: los tres `*_display_name` se añaden (compatible hacia atrás) para que la interfaz muestre nombres y no `public_id`; solo el nombre visible (sin documento, teléfono ni fecha de nacimiento), resuelto por lote por `Core\Domain\PersonDirectory`/`UserDirectory` (`INV-007`, una consulta por tipo, sin N+1), vacío si la persona o el usuario está borrado y `resolved_by_display_name` `null` mientras la alerta está abierta. Permisos sin cambios; la auditoría de lectura cambia por la enmienda del 2026-11-04 (siguiente punto).

### 8.5 Paginación y orden (filas de `prl`)

| Listado | Paginación | Orden |
|---------|-----------|-------|
| `GET /pickup-lists/{…}`, `GET /door/…/pickup-list` | Sin paginar | Tutores primero, después terceros y puntuales, por `display_name` |
| `GET /door/students` | Máx. 20, sin paginar | Coincidencia de prefijo, después `display_name` |
| `GET /student-movements` | Cursor | Fijo |
| `GET /pickup-alerts` | Página | `raised_at` desc |

### 8.6 Errores (filas de `prl`)

`prl.movement.person_not_authorized` (`422`, campo `picked_up_by`; el mismo cuerpo para «no figura», «excluida por revocación» y «la persona no existe»), `prl.movement.verification_requires_document` (`422`, campo `verification_method`), `prl.movement.reason_required` (`422`, campo `off_schedule_reason` o `notes`), `prl.alert.closed` (`409`, campo `status`), `prl.idempotency_mismatch` (`409`, campo `idempotency_key`). Códigos de forma (`422`, `prl.validation.*`): `required`, `reference_invalid`, `enum_invalid`, `text_invalid`, `boolean_invalid`, `datetime_invalid`, `student_not_found`, `user_not_found`, `reference_not_found`, `entry_without_pickup`, `off_schedule_reason_unexpected`, `cursor_invalid`, `idempotency_key_invalid`, `field_not_editable`, `notes_without_resolution`, `empty_body`, `contact_time_out_of_range`. Los mensajes son las claves `lang/*/prl.php`.

### 8.7 Implementación de `1.14b-b`

> **Estado**: **IMPLEMENTADA** (2026-11-02). OpenAPI en `apps/api/openapi/paths/prl.yaml` (y los esquemas `StudentMovement`, `PickupAlert`, `DoorStudent`, `DoorPickupList`... de `openapi/components.yaml`); decisiones de detalle en `funcional.md` (`DP-1` a `DP-10`). Rutas con la cadena `RequireAuthenticatedUser` → `module-enabled:prl` → `permission:<código>`; ningún permiso de `prl` admite ámbito distinto de `todos`.

- **`Idempotency-Key`** (`POST /student-movements`, `POST /pickup-alerts`): opcional, de 1 a 128 caracteres ASCII visibles, por usuario que registra (`funcional.md DP-4`). Repetición con el mismo cuerpo: `201` con el recurso original y `Idempotency-Replayed: true`.
- **`StudentMovement`** añade `correction_reason` (`DP-7`). **`PickupAlert`** añade, en el alta y en el detalle **mientras está abierta**, `protocol` y `contacts` (`{ principal_phone, emergency_phone }`, calculados al leer, `DP-5`); el listado y la alerta cerrada no los llevan teléfonos.
- **`GET /door/students/{studentPersonPublicId}/pickup-list`**: lectura auditada de `fam_unit` con finalidad `puerta` (una fila `read` por consulta, `CA-PRL-010`) y el cubo de lectura compartido de `RN-FAM-UNIT-93` (`429` con `Retry-After`); `Cache-Control: no-store`; `404` si el alumno no existe o es de otro centro.
- **`GET /door/students?q=`**: de 2 a 100 caracteres (`422` fuera de rango), máximo 20 resultados, por comienzo de nombre o apellidos sin distinguir mayúsculas.
- **`GET /student-movements`**: cursor opaco y cifrado ligado a los filtros y al centro (`422` si no corresponde); `limit` de 1 a 200 (por defecto 50). **`GET /pickup-alerts`**: página de 25 por defecto (máximo 100).
- **No existen** `PATCH`/`DELETE` de movimientos (`405`) ni `DELETE` de alertas (`405`): son evidencia.
- **Protocolo**: en `1.14b-b` solo existe el **texto mínimo fijo** del producto (`funcional.md DP-5`); el texto propio del centro (`OPEN-FAM-UNIT-40`) sigue abierto.
- **Lecturas con datos de personas** (`funcional.md DP-11`, decisión del usuario del 2026-11-02): `POST /pickup-alerts`, `GET /pickup-alerts` (**enmienda 2026-11-04**: el listado devuelve nombres; una fila `puerta_alerta` si hay resultados, `entries` = alertas de la página), `GET` y `PATCH /pickup-alerts/{id}` (alerta abierta), `GET /student-movements` y `GET /student-movements/{id}` escriben una fila `read` sin valores y consumen el cupo de lectura de `prl` (`429` con `Retry-After`).
- **Parámetros de ruta**: en código y en OpenAPI `{studentPersonPublicId}` (`ADR-051 §5.2`); el texto de `§8.4` escribe `{student_person}` por herencia de la especificación.

### 8.8 Entrega `1.14b-d1` — APROBADA (2026-11-04); bloqueo implementado en el tramo T2

> **Estado**: **APROBADA** (`OPEN-PRL-04` A) e **implementada** en el tramo T2: `StudentMovementService` y `PickupAlertService` bloquean con `FOR SHARE` antes de decidir y responden `503 prl.errors.busy` (`apps/api/app/Modules/Prl/Application/LockedTransaction.php`; el código viaja en `detail`, sin campo, como `prl.errors.read_rate_limited`; `ApiException::unavailable()` admite ahora una clave de `detail` opcional). `OPEN-PRL-03`: **no implementado** (se deja `C`: `Core\Domain` no ofrece comprobar el permiso de otro usuario por interfaz). **Ningún *endpoint* nuevo** ni cambio de cuerpo o representación. Cambia el comportamiento interno de dos *endpoints* de escritura (`funcional.md RN-PRL-12` a `-16`) y aparece una respuesta nueva (`OPEN-PRL-04`).

| *Endpoint* | Cambio |
|------------|--------|
| `POST /student-movements` | Recomprobación con bloqueo del alumno y, en una salida, de la persona que recoge y de las filas de `fam_unit` que la sostienen (`RN-PRL-12`). Respuestas sin cambio (`201`, `422 person_not_authorized`, `422 student_not_found`, `409 idempotency_mismatch`) más la de `OPEN-PRL-04` |
| `POST /pickup-alerts` | Bloqueo del alumno antes del `INSERT` (`OPEN-FAM-UNIT-51`): `404` también si se borra concurrentemente. Más la respuesta de `OPEN-PRL-04` |
| `PATCH /pickup-alerts/{id}` | Sin cambio de contrato; ya bloquea con `FOR UPDATE` (`DP-6`). El disparador de `RN-PRL-17` no es alcanzable por la API |
| `DELETE /pickup-alerts/{id}` | Sigue sin existir (`405`); además, el motor lo impide (`RN-PRL-18`) |

**Respuesta nueva (`OPEN-PRL-04` A, aprobada)** [DERIVADA]: `503` con `Retry-After: 1` y error `prl.errors.busy` (sin campo) cuando no se obtiene el bloqueo en `prl.lock_timeout_ms` o se agotan los reintentos por interbloqueo. No se escribe nada; una repetición con la misma `Idempotency-Key` se trata como petición nueva. Se documenta en `apps/api/openapi/paths/prl.yaml` para los dos `POST`, y la clave en `lang/{es,en,de,fr}/prl.php`.

**`delivered_by`** (`OPEN-PRL-03`): **no implementado** (`OPEN-PRL-03` quedó en C); la alternativa A habría sido `422 prl.validation.delivered_by_not_permitted` (campo `delivered_by`) cuando el usuario indicado no tiene `entrega_menor.crear`.

### 8.9 Paso `1.14c` (salida autónoma) — **APROBADA** (2026-12-08)

> **Estado**: **APROBADA** por el usuario el 2026-12-08 (`funcional.md`, «Paso `1.14c`», apartado 12: todas A); las marcas [DERIVADA] P2 a P5 que se citan abajo también están aprobadas. `§8.9.1` y `§8.9.2` implementadas (`1.14c-a`, tramo T2; OpenAPI en `apps/api/openapi/paths/fam-unit.yaml`); `§8.9.3` implementada (tramos T3a y T3b; `autonomous_exit_authorization` la resuelve `AuthorizedPickupList::autonomousExitPublicIds()`, `funcional.md` «Paso `1.14c`» §7). Convenciones de `ADR-038`: prefijo `/api/v1`, `public_id` en rutas y cuerpos, errores con `errors[].code` y `params`, cursor o página según tabla. Cadena de *middleware* de cada ruta: `RequireAuthenticatedUser` → `module-enabled:<módulo>` → `permission:<código>` (`AR-07a`, `AR-07b`). Todos los permisos nuevos son de ámbito `todos` (sin entrada nueva en `AR-10`). Las rutas de `fam_unit` se documentan aquí hasta la aprobación y después se trasladan a `REQ-FAM-UNIT/api.md §8`.

#### 8.9.1 `fam_unit`: autorizaciones de salida autónoma

| Verbo y ruta | Permiso | Respuesta | Errores propios |
|---|---|---|---|
| `GET /autonomous-exit-authorizations?student_person=&status=` | `salida_autonoma.leer` | 200 colección, página (25 por defecto, máximo 100), orden `created_at` desc; `status` ∈ `vigente`, `retirada` | 422 |
| `GET /autonomous-exit-authorizations/{publicId}` | `salida_autonoma.leer` | 200 `AutonomousExitAuthorization` | 404 |
| `POST /autonomous-exit-authorizations` | `salida_autonoma.crear` | 201 | 422 `fam_unit.autonomous_exit.guardian_not_eligible` (campo `authorized_by`, cuerpo idéntico para sus tres causas), `fam_unit.autonomous_exit.student_not_eligible` (campo `student_person`, `params.reason` ∈ `not_student`, `no_stage`, `first_cycle`, `no_rule`), `fam_unit.autonomous_exit.text_not_published` (campo `terms_version`), `fam_unit.validation.*`; 409 `fam_unit.autonomous_exit.already_active` ([DERIVADA] **aprobada** 2026-12-08, P2). `params.reason`: [DERIVADA] **aprobada** 2026-12-08, P3 |
| `POST /autonomous-exit-authorizations/{publicId}/withdrawal` | `salida_autonoma.actualizar` | 200 con `withdrawn_at`, `withdrawn_by` | 404; 409 `fam_unit.autonomous_exit.invalid_transition`; 422 (`notes` > 500) |

Cuerpo de alta:

```json
{
  "student_person": "01JB…30",
  "authorized_by": "01JB…41",
  "terms_version": "01JB…77",
  "channel": "presencial",
  "valid_from": "2026-12-09",
  "valid_until": null
}
```

`authorized_by` es el `public_id` del **tutor** (faceta `guardians`); el servidor resuelve su vínculo con el alumno. `valid_from` por defecto, hoy en la zona del centro; no puede ser anterior a hoy [DERIVADA, **aprobada** 2026-12-08, P4]: `422 fam_unit.autonomous_exit.valid_from_in_past` en `valid_from` (código **aprobado** por el usuario el 2026-12-08). `terms_version` es obligatorio: versión publicada de `autorizacion_salida_autonoma` (`OPEN-PRL-08` A).

**Representación `AutonomousExitAuthorization`**: `public_id`, `student_person`, `student_display_name`, `authorized_by` (`public_id` del tutor) y `authorized_by_display_name`, `terms_version` (`public_id`, `version`), `channel`, `valid_from`, `valid_until`, `status` (`vigente` o `retirada`; **no** dice si hoy puede salir: eso depende de la edad y la etapa y solo lo dice la puerta), `recorded_by`, `created_at`, `withdrawn_at`, `withdrawn_by`, `withdrawal_notes`. Sin fecha de nacimiento ni etapa. Nombres resueltos por lote (`PersonDirectory`, `UserDirectory`), sin N+1.

#### 8.9.2 `fam_unit`: reglas de edad

| Verbo y ruta | Permiso | Respuesta | Errores propios |
|---|---|---|---|
| `GET /autonomous-exit-age-rules` | `regla_salida_autonoma.leer` | 200 colección sin paginar (una fila por etapa con regla) | — |
| `PUT /autonomous-exit-age-rules` (cuerpo: `stage`, `min_age_years`) | `regla_salida_autonoma.actualizar` | 200 (crea o actualiza; idempotente por naturaleza) | 422 `fam_unit.autonomous_exit.stage_not_allowed` (`infantil`, por `OPEN-PRL-06` A, o código desconocido), `fam_unit.validation.integer_out_of_range` (`min_age_years` fuera de 1-18) |
| `DELETE /autonomous-exit-age-rules/{publicId}` | `regla_salida_autonoma.actualizar` | 204 (borrado lógico) | 404 |

Rutas cambiadas por decisión del usuario el 2026-12-08: las aprobadas (`…/{stage}`) incumplían `ADR-051`. La representación de la regla incluye `public_id`.

`{stage}` es un código del catálogo, no un `public_id` (precedente de claves de catálogo, `ADR-051`). Representación: `stage`, `min_age_years`, `updated_at`, `updated_by`.

#### 8.9.3 `prl`: cambios

| *Endpoint* | Cambio |
|------------|--------|
| `POST /student-movements` | Campo nuevo **opcional** `exit_mode` ∈ `acompanada` (por defecto) / `autonoma`. Con `autonoma`: `direction` debe ser `salida` (`422 prl.validation.autonomous_requires_exit`), `picked_up_by` y `verification_method` deben faltar (`422 prl.validation.autonomous_with_pickup`); recomprobación con bloqueo (`RN-PRL-26`, `-28`); no autorizado ⇒ `422 prl.movement.autonomous_exit_not_authorized` (campo `exit_mode`, cuerpo único). Persona que no es alumno ⇒ `422 prl.validation.student_not_found` (`RN-PRL-30`). Sin `exit_mode`, idéntico a `1.14b` |
| `GET /door/students?q=` | Solo personas con faceta de alumno viva (`OPEN-PRL-07` A, `ADR-092`) |
| `GET /door/students/{studentPersonPublicId}/pickup-list` | `meta.autonomous_exit_allowed` (booleano); `404` si la persona no es alumno |
| `POST /pickup-alerts` | `404` si la persona no es alumno |
| `GET /student-movements[/{id}]` | `StudentMovement.basis` puede valer `autonoma`, con `picked_up_by` y `verification_method` nulos y `autonomous_exit_authorization` (`public_id` de la autorización que la respalda, también si después se retira; `null` en cualquier otro movimiento) [DERIVADA, **aprobada** 2026-12-08, P5: la representación sigue sin exponer las referencias internas de `DP-7`; esta sí, porque no es un dato judicial y la familia la firmó] |

Errores nuevos de `prl` (y sus claves en `lang/{es,en,de,fr}/prl.php`): `prl.movement.autonomous_exit_not_authorized`, `prl.validation.autonomous_requires_exit`, `prl.validation.autonomous_with_pickup`, `prl.validation.exit_mode_invalid`. Respuestas transitorias sin cambio: `503 prl.errors.busy` (`OPEN-PRL-04`), `429` (cupo). OpenAPI en `apps/api/openapi/paths/prl.yaml` y `fam-unit.yaml`, con los esquemas nuevos en `components.yaml`.
