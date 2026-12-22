<?php

namespace App\Modules\Asistencia\Application;

use App\Models\User;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\GroupSummary;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Acad\Domain\TimetableSessionDirectory;
use App\Modules\Acad\Domain\TimetableSessionSummary;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Asistencia\Domain\Models\AttendanceMark;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Core\Domain\UserDirectory;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Modules\Curso\Domain\AcademicYearReadAccess;
use App\Modules\Curso\Domain\AcademicYearReadOnlyException;
use App\Modules\Curso\Domain\AcademicYearSharedLock;
use App\Modules\Curso\Domain\AcademicYearSummary;
use App\Support\Api\ApiException;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\Scope;
use App\Support\Authorization\ScopedQuery;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * REQ-ACAD/asistencia.md §3.2, §3.3, §6 (1.13-a2 T2, `RN-ACAD-160` a `-176`, `-180`, `-181`, `-183`): **el** servicio de
 * pases de lista. Es el único fichero sancionado por `AR-10` (recurso `asistencia`) que consulta `AttendanceRoll` y
 * `AttendanceMark` para los endpoints, y el único que toma el bloqueo de serialización de `RN-ACAD-174`
 * (`pg_advisory_xact_lock` por centro, grupo y fecha). Todo acotado por ámbito con `ScopedQuery` (`ADR-044 §4.2`); lo no
 * alcanzado es `404` idéntico a lo inexistente (`RN-ACAD-183`).
 *
 * **Orden del alta** (`RN-ACAD-181`, revisión de `OPEN-ACAD-56`, C1 a C4), dentro de una transacción:
 *  1. (antes de la transacción) grupo resuelto con el centro en curso: inexistente o de otro centro ⇒ `404` **antes del
 *     bloqueo**; curso ilegible ⇒ `404`.
 *  2. `FOR SHARE` del curso (`RN-ACAD-57`) y bloqueo de (grupo, fecha). Curso de solo lectura ⇒ `409 academic-year-closed`.
 *  3. pase vivo por clave: si existe, `satisfies()` (fuera de ámbito ⇒ `404`; en ámbito ⇒ `409 roll_exists`).
 *  4. si no existe, se inserta el pase **ya con los valores definitivos que no pueden fallar** (grupo, fecha, sesión,
 *     lista guardada) y `satisfies()` (fuera de ámbito ⇒ `404` con rollback: ni fila ni auditoría).
 *  5. **solo después** las validaciones `422` y las marcas; un `422` deshace el pase. Así ni el `409` ni un `422` son
 *     oráculo de existencia.
 * Nada fuera de la base de datos antes de superar el ámbito (no se encola ni se emite nada: `after_commit` es `false`).
 */
final class AttendanceRollService
{
    /** Tipos de marca (`RN-ACAD-168`). */
    public const MARK_TYPES = ['falta', 'retraso'];

    public const MAX_MARKS = 200;

    /** Tolerancia del reloj del dispositivo (`RN-ACAD-172`). */
    private const RECORDED_AT_SKEW_MINUTES = 5;

    public function __construct(
        private readonly ScopedQuery $scopedQuery,
        private readonly GroupDirectory $groups,
        private readonly AcademicYearDirectory $years,
        private readonly AcademicYearReadAccess $readAccess,
        private readonly AcademicYearSharedLock $sharedLock,
        private readonly TimetableSessionDirectory $sessions,
        private readonly EnrollmentRoster $roster,
        private readonly SubjectDirectory $subjects,
        private readonly UserDirectory $users,
        private readonly AttendanceNameResolver $names,
        private readonly TenantSettingsReader $settings,
        private readonly TenantContext $tenant,
        private readonly TeachingMembership $membership,
        private readonly AttendanceScopeService $scope,
        private readonly AttendanceAlertService $alerts,
        private readonly AttendanceReadAudit $readAudit,
    ) {}

    // ------------------------------------------------------------------ lectura

    /**
     * Detalle acotado por ámbito y por curso legible: `404` si no existe, es de otro centro, no se alcanza o es de un curso
     * cerrado sin `curso_historico.leer` (`RN-ACAD-160`, `-183`).
     */
    public function findScoped(string $publicId, PermissionDecision $decision, User $subject): AttendanceRoll
    {
        $roll = $this->scopedQuery->constrain(AttendanceRoll::query(), 'asistencia', $decision, $subject)
            ->where('public_id', $publicId)
            ->first() ?? throw ApiException::notFound();

        $this->assertYearReadable((int) $roll->academic_year_id, $subject);

        return $roll;
    }

