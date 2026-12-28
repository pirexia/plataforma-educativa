# REQ-FAM-UNIT · Modelo de datos

> **Estado**: **APROBADA por el usuario** (2026-10-26, todas las recomendaciones de `OPEN-FAM-UNIT-01..21` aceptadas tal cual; ver `funcional.md §13`). Las migraciones se escriben en `1.14-a`/`-b`/`-c` con `db-reviewer` obligatorio. **`1.14-a` implementada (2026-10-26)**: las cuatro tablas de §1.1 a §1.4 (migraciones `2026_10_26_100100` a `100500` de `apps/api/app/Modules/FamUnit/Database/migrations/`; la FK de `principal_guardian_id` va en la tercera, tras crear `guardians`). Índices de §3 no creados por redundantes: `funcional.md §15`, D-12. **Enmendada por `ADR-066` (ACEPTADA, 2026-10-27; `funcional.md §16`)**: desaparece `image_consents` (estado calculado en origen), `terms_versions` con `kind` se adelanta a `1.14-b`, y `consent_text_version_id` deja de ser condicional. **`1.14-c` IMPLEMENTADA (2026-10-28; migración `2026_10_28_100100_create_terms_acceptances_table` de `apps/api/app/Modules/FamUnit/Database/migrations/`; `funcional.md §19`)**, sin añadir nada a la tabla de §1.9 y con la política de auditoría `Selective` de §4 (`D-29`). **`1.14-b` IMPLEMENTADA (2026-10-27; migraciones `2026_10_27_100200` y `100300` de `apps/api/app/Modules/FamUnit/Database/migrations/`, y `2026_10_27_100100_widen_data_exports_kind_for_image_consents` de `Core`; `funcional.md §18`)**, aprobada por el usuario (`funcional.md §17`), con las condiciones previas a datos reales de `funcional.md §13`: §1.6 y §1.8, y el cambio de comportamiento sobre `legal_guardian_verified_at` de §1.4 (`RN-FAM-UNIT-74`), que no toca el esquema. La aprobación no añade tablas, columnas ni índices. Las tablas marcadas *condicionada* dependen de `OPEN-FAM-UNIT-05`; las marcadas con una entrega (`1.14-a`/`-b`/`-c`) siguen la partición propuesta en `funcional.md §1.2`. **Paso `1.14b`**: modelo de §8 **APROBADO** (2026-10-29, con `ADR-068` ACEPTADA); sin implementar.

Todas las tablas son **de tenant**, creadas con `TenantMigration::tenantTable()` (o `tenantTableAppendOnly()` donde se dice), que aporta `id bigint`, `tenant_id`, RLS `ENABLE` + `FORCE` con la política estándar, `UNIQUE (tenant_id, id)` y, en las ordinarias, `created_at`/`updated_at`/`deleted_at` (`TIMESTAMPTZ`) y `created_by`/`updated_by` (`ADR-033`, `ADR-034 §6`/`§7`). Solo se listan las columnas propias. Toda clave foránea a otra tabla de tenant es **compuesta** `(tenant_id, <columna>)` con `TenantMigration::tenantForeignId()` (`ADR-033 §6`). **Ninguna tabla lleva `academic_year_id`** (`ADR-034 §4`: la unidad familiar está expresamente entre las entidades que no dependen del curso), así que no aplica `AR-13` ni el disparador `academic_year_write_guard`. Ninguna usa `ON DELETE CASCADE`/`SET NULL`: las bajas son lógicas y se propagan en servicio, auditadas.

---

## 1. Entidades

### 1.1 `family_units` (`1.14-a`)

