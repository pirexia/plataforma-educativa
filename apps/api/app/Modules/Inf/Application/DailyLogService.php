<?php

namespace App\Modules\Inf\Application;

use App\Models\User;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\GroupSummary;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Alum\Domain\EnrollmentDayEntry;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Alum\Domain\StudentDirectory;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Inf\Domain\Models\DailyLog;
use App\Modules\Inf\Domain\Models\DailyLogEntry;
use App\Modules\Inf\Domain\Models\InfantGroup;
use App\Support\Api\ApiException;
use App\Support\Api\ValidationErrorBag;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\Scope;
use App\Support\Authorization\ScopedQuery;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/api.md §2, funcional.md §5.2, §13.3 (1.18-b, `REQ-INF-003`): parte diario del personal (día del grupo, parte,
 * anotaciones, masivo y publicación) y sus lecturas, también las de la familia (detalle e histórico). Fichero sancionado de `AR-10` para `agenda_infantil`: las filas existentes se buscan
 * con `ScopedQuery`; el grupo destino de un alta se comprueba con la pertenencia docente. Lo no alcanzado es `404`.
 *
 * Bloqueos de toda escritura (§13.3.2 punto 4), en `FOR SHARE` y antes de leer: curso → grupo de `acad` → tramo
 * (`infant_groups`, contra su cambio) → matrículas (contra su anulación). Escrituras por instancia (`AR-15`).
 */
final class DailyLogService
{
    private const RESOURCE = 'agenda_infantil';