    /**
     * Listado acotado por ámbito. `academic_year` (`public_id`) obligatorio y legible (inexistente o ilegible ⇒ `404`,
     * ausente ⇒ `422 required`). Un filtro que no resuelve a nada da lista vacía. Orden `-roll_date`, `id`.
     *
     * @param  array{academic_year?: ?string, group?: ?string, timetable_session?: ?string, from?: ?string, to?: ?string}  $filters
     * @return LengthAwarePaginator<int, AttendanceRoll>
     */
    public function page(PermissionDecision $decision, User $subject, array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $yearPublicId = $filters['academic_year'] ?? null;

        if ($yearPublicId === null || $yearPublicId === '') {
            throw AsistenciaErrors::invalid('academic_year', 'asistencia.validation.required');
        }

        $year = $this->years->findByPublicId($yearPublicId) ?? throw ApiException::notFound();
        $this->readAccess->assertCanRead($year, $subject);

        $query = $this->scopedQuery->constrain(AttendanceRoll::query(), 'asistencia', $decision, $subject)
            ->where('academic_year_id', $year->id);

        if (($filters['group'] ?? null) !== null) {
            $group = $this->groups->findByPublicId($filters['group']);
            $query->where('group_id', $group === null ? 0 : $group->id);
        }

        if (($filters['timetable_session'] ?? null) !== null) {
            $session = $this->sessions->findByPublicIdOn($filters['timetable_session'], CarbonImmutable::now($this->settings->timezone()));
            $query->where('timetable_session_id', $session === null ? 0 : $session->id);
        }

        if (($filters['from'] ?? null) !== null) {
            $query->where('roll_date', '>=', $filters['from']);
        }

        if (($filters['to'] ?? null) !== null) {
            $query->where('roll_date', '<=', $filters['to']);
        }

        return $query->orderByDesc('roll_date')->orderBy('id')->paginate($perPage, ['*'], 'page', $page);
    }

    /**
     * Pases de una hoja del día (`RN-ACAD-177`): los de esas sesiones y, con `$groupId`, el diario de ese grupo, de esa
     * fecha, acotados por el ámbito de `asistencia.leer`.
     *
     * @param  list<int>  $sessionIds
     * @return list<AttendanceRoll>
     */
    public function rollsForSheet(PermissionDecision $decision, User $subject, string $date, array $sessionIds, ?int $groupId): array
    {
        if ($sessionIds === [] && $groupId === null) {
            return [];
        }

        $query = $this->scopedQuery->constrain(AttendanceRoll::query(), 'asistencia', $decision, $subject)
            ->where('roll_date', $date)
            ->where(function (Builder $q) use ($sessionIds, $groupId): void {
                if ($sessionIds !== []) {
                    $q->whereIn('timetable_session_id', $sessionIds);
                }

                if ($groupId !== null) {
                    $q->orWhere(fn (Builder $d) => $d->where('group_id', $groupId)->whereNull('timetable_session_id'));
                }
            });

        // `RN-ACAD-183`: la hoja también respeta la legibilidad del curso; un pase de un curso cerrado sin `curso_historico.leer` no se devuelve.
        $readable = [];

        return array_values(array_filter(
            $query->orderBy('id')->get()->all(),
            function (AttendanceRoll $roll) use ($subject, &$readable): bool {
                $yearId = (int) $roll->academic_year_id;

                if (! isset($readable[$yearId])) {
                    $year = $this->years->findById($yearId);
                    $readable[$yearId] = $year !== null && $this->readAccess->canRead($year, $subject);
                }

                return $readable[$yearId];
            },
        ));
    }