| Columna | Tipo | Nulo | Defecto | Descripción |
|---------|------|------|---------|-------------|
| `public_id` | `character(26)` ULID | No | — | `ADR-029` |
| `code` | `text` | No | — | Código único de la unidad en el centro (`REQ-FAM-UNIT-001`). Generación: `OPEN-FAM-UNIT-06`. `CHECK (length(code) BETWEEN 1 AND 40)` [DERIVADA] |
| `principal_guardian_id` | `bigint` | Sí | `NULL` | FK compuesta → `guardians`. Que sea tutor **de esta unidad** lo garantiza además el motor (`RN-FAM-UNIT-02`, issue #469): FK compuesta `(tenant_id, id, principal_guardian_id)` → `guardians (tenant_id, family_unit_id, id)` (con `UNIQUE (tenant_id, family_unit_id, id)` en `guardians`; la `id` de la unidad hace de `family_unit_id`), `MATCH SIMPLE`, así que `NULL` sigue permitido; migración `2026_10_27_100100`. Que el tutor esté **vivo** sigue validándose en servicio (una baja lógica conserva la fila) |

Restricciones: `UNIQUE (tenant_id, code) WHERE deleted_at IS NULL` (`RN-FAM-UNIT-01`).

**Dependencia circular de FK** (`family_units.principal_guardian_id` → `guardians`, `guardians.family_unit_id` → `family_units`): se crean las dos tablas y después se añade la FK de `principal_guardian_id` **en una migración aparte**, la tercera (`2026_10_26_100300_add_family_units_principal_guardian_foreign_key`), con su índice `(tenant_id, principal_guardian_id)`. No hace falta que sea `DEFERRABLE`: el principal siempre se designa después de crear el tutor, nunca en la misma sentencia.

### 1.2 `guardians` (`1.14-a`) — faceta de `people` (`ADR-034 §1`)

| Columna | Tipo | Nulo | Descripción |
|---------|------|------|-------------|
| `public_id` | ULID | No | |
| `person_id` | `bigint` | No | FK compuesta → `people` (tabla de `Core`; la FK en base de datos está permitida, la lectura va por la interfaz de `OPEN-FAM-UNIT-03`) |
| `family_unit_id` | `bigint` | No | FK compuesta → `family_units`. Un tutor pertenece a una sola unidad (`§16.2`, `RN-FAM-UNIT-11`) |

Restricciones: `UNIQUE (tenant_id, person_id) WHERE deleted_at IS NULL` (forma fijada por `ADR-034 §1` para toda faceta).

No guarda nombre, correo ni teléfono: son de `people`/`users` (`§16.3`, regla 1). El usuario del tutor se obtiene por la persona (`users.person_id`, único vivo por tenant, `ADR-034 §1`).

### 1.3 `family_unit_students` (`1.14-a`) — pertenencia del alumno

| Columna | Tipo | Nulo | Descripción |
|---------|------|------|-------------|
| `public_id` | ULID | No | Expuesto como identificador de la pertenencia en `DELETE /family-units/{id}/students/{membershipPublicId}` |
| `family_unit_id` | `bigint` | No | FK compuesta → `family_units` |
| `student_person_id` | `bigint` | No | FK compuesta → `people`. La persona del alumno (`funcional.md §7.4`, `OPEN-FAM-UNIT-01`) |

Restricciones: `UNIQUE (tenant_id, student_person_id) WHERE deleted_at IS NULL` (`RN-FAM-UNIT-20`).

Por qué tabla propia y no `students.family_unit_id`: `students` es de `ALUM` y no existe (C1). Si `1.15` prefiere la columna en su tabla, migrar esta pertenencia es *expand/contract* de una tabla pequeña; lo contrario (que `FAM-UNIT` escriba en una tabla de `ALUM`) violaría `INV-007`.

### 1.4 `guardian_student_links` (`1.14-a`) — vínculo tutor ↔ alumno

| Columna | Tipo | Nulo | Defecto | Descripción |
|---------|------|------|---------|-------------|
| `public_id` | ULID | No | — | |
| `guardian_id` | `bigint` | No | — | FK compuesta → `guardians` |
| `student_person_id` | `bigint` | No | — | FK compuesta → `people` |
| `relationship` | `text` | No | — | `CHECK IN ('padre','madre','tutor_legal','abuelo','apoderado','otro')` (`OPEN-FAM-UNIT-07`) |
| `is_legal_guardian` | `boolean` | No | `false` | Representación legal (patria potestad o tutela) [DERIVADA, `funcional.md §3.3`] |
| `legal_guardian_verified_at` | `TIMESTAMPTZ(6)` | Sí | — | Cuándo verificó el centro la representación. Solo cambia (junto con `_by`) en la transición `false → true` de `is_legal_guardian` o al crear el vínculo con `true`; reenviar `true` no la toca (`RN-FAM-UNIT-74`). Es el umbral de las decisiones de imagen que cuentan (`RN-FAM-UNIT-72`). Regla de servicio **ya cumplida por `GuardianLinkService` de `1.14-a`** (confirmada, cubierta por test de regresión), sin cambio de esquema en `1.14-a`. Precisión de microsegundos desde la migración `2026_11_05_100200` (issue #483), con el cast `MicrosecondDateTime` |
| `legal_guardian_verified_by` | `bigint` | Sí | — | FK compuesta → `users` |
| `access_level` | `text` | No | `'lectura'` | `CHECK IN ('lectura','lectura_escritura')` (`REQ-FAM-UNIT-001`). Valor por defecto: el más restrictivo [DERIVADA] |
| `restricted_categories` | `jsonb` | No | `'[]'` | Array de categorías restringidas. `CHECK (jsonb_typeof(restricted_categories) = 'array' AND restricted_categories <@ '["salud"]'::jsonb)` con el vocabulario de `OPEN-FAM-UNIT-07` |
| `is_emergency_contact` | `boolean` | No | `false` | `REQ-FAM-UNIT-002` |
| `status` | `text` | No | `'activo'` | `CHECK IN ('activo','revocado')` |
| `revocation_reason` | `text` | Sí | — | `CHECK (revocation_reason IN ('resolucion_judicial'))` |
| `revoked_at` | `TIMESTAMPTZ` | Sí | — | |
| `revoked_by` | `bigint` | Sí | — | FK compuesta → `users` |

Restricciones:

- `UNIQUE (tenant_id, guardian_id, student_person_id) WHERE deleted_at IS NULL` (`RN-FAM-UNIT-30`).
- `UNIQUE (tenant_id, student_person_id) WHERE is_emergency_contact AND status = 'activo' AND deleted_at IS NULL` (`RN-FAM-UNIT-31`: garantizado por índice, no por comprobación, porque dos peticiones simultáneas lo romperían).
- Coherencia de estado: `CHECK ((status = 'activo' AND revocation_reason IS NULL AND revoked_at IS NULL) OR (status = 'revocado' AND revocation_reason IS NOT NULL AND revoked_at IS NOT NULL))`.
- `CHECK (NOT (is_emergency_contact AND status = 'revocado'))`.
- `CHECK (legal_guardian_verified_at IS NULL OR is_legal_guardian)`.
- La guarda de autovínculo (`RN-FAM-UNIT-21`: la persona del tutor no es la del alumno) se valida en servicio: exigirla en base de datos requeriría desnormalizar `person_id` del tutor en el vínculo.

Al levantar una revocación, `revocation_reason`, `revoked_at` y `revoked_by` vuelven a `NULL`; el histórico de las dos transiciones queda en `audit_logs` con su autor y su instante (`CA-FAM-UNIT-035`).

**Efecto sobre `autonomous_exit_authorizations`** (`RN-FAM-UNIT-94`, `1.14d-a`): revocar el vínculo, quitarle `is_legal_guardian` o darlo de baja (o dar de baja a su tutor, `guardian_deleted`) pone `withdrawn_at`, `withdrawn_by` (el actor) y `withdrawal_notes` (`guardian_link_revoked`, `guardian_legal_representation_lost`, `guardian_link_deleted`) en las autorizaciones vivas que apuntan a él (`guardian_student_link_id`), en la misma transacción. Levantar la revocación reutiliza la **misma fila** de vínculo pero no toca esas autorizaciones: no se reabren. Sin migración de datos: las retiradas previas a `1.14d-a` no se reconstruyen (en desarrollo y *staging* no hay datos reales).

### 1.5 `custody_restrictions` — *condicionada a `OPEN-FAM-UNIT-05`*

Tabla **separada** de categoría especial (`CLAUDE.md §8`, `§16.3` regla 5). Campos mínimos propuestos, **[DERIVADA]** (ningún requisito los enumera):

| Columna | Tipo | Nulo | Descripción |
|---------|------|------|-------------|
| `public_id` | ULID | No | |
| `guardian_student_link_id` | `bigint` | No | FK compuesta → `guardian_student_links`; `UNIQUE (tenant_id, guardian_student_link_id) WHERE deleted_at IS NULL` |
| `resolution_reference_encrypted` | `text` | No | Referencia de la resolución, **cifrada a nivel de campo** (`RSEC-ISO-008`). Mecanismo y claves: ADR pendiente |
| `resolution_date_encrypted` | `text` | Sí | Fecha de la resolución, cifrada |
| `document_object_key` | `text` | Sí | Clave del documento en el *bucket* privado (`ADR-013`), objeto cifrado; descarga por URL firmada de caducidad corta tras comprobar el permiso |

Política de auditoría `Redacted` (`ADR-035`): nunca se registra ningún valor. Cada lectura registra `read` (`RPERM-015`). Sin índice más allá del único: la consulta es siempre por vínculo.

### 1.6 `image_consent_decisions` (`1.14-b`) — histórico inmutable

`TenantMigration::tenantTableAppendOnly()`: sin `deleted_at`, sin `updated_at`, `REVOKE UPDATE, DELETE` para `plataforma_app`; modelo `AppendOnlyModel` (`ADR-034 §6`, `§16.3` regla 6, `RN-FAM-UNIT-42`). Mismo patrón que `academic_year_reopenings` (`1.11c`).

| Columna | Tipo | Nulo | Descripción |
|---------|------|------|-------------|
| `public_id` | ULID | No | |
| `student_person_id` | `bigint` | No | FK compuesta → `people` |
| `level` | `text` | No | `CHECK IN ('web','redes_sociales')` |
| `decision` | `text` | No | `CHECK IN ('autorizo','no_autorizo')` (`RN-FAM-UNIT-67`, antes segundo `RN-FAM-UNIT-40`) |
| `guardian_id` | `bigint` | No | FK compuesta → `guardians`. Quién decide |
| `recorded_by` | `bigint` | No | FK compuesta → `users`. Quién la registra (el propio tutor o personal del centro) |
| `channel` | `text` | No | `CHECK IN ('portal','presencial')` |
| `consent_text_version_id` | `bigint` | Sí | FK compuesta → `terms_versions`, **`ON DELETE RESTRICT`** (`ADR-066 §5.8`). Siempre presente; **nula solo con `no_autorizo`** sin texto publicado: `CHECK (decision = 'no_autorizo' OR consent_text_version_id IS NOT NULL)` (`RN-FAM-UNIT-68`). Que el `kind` de la versión corresponda al nivel (`consentimiento_imagen_web` ↔ `web`, `consentimiento_imagen_redes` ↔ `redes_sociales`) y su estado (`RN-FAM-UNIT-69`) se validan **en servicio** |
| `shown_locale` | `text` | Sí | Idioma en que se mostró **realmente** el texto por el canal `portal` (tras la caída de `ADR-062`: el idioma por defecto del centro si no hay traducción al de la petición, `OPEN-FAM-UNIT-25` resuelta el 2026-10-27; no cambia la columna); `CHECK (shown_locale IS NULL OR shown_locale IN ('es-ES','en','de','fr'))`. Nulo por `presencial` (`RN-FAM-UNIT-43`) [DERIVADA, `ADR-066 §9.5`; aceptada por el usuario el 2026-10-27] |
| `occurred_at` | `TIMESTAMPTZ(6)` | No | Fecha y hora de la decisión. **Precisión de microsegundos** (`timestamptz(6)`; migración `2026_11_05_100200`, issue #483; antes `timestamptz(0)`): una decisión del mismo segundo que `legal_guardian_verified_at` pero posterior a él cuenta. La comparación sigue siendo **estricta** (`>`, `OPEN-066-04`): una decisión del mismo instante exacto no cuenta, y en producción no puede darse (verificación y decisión son peticiones distintas con `now()` propio; solo un reloj congelado en tests la reproduce). El modelo escribe con el cast `MicrosecondDateTime`, porque el cast `datetime` de Eloquent trunca a segundos |
| `ip_address` | `inet` | Sí | IP de la petición |
| `user_agent` | `text` | Sí | `CHECK (char_length(user_agent) <= 512)` (`image_consent_decisions_user_agent_length_check`, migración `2026_11_05_100300`, issue #480 punto 1): el servicio ya trunca a 512 caracteres (`mb_substr`) y el motor lo impone también |

**Cálculo del estado vigente** (`RN-FAM-UNIT-45`, `ADR-066 §5.2`), en una sola consulta por lote de alumnos: quienes deciden son los vínculos vivos con `is_legal_guardian = true` (`guardian_student_links`, `activo` o `revocado`); de cada uno cuenta su última decisión por `(occurred_at DESC, id DESC)` con `occurred_at > legal_guardian_verified_at` de ese vínculo (`DISTINCT ON (student_person_id, level, guardian_id)`, `RN-FAM-UNIT-72`). Sin bloqueo de fila: dos decisiones simultáneas son dos filas (`RN-FAM-UNIT-44`, sustituida).

### 1.7 `image_consents` — **eliminada** (`ADR-066 §5.2`, `OPEN-066-01` ratificada)

La proyección de estado vigente prevista en la especificación aprobada **no se crea**. El estado se calcula en cada consulta (§1.6). Motivo: una proyección se desfasa en cuanto cambia el conjunto de quienes deciden (alta, baja o cambio de `is_legal_guardian` de un vínculo) y no tiene fila para quien nunca decidió. Añadir una proyección más adelante, si una medición lo pide, es aditivo y requiere su propio ADR.

### 1.8 `terms_versions` (**`1.14-b`**, adelantada desde `1.14-c` por `ADR-066 §5.5`)

| Columna | Tipo | Nulo | Defecto | Descripción |
|---------|------|------|---------|-------------|
| `public_id` | ULID | No | — | |
| `kind` | `text` | No | — | **Desde la creación**. `CHECK IN ('condiciones_uso','consentimiento_imagen_web','consentimiento_imagen_redes','autorizacion_recogida','autorizacion_salida_autonoma')` (`RN-FAM-UNIT-73`; los dos últimos, §8.3 y §8.10.3). En `1.14-b` el servicio rechazaba `condiciones_uso`; desde `1.14-c` se gestiona (el `CHECK` ya lo admitía, sin migrar) |
| `version_number` | `integer` | No | — | Correlativo **por centro y tipo**, asignado en servicio bajo bloqueo; `UNIQUE (tenant_id, kind, version_number)` (no parcial: un número no se reutiliza nunca) |
| `title_translations` | `jsonb` | No | — | Columna traducible con el ayudante de `ADR-062 §5.1` (`AR-16`) |
| `body_translations` | `jsonb` | No | — | Ídem. Texto legal del centro |
| `status` | `text` | No | `'borrador'` | `CHECK IN ('borrador','publicada','retirada')` |
| `requires_reacceptance` | `boolean` | No | `false` | Fijado al publicar (`REQ-FAM-UNIT-003`). Solo tiene sentido en `condiciones_uso`: `CHECK (kind = 'condiciones_uso' OR NOT requires_reacceptance)` |
| `published_at` | `TIMESTAMPTZ` | Sí | — | `CHECK ((status = 'borrador') = (published_at IS NULL))` |

Inmutabilidad en el motor (issue #482, migración `2026_11_05_100100`): el disparador `terms_versions_published_text_immutable` (`BEFORE UPDATE FOR EACH ROW WHEN (OLD.status <> 'borrador')`, función `app.assert_terms_version_text_immutable()`) rechaza con SQLSTATE `23001` cualquier cambio de `title_translations` o `body_translations` de una versión publicada o retirada, para todos los roles; impide además la **regresión de estado** (`publicada`/`retirada` → `borrador`, que el `CHECK` de `published_at` por sí solo admitiría). No limita el resto de `status`, `published_at` ni `deleted_at`, así que publicar y retirar siguen funcionando. Un segundo disparador, `terms_versions_published_not_deleted` (`BEFORE DELETE … WHEN (OLD.status <> 'borrador')`), rechaza el borrado físico de una versión publicada o retirada (`plataforma_app` y `plataforma_platform` conservan el privilegio `DELETE`), para todos los roles; la purga de `1.23b` deberá desactivarlo explícitamente (solo el propietario) y dejar constancia. `TermsVersionService::assertDraft` sigue dando el `409 not_draft` antes de llegar al motor.

Restricciones: `UNIQUE (tenant_id, kind) WHERE status = 'publicada' AND deleted_at IS NULL` (`RN-FAM-UNIT-60`, `-73`, por índice y no por comprobación). Una versión `publicada` o `retirada` no se edita ni se borra (servicio, `409`); solo se borra un `borrador`, y una versión referenciada por una decisión no se puede borrar ni físicamente (`RESTRICT` de §1.6). La FK compuesta de §1.6 exige que la tabla tenga `UNIQUE (tenant_id, id)`, que aporta `tenantTable()`.

### 1.9 `terms_acceptances` (`1.14-c`, implementada) — histórico inmutable

`tenantTableAppendOnly()` y `AppendOnlyModel`, como §1.6.

| Columna | Tipo | Nulo | Descripción |
|---------|------|------|-------------|
| `public_id` | ULID | No | |
| `user_id` | `bigint` | No | FK compuesta → `users` |
| `terms_version_id` | `bigint` | No | FK compuesta → `terms_versions` |
| `shown_locale` | `text` | No | `CHECK IN ('es-ES','en','de','fr')` (`RN-FAM-UNIT-65`) |
| `accepted_at` | `TIMESTAMPTZ` | No | |
| `ip_address` | `inet` | Sí | |
| `user_agent` | `text` | Sí | |

Restricciones: `UNIQUE (tenant_id, user_id, terms_version_id)` (`RN-FAM-UNIT-64`, idempotencia).

La tabla **carece de `created_at`, `created_by` y `deleted_at`** (es de solo anexar): `accepted_at` hace de marca de creación y la autoría consta en `audit_logs`.

---

## 2. Relaciones

```mermaid
erDiagram
    family_units ||--o{ guardians : "agrupa (un tutor, una unidad)"
    family_units ||--o{ family_unit_students : "agrupa (un alumno, una unidad)"
    family_units |o--o| guardians : "principal_guardian_id"
    people ||--o| guardians : "faceta 0..1"
    people ||--o| family_unit_students : "persona del alumno"
    guardians ||--o{ guardian_student_links : "vincula"
    people ||--o{ guardian_student_links : "alumno (puede ser de otra unidad)"
    guardian_student_links ||--o| custody_restrictions : "condicionada"
    people ||--o{ image_consent_decisions : "alumno"
    guardians ||--o{ image_consent_decisions : "decide"
    users ||--o{ image_consent_decisions : "registra"
    terms_versions ||--o{ image_consent_decisions : "texto del consentimiento (RESTRICT)"
    terms_versions ||--o{ terms_acceptances : "versión aceptada"
    users ||--o{ terms_acceptances : "acepta"
```

`people` y `users` son de `Core`: este módulo los referencia por clave foránea y los **lee** solo por interfaz (`INV-007`, `OPEN-FAM-UNIT-03`).

---

## 3. Índices

Además de los únicos de §1 (que ya sirven a sus consultas) y del índice `(tenant_id, <columna>)` que `tenantForeignId()` crea en cada FK desde #407:

| Índice | Consulta que lo necesita |
|--------|---------------------------|
| `guardian_student_links (tenant_id, guardian_id) WHERE status = 'activo' AND deleted_at IS NULL` | El **resolutor `unidad_familiar`** y `FamilyMembership`: alumnos alcanzados por el tutor del sujeto. Se ejecuta en cada petición de un tutor; es la consulta más caliente del módulo |
| `guardian_student_links (tenant_id, student_person_id) WHERE deleted_at IS NULL` | Tutores de un alumno (`FamilyMembership`, `GuardianRecipients`, ficha); `isAccessRevoked()`  **Omitido en `1.14-a`: cubierto por `tenantForeignId()` (`funcional.md §15`, D-12).** |
| `family_unit_students (tenant_id, family_unit_id) WHERE deleted_at IS NULL` | Alumnos de una unidad (ficha, regla `RN-FAM-UNIT-03`)  **Omitido en `1.14-a`: cubierto por `tenantForeignId()` (`funcional.md §15`, D-12).** |
| `guardians (tenant_id, family_unit_id) WHERE deleted_at IS NULL` | Tutores de una unidad  **Omitido en `1.14-a`: cubierto por `tenantForeignId()` (`funcional.md §15`, D-12).** |
| `image_consent_decisions (tenant_id, student_person_id, level, guardian_id, occurred_at DESC, id DESC)` | Cálculo del estado vigente: `DISTINCT ON` por tutor (`ADR-066 §9.18`). Sirve también al histórico por alumno y nivel. Si el histórico paginado por cursor `(occurred_at DESC, id DESC)` de un alumno sin filtro de nivel lo necesita, lo decide `db-reviewer` con el plan de ejecución  **No hay índice aparte `(tenant_id, student_person_id)`** en esa FK (`withIndex: false`): sería redundante con este, que ya empieza por esas columnas (`db-reviewer` B-1, `funcional.md §18` D-28). |
| `image_consent_decisions (tenant_id, consent_text_version_id)` | Lo declara **a mano la migración** (la FK a `terms_versions` es nullable y `tenantForeignId()` fuerza `NOT NULL`): comprueba el `RESTRICT` y responde «qué familias decidieron sobre un texto anterior» (`RN-FAM-UNIT-70`) |
| `terms_acceptances (tenant_id, user_id, accepted_at DESC)` | Comprobación del muro en cada petición de un tutor obligado (`RN-FAM-UNIT-62`) |
| `family_units (tenant_id, code text_pattern_ops) WHERE deleted_at IS NULL` | Búsqueda por prefijo de código en el listado. **Solo si** el listado ofrece búsqueda `q`; si no, se retira (un índice sin consulta es deuda) |

El índice de `image_consents` desaparece con la tabla. **El listado y la exportación de estados parten de `family_unit_students` vivos** (índice único parcial de §1.3) y calculan el estado de cada alumno, de modo que `state=pendiente` incluye a los alumnos sin ninguna decisión.

Sin particionado: volumen de cientos a pocos miles de filas por centro; las dos tablas de solo anexar crecen con las decisiones de familias (decenas por alumno a lo largo de su escolaridad). Evaluado y descartado (`ADR-029`).

---

## 4. Política de auditoría por modelo (`ADR-035`) y *morph map*

Todo modelo extiende `TenantModel` (o `AppendOnlyModel`), implementa `Auditable` (`AR-06`) y tiene alias en `Relation::enforceMorphMap` del `ServiceProvider` del módulo.

| Modelo | Alias | Política | Atributos registrados / notas |
|--------|-------|----------|--------------------------------|
| `FamilyUnit` | `family_unit` | `Selective` | `principal_guardian_id`, `deleted_at`, `created_by`, `updated_by`. `code` se redacta como `identifier` [DERIVADA]: un código de familia identifica indirectamente a una familia concreta |
| `Guardian` | `guardian` | `Full` | Solo ids internos y la unidad; ningún dato personal |
| `FamilyUnitStudent` | `family_unit_student` | `Full` | Ídem |
| `GuardianStudentLink` | `guardian_student_link` | `Selective` | `relationship`, `is_legal_guardian`, `legal_guardian_verified_at`, `access_level`, `restricted_categories`, `is_emergency_contact`, `status`, `revocation_reason`, `revoked_at`, `deleted_at`, `created_by`, `updated_by`. Todos son códigos o marcas, sin texto libre (`RN-FAM-UNIT-36`: el detalle judicial nunca vive aquí) |
| `CustodyRestriction` (condicionada) | `custody_restriction` | `Redacted` | Ningún valor. Lectura auditada (`read`) |
| `ImageConsentDecision` | `image_consent_decision` | `Selective` (implementado en `1.14-b`, `funcional.md §18` D-17) | Append-only; su `created` es el registro. Se registra el valor de `level`, `decision`, `channel`, `consent_text_version_id`, `shown_locale` y `occurred_at`; `student_person_id`, `guardian_id`, `recorded_by`, `ip_address` y `user_agent` se redactan como `identifier` |
| `TermsVersion` | `terms_version` | `Full` | Los textos largos se redactan solos como `oversized` (`ADR-035 §4`); el desglose por idioma de `ADR-062 §5.5`. Se audita al crear, editar en borrador y publicar (`ADR-066 §5.8`). **Implementado en `1.14-b`** |
| `TermsAcceptance` | `terms_acceptance` | `Selective` (implementado en `1.14-c`, `funcional.md §19` D-29; antes `Full`) | Append-only. Se registra el valor de `terms_version_id`, `shown_locale` y `accepted_at`; `user_id`, `ip_address` y `user_agent` se redactan como `identifier` |

`ImageConsent` **no es un modelo** (no tiene tabla, `ADR-066 §5.2`): no entra en el *morph map* ni en esta tabla. Es una representación calculada (`api.md §1.5`).

Ninguna exclusión de eventos (`ADR-040`).

---

## 5. Checklist obligatorio

- [x] `tenant_id` primero en todos los índices de §3.
- [x] RLS en cada tabla nueva, por `tenantTable()`/`tenantTableAppendOnly()` (`IsolationBatteryTest` #8).
- [x] `academic_year_id`: **no aplica** en ninguna tabla (`ADR-034 §4`), luego tampoco `AR-13`.
- [x] `created_at`/`updated_at`/`deleted_at`/`created_by`/`updated_by` en las ordinarias; las de solo anexar usan `occurred_at`/`accepted_at` y `recorded_by`/`user_id` (mismo criterio que `audit_logs`).
- [x] Claves foráneas compuestas, `CHECK` de enumerados y de coherencia de estado en base de datos.
- [x] Política de auditoría y alias de *morph map* declarados (§4).
- [x] `TIMESTAMPTZ`, `text`, sin `ENUM` (`AR-04`); `public_id` ULID en toda entidad expuesta (`AR-05`). **Claves de catálogo expuestas en URL: ninguna** (`ADR-051 §5.1`).
- [x] Importes: no aplica.
- [ ] `NULLS NOT DISTINCT`: no se necesita; todas las unicidades son sobre columnas `NOT NULL` o parciales.
- [ ] **Datos de categoría especial**: `custody_restrictions`, condicionada a `OPEN-FAM-UNIT-05`. `AR-09` saltará en cuanto se declare su permiso: la especificación del ADR debe sustituir el cable trampa por la regla real.
- [x] Particionado evaluado y descartado (§3).

---

## 6. Retención y supresión (`ADR-004`, `ADR-035`, `REQ-PRIV-006`)

El catálogo de retención por entidad es trabajo de `1.23b`/`REQ-PRIV-006`, **sin especificar todavía**; no se inventan plazos aquí. Lo que sí fija este módulo:

| Tabla | Nivel de `ADR-004` previsto | Por qué |
|-------|-----------------------------|---------|
| `family_units`, `guardians`, `family_unit_students`, `guardian_student_links` | Borrado lógico mientras el alumno esté en el centro; anonimización o purga después, según el catálogo | El vínculo y su revocación son la prueba ante un incidente con un menor (`REQ-FAM-UNIT-005`): no se purgan mientras pueda hacer falta |
| `image_consent_decisions`, `terms_acceptances` | Conservación como evidencia del consentimiento mientras dure el tratamiento y el plazo de prescripción que fije el catálogo | Una prueba de consentimiento que se borra deja de probar; supresión por retención, nunca por edición (`ADR-035`) |
| `terms_versions` | Las versiones referenciadas por una decisión o una aceptación son **evidencia**, con la misma retención que la decisión; no se purgan mientras exista una fila que las referencie (`RESTRICT`, `ADR-066 §5.8`) | El consentimiento solo prueba algo junto con el texto que se aceptó |
| `custody_restrictions` | El plazo más corto compatible con la protección del menor | Categoría especial; minimización |

**Pendiente de `1.23b` (issue #371, `REQ-PRIV-006`)**: el procedimiento de supresión de `ip_address` y `user_agent` de `image_consent_decisions` (datos personales en una tabla sin `UPDATE`; issue #480 punto 2). No se define aquí: depende del catálogo de retención y de la purga (rol propietario o purga de tenant), que no existen todavía.

La purga física de un tenant completo debe incluir estas **ocho** tablas (nueve en la propuesta original, menos `image_consents`, eliminada por `ADR-066`) en el orden de dependencias de §2: `image_consent_decisions` y `terms_acceptances` antes que `terms_versions` (issue #371, `1.23b`).

---

## 7. Notas de la migración del principal en la misma unidad (issue #469, `db-reviewer`)

- **Excepción consciente de D-12**: el índice `family_units (tenant_id, id, principal_guardian_id)` sobra para el motor (la comprobación de la FK busca en `guardians`, no en `family_units`) y existe solo para satisfacer `AR-16` (toda FK compuesta tiene su índice con ese prefijo). Se mantiene: no se relaja una regla de arquitectura sin aprobación del usuario. Seguimiento propuesto: matizar `AR-16` para FK cuya columna referenciada ya está cubierta por un único (`CHANGELOG.md`).
- **Deuda de *contract*** (`CLAUDE.md §9`): la FK antigua `family_units_tenant_principal_guardian_foreign` y su índice `(tenant_id, principal_guardian_id)` quedan **redundantes** con la nueva. No se retiran en esta entrega: se retiran **dos versiones después**, cuando ninguna versión viva dependa de ellas.
- La migración es reintentable y no destructiva (la FK ya validada no se toca; una `NOT VALID` solo reintenta `VALIDATE`; un índice `INVALID` residual se descarta y recrea) y toma `lock_timeout` de 5 s con restablecimiento. Pruebas: `FamUnitSchemaTest.php` y `apps/api/tests/Concurrency/FamUnitMigrationRecoveryTest.php`.

---

## 8. Paso `1.14b` (autorizados y entrega de menores) — APROBADA (2026-10-29)

> **Estado**: **APROBADA** (2026-10-29), con `ADR-068` ACEPTADA (`funcional.md §21.2`; `OPEN-068-01` a `-08` y `OPEN-FAM-UNIT-27`, `-28`, `-29`, `-36` resueltas; ampliaciones `L1`, `L2`, `L10` de interés para este modelo). **`1.14b-a` IMPLEMENTADA (2026-11-02)**: `pickup_photos`, `pickup_authorizations` y la ampliación del `CHECK` de `terms_versions.kind` (migraciones `2026_10_30_100100` a `_100300`; las tablas de `prl` de §8.4 y §8.5 se **implementaron en `1.14b-b` (2026-11-02)**: `docs/modulos/REQ-PRL/datos.md`). `db-reviewer` obligatorio en cada migración. Mismas convenciones que el resto del fichero: `tenantTable()`/`tenantTableAppendOnly()`, FK compuestas `(tenant_id, …)`, `TIMESTAMPTZ`, `text`, sin `ENUM`, `public_id` ULID en todo lo expuesto, sin `ON DELETE CASCADE`/`SET NULL`. **Ninguna tabla lleva `academic_year_id`** (`OPEN-FAM-UNIT-39`: hechos fechados; un curso cerrado no puede bloquear la puerta), así que no aplica `AR-13`. Sin importes.

### 8.1 `fam_unit` · `pickup_photos` (`1.14b-a`)

| Columna | Tipo | Nulo | Descripción |
|---------|------|------|-------------|
| `public_id` | ULID | No | |
| `person_id` | `bigint` | No | FK compuesta → `people` (tutor o tercero) |
| `object_key` | `text` | No | Clave en el *bucket* privado: `tenants/<tenant public_id>/fam-unit/pickup-photos/<ULID>.<ext>`. Nunca el nombre de la persona |
| `mime_type` | `text` | No | `CHECK IN ('image/jpeg','image/png','image/webp')`: tipo real **tras** el reprocesado |
| `byte_size` | `integer` | No | `CHECK (byte_size > 0)` |

Restricciones: `UNIQUE (tenant_id, person_id) WHERE deleted_at IS NULL` (una foto viva por persona, `RN-FAM-UNIT-83`). Índice completo `(tenant_id, person_id)` de la FK a `people` (`AR-16`; un índice parcial no sirve para comprobar la clave foránea, `db-reviewer`, `funcional.md §22` D-69). Sustituir = baja lógica de la anterior + alta; el objeto anterior lo purga el barrido de §8.6.

### 8.2 `fam_unit` · `pickup_authorizations` (`1.14b-a`)

| Columna | Tipo | Nulo | Defecto | Descripción |
|---------|------|------|---------|-------------|
| `public_id` | ULID | No | — | |
| `student_person_id` | `bigint` | No | — | FK compuesta → `people` |
| `person_id` | `bigint` | No | — | FK compuesta → `people`: el tercero. `CHECK (person_id <> student_person_id)` |
| `relationship` | `text` | No | — | `CHECK IN ('abuelo','personal_apoyo','otra_familia','otro')` |
| `kind` | `text` | No | — | `CHECK IN ('permanente','puntual')` |
| `valid_from` | `date` | No | — | Fecha civil del centro (`§16.3` regla 8: la fecha es civil, no un instante) |
| `valid_until` | `date` | Sí | — | `CHECK (valid_until IS NULL OR valid_until >= valid_from)`; en `puntual`: `CHECK (kind <> 'puntual' OR valid_until = valid_from)` |
| `reason` | `text` | Sí | — | Motivo; obligatorio en `puntual`: `CHECK (kind <> 'puntual' OR reason IS NOT NULL)`; `CHECK (length(reason) <= 500)` [DERIVADA] |
| `authorized_by_guardian_id` | `bigint` | No | — | FK compuesta → `guardians`: el tutor principal que autoriza (`RN-FAM-UNIT-85`) |
| `terms_version_id` | `bigint` | No | — | FK compuesta → `terms_versions`, **`ON DELETE RESTRICT`** (evidencia, como `image_consent_decisions`); `kind` de la versión = `autorizacion_recogida` validado en servicio |
| `channel` | `text` | No | — | `CHECK IN ('presencial','telefono')` en `1.14b` (`telefono` entra ya, `OPEN-FAM-UNIT-35` aprobada por el usuario el 2026-10-30); `portal` (`1.22`) amplía el `CHECK` con su especificación. `CHECK (channel <> 'telefono' OR kind = 'puntual')`: el canal `telefono` solo admite autorizaciones puntuales (criterio aprobado de `OPEN-FAM-UNIT-35`) |
| `authorized_at` | `TIMESTAMPTZ` | No | — | Fecha y hora de la autorización del principal |
| `recorded_by` | `bigint` | No | — | FK compuesta → `users` |
| `ip_address` | `inet` | Sí | — | |
| `user_agent` | `text` | Sí | — | |
| `withdrawn_at` | `TIMESTAMPTZ` | Sí | — | Retirada (`RN-FAM-UNIT-87`) |
| `withdrawn_by` | `bigint` | Sí | — | FK compuesta → `users`. `CHECK ((withdrawn_at IS NULL) = (withdrawn_by IS NULL))` |

Restricciones: `UNIQUE (tenant_id, student_person_id, person_id) WHERE kind = 'permanente' AND withdrawn_at IS NULL AND deleted_at IS NULL`; `UNIQUE (tenant_id, student_person_id, person_id, valid_from) WHERE kind = 'puntual' AND withdrawn_at IS NULL AND deleted_at IS NULL` (`RN-FAM-UNIT-88`, por índice y no por comprobación). Tabla ordinaria (no de solo anexar) porque la retirada cambia su estado; la FK a `people` por `student_person_id` tiene su índice completo `(tenant_id, student_person_id)` (`AR-16`; los parciales de §8.6 no sirven para comprobarla); el historial queda en `audit_logs` y en la propia fila (nunca se borra físicamente mientras exista una salida que la referencie).

### 8.3 `fam_unit` · `terms_versions.kind` (`1.14b-a`, ampliación)

*Expand* (implementado: `DROP` + `ADD … NOT VALID` en una transacción con `lock_timeout` de 5 s, `VALIDATE` aparte, reintentable; su `down()` se niega con versiones del tipo nuevo, que son evidencia): el `CHECK` de `kind` (`§1.8`) pasa de tres a cuatro valores con `autorizacion_recogida`, con el patrón `DROP CONSTRAINT` + `ADD CONSTRAINT … NOT VALID` + `VALIDATE` de `ADR-039 §4.6`. Sigue sin `requires_reacceptance` (el `CHECK` existente ya lo impide fuera de `condiciones_uso`). Numeración correlativa propia del tipo (`RN-FAM-UNIT-73`). Desde `1.14c-a` son cinco valores (§8.10.3).

### 8.4 y 8.5 `prl` · `student_movements` y `pickup_alerts` (`1.14b-b`)

> **Trasladado a `docs/modulos/REQ-PRL/datos.md §8.4 y §8.5`** (módulo `prl`, `ADR-068 §5.1`), sin cambios de contenido. Esta referencia sustituye al texto original.

### 8.6 Índices

| Índice | Consulta |
|--------|----------|
| `pickup_authorizations (tenant_id, student_person_id)` (completo, de la FK) | Comprobación de la clave foránea a `people` |
| `pickup_authorizations (tenant_id, student_person_id, valid_from, valid_until) WHERE withdrawn_at IS NULL AND deleted_at IS NULL` | Composición de la lista de un alumno (`RN-FAM-UNIT-79`), la consulta caliente de la puerta |
| `pickup_photos (tenant_id, person_id)` (completo, de la FK) | Comprobación de la clave foránea a `people`; el único parcial de §8.1 hace cumplir «una viva por persona» |
| `student_movements (tenant_id, student_person_id, occurred_at DESC, id DESC)` | Historial de un alumno (cursor) |
| `student_movements (tenant_id, occurred_at DESC, id DESC)` | Salidas del día en conserjería |
| `pickup_alerts (tenant_id, status, raised_at DESC) WHERE deleted_at IS NULL` | Alertas abiertas |

La exclusión por revocación (`RN-FAM-UNIT-80`) usa el índice existente de vínculos por alumno (`tenantForeignId()`, `§3`). Sin particionado: ~180 000 movimientos por curso en un centro de 1 000 alumnos; a revisar por `db-reviewer` con volumen de `REQ-SEED` (`1.15b`).

### 8.7 Auditoría y *morph map* (`ADR-035`)

| Modelo | Alias | Política | Notas |
|--------|-------|----------|-------|
| `PickupPhoto` | `pickup_photo` | `Selective` | Se registran `mime_type`, `byte_size`, `deleted_at`; `person_id` y `object_key` como `identifier` |
| `PickupAuthorization` | `pickup_authorization` | `Selective` | Se registran `relationship`, `kind`, `valid_from`, `valid_until`, `channel`, `terms_version_id`, `authorized_at`, `withdrawn_at`; `student_person_id`, `person_id`, `authorized_by_guardian_id`, `recorded_by`, `withdrawn_by`, `ip_address`, `user_agent` como `identifier`; `reason` redactado (texto libre) |
| `StudentMovement` (`prl`) | `student_movement` | `Selective` | Códigos y fechas registrados; personas, usuarios, `notes` y `correction_reason` redactados |
| `PickupAlert` (`prl`) | `pickup_alert` | `Selective` | `presenter_description` y `resolution_notes` redactados |

Auditoría de lectura (`read`) de la lista: `funcional.md §21.2` D4, sujeto = persona del alumno, sin valores.

### 8.8 Retención y purga

Ninguna tabla nueva se purga en `1.14b`. Plazos: catálogo de `1.23b` (`OPEN-FAM-UNIT-37`). Objetos del *bucket*: barrido de fotografías huérfanas (baja lógica o tercero sin autorización vigente ni futura pasado el plazo de gracia), con el patrón de `PurgeOrphanBrandingAssets`. La purga de un tenant (`#371`) añade estas **cuatro** tablas y el prefijo `tenants/<id>/fam-unit/` del *bucket*, en orden: `student_movements` y `pickup_alerts` → `pickup_authorizations` → `pickup_photos`.

### 8.9 Ampliaciones de `Core` previstas (D2, sin esquema nuevo)

`PersonRegistrar` escribe en `people` existente (nombre, `document_type`/`document_number` emparejados, `contact_phone`); reutiliza la persona viva con el mismo documento (índice único `people_tenant_document_unique`) **sin actualizarla**; la corrección de una persona **sin usuario** es `PersonRegistrar::correctUnaccounted`, auditada por `Core` (`OPEN-068-07`). Si el centro no aporta documento, se crea sin él y el tercero no podrá verificarse por documento (`OPEN-FAM-UNIT-27`). Ninguna columna nueva en `people`: la fotografía queda fuera de `people` a propósito.

### 8.10 Salida autónoma (`1.14c-a`, `REQ-FAM-UNIT-005`, `ADR-092`) — IMPLEMENTADA

> Trasladado desde `REQ-PRL/datos.md §8.10` (2026-12-08). Las referencias `RN-PRL-*`, `CA-PRL-*`, `OPEN-PRL-*` y P1-P6 son de `REQ-PRL/funcional.md`, «Paso `1.14c`».

#### 8.10.1 `fam_unit` · `autonomous_exit_authorizations` (tabla nueva)

| Columna | Tipo | Nulo | Descripción |
|---------|------|------|-------------|
| `public_id` | `character(26)` | No | ULID, único |
| `student_person_id` | `bigint` | No | FK compuesta `(tenant_id, student_person_id) → people (tenant_id, id)`, `NO ACTION` |
| `guardian_student_link_id` | `bigint` | No | Vínculo del tutor que autoriza; FK compuesta → `guardian_student_links`, `NO ACTION` (evidencia de quién autorizó; la vigencia del vínculo se comprueba al usarla, `RN-PRL-24` c) |
| `terms_version_id` | `bigint` | No (`OPEN-PRL-08` A) | FK compuesta → `terms_versions` de `kind = 'autorizacion_salida_autonoma'` (la coherencia del `kind` la valida el servidor) |
| `channel` | `text` | No | `CHECK (channel IN ('presencial'))` en `1.14c`; el canal de familias lo amplía `1.22` |
| `valid_from` | `date` | No | Fecha civil del centro (`§16.3` regla 8) |
| `valid_until` | `date` | Sí | `CHECK (valid_until IS NULL OR valid_until >= valid_from)` |
| `recorded_by` | `bigint` | No | FK compuesta → `users` |
| `withdrawn_at` | `timestamptz` | Sí | |
| `withdrawn_by` | `bigint` | Sí | FK compuesta → `users`; `CHECK ((withdrawn_at IS NULL) = (withdrawn_by IS NULL))` |
| `withdrawal_notes` | `text` | Sí | `CHECK (length(withdrawal_notes) <= 500)`; solo con `withdrawn_at` |

- **Índice único parcial** `(tenant_id, student_person_id) WHERE withdrawn_at IS NULL AND deleted_at IS NULL` (`RN-PRL-22`, [DERIVADA] **aprobada** 2026-12-08, P2). Que el tutor sea tutor de **ese** alumno lo valida el servidor dentro de la transacción (el vínculo lleva su propio alumno).
- **Índices de `AR-16`**: uno completo `(tenant_id, columna)` por cada FK compuesta.
- **Modelo** `AutonomousExitAuthorization` (`TenantModel`, `Auditable`, `Selective`: códigos, fechas y ids; `withdrawal_notes` redactado), alias `autonomous_exit_authorization` en el *morph map* de `fam_unit` (ampliación de lista como `L10`).
- **Retirada**: `UPDATE` por instancia (nunca masivo, `AR-15`). Sin *endpoint* de borrado: la autorización es evidencia de las salidas que la referencian (FK `NO ACTION` desde `student_movements`).

**Protección en el motor** (issue #857, migración `2026_12_29_100100`, `RN-PRL-23`): `plataforma_app` y `plataforma_platform` no tienen `DELETE`; el disparador `autonomous_exit_authorizations_evidence_immutable` rechaza (`23001`) cualquier cambio de una fila retirada, también al propietario, y en una vigente el cambio de `tenant_id`, `public_id`, `student_person_id`, `guardian_student_link_id`, `terms_version_id`, `channel` o `recorded_by`. La reversión quita el disparador y devuelve el `GRANT`; no toca filas.

#### 8.10.2 `fam_unit` · `autonomous_exit_age_rules` (tabla nueva)

| Columna | Tipo | Nulo | Descripción |
|---------|------|------|-------------|
| `public_id` | `character(26)` | No | ULID |
| `stage` | `text` | No | `CHECK (stage IN ('primaria','eso','bachillerato','fp','universidad'))` Código de etapa (`OPEN-PRL-09` A) [DERIVADA, **aprobada** 2026-12-08, P6: vocabulario de `education_levels.stage` sin `infantil` por `OPEN-PRL-06` A] |
| `min_age_years` | `integer` | No | `CHECK (min_age_years BETWEEN 1 AND 18)` |

- **Índice único parcial** `(tenant_id, stage) WHERE deleted_at IS NULL`. Borrar una regla es borrado lógico (`INV-004`) y deja la etapa sin salida autónoma.
- **Modelo** `AutonomousExitAgeRule` (`Auditable`, `Selective` completo: no contiene datos personales), alias `autonomous_exit_age_rule`.

#### 8.10.3 `fam_unit` · `terms_versions.kind` (`OPEN-PRL-08` A; ampliación aprobada por el usuario el 2026-12-08, `ADR-092`)

Sustituir el `CHECK` de `kind` por uno con `autorizacion_salida_autonoma` (lista cerrada `L2` de `ADR-068`, 4 → 5), conservando su nombre: `DROP CONSTRAINT` y `ADD CONSTRAINT … NOT VALID` en una misma transacción (sin ningún instante sin `CHECK`) y `VALIDATE CONSTRAINT` aparte, en la misma migración (patrón de `2026_10_30_100200`; ampliar un `IN` es compatible con la versión anterior, que nunca escribe el valor nuevo). `down()` se niega si existe alguna versión de ese `kind`.

---

## 9. Ventana sin `CHECK` al ensanchar `data_exports.kind` (issue #479) — aceptada

La migración `apps/api/app/Modules/Core/Database/migrations/2026_10_27_100100_widen_data_exports_kind_for_image_consents.php` (`1.14-b`, `REQ-FAM-UNIT-004`, `ADR-066`) ensancha el `kind` admitido en `data_exports` con `DROP CONSTRAINT data_exports_kind_check` y, en una sentencia aparte, `ADD CONSTRAINT … CHECK (kind IN ('audit_logs', 'users', 'image_consents')) NOT VALID`, seguido de `VALIDATE CONSTRAINT`. Entre el `DROP` y el `ADD` la tabla no tiene restricción sobre `kind` durante milisegundos. La migración anterior de la misma tabla (`2026_10_02_100100`) usa el mismo patrón.

**Decisión: ventana aceptada, la migración no se rehace.** Motivos: la migración ya está mezclada y desplegada (rehacerla no cambia nada en los entornos donde ya corrió, y editar una migración aplicada diverge de lo que ya está en cada base); `data_exports` solo se escribe por servicio (`EloquentExportRequestService::request`, a la que cada módulo pasa su `kind` como literal en su propio código, p. ej. `ImageConsentsController`; ningún endpoint acepta un `kind` del cliente), así que ninguna escritura concurrente puede traer un valor no previsto; y `VALIDATE CONSTRAINT` posterior comprueba todas las filas existentes, de modo que cualquier valor ajeno escrito en la ventana haría fallar el despliegue, no pasaría en silencio.

**Patrón correcto para las próximas migraciones que cambien un `CHECK` en una tabla con datos** (no deja ventana):

```sql
-- 1. Añadir el CHECK nuevo con OTRO nombre, sin validar (bloqueo breve)
ALTER TABLE t ADD CONSTRAINT t_kind_check_v2 CHECK (kind IN (…, 'nuevo')) NOT VALID;
-- 2. Validarlo (solo SHARE UPDATE EXCLUSIVE: no bloquea lecturas ni escrituras)
ALTER TABLE t VALIDATE CONSTRAINT t_kind_check_v2;
-- 3. Retirar el antiguo: siempre queda al menos un CHECK vigente
ALTER TABLE t DROP CONSTRAINT t_kind_check;
```

Si el nombre canónico importa (p. ej. para tests de esquema o `down()`), un cuarto paso opcional renombra el nuevo (`ALTER TABLE … RENAME CONSTRAINT`), que es un cambio de catálogo instantáneo. El `down()` aplica el mismo orden a la inversa. Si el `CHECK` nuevo es **más estricto** que el antiguo, el antiguo se retira solo después de validar el nuevo; si es **más laxo** (ensanchar), ambos coexisten sin problema mientras tanto (el más estricto, el antiguo, rechazaría el valor nuevo hasta el paso 3, por eso el código que escribe el valor nuevo se despliega después de la migración, como en `expand/contract`).

Referencia de proceso: skill `migracion-segura` (`.claude/skills/migracion-segura/references/check-not-valid.md`, patrón `DROP + ADD … NOT VALID + VALIDATE`; **no editada aquí**: `.claude/` queda fuera del alcance y no hay en `docs/` un sitio natural para la pauta fuera de la documentación del módulo).
