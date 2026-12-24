# ADR-094 · Buscador de conserjería: todo el alumnado vivo, tenga o no unidad familiar o vínculo

**Estado**: **ACEPTADA** (2026-12-14, el usuario: acepta el ADR con `OPEN-094-01` A y `OPEN-094-02` A). La decisión de fondo (que `GET /door/students` devuelva también el alumnado sin unidad familiar ni vínculo) la tomó el usuario el 2026-12-12, en la confirmación jurídica 2 de `1.14c`.
**Fecha**: 2026-12-14
**Sustituido en parte por `ADR-099`** (2026-12-24): el matiz de `D3` sobre el issue #879.
**Paso**: `1.14d-b · REQ-PRL-004 + REQ-FAM-UNIT-005` (`PLAN-IMPLEMENTACION.md`, paso `1.14d`).
**Sustituye en parte a `ADR-068`** (solo el universo de `OPEN-068-06`, en `§5.5` y en su tabla de preguntas) **y a `ADR-092`** (solo su decisión (a), en lo que conserva de la intersección con ese universo). El resto de los dos sigue vigente.
**Afecta a**: `RN-PRL-30` (`REQ-PRL/funcional.md`), `REQ-PRL/api.md §8.4`, `REQ-FAM-UNIT/funcional.md §21.8` y la fila de `OPEN-068-06` de `§21.13`, `INV-001`, `INV-002`, `INV-007`.
**Se apoya en**: `ADR-032` (fuente única de la lista), `ADR-048` (contratos con su primer consumidor), `ADR-066 §5.7` (fallo en cerrado), `ADR-068 §5.4`/`§5.5` (consultas de la lista, lectura auditada), `ADR-092` (b) (`prl` depende de `alum`).

## Contexto

Hoy `AuthorizedPickupList::studentsMatching()` (`EloquentAuthorizedPickupList`) arma el universo de la puerta así:

1. `fam_unit` reúne las personas con pertenencia viva a una unidad (`FamilyUnitStudentService::memberStudentIds()`) y las que tienen algún vínculo vivo como alumno, activo o revocado (`GuardianLinkService::linkedStudentIds()`): es el universo de `OPEN-068-06`.
2. De esas, se queda con las que tienen faceta de alumno viva, por el puerto `FamUnit\Domain\StudentStageReader::studentsAmong()`, que implementa `alum` (`ADR-092` (a), `RN-PRL-30`).
3. Busca por nombre con `Core\Domain\PersonDirectory::searchByNameAmong()` (límite 20) y añade el código de unidad, que puede ser `null`.

Un alumno que todavía no tiene unidad ni vínculo (alta reciente, datos familiares sin cargar, familia dada de baja) no aparece en la puerta. El usuario decidió el 2026-12-12 que **sí debe aparecer**. El motivo es que la conserjería tiene que poder encontrarlo, ver que no tiene a nadie autorizado y no entregarlo, en vez de concluir que «no existe».

Lo que ya hay y no cambia:

- `GET /door/students/{student_person}/pickup-list` (`DoorService::pickupList()`) **ya** sirve a cualquier persona con faceta de alumno viva, sin exigir el universo de `OPEN-068-06`. Solo la comprueba `StudentDirectory`. Este ADR no abre ningún dato nuevo detrás del identificador. Hace que ese alumno se pueda **encontrar**.
- La lista se compone igual para cualquier alumno (`PickupListReader`, `ADR-068 §5.4`). Un tercero solo entra con autorización del principal de la unidad con vínculo `activo` y representación legal (`RN-FAM-UNIT-85`). Un tutor, con su vínculo vivo. Un alumno sin unidad ni vínculo tiene **la lista vacía** salvo que quede una autorización de tercero dada antes y aún vigente (ver D3, issue #879).
- La salida autónoma exige una autorización viva cuyo tutor conserve el vínculo `activo` con representación legal verificada (`AutonomousExitEligibility`, `RN-PRL-24` (c)). Sin vínculo no la hay.
- La pantalla de la puerta ya trata la lista vacía: `prl.door.empty` («Nadie puede recoger a este alumno en este momento. No lo entregues y avisa a dirección.») en los cuatro idiomas.

## Decisión

### D1. Universo

`studentsMatching()` busca entre **todas las personas con faceta de alumno viva del centro actual** (`students.deleted_at IS NULL`, persona no borrada en `Core`), tengan o no unidad familiar o vínculo, y tengan o no matrícula (`ADR-092` (a) sigue en eso). Desaparece la intersección con el universo de `OPEN-068-06`.

- Sin `alum` contratado, el universo está vacío (fallo en cerrado, como hoy: `ADR-092`, Consecuencias).
- Sin `fam_unit` contratado, vacío como hoy. `prl` depende de `fam_unit`, así que es un caso de configuración rota.
- La búsqueda, el orden, el límite (20) y la falta de auditoría de lectura no cambian (`ADR-068 §5.5`).

### D2. Dónde vive el contrato que enumera el alumnado

Se añade **un método al puerto que ya existe**, `FamUnit\Domain\StudentStageReader` (lo declara `fam_unit` y lo implementa `alum`, `OPEN-ALUM-21` A):

```php
/** Todas las personas con faceta de alumno viva del centro actual (`ADR-094` D1). Sin `alum`, []. */
public function studentPersonIds(): array; // list<int>
```

- `alum` lo implementa en `EnrollmentStudentStageReader`, delegando en un método nuevo de su contrato público `Alum\Domain\StudentDirectory::livingStudentPersonIds()`. Ese método comprueba que `alum` está contratado, como ya hace `studentPersonIdsAmong()`, y lee `students` por el modelo con tenant (RLS más el ámbito global, `INV-001`).
- `AbsentStudentStageReader` devuelve `[]`.
- `EloquentAuthorizedPickupList::studentsMatching()` queda en: `studentPersonIds()` → `PersonDirectory::searchByNameAmong($term, $universe, $limit)` → `unitCodesOfStudents()`.
- `memberStudentIds()` y `linkedStudentIds()` se quedan sin uso y se borran en la misma entrega (código interno de `fam_unit`, no es contrato).
- La interfaz pública `AuthorizedPickupList::studentsMatching()` no cambia de firma. Cambia su docblock (el universo).

`fam_unit` sigue sin importar nada de `alum` (`INV-007`). El grafo no cambia: `alum → fam_unit` por el puerto, `prl → {fam_unit, alum}`.

### D3. Qué devuelve la puerta para un alumno sin unidad ni vínculo

- **`GET /door/students`**: el alumno aparece con `family_unit_code: null`. El esquema ya lo admite, `StudentMatch::$familyUnitCode` es anulable.
- **`GET /door/students/{student_person}/pickup-list`**: `200` con `data: []` y `autonomous_exit_allowed: false`. La lectura deja su fila `read` de auditoría como cualquier otra (`ADR-068 §5.4`).
- **`POST /student-movements`**: una salida acompañada con cualquier persona se rechaza como hoy con quien no está en la lista (`isAuthorized` falso), y la autónoma también (no hay autorización). **La conserjería no puede entregar a nadie a un alumno sin autorizados.** Matiz (issue #879, opción A, confirmada por el usuario el 2026-12-15): la lista está vacía solo si no hay una autorización de tercero previa y vigente. Si la hay, sigue vigente aunque después se quite al alumno de la unidad o se borre el vínculo del tutor: el tercero figura y la salida acompañada con él da `201`. La retira quien tenga capacidad (`RN-FAM-UNIT-87`). Es denegar por defecto, y sale de las reglas que ya existen, sin regla nueva.
- **`POST /pickup-alerts`**: se admite como hoy (el alumno es alumno, `RN-PRL-30`). Es el cauce para dejar constancia de que alguien se presentó a recoger a un alumno sin autorizados.
- Los movimientos de **entrada** siguen como hoy, sin regla nueva.

### D4. Salida autónoma

Sin cambios. Un alumno sin vínculo `activo` con representación legal verificada no puede tener una autorización evaluable (`RN-PRL-24` (c)), así que `autonomous_exit_allowed` es `false`. Un alumno con vínculo y sin unidad ya estaba en el universo, y su caso no cambia.

### D5. Permisos

Sin cambios: `entrega_menor.leer` en los dos `GET` de la puerta y `entrega_menor.crear`/`alerta_entrega.crear` en las escrituras (`INV-002`). Motivo: el conjunto crece, pero la clase de dato no. Son nombre y código de unidad de alumnado del propio centro, sin fotografía, documento ni categoría especial, y la conserjería ya podía abrir la lista de cualquiera de ellos por su identificador. No hace falta un permiso nuevo para distinguir «alumno con familia» de «alumno sin familia».

### D6. Rendimiento

- Hay una consulta menos que hoy: una a `students` (índice parcial `students_tenant_person_unique (tenant_id, person_id) WHERE deleted_at IS NULL`) y otra a `people` por clave primaria, con el filtro `ILIKE` de prefijo y `LIMIT 20`. Después viene la de códigos de unidad, sobre como mucho 20 ids.
- La lista de ids viaja como parámetros enlazados. Con el tamaño de un centro (pocos miles de alumnos) no es un problema. El techo de 65 535 parámetros de PostgreSQL por sentencia queda muy lejos. `StudentService::matchingPersonIds()` ya hace lo mismo en el listado de `alum`.
- No se añade ningún índice. Si un centro llegara a decenas de miles de alumnos, se revisaría con medida (el remedio sería un índice de prefijo en `people` o mover el filtro a una consulta de `Core` con semijoin por contrato), y haría falta un ADR nuevo.

### D7. Pruebas que la especificación de `1.14d-b` tiene que listar

Pest (`apps/api/tests`):

- **T1** (`FamUnit/PickupListTest.php`, la prueba de `OPEN-068-06`): se reescribe para `ADR-094`. Una persona con faceta de alumno viva **sin unidad ni vínculo** aparece con `familyUnitCode === null`. Quien no tiene faceta sigue fuera, también en la unidad («Alumbra»). El límite no oculta alumnos tras quien no lo es. Sin `alum`, `[]`. Faceta borrada o persona borrada, fuera.
- **T2** (`Prl/DoorApiTest.php`): `GET /door/students` devuelve al alumno sin unidad con `family_unit_code: null`. Su `pickup-list` responde `200`, con `data: []` y `autonomous_exit_allowed: false`. `POST /student-movements` acompañada con un tercero y con un tutor de otro alumno da `422` con el código de «no autorizado» de hoy, y la autónoma también. `POST /pickup-alerts`, `201`. El comentario de «Alina Fuera» (sin faceta) se mantiene, pero su motivo pasa a ser «no es alumno».
- **T3** (`Prl/PrlTenantIsolationApiTest.php`): un alumno sin unidad del centro B no aparece en la búsqueda de A, y su `pickup-list` da `404` desde A.
- **T4**: `AbsentStudentStageReader::studentPersonIds()` es `[]`. `EnrollmentStudentStageReader::studentPersonIds()` devuelve solo facetas vivas del centro actual y `[]` con `alum` sin contratar.
- **T5**: la prueba de arquitectura de `INV-007` (o una nueva, si no la cubre) sigue impidiendo que `App\Modules\FamUnit` importe `App\Modules\Alum`.

E2E real (`apps/web/e2e`, contra la API real, datos de `REQ-SEED` y del guion `apps/api/tests/Support/e2e-real-tenant.php`):

- **E1** (nuevo, Playwright de pantalla en `prl-door-real.spec.ts`; título con `REQ-PRL-004`, `RN-PRL-30` y `ADR-094`). El guion de datos crea un alumno con faceta **que nunca se añade a una unidad** y con nombre ficticio único (`REQ-SEED-005`). La conserje lo busca, lo ve en resultados sin código de unidad, abre su ficha y ve `prl.door.empty` y ninguna tarjeta con «Entregar». **Demostración de fallo obligatoria**: con `studentsMatching()` devolviendo el universo anterior (unidad ∪ vínculo), E1 tiene que fallar. Se anota en el informe del paso.
- **E2** (`prl-door-api.spec.ts`, HTTP real con cookie y CSRF): `POST /student-movements` de salida para ese alumno da `422` con cualquier persona.
- **Ajuste de conteos fijos** (revisar en la implementación, no se suponen):
  - `prl-door-api.spec.ts:255` (`q=Luc` con `toHaveLength(1)`) pasa a comprobar por `public_id`.
  - `prl-door-api.spec.ts:537` (`conserjeB`, `q=Luc` con `toEqual([])`) pasa a comprobar que **no aparece el `public_id` de A**. Si el guion crea también en B a «Lucía Ficticia» con faceta y sin unidad, hoy pasa solo porque B no la ve, y con `ADR-094` B la encontraría.
  - `prl-autonomous-exit-api.spec.ts:203` (`q=Noel`): «Noelia Ficticia Visitante» no tiene faceta y sigue fuera. No cambia, pero hay que comprobarlo.
  - Cualquier búsqueda del E2E anterior a añadir el alumnado sintético a su unidad ve ahora a ese alumnado.

## Motivo

- **D1**: la puerta responde a «¿es alumno del centro y quién puede llevárselo?». Que el alumno no tenga familia registrada es un hecho que la conserjería tiene que **ver** («nadie puede recogerlo»). Cuando no aparece, lo que se transmite es «no existe», y eso empuja a improvisar. Lo mismo llevó a `ADR-092` (a) a quitar el requisito de matrícula.
- **D2**: el puerto ya existe, ya está enlazado en los dos módulos con su implementación ausente y ya es la fuente de «quién es alumno» para `fam_unit`. Un puerto nuevo (interfaz, implementación ausente, implementación en `alum`, dos enlaces) haría lo mismo con el doble de piezas. El nombre `StudentStageReader` se queda algo estrecho. Renombrarlo toca cinco ficheros y las pruebas sin cambiar el comportamiento, así que no compensa ahora y es reversible en cualquier momento.
- **D3**: con la lista vacía no hace falta una regla nueva para denegar. El fallo en cerrado sale de las reglas que ya existen. Una regla «alumno sin unidad ⇒ denegar» sería redundante y podría divergir.
- **D5**: un permiso nuevo añadiría matriz y roles sin proteger un dato distinto.

## Consecuencias

- **Documentación que cambia al aceptarse** (fuera del ámbito de `architect`, la hace la especificación de `1.14d-b`): `RN-PRL-30` (se quita «que **además** tengan pertenencia viva… (intersección con el universo de `OPEN-068-06`)»), `REQ-PRL/api.md §8.4` (fila de `GET /door/students?q=`), `REQ-FAM-UNIT/funcional.md §21.8` (fila de `studentsMatching`) y la fila de `OPEN-068-06` de `§21.13`, el docblock de `AuthorizedPickupList::studentsMatching()` y el del puerto.
- **Código** (estimación, sin migración ni traducciones salvo `OPEN-094-02` B): `FamUnit/Domain/StudentStageReader.php`, `FamUnit/Infrastructure/AbsentStudentStageReader.php`, `FamUnit/Infrastructure/EloquentAuthorizedPickupList.php`, `FamUnit/Domain/AuthorizedPickupList.php` (docblock), `FamUnit/Application/FamilyUnitStudentService.php` y `GuardianLinkService.php` (borrar los dos métodos sin uso), `Alum/Domain/StudentDirectory.php`, `Alum/Infrastructure/EloquentStudentDirectory.php`, `Alum/Application/StudentService.php` (la consulta), `Alum/Infrastructure/EnrollmentStudentStageReader.php`. Más las pruebas y los E2E de D7 y `apps/api/tests/Support/e2e-real-tenant.php`.
- **Privacidad**: la conserjería ve el nombre de alumnado que antes no veía. Es el mismo dato y el mismo rol, con el mismo fin (custodia del menor a la salida). No cambia el registro de actividades ni la base legal, y no hay que tocar `docs/cumplimiento/`.
- **Despliegue**: solo código. Reversible volviendo el universo atrás, sin datos que migrar.

## Preguntas abiertas

| ID | Pregunta | Opciones (la primera es la recomendada) | Bloquea |
|----|----------|------------------------------------------|---------|
| `OPEN-094-01` (resuelta 2026-12-14: **A**) | Un alumno sin unidad o sin principal no puede tener **recogida no prevista**: la autorización puntual exige al principal (`RN-FAM-UNIT-85`, `OPEN-FAM-UNIT-35`). ¿Se mantiene así? | **A (recomendada)** · Se mantiene: no se entrega, se registra alerta (`POST /pickup-alerts`) y secretaría regulariza la unidad y los vínculos antes de cualquier entrega. No cambia `ADR-068` y es coherente con «la conserjería no puede entregar a nadie a un alumno sin autorizados». · **B** · Secretaría o dirección pueden registrar una autorización puntual sin principal para alumnos sin unidad. Exige un ADR que sustituya en parte `RN-FAM-UNIT-85` y validación jurídica (quién consiente por el menor). | No (A es el estado actual) |
| `OPEN-094-02` (resuelta 2026-12-14: **A**) | ¿El resultado del buscador marca «sin unidad familiar» cuando `family_unit_code` es `null`? | **A (recomendada)** · No: hoy no se pinta nada y la ficha ya avisa con `prl.door.empty`. Sin claves nuevas. · **B** · Sí: una etiqueta en el resultado (clave nueva en cuatro idiomas). Ayuda a distinguir homónimos y anticipa el aviso. | No |

## Alternativas descartadas

- **Que `prl` componga la búsqueda** (`Alum\Domain\StudentDirectory` más `PersonDirectory` más un método nuevo de `fam_unit` para los códigos): saca la búsqueda de `fam_unit` en contra de `ADR-068 §5.5`, cambia el contrato `AuthorizedPickupList` y obliga a publicar `unitCodesOfStudents` como contrato. Es más cambio y no aporta nada.
- **Un método en `Core\Domain\PersonDirectory` que sepa quién es alumno**: `Core` pasaría a conocer la tabla de `alum` e invertiría la dependencia (`INV-007`, `AR-01`).
- **Una consulta SQL única `people ⋈ students ⋈ family_unit_students`**: lee tablas de tres módulos desde uno (`INV-007`, `AR-01`).
- **Un puerto nuevo (`StudentRoster`) en `fam_unit`**: mismo efecto que D2 con el doble de piezas. Se puede extraer más adelante sin coste para los consumidores.
- **Mantener el universo de `OPEN-068-06`**: lo descartó el usuario el 2026-12-12.