    /**
     * Presentación de un lote de pases (`§6.2`): una consulta por tipo para todo el lote (grupos, asignaturas, sesiones,
     * usuarios, marcas, matrículas y personas). Nunca ids internos, foto, documento, nacimiento ni contacto
     * (`RN-ACAD-162`). Con `$withRoster`, la lista guardada con nombres (solo el detalle).
     *
     * @param  list<AttendanceRoll>  $rolls
     * @return list<array<string, mixed>>
     */
    public function present(array $rolls, bool $withRoster): array
    {
        if ($rolls === []) {
            return [];
        }

        $rollIds = array_map(static fn (AttendanceRoll $r): int => (int) $r->id, $rolls);
        $marks = AttendanceMark::query()->whereIn('roll_id', $rollIds)->orderBy('id')->get();

        $enrollmentIds = [];

        foreach ($marks as $mark) {
            $enrollmentIds[(int) $mark->enrollment_id] = (int) $mark->enrollment_id;
        }

        if ($withRoster) {
            foreach ($rolls as $roll) {
                foreach ($roll->roster_enrollment_ids as $id) {
                    $enrollmentIds[(int) $id] = (int) $id;
                }
            }
        }

        $entries = $this->roster->entriesByIds(array_values($enrollmentIds));
        $names = $this->namesOf($entries);

        $years = $this->years->findManyById(array_values(array_unique(array_map(static fn (AttendanceRoll $r): int => (int) $r->academic_year_id, $rolls))));
        $groups = $this->groups->findManyById(array_values(array_unique(array_map(static fn (AttendanceRoll $r): int => (int) $r->group_id, $rolls))));
        $sessions = $this->sessions->findManyById(array_values(array_unique(array_filter(array_map(static fn (AttendanceRoll $r): ?int => $r->timetable_session_id === null ? null : (int) $r->timetable_session_id, $rolls)))));
        $subjects = $this->subjects->findManyById(array_values(array_unique(array_filter(array_map(static fn (AttendanceRoll $r): ?int => $r->subject_id === null ? null : (int) $r->subject_id, $rolls)))));

        $userIds = [];

        foreach ($rolls as $roll) {
            foreach ([$roll->taken_by, $roll->updated_by] as $id) {
                if ($id !== null) {
                    $userIds[(int) $id] = (int) $id;
                }
            }
        }

        $userRefs = $this->users->refsByIds(array_values($userIds));
        $user = static fn (?int $id): ?array => $id === null || ! isset($userRefs[$id]) ? null : [
            'public_id' => $userRefs[$id]->publicId,
            'display_name' => $userRefs[$id]->removed ? __('asistencia.staff.removed') : $userRefs[$id]->displayName,
        ];

        $marksByRoll = [];

        foreach ($marks as $mark) {
            $entry = $entries[(int) $mark->enrollment_id] ?? null;
            $marksByRoll[(int) $mark->roll_id][] = [
                'public_id' => $mark->public_id,
                'enrollment' => $entry?->publicId,
                'name' => $entry === null ? '' : ($names[$entry->studentPersonId] ?? ''),
                'type' => $mark->mark_type,
                'justified' => $mark->justified_at !== null,
            ];
        }

        $out = [];

        foreach ($rolls as $roll) {
            $group = $groups[(int) $roll->group_id] ?? null;
            $session = $roll->timetable_session_id === null ? null : ($sessions[(int) $roll->timetable_session_id] ?? null);
            $subject = $roll->subject_id === null ? null : ($subjects[(int) $roll->subject_id] ?? null);

            $view = [
                'public_id' => $roll->public_id,
                'academic_year' => ['public_id' => ($years[(int) $roll->academic_year_id] ?? null)?->publicId],
                'group' => $group === null ? null : ['public_id' => $group->publicId, 'name' => $group->name],
                'date' => $roll->roll_date->format('Y-m-d'),
                'kind' => $roll->timetable_session_id === null ? 'diaria' : 'sesion',
                'timetable_session' => $session === null ? null : [
                    'public_id' => $session->publicId,
                    'weekday' => $session->weekday,
                    'starts_at' => substr($session->startsAt, 0, 5),
                    'ends_at' => substr($session->endsAt, 0, 5),
                ],
                'subject' => $subject === null ? null : [
                    'public_id' => $subject->publicId,
                    'code' => $subject->code,
                    'name' => $this->names->localized($subject->nameTranslations, $subject->code),
                ],
                'version' => (int) $roll->version,
                'taken_by' => $user((int) $roll->taken_by),
                'updated_by' => $user($roll->updated_by === null ? null : (int) $roll->updated_by),
                'recorded_at' => $roll->recorded_at?->toIso8601String(),
                'created_at' => $roll->created_at?->toIso8601String(),
                'updated_at' => $roll->updated_at?->toIso8601String(),
                'marks' => $marksByRoll[(int) $roll->id] ?? [],
            ];

            if ($withRoster) {
                $list = [];

                foreach ($roll->roster_enrollment_ids as $id) {
                    $entry = $entries[(int) $id] ?? null;

                    if ($entry !== null) {
                        $list[] = ['enrollment' => $entry->publicId, 'name' => $names[$entry->studentPersonId] ?? ''];
                    }
                }

                usort($list, static fn (array $a, array $b): int => mb_strtolower($a['name']) <=> mb_strtolower($b['name']));
                $view['roster'] = $list;
            }

            $out[] = $view;
        }

        return $out;
    }

    /**
     * Nombre visible de cada persona de las entradas (una consulta), por id de persona (`AttendanceNameResolver`).
     *
     * @param  array<int|string, RosterEntry>  $entries
     * @return array<int, string>
     */
    public function namesOf(array $entries): array
    {
        return $this->names->namesOf($entries);
    }

    // ------------------------------------------------------------------ alta

    /**
     * `RN-ACAD-169`, `-181`. `$decision` es la de `asistencia.crear`.
     *
     * @param  array{group: string, date: string, timetable_session: ?string, recorded_at: ?string, marks: list<array{enrollment: string, type: string}>}  $payload
     */
    public function create(User $actor, PermissionDecision $decision, array $payload): AttendanceRoll
    {
        // (1) C1: el grupo se resuelve con el centro en curso y su ausencia es `404` antes de cualquier bloqueo.
        $group = $this->groups->findByPublicId($payload['group']) ?? throw ApiException::notFound();
        $this->assertYearReadable($group->academicYearId, $actor);

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $payload['date'], $this->settings->timezone());

        // `RN-ACAD-181` (C2, C5): el alcance sobre el grupo se comprueba ANTES de cualquier bloqueo y de cualquier `409` por curso
        // cerrado, de modo que quien no lo alcanza recibe el mismo `404` que con un grupo inexistente y no retiene bloqueos ajenos.
        $preSession = $payload['timetable_session'] === null ? null : $this->sessions->findByPublicIdOn($payload['timetable_session'], $date);

        if (! $this->reachesForCreate($actor, $decision, $group, $preSession)) {
            throw ApiException::notFound();
        }