    public function __construct(
        private readonly InfYears $years,
        private readonly GroupDirectory $groups,
        private readonly EnrollmentRoster $roster,
        private readonly TeachingMembership $membership,
        private readonly PersonDirectory $people,
        private readonly TenantSettingsReader $settings,
        private readonly ScopedQuery $scopedQuery,
        private readonly DailyLogReader $reader,
        private readonly DailyLogReadGuard $guard,
        private readonly DailyLogPresenter $presenter,
        private readonly StudentDirectory $students,
        private readonly DailyLogCursor $cursor,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * Día del grupo: un elemento por alumno (§13.3.2 punto 2). No crea partes.
     *
     * @return list<array<string, mixed>>
     */
    public function day(string $groupPublicId, string $date, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();
        [$group, $band] = $this->infantGroup($groupPublicId, $actor, $decision);
        $this->assertNotFuture($date);

        [$students, $logs] = $this->dayList($group->id, $date);
        $personIds = array_values(array_map(static fn (EnrollmentDayEntry $s): int => $s->studentPersonId, $students));
        $names = $this->people->refsByIds($personIds);
        $births = $this->people->birthDatesByIds($personIds);
        $rows = [];

        foreach ($students as $enrollmentId => $student) {
            $name = $names[$student->studentPersonId]->displayName ?? '';
            $log = $logs[$enrollmentId] ?? null;
            $birth = $births[$student->studentPersonId]->birthDate ?? null;

            $rows[] = [
                'enrollment' => ['public_id' => $student->publicId],
                'student' => ['public_id' => $student->studentPublicId, 'display_name' => $name, 'birth_date' => $birth],
                'daily_log' => $log === null ? null : $this->presenter->logWith($log, $student, $name),
            ];
        }

        usort($rows, static fn (array $a, array $b): int => [mb_strtolower($a['student']['display_name']), $a['enrollment']['public_id']]
            <=> [mb_strtolower($b['student']['display_name']), $b['enrollment']['public_id']]);

        // `RN-INF-30`: la fila, antes de devolver. El sujeto es el grupo infantil.
        $this->guard->record('infant_group', (int) $band->id, (string) $band->public_id, ['date' => $date], array_values(array_map(
            static fn (DailyLog $log): string => (string) $log->public_id,
            $logs,
        )), count($rows));

        return $rows;
    }

    /**
     * Detalle de un parte para el personal y la familia (`RN-INF-24`, `-71`): el conjunto de ámbitos completo, así que un
     * borrador, un parte eliminado o un vínculo que no alcanza son `404`. Cupo antes de buscar; fila `read` antes de devolver.
     *
     * @return array<string, mixed>
     */
    public function show(string $publicId, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();
        $log = $this->scopedQuery->constrain(DailyLog::query()->with('entries'), self::RESOURCE, $decision, $actor)
            ->where('public_id', $publicId)->firstOrFail();
        $this->years->forRow((int) $log->academic_year_id, $actor);
        $presented = $this->presenter->many([$log], $this->staffIds([(int) $log->id], $actor, $decision))[0];
        $this->recordLogRead($log);

        return $presented;
    }

    /**
     * Histórico por cursor `(log_date, id)` descendente, por alumno (ficha) o por grupo. La familia solo ve lo publicado de
     * sus hijos (su resolutor); el filtro `status` solo cuenta para el personal. Un alumno desconocido o no alcanzado da lista
     * vacía.
     *
     * @param  array{student: ?string, group: ?string, from: ?string, to: ?string, status: ?string}  $filters
     * @return array{rows: list<array<string, mixed>>, next_cursor: ?string, has_more: bool}
     */
    public function history(array $filters, ?string $cursor, int $limit, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();
        $query = $this->scopedQuery->constrain(DailyLog::query()->with('entries'), self::RESOURCE, $decision, $actor);
        $band = null;
        $personId = null;

        if ($filters['group'] !== null) {
            $group = $this->groups->findByPublicId($filters['group']) ?? throw ApiException::notFound();
            $this->years->forRow($group->academicYearId, $actor);
            $band = InfantGroup::query()->where('group_id', $group->id)->first() ?? throw ApiException::notFound();

            // #1126: un grupo no alcanzado es el mismo `404` que uno inexistente. La familia solo alcanza el grupo en el que
            // hay algún parte que puede ver.
            if (! $this->reachesForHistory($group, $actor, $decision)) {
                throw ApiException::notFound();
            }

            $query->where('group_id', $group->id);
        } else {
            // §13.3.2 punto 11: los partes de cursos que el actor no puede leer se omiten.
            $query->whereIn('academic_year_id', array_values(array_filter(
                $this->reader->academicYearIds(),
                fn (int $yearId): bool => $this->years->isReadable($yearId, $actor),
            )));
        }

        if ($filters['student'] !== null) {
            $personId = $this->students->personIdOfStudent($filters['student']);
            $query->where('student_person_id', $personId ?? 0);
        }

        if ($filters['from'] !== null) {
            $query->whereDate('log_date', '>=', $filters['from']);
        }

        if ($filters['to'] !== null) {
            $query->whereDate('log_date', '<=', $filters['to']);
        }

        $familyOnly = array_filter($decision->scopes, static fn (Scope $s): bool => $s !== Scope::UnidadFamiliar) === [];

        if ($filters['status'] !== null && ! $familyOnly) {
            $query->where('status', $filters['status']);
        }

        $fingerprint = $this->cursor->fingerprint($filters);

        if ($cursor !== null) {
            [$date, $id] = $this->cursor->decode($cursor, $fingerprint, $this->tenant->tenantId());

            $query->where(function (Builder $q) use ($date, $id): void {
                $q->whereDate('log_date', '<', $date)
                    ->orWhere(fn (Builder $same) => $same->whereDate('log_date', $date)->where('id', '<', $id));
            });
        }

        $found = $query->orderByDesc('log_date')->orderByDesc('id')->limit($limit + 1)->get();
        $hasMore = $found->count() > $limit;
        $page = array_values($found->take($limit)->all());
        $rows = $this->presenter->many($page, $this->staffIds(array_map(static fn (DailyLog $l): int => (int) $l->id, $page), $actor, $decision));

        $this->recordHistoryRead($band, $filters['student'] === null ? null : $personId, $page);
        $last = $page === [] ? null : $page[count($page) - 1];

        return [
            'rows' => $rows,
            'next_cursor' => $hasMore && $last !== null
                ? $this->cursor->encode($last->log_date->format('Y-m-d'), (int) $last->id, $fingerprint, $this->tenant->tenantId())
                : null,
            'has_more' => $hasMore,
        ];
    }

    private function reachesForHistory(GroupSummary $group, User $actor, PermissionDecision $decision): bool
    {
        $staff = array_filter($decision->scopes, static fn (Scope $s): bool => $s !== Scope::UnidadFamiliar) !== [];

        if ($staff && $this->reaches($group->id, $group->academicYearId, $actor, $decision)) {
            return true;
        }

        return $decision->hasScope(Scope::UnidadFamiliar)
            && $this->scopedQuery->constrain(DailyLog::query()->where('group_id', $group->id), self::RESOURCE, $decision, $actor)->exists();
    }

    /**
     * `RN-INF-30`, §13.3.2 punto 7: sujeto, el alumno si se filtra por él y, si no, el grupo. Solo por alumno, una lista vacía
     * no devuelve nada de nadie (no se anota).
     *
     * @param  list<DailyLog>  $page
     */
    private function recordHistoryRead(?InfantGroup $band, ?int $personId, array $page): void
    {
        $dates = array_map(static fn (DailyLog $l): string => $l->log_date->format('Y-m-d'), $page);
        $context = $dates === [] ? [] : ['from' => min($dates), 'to' => max($dates)];
        $ids = array_map(static fn (DailyLog $l): string => (string) $l->public_id, $page);
        $students = count(array_unique(array_map(static fn (DailyLog $l): int => (int) $l->student_person_id, $page)));

        if ($personId !== null && ($page !== [] || $band !== null)) {
            $publicId = $this->people->refsByIds([$personId])[$personId]->publicId ?? null;
            $this->guard->record('person', $personId, $publicId, $context, $ids, $students, DailyLogReadGuard::PURPOSE_HISTORY);
        } elseif ($band !== null) {
            $this->guard->record('infant_group', (int) $band->id, (string) $band->public_id, $context, $ids, $students, DailyLogReadGuard::PURPOSE_HISTORY);
        }
    }

    /**
     * De esos partes, los que el actor alcanza como **personal**; el resto se le presentan como a la familia.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function staffIds(array $ids, User $actor, PermissionDecision $decision): array
    {
        $staff = array_values(array_filter($decision->scopes, static fn (Scope $s): bool => $s !== Scope::UnidadFamiliar));

        if ($ids === [] || $staff === []) {
            return [];
        }

        $query = $this->scopedQuery->constrain(DailyLog::query()->whereIn('id', $ids), self::RESOURCE,
            new PermissionDecision($decision->code, true, $staff, $decision->sources), $actor);

        return array_values(array_map('intval', $query->pluck('id')->all()));
    }

    /**
     * Alta explícita de un parte en `borrador`.
     *
     * @param  array{enrollment: string, date: string, mood: ?string, day_notes: ?string}  $input
     * @return array<string, mixed>
     */
    public function create(array $input, User $actor, PermissionDecision $decision): array
    {
        $this->assertNotFuture($input['date']);
        $target = $this->target($input['enrollment'], $input['date'], $actor, $decision);
        $exists = fn () => InfErrors::invalid('date', 'inf.validation.daily_log_exists');

        $log = DB::transaction(function () use ($input, $target, $actor, $decision, $exists): DailyLog {
            [$entry, $log, $groupId] = $this->lockTarget($target, $input['enrollment'], $input['date'], $actor, $decision);

            if ($log !== null) {
                throw $exists();
            }

            return $this->insertLog($entry, $groupId, $input['date'], ['mood' => $input['mood'], 'day_notes' => $input['day_notes']]) ?? throw $exists();
        });

        return $this->presenter->log($log);
    }

    /**
     * Cabecera del parte, también publicado (`RN-INF-28`). Devuelve contenido guardado: fila `read` y cupo.
     *
     * @param  array<string, mixed>  $body  cuerpo en crudo
     * @return array<string, mixed>
     */
    public function update(string $publicId, array $body, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();
        $found = $this->find($publicId, $actor, $decision);
        $changes = $this->headerChanges($body);

        return DB::transaction(function () use ($found, $changes, $actor, $decision): array {
            $log = $this->lockLog($found, $actor, $decision);
            $log->fill($changes)->save();

            return $this->readLog($log);
        });
    }

    /** `RN-INF-29`: borrado lógico del parte y de sus anotaciones. */
    public function delete(string $publicId, User $actor, PermissionDecision $decision): void
    {
        $found = $this->find($publicId, $actor, $decision);

        DB::transaction(function () use ($found, $actor, $decision): void {
            $log = $this->lockLog($found, $actor, $decision);

            foreach (DailyLogEntry::query()->where('daily_log_id', $log->id)->get() as $entry) {
                $entry->delete();
            }

            $log->delete();
        });
    }

    /**
     * Anota a un alumno; crea el parte en `borrador` si falta. Un `client_ref` repetido devuelve la anotación ya creada
     * (`RN-INF-27`).
     *
     * @param  array{enrollment: string, date: string, client_ref: ?string, fields: array<string, mixed>}  $input
     * @return array{entry: array<string, mixed>, replayed: bool}
     */
    public function addEntry(array $input, User $actor, PermissionDecision $decision): array
    {
        $this->assertNotFuture($input['date']);

        if ($input['client_ref'] !== null && ($previous = $this->entryByClientRef($input['client_ref'])) !== null) {
            return $this->replayEntry($previous, $input, $actor, $decision);
        }

        $target = $this->target($input['enrollment'], $input['date'], $actor, $decision);

        try {
            return DB::transaction(function () use ($input, $target, $actor, $decision): array {
                [$student, $log, $groupId] = $this->lockTarget($target, $input['enrollment'], $input['date'], $actor, $decision);
                $log ??= $this->logOrExisting($student, $groupId, $input['date'], $actor, $decision);
                $entry = $this->insertEntry($log, $input['fields'], $input['client_ref']);

                return [
                    'entry' => $this->presenter->entry($entry) + ['daily_log' => ['public_id' => $log->public_id, 'status' => $log->status]],
                    'replayed' => false,
                ];
            });
        } catch (QueryException $e) {
            // Único de `client_ref`: un reenvío simultáneo se adelantó.
            $previous = $input['client_ref'] !== null && ($e->errorInfo[0] ?? null) === '23505' ? $this->entryByClientRef($input['client_ref']) : null;

            if ($previous === null) {
                throw $e;
            }

            return $this->replayEntry($previous, $input, $actor, $decision);
        }
    }

    /**
     * @param  array<string, mixed>  $body  cuerpo en crudo
     * @return array<string, mixed>
     */
    public function updateEntry(string $publicId, array $body, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();
        [$entry, $found] = $this->findEntry($publicId, $actor, $decision);
        $errors = new ValidationErrorBag;

        if (array_key_exists('kind', $body)) {
            $errors->add('kind', 'inf.validation.field_not_editable', 'inf.validation.field_not_editable');
            $errors->throwIfAny();
        }

        $sent = array_intersect_key($body, array_flip(DailyLogEntryFields::EDITABLE));

        if ($sent === []) {
            throw InfErrors::invalid('body', 'inf.validation.no_changes');
        }

        return DB::transaction(function () use ($entry, $found, $sent, $actor, $decision): array {
            $log = $this->lockLog($found, $actor, $decision);
            $row = DailyLogEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail();
            $current = $this->presenter->entry($row);
            $errors = new ValidationErrorBag;
            $fields = DailyLogEntryFields::validate($sent + array_intersect_key($current, array_flip(['kind', ...DailyLogEntryFields::EDITABLE])), '', $errors);
            $errors->throwIfAny();
            unset($fields['kind']);

            $row->fill($fields)->save();
            $this->recordLogRead($log);

            return $this->presenter->entry($row);
        });
    }

    public function deleteEntry(string $publicId, User $actor, PermissionDecision $decision): void
    {
        [$entry, $found] = $this->findEntry($publicId, $actor, $decision);

        DB::transaction(function () use ($entry, $found, $actor, $decision): void {
            $this->lockLog($found, $actor, $decision);
            DailyLogEntry::query()->whereKey($entry->id)->lockForUpdate()->firstOrFail()->delete();
        });
    }

    /**
     * `RN-INF-26`: las mismas anotaciones a todos los de la lista del día salvo los excluidos; todo o nada.
     *
     * @param  array{group: string, date: string, entries: list<array<string, mixed>>, excluded: list<string>}  $input
     * @return array{affected: int, excluded: int, daily_logs: list<array{public_id: string, enrollment: string}>}
     */
    public function bulk(array $input, User $actor, PermissionDecision $decision): array
    {
        [$group] = $this->infantGroup($input['group'], $actor, $decision);
        $this->assertNotFuture($input['date']);

        return DB::transaction(function () use ($input, $group, $actor, $decision): array {
            $this->lockGroup($group);
            [$students] = $this->dayList($group->id, $input['date']);
            $this->roster->lockForShare(array_values(array_map(static fn (EnrollmentDayEntry $s): string => $s->publicId, $students)));
            // La lectura, después de los bloqueos, y con los partes en `FOR SHARE` contra su borrado (#1124).
            [$students, $logs] = $this->dayList($group->id, $input['date'], true);

            $excluded = array_values(array_unique($input['excluded']));
            $listed = array_map(static fn (EnrollmentDayEntry $s): string => $s->publicId, $students);

            if (array_diff($excluded, $listed) !== []) {
                throw InfErrors::invalid('excluded_enrollments', 'inf.validation.excluded_not_in_group');
            }

            $done = [];

            foreach ($students as $enrollmentId => $student) {
                if (in_array($student->publicId, $excluded, true)) {
                    continue;
                }

                $log = $logs[$enrollmentId] ?? $this->logOrExisting($student, $group->id, $input['date'], $actor, $decision);

                foreach ($input['entries'] as $fields) {
                    $this->insertEntry($log, $fields, null);
                }

                $done[] = ['public_id' => (string) $log->public_id, 'enrollment' => $student->publicId];
            }

            return ['affected' => count($done), 'excluded' => count($excluded), 'daily_logs' => $done];
        });
    }

    /** El grupo sigue al alcance del actor (repetición idempotente del masivo, `CA-INF-036`). */
    public function assertGroupReachable(string $groupPublicId, User $actor, PermissionDecision $decision): void
    {
        $this->infantGroup($groupPublicId, $actor, $decision);
    }

    /**
     * Publica un parte; repetirlo no cambia nada.
     *
     * @return array<string, mixed>
     */
    public function publish(string $publicId, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();
        $found = $this->find($publicId, $actor, $decision);

        return DB::transaction(function () use ($found, $actor, $decision): array {
            $log = $this->lockLog($found, $actor, $decision);

            if ($log->status !== DailyLog::STATUS_PUBLISHED) {
                $this->markPublished($log, $actor);
            }

            return $this->readLog($log);
        });
    }

    /** `RN-INF-25`: publica todos los borradores del grupo y día; no crea partes. */
    public function publishGroup(string $groupPublicId, string $date, User $actor, PermissionDecision $decision): int
    {
        [$group] = $this->infantGroup($groupPublicId, $actor, $decision);
        $this->assertNotFuture($date);

        return DB::transaction(function () use ($group, $date, $actor): int {
            $this->lockGroup($group);
            $drafts = static fn ($logs) => $logs->filter(static fn (DailyLog $l): bool => $l->status === DailyLog::STATUS_DRAFT);
            $ids = array_values($drafts($this->reader->ofGroupOn($group->id, $date))->map(static fn (DailyLog $l): int => (int) $l->enrollment_id)->all());
            $this->roster->lockForShare(array_values(array_map(static fn (RosterEntry $e): string => $e->publicId, $this->roster->entriesByIds($ids))));
            $published = 0;

            foreach ($drafts($this->reader->ofGroupOn($group->id, $date)) as $log) {
                $this->markPublished($log, $actor);
                $published++;
            }

            return $published;
        });
    }

    /** El parte vivo que el actor alcanza y cuyo curso puede leer. */
    private function find(string $publicId, User $actor, PermissionDecision $decision): DailyLog
    {
        $log = $this->scoped($actor, $decision)->where('public_id', $publicId)->firstOrFail();
        $this->years->forRow((int) $log->academic_year_id, $actor);

        return $log;
    }

    /** @return array{0: DailyLogEntry, 1: DailyLog} */
    private function findEntry(string $publicId, User $actor, PermissionDecision $decision): array
    {
        $entry = DailyLogEntry::query()->where('public_id', $publicId)->firstOrFail();
        $log = $this->scoped($actor, $decision)->whereKey($entry->daily_log_id)->firstOrFail();
        $this->years->forRow((int) $log->academic_year_id, $actor);

        return [$entry, $log];
    }

    /** Consulta de partes acotada a los ámbitos de **personal** (`unidad_familiar` no cuenta aquí). */
    /** @return Builder<DailyLog> */
    private function scoped(User $actor, PermissionDecision $decision): Builder
    {
        return $this->scopedQuery->constrain(DailyLog::query(), self::RESOURCE, $this->staff($decision), $actor);
    }

    private function staff(PermissionDecision $decision): PermissionDecision
    {
        $scopes = array_values(array_filter($decision->scopes, static fn (Scope $s): bool => $s !== Scope::UnidadFamiliar));

        // La familia no ve grupos ni escribe.
        if ($scopes === []) {
            throw ApiException::notFound();
        }

        return new PermissionDecision($decision->code, true, $scopes, $decision->sources);
    }

    private function reaches(int $groupId, int $academicYearId, User $actor, PermissionDecision $decision): bool
    {
        return $this->staff($decision)->isUnrestricted()
            || ($decision->hasScope(Scope::Grupo) && in_array($groupId, $this->membership->groupIdsFor((int) $actor->id, $academicYearId), true));
    }

    /** @return array{0: GroupSummary, 1: InfantGroup} grupo infantil, legible y al alcance del actor; si no, `404` */
    private function infantGroup(string $publicId, User $actor, PermissionDecision $decision): array
    {
        $group = $this->groups->findByPublicId($publicId) ?? throw ApiException::notFound();
        $this->years->forRow($group->academicYearId, $actor);

        if (! $this->reaches($group->id, $group->academicYearId, $actor, $decision)) {
            throw ApiException::notFound();
        }

        return [$group, InfantGroup::query()->where('group_id', $group->id)->first() ?? throw ApiException::notFound()];
    }

    private function lockGroup(GroupSummary $group): void
    {
        $this->lockStructure($group->academicYearId, $group->id);
    }

    private function lockStructure(int $academicYearId, int $groupId): void
    {
        $this->years->lockForShare($academicYearId);
        $this->groups->lockAliveForShare($groupId) ?? throw ApiException::notFound();
        InfantGroup::query()->where('group_id', $groupId)->sharedLock()->first();
    }

    /** Bloqueos de un parte existente y su relectura `FOR UPDATE`, con el alcance de este momento. */
    private function lockLog(DailyLog $found, User $actor, PermissionDecision $decision): DailyLog
    {
        $this->lockStructure((int) $found->academic_year_id, (int) $found->group_id);
        $enrollment = $this->roster->entriesByIds([(int) $found->enrollment_id])[(int) $found->enrollment_id] ?? throw ApiException::notFound();
        $this->roster->lockForShare([$enrollment->publicId]);

        return $this->scoped($actor, $decision)->whereKey($found->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Destino de un alta, sin bloqueos: el grupo del parte si existe y, si no, el de hoy (§13.3.2 punto 3).
     *
     * @return array{academicYearId: int, groupId: int}
     */
    private function target(string $enrollment, string $date, User $actor, PermissionDecision $decision): array
    {
        $student = $this->student($enrollment, $date) ?? throw ApiException::notFound();
        $this->years->forRow($student->academicYearId, $actor);
        $groupId = $this->reader->ofEnrollmentOn($student->enrollmentId, $date)->group_id ?? $student->groupId;

        if ($groupId === null) {
            throw $this->staff($decision)->isUnrestricted() ? $this->notActive() : ApiException::notFound();
        }

        if (! $this->reaches((int) $groupId, $student->academicYearId, $actor, $decision)) {
            throw ApiException::notFound();
        }

        return ['academicYearId' => $student->academicYearId, 'groupId' => (int) $groupId];
    }

    /**
     * Bloquea el destino y lo relee. Sin parte todavía, exige matrícula que ocupe plaza ese día en un grupo infantil.
     *
     * @param  array{academicYearId: int, groupId: int}  $target
     * @return array{0: EnrollmentDayEntry, 1: ?DailyLog, 2: int}
     */
    private function lockTarget(array $target, string $enrollment, string $date, User $actor, PermissionDecision $decision): array
    {
        $this->lockStructure($target['academicYearId'], $target['groupId']);
        $this->roster->lockForShare([$enrollment]);

        $student = $this->student($enrollment, $date) ?? throw ApiException::notFound();
        // `FOR SHARE` del parte (#1124): contra su borrado mientras se anota.
        $log = $this->reader->ofEnrollmentOn($student->enrollmentId, $date, true);
        $groupId = (int) ($log->group_id ?? $student->groupId ?? throw $this->notActive());

        if ($groupId !== $target['groupId']) {
            // Cambió de grupo entre la comprobación y el bloqueo.
            $this->lockStructure($student->academicYearId, $groupId);
        }

        if (! $this->reaches($groupId, $student->academicYearId, $actor, $decision)) {
            throw ApiException::notFound();
        }

        if ($log === null && (! $student->occupiesPlace || ! InfantGroup::query()->where('group_id', $groupId)->exists())) {
            throw $this->notActive();
        }

        return [$student, $log, $groupId];
    }

    private function student(string $enrollment, string $date): ?EnrollmentDayEntry
    {
        return $this->roster->dayEntriesByPublicIds([$enrollment], $this->civil($date))[$enrollment] ?? null;
    }

    private function notActive(): ApiException
    {
        return InfErrors::invalid('enrollment', 'inf.validation.enrollment_not_active_on_date');
    }

    /**
     * Alumnos del día (§13.3.2 punto 2): los partes ya escritos en el grupo y los que hoy ocupan plaza sin parte ese día en
     * otro grupo.
     *
     * @return array{0: array<int, EnrollmentDayEntry>, 1: array<int, DailyLog>} por id de matrícula
     */
    private function dayList(int $groupId, string $date, bool $lock = false): array
    {
        $logs = $this->reader->ofGroupOn($groupId, $date, $lock)->keyBy(static fn (DailyLog $l): int => (int) $l->enrollment_id)->all();
        $current = [];

        foreach ($this->roster->occupyingEnrollmentsOfGroup($groupId, $this->civil($date), true) as $entry) {
            $current[$entry->enrollmentId] = $entry;
        }

        $elsewhere = $current === [] ? [] : $this->reader->enrollmentIdsWithLogInOtherGroup(array_keys($current), $groupId, $date);
        $listed = array_diff_key($current, array_flip($elsewhere));
        $missing = array_keys(array_diff_key($logs, $listed));
        $listed += $missing === [] ? [] : $this->roster->entriesByIds($missing);
        ksort($listed);

        $publicIds = array_values(array_map(static fn (RosterEntry $e): string => $e->publicId, $listed));
        $students = [];

        foreach ($publicIds === [] ? [] : $this->roster->dayEntriesByPublicIds($publicIds, $this->civil($date)) as $student) {
            $students[$student->enrollmentId] = $student;
        }

        ksort($students);

        return [$students, $logs];
    }

    /**
     * Crea el parte; `null` si otra petición lo creó antes (único por matrícula y fecha). Con punto de salvaguarda para no
     * abortar la transacción.
     *
     * @param  array<string, mixed>  $header
     */
    private function insertLog(EnrollmentDayEntry $student, int $groupId, string $date, array $header = []): ?DailyLog
    {
        try {
            return DB::transaction(static fn (): DailyLog => DailyLog::create($header + [
                'academic_year_id' => $student->academicYearId,
                'enrollment_id' => $student->enrollmentId,
                'group_id' => $groupId,
                'student_person_id' => $student->studentPersonId,
                'log_date' => $date,
                'status' => DailyLog::STATUS_DRAFT,
            ]));
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) !== '23505') {
                throw $e;
            }

            return null;
        }
    }

    /** El choque de dos primeras anotaciones se absorbe: nunca un `500` (§13.3.2 punto 4). */
    private function logOrExisting(EnrollmentDayEntry $student, int $groupId, string $date, User $actor, PermissionDecision $decision): DailyLog
    {
        $log = $this->insertLog($student, $groupId, $date)
            ?? $this->reader->ofEnrollmentOn($student->enrollmentId, $date, true)
            ?? throw ApiException::notFound();

        if (! $this->reaches((int) $log->group_id, $student->academicYearId, $actor, $decision)) {
            throw ApiException::notFound();
        }

        return $log;
    }

    /** @param  array<string, mixed>  $fields */
    private function insertEntry(DailyLog $log, array $fields, ?string $clientRef): DailyLogEntry
    {
        return DailyLogEntry::create($fields + [
            'academic_year_id' => $log->academic_year_id,
            'daily_log_id' => $log->id,
            'client_ref' => $clientRef,
        ]);
    }

    /** También las borradas: un `client_ref` no se reutiliza (§13.3.2 punto 8). */
    private function entryByClientRef(string $clientRef): ?DailyLogEntry
    {
        return DailyLogEntry::withTrashed()->where('client_ref', $clientRef)->first();
    }

    /**
     * La anotación ya creada, o `409` sin contenido si está borrada, es de un parte fuera de alcance o el cuerpo difiere.
     *
     * @param  array{enrollment: string, date: string, client_ref: ?string, fields: array<string, mixed>}  $input
     * @return array{entry: array<string, mixed>, replayed: bool}
     */
    private function replayEntry(DailyLogEntry $previous, array $input, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();
        $reused = static fn () => InfErrors::conflict('inf.conflict.client_ref_reused');
        $log = $previous->trashed() ? null : $this->scoped($actor, $decision)->whereKey($previous->daily_log_id)->first();

        if ($log === null || ! $this->years->isReadable((int) $log->academic_year_id, $actor)) {
            throw $reused();
        }

        $student = $this->roster->entriesByIds([(int) $log->enrollment_id])[(int) $log->enrollment_id] ?? null;
        $stored = $this->presenter->entry($previous);
        $sent = $input['fields'];

        if ($student?->publicId !== $input['enrollment'] || $log->log_date->format('Y-m-d') !== $input['date']
            || array_intersect_key($stored, $sent) != $sent) {
            throw $reused();
        }

        $this->recordLogRead($log);

        return ['entry' => $stored + ['daily_log' => ['public_id' => $log->public_id, 'status' => $log->status]], 'replayed' => true];
    }

    /** @return array<string, mixed> el parte con su fila `read` ya escrita */
    private function readLog(DailyLog $log): array
    {
        $log->load('entries');
        $this->recordLogRead($log);

        return $this->presenter->log($log);
    }

    private function recordLogRead(DailyLog $log): void
    {
        $this->guard->record('infant_daily_log', (int) $log->id, (string) $log->public_id, ['date' => $log->log_date->format('Y-m-d')], [(string) $log->public_id], 1);
    }

    private function markPublished(DailyLog $log, User $actor): void
    {
        $log->fill(['status' => DailyLog::STATUS_PUBLISHED, 'published_at' => now(), 'published_by' => (int) $actor->id])->save();
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function headerChanges(array $body): array
    {
        $errors = new ValidationErrorBag;
        $changes = [];

        if (array_key_exists('mood', $body)) {
            if ($body['mood'] !== null && ! in_array($body['mood'], DailyLog::MOODS, true)) {
                $errors->add('mood', 'inf.validation.mood_invalid', 'inf.validation.mood_invalid');
            }

            $changes['mood'] = $body['mood'];
        }

        if (array_key_exists('day_notes', $body)) {
            $changes['day_notes'] = DailyLogEntryFields::text($body['day_notes'], 'day_notes', (int) config('inf.text.day_notes_max'), $errors);
        }

        if ($changes === []) {
            $errors->add('body', 'inf.validation.no_changes', 'inf.validation.no_changes');
        }

        $errors->throwIfAny();

        return $changes;
    }

    private function assertNotFuture(string $date): void
    {
        if ($date > CarbonImmutable::now($this->settings->timezone())->format('Y-m-d')) {
            throw InfErrors::invalid('date', 'inf.validation.date_in_future');
        }
    }

    private function civil(string $date): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m-d', $date, $this->settings->timezone());
    }
}
