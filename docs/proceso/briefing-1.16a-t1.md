# Briefing T1 · 1.16-a (módulo `calif`: interfaces y vetos en `acad`, consumo de `alum`)

> Briefing de `explorer` (2026-12-16, 141 k tokens / 69 llamadas) para pegar al prompt del `implementer` del tramo T1.
> Especificación APROBADA: `docs/modulos/REQ-CALIF/funcional.md`. Alcance de T1: §1.1 fila `1.16-a` («T1 acad (interfaces, vetos) y consumo de alum»).
> La decisión `OPEN-CALIF-06` = A (cambios aditivos en la entrega del primer consumidor) es vinculante y no se reabre.

## Ficheros a imitar

- **Directorios en `acad`** — `Acad/Domain/SubjectDirectory.php` + `SubjectSummary.php` + `Acad/Infrastructure/EloquentSubjectDirectory.php` (memoiza por petición/tenant, binding `scoped()`, solo filas vivas del centro). Molde exacto para `AcademicPeriodDirectory` y `GradingScaleDirectory`.
- **Registros de vetos en `acad`** — `Acad/Domain/StructureDeletionVeto.php` (`moduleCode()`, `appliesTo(): StructureEntity`, `check(int): ?VetoFailure`) + `StructureDeletionVetoRegistry` + `InMemoryStructureDeletionVetoRegistry` + ejecutor `Acad/Application/StructureVetoes.php` (filtra por `appliesTo` y `ModuleAvailability::isEnabled`, `RN-CURSO-60`). Replica para los dos registros nuevos de períodos y escalas (hoy no existen: `grep *PeriodVeto*/*ScaleVeto*` da cero).
- **Veto registrado por un módulo externo** — `Asistencia/Infrastructure/AttendanceMarkEnrollmentVeto.php` (veto en el registro único de `alum`: `EnrollmentVeto`, caso `Annulment`, cuenta acotada) y `AttendanceRollGroupDeletionVeto.php` (veto en `acad`); ambos registrados en `AsistenciaServiceProvider::boot()` (L57-60). El de `calif` se registra igual desde `CalifServiceProvider::boot()`.
- **Módulo nuevo** — plantilla completa: `apps/api/app/Modules/Asistencia/` (provider con `moduleDescriptor()`/`declaredPermissions()`, migraciones en `Database/migrations/`, lang). Esqueleto con `php artisan make:module Calif --code=calif` **sin `--entity`** (spec §8: modelos a mano; modelos y migraciones de `calif` son del T2).
- **Tests** — `tests/Feature/Asistencia/ModuleRegistrationTest.php`, `tests/Feature/Asistencia/AttendanceVetoesTest.php` (patrón: filtra por `moduleCode()`, 409 y módulo descontratado ⇒ veto no se ejecuta), helper `contractModule($tenant, 'calif')` en `tests/Support/AsistenciaTestHelpers.php`.

## Puntos de contacto (firmas que se respetan)

- `Acad/Domain/StructureEntity.php`: enum `{Group, Course}` → **añadir `Subject = 'subject'`** (RN-CALIF-29).
- `Acad/Application/SubjectService.php` (L88-119, `delete`) y `GroupSubjectsService.php` (L38-75, `replace` de `PUT /groups/{id}/subjects`): hoy NO pasan por `StructureVetoes` (dependientes hardcodeados `groups`/`teaching_assignments`); ampliar a invocar el veto de estructura con `StructureEntity::Subject`.
- `Acad/Application/AcademicPeriodService.php` (`update` L97, `delete` L138) y `GradingScaleService.php` (`update` L79, `delete` L112): puntos de invocación de los vetos nuevos; respuesta `StructureErrors::hasDependents` (`acad.conflict.has_dependents` y `acad.dependents.{clave}`, `lang/es/acad.php` L147/L163).
- `Acad/Infrastructure/AcadServiceProvider.php` (L55-78): bindings `scoped` de los directorios nuevos (precedente `SubjectDirectory` L66-67) y de los InMemory registries (precedente L61).
- `Alum/Domain/` (NO se modifica, solo se consume): `EnrollmentVetoRegistry` (registro único, 1.13-a1), `EnrollmentVeto::check(EnrollmentVetoContext): ?EnrollmentVetoFailure`, `EnrollmentVetoCase::Annulment`, contexto `{case, ?enrollmentId, studentId, academicYearId, courseId, ?fromGroupId, ?toGroupId}`, fallo `{dependent, count}`; ejecución en `Alum/Application/EnrollmentService.php` L513-521.
- `Acad/Domain/TeachingMembership.php` L27: `classPairsFor(int $userId, int $academicYearId): list<array{group_id: int, subject_id: int}>` **ya existe** (1.13-a1, impl `EloquentTeachingMembership.php` L49, binding L73 del provider). Solo consumir.
- `GradingScaleValue` (modelo de `acad`) ya tiene columna `is_passing` (fillable), pero «aprobado» se **deriva** en la mixta (`RN-ACAD-87`): no leer la columna a ciegas.
- Contratación en tests: `contractModule($tenant, 'calif')` sobre `module_subscriptions` (platform); nombres en `lang/{es,en,de,fr}/modules.php` (la entrada `asistencia` es el molde; spec §8 pide `modules.calif`).