        return DB::transaction(function () use ($actor, $decision, $payload, $group, $date): AttendanceRoll {
            // (2) `FOR SHARE` del curso y del grupo (el borrado estructural toma `FOR UPDATE` del grupo: `RN-ACAD-176`),
            // después el bloqueo de (grupo, fecha) (orden de `§5.4`). Un grupo borrado entre medias es `404`.
            $year = $this->sharedLock->lockForShareById($group->academicYearId) ?? throw ApiException::notFound();

            if ($year->isReadOnly()) {
                throw new AcademicYearReadOnlyException($year);
            }

            $this->groups->lockAliveForShare($group->id) ?? throw ApiException::notFound();
            $this->lockGroupDate($group->id, $payload['date']);

            $session = $payload['timetable_session'] === null ? null : $this->sessions->findByPublicIdOn($payload['timetable_session'], $date);

            // (3) pase vivo por clave: de sesión (sesión, fecha) o diario (grupo, fecha, sin sesión).
            $existing = $this->liveByKey($group->id, $payload['date'], $session);

            if ($existing !== null) {
                if (! $this->scopedQuery->satisfies($existing, 'asistencia', $decision, $actor)) {
                    throw ApiException::notFound();
                }

                if ($payload['timetable_session'] !== null && $session === null) {
                    throw AsistenciaErrors::invalid('timetable_session', 'asistencia.validation.parent_not_found');
                }

                throw AsistenciaErrors::conflict('roll', 'asistencia.conflict.roll_exists', ['roll' => $existing->public_id, 'version' => (int) $existing->version]);
            }

            // (4) esqueleto con la lista guardada y comprobación de ámbito en la misma transacción.
            $rosterEntries = $this->roster->activeEnrollmentsOfGroup($group->id, $date);
            $rosterIds = array_map(static fn (RosterEntry $e): int => $e->enrollmentId, $rosterEntries);
            $recordedAt = $this->recordedAt($payload['recorded_at'], $date);

            $roll = AttendanceRoll::create([
                'academic_year_id' => $group->academicYearId,
                'group_id' => $group->id,
                'roll_date' => $payload['date'],
                'timetable_session_id' => $session?->id,
                'subject_id' => $session?->subjectId,
                'version' => 1,
                'taken_by' => $actor->id,
                'recorded_at' => $recordedAt,
                'roster_enrollment_ids' => $rosterIds,
                'roster_size' => count($rosterIds),
            ]);

            if (! $this->scopedQuery->satisfies($roll, 'asistencia', $decision, $actor)) {
                throw ApiException::notFound();
            }

            // (5) validaciones de negocio, ya con el ámbito superado.
            $this->assertDate($payload['date'], $year, $date);

            if ($payload['timetable_session'] !== null) {
                $this->assertSession($session, $group, $year);
            }

            $this->assertNoKindConflict($roll);

            if ($payload['recorded_at'] !== null && $recordedAt === null) {
                throw AsistenciaErrors::invalid('recorded_at', 'asistencia.validation.recorded_at_invalid');
            }

            $wanted = $this->resolveMarks($payload['marks'], $rosterIds);

            foreach ($wanted as $enrollmentId => $type) {
                AttendanceMark::create([
                    'academic_year_id' => $roll->academic_year_id,
                    'roll_id' => $roll->id,
                    'enrollment_id' => $enrollmentId,
                    'mark_type' => $type,
                ]);
            }

            // `RN-ACAD-190`, `-191`: umbral de alertas en la misma transacción, solo para las matrículas con una falta nueva.
            $gained = array_keys(array_filter($wanted, static fn (string $type): bool => $type === 'falta'));
            $this->lockEnrollments($gained);
            $this->alerts->evaluate($roll, $gained);

            return $roll->refresh();
        });
    }

    /**
     * Alcance del actor sobre el grupo (y, con sesión, sobre su par grupo-asignatura) sin tocar la base de pases: `todos`; `grupo`
     * con el grupo en `groupIdsFor`; `clase` solo para pases de sesión con el par en `classPairsFor` (`RN-ACAD-180`), todo con el
     * curso del grupo. Es la misma regla que `satisfies()` aplica después sobre la fila; solo adelanta la respuesta.
     */
    private function reachesForCreate(User $actor, PermissionDecision $decision, GroupSummary $group, ?TimetableSessionSummary $session): bool
    {
        if ($decision->isUnrestricted()) {
            return true;
        }

        if ($decision->hasScope(Scope::Grupo) && in_array($group->id, $this->membership->groupIdsFor((int) $actor->id, $group->academicYearId), true)) {
            return true;
        }

        if ($decision->hasScope(Scope::Clase) && $session !== null) {
            foreach ($this->membership->classPairsFor((int) $actor->id, $group->academicYearId) as $pair) {
                if ($pair['group_id'] === $group->id && $pair['subject_id'] === $session->subjectId) {
                    return true;
                }
            }
        }

        return false;
    }

    // ------------------------------------------------------------------ corrección

    /**
     * `RN-ACAD-170`, `-171`. `$decision` es la de `asistencia.actualizar`.
     *
     * @param  array{version: int, recorded_at: ?string, has_recorded_at: bool, marks: list<array{enrollment: string, type: string}>}  $payload
     */
    public function update(User $actor, PermissionDecision $decision, string $publicId, array $payload): AttendanceRoll
    {
        $found = $this->findScoped($publicId, $decision, $actor);

        // `RN-ACAD-194`: la corrección devuelve marcas también en el `409` de versión caducada y en el `422 mark_justified`. Ambos se
        // detectan antes de escribir nada, así que la transacción los DEVUELVE en vez de lanzarlos: la fila `read` se confirma con el
        // recuento leído bajo el bloqueo y la excepción sale después.
        $result = DB::transaction(function () use ($actor, $decision, $found, $payload): AttendanceRoll|ApiException {
            $roll = $this->lockForWrite($found, $decision, $actor);

            if ((int) $roll->version !== $payload['version']) {
                $this->auditUpdate($roll);

                return $this->versionConflict($roll);
            }

            $date = CarbonImmutable::createFromFormat('!Y-m-d', $roll->roll_date->format('Y-m-d'), $this->settings->timezone());
            $recordedAt = $payload['has_recorded_at'] ? $this->recordedAt($payload['recorded_at'], $date) : null;

            if ($payload['has_recorded_at'] && $recordedAt === null) {
                throw AsistenciaErrors::invalid('recorded_at', 'asistencia.validation.recorded_at_invalid');
            }

            $rosterIds = array_map('intval', $roll->roster_enrollment_ids);
            $wanted = $this->resolveMarks($payload['marks'], $rosterIds);

            /** @var array<int, AttendanceMark> $current por id de matrícula */
            $current = [];

            // `FOR UPDATE` (1.13-b T2): una justificación concurrente (`justify`) bloquea las mismas filas, de modo que la comprobación
            // de `RN-ACAD-171` no se hace sobre una marca que otro acaba de justificar.
            foreach (AttendanceMark::query()->where('roll_id', $roll->id)->orderBy('id')->lockForUpdate()->get() as $mark) {
                $current[(int) $mark->enrollment_id] = $mark;
            }

            // `RN-ACAD-171`: una marca justificada ni se quita ni cambia de tipo.
            $blocked = [];

            foreach ($current as $enrollmentId => $mark) {
                if ($mark->justified_at !== null && (($wanted[$enrollmentId] ?? null) !== $mark->mark_type)) {
                    $blocked[$enrollmentId] = $enrollmentId;
                }
            }

            if ($blocked !== []) {
                $entries = $this->roster->entriesByIds(array_values($blocked));

                $this->auditUpdate($roll);

                return AsistenciaErrors::invalid('marks', 'asistencia.validation.mark_justified', ['enrollments' => array_values(array_map(static fn (RosterEntry $e): string => $e->publicId, $entries))]);
            }

            $changed = false;
            /** @var list<int> $gainedAbsence matrículas que ganan una falta en esta corrección (`RN-ACAD-190`) */
            $gainedAbsence = [];

            foreach ($current as $enrollmentId => $mark) {
                if (! isset($wanted[$enrollmentId])) {
                    $mark->delete();
                    $changed = true;
                } elseif ($wanted[$enrollmentId] !== $mark->mark_type) {
                    $mark->mark_type = $wanted[$enrollmentId];
                    $mark->save();
                    $changed = true;

                    if ($wanted[$enrollmentId] === 'falta') {
                        $gainedAbsence[] = $enrollmentId;
                    }
                }
            }

            foreach ($wanted as $enrollmentId => $type) {
                if (! isset($current[$enrollmentId])) {
                    AttendanceMark::create([
                        'academic_year_id' => $roll->academic_year_id,
                        'roll_id' => $roll->id,
                        'enrollment_id' => $enrollmentId,
                        'mark_type' => $type,
                    ]);
                    $changed = true;

                    if ($type === 'falta') {
                        $gainedAbsence[] = $enrollmentId;
                    }
                }
            }

            if ($recordedAt !== null && ($roll->recorded_at === null || ! $roll->recorded_at->equalTo($recordedAt))) {
                $roll->recorded_at = Carbon::instance($recordedAt);
                $changed = true;
            }

            // Sin cambios efectivos no se escribe ni se sube la versión.
            if ($changed) {
                $roll->version = (int) $roll->version + 1;
                $roll->save();
            }

            // `RN-ACAD-190`, `-191`: umbral de alertas en la misma transacción, solo para las matrículas con una falta nueva.
            $this->lockEnrollments($gainedAbsence);
            $this->alerts->evaluate($roll, $gainedAbsence);

            $this->auditUpdate($roll);

            return $roll->refresh();
        });

        return $result instanceof ApiException ? throw $result : $result;
    }

    // ------------------------------------------------------------------ anulación

    /** `RN-ACAD-173`. `$decision` es la de `asistencia.eliminar`. */
    public function annul(User $actor, PermissionDecision $decision, string $publicId): void
    {
        $found = $this->findScoped($publicId, $decision, $actor);

        DB::transaction(function () use ($actor, $decision, $found): void {
            $roll = $this->lockForWrite($found, $decision, $actor);
            $marks = AttendanceMark::query()->where('roll_id', $roll->id)->orderBy('id')->lockForUpdate()->get();

            if ($marks->contains(static fn (AttendanceMark $m): bool => $m->justified_at !== null)) {
                throw AsistenciaErrors::conflict('dependents', 'asistencia.conflict.has_dependents', ['dependents' => ['attendance_justifications']]);
            }

            foreach ($marks as $mark) {
                $mark->delete();
            }

            $roll->delete();
        });
    }

    // ------------------------------------------------------------------ justificación (1.13-b)

    /** Tope del intervalo de una justificación, en días contados con los dos extremos (`RN-ACAD-184`). */
    public const MAX_JUSTIFICATION_DAYS = 31;

    /**
     * `RN-ACAD-184`, `-186`: justifica **todas** las marcas vivas sin justificar de la matrícula con fecha de pase en
     * `[from, to]` que el actor alcanza (faltas y retrasos). Devuelve cuántas. `$decision` es la de `asistencia.aprobar`.
     *
     * Orden (sin oráculo de existencia, `RN-ACAD-183`): matrícula inexistente o fuera de ámbito ⇒ `404`; **después** el
     * intervalo (`422 justification_range_invalid`); curso ilegible ⇒ `404`, de solo lectura ⇒ `409 academic-year-closed`. Las
     * marcas se bloquean `FOR UPDATE` en orden de id (mismas filas que bloquea la corrección de un pase), con el curso `FOR
     * SHARE` antes (`§5.4`). No sube la versión del pase (no cambia su conjunto de marcas, `§4`).
     *
     * @param  array{enrollment: string, from: string, to: string}  $payload
     */
    public function justify(User $actor, PermissionDecision $decision, array $payload): int
    {
        $entry = $this->roster->entriesByPublicIds([$payload['enrollment']])[$payload['enrollment']] ?? throw ApiException::notFound();

        if (! $this->reachesEnrollment($entry, $decision, $actor)) {
            throw ApiException::notFound();
        }

        $from = CarbonImmutable::createFromFormat('!Y-m-d', $payload['from'], $this->settings->timezone());
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $payload['to'], $this->settings->timezone());

        if ($to->lessThan($from) || $to->greaterThan($from->addDays(self::MAX_JUSTIFICATION_DAYS - 1))) {
            throw AsistenciaErrors::invalid('to', 'asistencia.validation.justification_range_invalid', ['max' => self::MAX_JUSTIFICATION_DAYS]);
        }

        // El curso de la matrícula se resuelve y se bloquea ANTES de mirar marcas: con un intervalo sin marcas, o con todas ya
        // justificadas (repetición idempotente), un curso cerrado o ilegible debe dar igualmente 409/404.
        $yearIds = $this->yearsOfEnrollment($entry);

        foreach ($yearIds as $yearId) {
            $this->assertYearReadable($yearId, $actor);
        }

        return DB::transaction(function () use ($actor, $decision, $entry, $payload, $yearIds): int {
            $query = fn (): Builder => $this->scopedQuery->constrain(AttendanceMark::query(), 'asistencia', $decision, $actor)
                ->where('enrollment_id', $entry->enrollmentId)
                ->whereIn('academic_year_id', $yearIds)
                ->whereNull('justified_at')
                ->whereIn('roll_id', AttendanceRoll::query()->whereBetween('roll_date', [$payload['from'], $payload['to']])->select('id'));

            foreach ($yearIds as $yearId) {
                $year = $this->sharedLock->lockForShareById($yearId) ?? throw ApiException::notFound();

                if ($year->isReadOnly()) {
                    throw new AcademicYearReadOnlyException($year);
                }
            }

            // Releída ya con los cursos bloqueados y cada marca `FOR UPDATE`: una corrección concurrente que la quitó, o una
            // justificación concurrente que ya la justificó, no se pisa (la condición `justified_at IS NULL` se evalúa tras el bloqueo).
            $marks = $query()->orderBy('id')->lockForUpdate()->get();
            $now = Carbon::now();

            foreach ($marks as $mark) {
                $mark->justified_at = $now;
                $mark->justified_by = $actor->id;
                $mark->save();
            }

            // `RN-ACAD-194`: el recuento dice algo del alumno también cuando es cero. Dentro de la transacción: si el rastro falla, no se justifica.
            $this->readAudit->justification($entry, $marks->count(), $payload['from'], $payload['to']);

            return $marks->count();
        });
    }

    /**
     * `RN-ACAD-185`: retira la justificación de una marca (la marca vuelve a contar como no justificada). Una marca no
     * justificada ⇒ sin cambios. Fuera de ámbito, inexistente o de curso ilegible ⇒ `404`; curso de solo lectura ⇒ `409`.
     * No reevalúa el umbral (`RN-ACAD-191`: solo las escrituras de un pase). `$decision` es la de `asistencia.aprobar`.
     */
    public function retractJustification(User $actor, PermissionDecision $decision, string $markPublicId): void
    {
        $found = $this->scopedQuery->constrain(AttendanceMark::query(), 'asistencia', $decision, $actor)
            ->where('public_id', $markPublicId)->first() ?? throw ApiException::notFound();

        $this->assertYearReadable((int) $found->academic_year_id, $actor);

        DB::transaction(function () use ($actor, $decision, $found): void {
            $year = $this->sharedLock->lockForShareById((int) $found->academic_year_id) ?? throw ApiException::notFound();

            if ($year->isReadOnly()) {
                throw new AcademicYearReadOnlyException($year);
            }

            $mark = $this->scopedQuery->constrain(AttendanceMark::query(), 'asistencia', $decision, $actor)
                ->whereKey($found->getKey())->lockForUpdate()->first() ?? throw ApiException::notFound();

            if ($mark->justified_at !== null) {
                $mark->justified_at = null;
                $mark->justified_by = null;
                $mark->save();
            }
        });
    }

    /**
     * ¿Alcanza el actor a esta matrícula? Es la comprobación a nivel de **matrícula** de los endpoints que la reciben por
     * `public_id` (marcas, justificación): con solo el filtro de `ScopedQuery` una matrícula alcanzable pero sin marcas daría
     * lista vacía y una ajena también, y la diferencia entre `200` y `404` sería un oráculo (`RN-ACAD-183`).
     *
     * `todos` ⇒ sí. `unidad_familiar` ⇒ la matrícula es de un alumno con vínculo activo (`RN-ACAD-182`). `grupo`/`clase` ⇒ figura
     * en la lista guardada de algún pase que el actor alcanza (historial, también tras un cambio de grupo) o en la lista actual
     * de un grupo que alcanza (alumnado aún sin pases). Falla en cerrado.
     */
    public function reachesEnrollment(RosterEntry $entry, PermissionDecision $decision, User $actor): bool
    {
        if ($decision->isUnrestricted()) {
            return true;
        }

        if ($decision->hasScope(Scope::UnidadFamiliar) && in_array($entry->enrollmentId, $this->scope->familyEnrollmentIdsOf($actor), true)) {
            return true;
        }

        // El curso de la matrícula en el predicado: usa el índice (centro, curso, grupo, fecha) en vez de recorrer la tabla.
        $yearIds = $this->yearsOfEnrollment($entry);

        if ($yearIds !== [] && $this->scopedQuery->constrain(AttendanceRoll::query(), 'asistencia', $decision, $actor)
            ->whereIn('attendance_rolls.academic_year_id', $yearIds)
            ->whereRaw('?::bigint = ANY(attendance_rolls.roster_enrollment_ids)', [$entry->enrollmentId])->exists()) {
            return true;
        }

        $today = CarbonImmutable::now($this->settings->timezone())->startOfDay();

        foreach ($this->scope->reachedGroupIds($actor, $decision) as $groupId) {
            foreach ($this->roster->activeEnrollmentsOfGroup($groupId, $today) as $current) {
                if ($current->enrollmentId === $entry->enrollmentId) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @var array<int, list<int>> */
    private array $enrollmentYearsMemo = [];

    /**
     * Cursos académicos de una matrícula, deducidos de las listas guardadas de los pases (`Alum` no expone el curso de una
     * matrícula; una matrícula es de un solo curso). Una consulta por curso con pases, sobre el prefijo del índice
     * (centro, curso). Sin pases que la incluyan ⇒ vacío (no hay nada que justificar ni leer).
     *
     * @return list<int>
     */
    public function yearsOfEnrollment(RosterEntry $entry): array
    {
        if (isset($this->enrollmentYearsMemo[$entry->enrollmentId])) {
            return $this->enrollmentYearsMemo[$entry->enrollmentId];
        }

        $found = [];

        foreach ($this->scope->yearIds() as $yearId) {
            if (AttendanceRoll::query()->where('academic_year_id', $yearId)
                ->whereRaw('?::bigint = ANY(attendance_rolls.roster_enrollment_ids)', [$entry->enrollmentId])->exists()) {
                $found[] = $yearId;
            }
        }

        return $this->enrollmentYearsMemo[$entry->enrollmentId] = $found;
    }

    // ------------------------------------------------------------------ privado

    /**
     * Escritura sobre un pase ya encontrado: `FOR SHARE` del curso (cerrado ⇒ `409 academic-year-closed`), bloqueo de
     * (grupo, fecha) y releída `FOR UPDATE` **por el ámbito**: si entre medias lo anularon o el actor dejó de alcanzarlo,
     * `404`.
     */
    private function lockForWrite(AttendanceRoll $found, PermissionDecision $decision, User $actor): AttendanceRoll
    {
        $year = $this->sharedLock->lockForShareById((int) $found->academic_year_id) ?? throw ApiException::notFound();

        if ($year->isReadOnly()) {
            throw new AcademicYearReadOnlyException($year);
        }

        $this->lockGroupDate((int) $found->group_id, $found->roll_date->format('Y-m-d'));

        return $this->scopedQuery->constrain(AttendanceRoll::query(), 'asistencia', $decision, $actor)
            ->whereKey($found->getKey())->lockForUpdate()->first() ?? throw ApiException::notFound();
    }

    /** `RN-ACAD-174`: exclusión mutua por centro, grupo y fecha (`§5.4`, opción A). Solo este servicio escribe pases. */
    private function lockGroupDate(int $groupId, string $date): void
    {
        DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["asistencia:{$this->tenant->tenantId()}:{$groupId}:{$date}"]);
    }

    /**
     * `RN-ACAD-190`: exclusión mutua por centro y matrícula, **tras** escribir las marcas y en orden de id (sin ciclos entre
     * pases): evita que dos pases de fechas distintas cuenten el mismo recuento de faltas. Solo este servicio toma bloqueos.
     *
     * @param  list<int>  $enrollmentIds
     */
    private function lockEnrollments(array $enrollmentIds): void
    {
        $ids = array_values(array_unique($enrollmentIds));
        sort($ids);

        foreach ($ids as $enrollmentId) {
            DB::select('select pg_advisory_xact_lock(hashtextextended(?, 0))', ["asistencia-alert:{$this->tenant->tenantId()}:{$enrollmentId}"]);
        }
    }

    private function liveByKey(int $groupId, string $date, ?TimetableSessionSummary $session): ?AttendanceRoll
    {
        $query = AttendanceRoll::query()->where('roll_date', $date);

        return $session !== null
            ? $query->where('timetable_session_id', $session->id)->first()
            : $query->where('group_id', $groupId)->whereNull('timetable_session_id')->first();
    }

    private function assertYearReadable(int $yearId, User $actor): void
    {
        $year = $this->years->findById($yearId) ?? throw ApiException::notFound();
        $this->readAccess->assertCanRead($year, $actor);
    }

    /** `RN-ACAD-164`: no futura y dentro del curso. */
    private function assertDate(string $day, AcademicYearSummary $year, CarbonImmutable $date): void
    {
        if ($day < $year->startsOn->toDateString() || $day > $year->endsOn->toDateString()) {
            throw AsistenciaErrors::invalid('date', 'asistencia.validation.roll_outside_academic_year');
        }

        if ($day > CarbonImmutable::now($this->settings->timezone())->toDateString()) {
            throw AsistenciaErrors::invalid('date', 'asistencia.validation.roll_date_in_future');
        }
    }

    /** `RN-ACAD-165`. */
    private function assertSession(?TimetableSessionSummary $session, GroupSummary $group, AcademicYearSummary $year): void
    {
        if ($session === null || $session->academicYearId !== $year->id) {
            throw AsistenciaErrors::invalid('timetable_session', 'asistencia.validation.parent_not_found');
        }

        if ($session->groupId !== $group->id || ! $session->occursOnDate) {
            throw AsistenciaErrors::invalid('timetable_session', 'asistencia.validation.session_not_on_date');
        }
    }

    /** `RN-ACAD-163`: para un grupo y fecha, un pase diario o pases de sesión, nunca los dos. */
    private function assertNoKindConflict(AttendanceRoll $roll): void
    {
        $others = AttendanceRoll::query()
            ->where('group_id', $roll->group_id)->where('roll_date', $roll->roll_date->format('Y-m-d'))
            ->where('id', '!=', $roll->id);

        $roll->timetable_session_id === null ? $others->whereNotNull('timetable_session_id') : $others->whereNull('timetable_session_id');

        if ($others->exists()) {
            throw AsistenciaErrors::invalid('timetable_session', 'asistencia.validation.roll_kind_conflict');
        }
    }

    /** `RN-ACAD-172`: instante declarado, no futuro en más de 5 minutos ni anterior a la fecha del pase; `null` si no vale. */
    private function recordedAt(?string $value, CarbonImmutable $date): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }

        $at = CarbonImmutable::parse($value);

        if ($at->greaterThan(CarbonImmutable::now()->addMinutes(self::RECORDED_AT_SKEW_MINUTES)) || $at->lessThan($date->startOfDay())) {
            return null;
        }

        return $at;
    }

    /**
     * Valida y resuelve las marcas (`RN-ACAD-167`, `-168`): como mucho 200, tipo válido, sin matrículas repetidas y todas
     * en la lista guardada del pase.
     *
     * @param  list<array{enrollment: string, type: string}>  $marks
     * @param  list<int>  $rosterIds
     * @return array<int, string> tipo por id de matrícula
     */
    private function resolveMarks(array $marks, array $rosterIds): array
    {
        if (count($marks) > self::MAX_MARKS) {
            throw AsistenciaErrors::invalid('marks', 'asistencia.validation.marks_too_many', ['max' => self::MAX_MARKS]);
        }

        $seen = [];

        foreach ($marks as $mark) {
            if (! in_array($mark['type'], self::MARK_TYPES, true)) {
                throw AsistenciaErrors::invalid('marks', 'asistencia.validation.mark_type_invalid');
            }

            if (isset($seen[$mark['enrollment']])) {
                throw AsistenciaErrors::invalid('marks', 'asistencia.validation.marks_duplicated');
            }

            $seen[$mark['enrollment']] = true;
        }

        $entries = $this->roster->entriesByPublicIds(array_keys($seen));
        $inRoster = array_flip($rosterIds);
        $wanted = [];

        foreach ($marks as $mark) {
            $entry = $entries[$mark['enrollment']] ?? null;

            if ($entry === null || ! isset($inRoster[$entry->enrollmentId])) {
                throw AsistenciaErrors::invalid('marks', 'asistencia.validation.enrollment_not_in_roll_group');
            }

            $wanted[$entry->enrollmentId] = $mark['type'];
        }

        return $wanted;
    }

    /** Lectura que hace una corrección, con las marcas vigentes bajo el bloqueo del pase (`RN-ACAD-194`). */
    private function auditUpdate(AttendanceRoll $roll): void
    {
        $this->readAudit->roll($roll, AttendanceMark::query()->where('roll_id', $roll->id)->count(), AttendanceReadAudit::PURPOSE_ROLL_UPDATE);
    }

    /** `409 roll_version_conflict` con el estado actual del pase en `params` (`RN-ACAD-170`); el actor ya alcanza este pase. */
    private function versionConflict(AttendanceRoll $roll): ApiException
    {
        $view = $this->present([$roll], false)[0];

        return AsistenciaErrors::conflict('version', 'asistencia.conflict.roll_version_conflict', [
            'version' => (int) $roll->version,
            'marks' => $view['marks'],
            'updated_by' => $view['updated_by'],
            'updated_at' => $view['updated_at'],
        ]);
    }
}