## Lo que NO existe y hay que crear (T1)

1. `Acad\Domain\AcademicPeriodDirectory` + resumen + impl (forma REQ-ACAD §7.2 L446: resumen por public_id/id interno —id, curso académico, etapa, tipo, fechas—; períodos vivos de una etapa ordenados por `starts_on`; «qué período contiene esta fecha en esta etapa»). `AcademicPeriod` ya expone `academic_year_id` en la propia fila (fillable del modelo, L44-50).
2. `Acad\Domain\GradingScaleDirectory` + resumen + impl (forma L447: tipo, rango, decimales, umbral y valores/tramos con su `is_passing` como objetos inmutables + la operación pura «¿es aprobado en esta escala?»).
3. **Ampliación aditiva de `SubjectDirectory`** (obligada por REQ-CALIF §7.3): el resumen añade curso de etapa y etapa; nueva operación «asignaturas que cursa un grupo» (`groupId` → `list<SubjectSummary>`, solo `group_subjects` vivas del centro). Cambio aditivo: los consumidores actuales (resolvers de `Asistencia`) no rompen.
4. **Dos registros de vetos nuevos en `acad`** (`RN-ACAD-63` períodos lectivos, `RN-ACAD-77` escalas) con su ejecutor, molde `StructureDeletionVeto`. Semántica que deben soportar (`RN-CALIF-14` y `-17`): período — veto de borrado y de cambio de `period_type` del período lectivo referenciado por un período de evaluación vivo (cambio de fechas sí se admite); escala — veto de borrado y de cambios de `min_value`/`max_value`/`decimals`/`passing_min_value`, y de borrado/cambio de `is_passing` o límites de tramo; código, nombre y etiquetas sí se admiten.
5. `StructureEntity::Subject` + invocación del veto en `SubjectService::delete` y `GroupSubjectsService::replace` (`RN-CALIF-29`, 409 `has_dependents`).
6. **Esqueleto del módulo `calif`** (`make:module` sin `--entity`): `CalifServiceProvider` con `moduleDescriptor()` (`code=calif`, `name_key=modules.calif`, `phase=1`, `depends_on=['curso','acad','alum']`, `essential=false`) y `declaredPermissions()` según `REQ-CALIF/permisos.md` §1/§3/§4; `ModuleRegistrationTest` (molde del de Asistencia); lang `modules.calif` y recursos de permiso en es/en/de/fr.
7. **Veto de `calif` en el registro único de `alum`** (`RN-CALIF-29`): clase `Calif...EnrollmentVeto` (módulo `calif`, caso `Annulment`, cuenta acotada de calificaciones vivas, sin bloquear filas ajenas) registrada desde `CalifServiceProvider::boot()`. Como la tabla `grades` es del T2: los tests que la requieran quedan **rojos a propósito** (precedente `1.15-b T1b`), marcados con `// T2: verde al crear la tabla`.

## Riesgos / sorpresas detectadas

- `SubjectSummary` actual (`{id, publicId, code, nameTranslations}`) es más estrecha de lo que pide §7.3 de REQ-CALIF: la ampliación es el punto 3 de arriba (cambio aditivo aprobado).
- `make:module` sin `--entity` NO genera el test de aislamiento ni las migraciones: se escriben a mano (modelo: `Asistencia/Database/migrations/`, prefijo `2026_12_…_1001xx`). La batería de aislamiento general vive en `tests/Feature/Tenancy/IsolationBatteryTest.php` (modelos nuevos, casos #8/#9); es de T2.
- La batería de módulos contratados NO es un seeder: `SyncModuleRegistry` sincroniza desde los descriptors declarados; `calif` aparece solo al declarar su provider.
- El diseño de los registros de vetos queda libre pero debe seguir la forma `RN-ACAD-21`/`RN-CURSO-30`: acotado, en la transacción, sin bloquear filas ajenas, `moduleCode()` + `ModuleAvailability`.

## Nota Nemotron

El `explorer` no consultó a `nemotron-ask`: el material eran ~20 ficheros pequeños (ninguno >300 líneas) y búsquedas exactas de `grep`. **Fila a añadir en `docs/metricas-agentes.md`**: `1.16-a T1 | explorer | briefing T1 | 141464 | 69 | 2.5 | n/d | sin consulta a Nemotron (material corto y localizable con grep)`.
