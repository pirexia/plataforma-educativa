<?php

namespace App\Modules\Inf\Application;

use App\Models\User;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\GroupSummary;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Alum\Domain\EnrollmentDayEntry;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\StudentDirectory;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Curso\Domain\AcademicYearSummary;
use App\Modules\Inf\Domain\Models\AdaptationPlan;
use App\Modules\Inf\Domain\Models\AdaptationPlanDay;
use App\Modules\Inf\Domain\Models\InfantGroup;
use App\Support\Api\ApiException;
use App\Support\Api\ValidationErrorBag;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\Scope;
use App\Support\Authorization\ScopedQuery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/api.md §4, funcional.md §5.4, §13.5 (1.18-d, `REQ-INF-004`): plan de adaptación del personal y sus lecturas,
 * también las de la familia. Fichero sancionado de `AR-10` para `adaptacion_infantil`: los planes existentes se buscan con
 * `ScopedQuery`; el grupo destino de un alta se comprueba con la pertenencia docente. Lo no alcanzado es `404`.
 *
 * Bloqueos de toda escritura (§13.5.2 punto 8): curso → grupo de `acad` → tramo → matrícula, en `FOR SHARE`; el plan, en
 * `FOR UPDATE`, también al anotar un día. Escrituras por instancia (`AR-15`).
 */
final class AdaptationPlanService
{
    private const RESOURCE = 'adaptacion_infantil';

    public function __construct(
        private readonly InfYears $years,
        private readonly GroupDirectory $groups,
        private readonly EnrollmentRoster $roster,
        private readonly StudentDirectory $students,
        private readonly TeachingMembership $membership,
        private readonly PersonDirectory $people,
        private readonly TenantSettingsReader $settings,
        private readonly ScopedQuery $scopedQuery,
        private readonly AdaptationPlanReader $reader,
        private readonly AdaptationPlanPresenter $presenter,
        private readonly DailyLogReadGuard $guard,
    ) {}

    /**
     * Listado de un curso, ordenado por nombre en memoria sobre el conjunto ya acotado (§13.5.2 punto 6).
     *
     * @param  array{group: ?string, student: ?string, status: ?string}  $filters
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function page(string $yearPublicId, array $filters, int $page, int $perPage, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();
        $year = $this->years->forListing($yearPublicId, $actor);
        $query = $this->scopedQuery->constrain(AdaptationPlan::query()->with('days'), self::RESOURCE, $decision, $actor)
            ->where('academic_year_id', $year->id);
        $band = null;
        $personId = null;

        if ($filters['group'] !== null) {
            $group = $this->groups->findByPublicId($filters['group']);

            // #1126: un grupo no alcanzado es el mismo `404` que uno inexistente.
            if ($group === null || $group->academicYearId !== $year->id || ! $this->reachesForListing($group, $actor, $decision)) {
                throw ApiException::notFound();
            }

            $band = InfantGroup::query()->where('group_id', $group->id)->first() ?? throw ApiException::notFound();
            $query->where('group_id', $group->id);
        }

        if ($filters['student'] !== null) {
            $personId = $this->students->personIdOfStudent($filters['student']);
            $query->where('student_person_id', $personId ?? 0);
        }

        $familyOnly = array_filter($decision->scopes, static fn (Scope $s): bool => $s !== Scope::UnidadFamiliar) === [];

        if ($filters['status'] !== null && ! $familyOnly) {
            $query->where('status', $filters['status']);
        }

        $plans = array_values($query->orderBy('id')->get()->all());
        $rows = $this->presenter->summaries($plans);
        $order = array_keys($rows);
        usort($order, static fn (int $a, int $b): int => [mb_strtolower($rows[$a]['student']['display_name'] ?? ''), (int) $plans[$a]->id]
            <=> [mb_strtolower($rows[$b]['student']['display_name'] ?? ''), (int) $plans[$b]->id]);
        $slice = array_slice($order, ($page - 1) * $perPage, $perPage);

        $this->recordPageRead($band, $personId, array_map(static fn (int $i): AdaptationPlan => $plans[$i], $slice));

        return ['rows' => array_map(static fn (int $i): array => $rows[$i], $slice), 'total' => count($plans)];
    }

    /**
     * Detalle para el personal y la familia (`RN-INF-61`, `-71`): un borrador o un vínculo que no alcanza son `404`. Cupo
     * antes de buscar; fila `read` antes de devolver.
     *
     * @return array<string, mixed>
     */
    public function show(string $publicId, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();
        $plan = $this->find($publicId, $actor, $decision);

        return $this->readPlan($plan);
    }

    /**
     * Alta de un plan en `borrador` (§13.5.2 punto 1).
     *
     * @param  array{enrollment: string, notes: ?string, days: list<array{date: string, planned_entry: string, planned_exit: string}>}  $input
     * @return array<string, mixed>
     */
    public function create(array $input, User $actor, PermissionDecision $decision): array
    {
        $dates = array_column($input['days'], 'date');
        $first = min($dates);
        $last = max($dates);
        $student = $this->student($input['enrollment'], $first) ?? throw ApiException::notFound();
        $year = $this->years->forRow($student->academicYearId, $actor);
        $groupId = $student->groupId;

        if ($groupId === null) {
            throw $decision->isUnrestricted() ? $this->notActive() : ApiException::notFound();
        }

        if (! $this->reaches($groupId, $student->academicYearId, $actor, $decision)) {
            throw ApiException::notFound();
        }

        $this->assertInYear($input['days'], $year);
        $exists = fn () => InfErrors::invalid('enrollment', 'inf.validation.plan_exists');

        try {
            $plan = DB::transaction(function () use ($input, $first, $last, $groupId, $actor, $decision, $exists): AdaptationPlan {
                $this->lockStructure($this->student($input['enrollment'], $first)->academicYearId ?? throw ApiException::notFound(), $groupId);
                $this->roster->lockForShare([$input['enrollment']]);
                $student = $this->student($input['enrollment'], $first) ?? throw ApiException::notFound();

                if ($student->groupId !== $groupId) {
                    // Cambió de grupo entre la comprobación y el bloqueo.
                    $groupId = $student->groupId ?? throw $this->notActive();
                    $this->lockStructure($student->academicYearId, $groupId);

                    if (! $this->reaches($groupId, $student->academicYearId, $actor, $decision)) {
                        throw ApiException::notFound();
                    }
                }

                $atEnd = $this->student($input['enrollment'], $last);

                if (! $student->occupiesPlace || $atEnd === null || ! $atEnd->occupiesPlace || ! InfantGroup::query()->where('group_id', $groupId)->exists()) {
                    throw $this->notActive();
                }

                if ($this->reader->existsForEnrollment($student->enrollmentId)) {
                    throw $exists();
                }

                $plan = AdaptationPlan::create([
                    'academic_year_id' => $student->academicYearId,
                    'enrollment_id' => $student->enrollmentId,
                    'group_id' => $groupId,
                    'student_person_id' => $student->studentPersonId,
                    'status' => AdaptationPlan::STATUS_DRAFT,
                    'notes' => $input['notes'],
                ]);

                foreach ($input['days'] as $day) {
                    $this->insertDay($plan, $day);
                }

                return $plan;
            });
        } catch (QueryException $e) {
            // Único por matrícula: un alta simultánea se adelantó.
            throw ($e->errorInfo[0] ?? null) === '23505' ? $exists() : $e;
        }

        return $this->presenter->detail($plan->load('days'));
    }

    /**
     * `notes` y `days[]`, que sustituye el calendario emparejando por fecha (§13.5.2 punto 2). Admitido también publicado.
     * Devuelve contenido guardado: fila `read` y cupo.
     *
     * @param  array<string, mixed>  $body  cuerpo en crudo
     * @return array<string, mixed>
     */
    public function update(string $publicId, array $body, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();
        $found = $this->find($publicId, $actor, $decision);

        if (! array_key_exists('notes', $body) && ! array_key_exists('days', $body)) {
            throw InfErrors::invalid('body', 'inf.validation.no_changes');
        }

        $errors = new ValidationErrorBag;
        $notes = array_key_exists('notes', $body)
            ? DailyLogEntryFields::text($body['notes'], 'notes', (int) config('inf.text.notes_max'), $errors)
            : null;
        $days = array_key_exists('days', $body) ? AdaptationDays::validate($body['days'], $errors) : null;
        $errors->throwIfAny();

        return DB::transaction(function () use ($found, $body, $notes, $days, $actor, $decision): array {
            $plan = $this->lockPlan($found, $actor, $decision);

            if ($days !== null) {
                $this->replaceDays($plan, $days, $actor);
            }

            if (array_key_exists('notes', $body)) {
                $plan->notes = $notes;
            }

            $plan->save();

            return $this->readPlan($plan);
        });
    }

    /**
     * `RN-INF-62`, §13.5.2 punto 3: anota, corrige o (`null`) borra la evolución de un día.
     *
     * @param  array<string, mixed>  $body  cuerpo en crudo
     * @return array<string, mixed>
     */
    public function recordEvolution(string $dayPublicId, array $body, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();
        $day = AdaptationPlanDay::query()->where('public_id', $dayPublicId)->firstOrFail();
        $found = $this->scoped($actor, $decision)->whereKey($day->plan_id)->firstOrFail();
        $this->years->forRow((int) $found->academic_year_id, $actor);

        if (! array_key_exists('evolution', $body)) {
            throw InfErrors::invalid('evolution', 'inf.validation.no_changes');
        }

        $errors = new ValidationErrorBag;
        $text = DailyLogEntryFields::text($body['evolution'], 'evolution', (int) config('inf.text.evolution_max'), $errors);
        $errors->throwIfAny();

        return DB::transaction(function () use ($day, $found, $text, $actor, $decision): array {
            $plan = $this->lockPlan($found, $actor, $decision);
            // Releído tras el bloqueo del plan: un día quitado mientras tanto es `404`.
            $row = AdaptationPlanDay::query()->whereKey($day->id)->lockForUpdate()->firstOrFail();

            if ($text !== null) {
                $date = $row->plan_date->format('Y-m-d');

                if ($date > CarbonImmutable::now($this->settings->timezone())->format('Y-m-d')) {
                    throw InfErrors::invalid('evolution', 'inf.validation.date_in_future');
                }

                $enrollment = $this->enrollmentPublicId($plan);

                if (! ($this->student($enrollment, $date)->occupiesPlace ?? false)) {
                    throw $this->notActive();
                }
            }

            if ($text !== $row->evolution) {
                $row->fill([
                    'evolution' => $text,
                    'evolution_recorded_at' => $text === null ? null : now(),
                    'evolution_recorded_by' => $text === null ? null : (int) $actor->id,
                ])->save();
            }

            $this->recordPlanRead($plan);

            return $this->presenter->day($row);
        });
    }

    /**
     * `RN-INF-61`: publica; repetirlo no cambia nada.
     *
     * @return array<string, mixed>
     */
    public function publish(string $publicId, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();
        $found = $this->find($publicId, $actor, $decision);

        return DB::transaction(function () use ($found, $actor, $decision): array {
            $plan = $this->lockPlan($found, $actor, $decision);

            if ($plan->status !== AdaptationPlan::STATUS_PUBLISHED) {
                $plan->fill(['status' => AdaptationPlan::STATUS_PUBLISHED, 'published_at' => now(), 'published_by' => (int) $actor->id])->save();
            }

            return $this->readPlan($plan);
        });
    }

    /** §13.5.2 punto 10: borrado lógico del plan, de sus días y de su evolución. */
    public function delete(string $publicId, User $actor, PermissionDecision $decision): void
    {
        $found = $this->find($publicId, $actor, $decision);

        DB::transaction(function () use ($found, $actor, $decision): void {
            $plan = $this->lockPlan($found, $actor, $decision);

            foreach (AdaptationPlanDay::query()->where('plan_id', $plan->id)->get() as $day) {
                $day->delete();
            }

            $plan->delete();
        });
    }

    /**
     * @param  list<array{date: string, planned_entry: string, planned_exit: string}>  $days
     */
    private function replaceDays(AdaptationPlan $plan, array $days, User $actor): void
    {
        $current = AdaptationPlanDay::query()->where('plan_id', $plan->id)->get()
            ->keyBy(static fn (AdaptationPlanDay $d): string => $d->plan_date->format('Y-m-d'))->all();
        $sent = array_column($days, null, 'date');
        $removed = array_diff_key($current, $sent);

        foreach ($removed as $day) {
            if ($day->evolution !== null) {
                throw InfErrors::conflict('inf.conflict.day_has_evolution');
            }
        }

        // Curso y matrícula solo se comprueban sobre las fechas nuevas (§13.5.2 puntos 2 y 5).
        $new = array_diff_key($sent, $current);

        if ($new !== []) {
            $this->assertInYear($days, $this->years->forRow((int) $plan->academic_year_id, $actor), array_keys($new));
            $enrollment = $this->enrollmentPublicId($plan);

            foreach ([min(array_keys($new)), max(array_keys($new))] as $date) {
                if (! ($this->student($enrollment, $date)->occupiesPlace ?? false)) {
                    throw $this->notActive();
                }
            }
        }

        foreach ($removed as $day) {
            $day->delete();
        }

        foreach ($sent as $date => $day) {
            isset($current[$date])
                ? $current[$date]->fill(['planned_entry' => $day['planned_entry'].':00', 'planned_exit' => $day['planned_exit'].':00'])->save()
                : $this->insertDay($plan, $day);
        }
    }

    /** @param  array{date: string, planned_entry: string, planned_exit: string}  $day */
    private function insertDay(AdaptationPlan $plan, array $day): void
    {
        AdaptationPlanDay::create([
            'academic_year_id' => $plan->academic_year_id,
            'plan_id' => $plan->id,
            'plan_date' => $day['date'],
            'planned_entry' => $day['planned_entry'].':00',
            'planned_exit' => $day['planned_exit'].':00',
        ]);
    }

    /**
     * `RN-INF-60`: cada día, dentro del curso; con `$only`, solo esas fechas.
     *
     * @param  list<array{date: string, planned_entry: string, planned_exit: string}>  $days
     * @param  list<string>|null  $only
     */
    private function assertInYear(array $days, AcademicYearSummary $year, ?array $only = null): void
    {
        $errors = new ValidationErrorBag;

        foreach ($days as $index => $day) {
            if (($only === null || in_array($day['date'], $only, true))
                && ($day['date'] < $year->startsOn->toDateString() || $day['date'] > $year->endsOn->toDateString())) {
                $errors->add("days.{$index}.date", 'inf.validation.date_outside_academic_year', 'inf.validation.date_outside_academic_year');
            }
        }

        $errors->throwIfAny();
    }

    /** El plan vivo que el actor alcanza y cuyo curso puede leer. */
    private function find(string $publicId, User $actor, PermissionDecision $decision): AdaptationPlan
    {
        $plan = $this->scoped($actor, $decision)->where('public_id', $publicId)->firstOrFail();
        $this->years->forRow((int) $plan->academic_year_id, $actor);

        return $plan;
    }

    /** @return Builder<AdaptationPlan> */
    private function scoped(User $actor, PermissionDecision $decision): Builder
    {
        return $this->scopedQuery->constrain(AdaptationPlan::query(), self::RESOURCE, $decision, $actor);
    }

    private function reaches(int $groupId, int $academicYearId, User $actor, PermissionDecision $decision): bool
    {
        return $decision->isUnrestricted()
            || ($decision->hasScope(Scope::Grupo) && in_array($groupId, $this->membership->groupIdsFor((int) $actor->id, $academicYearId), true));
    }

    /** La familia solo alcanza el grupo en el que hay algún plan que puede ver. */
    private function reachesForListing(GroupSummary $group, User $actor, PermissionDecision $decision): bool
    {
        return $this->reaches($group->id, $group->academicYearId, $actor, $decision)
            || ($decision->hasScope(Scope::UnidadFamiliar)
                && $this->scoped($actor, $decision)->where('group_id', $group->id)->exists());
    }

    private function lockStructure(int $academicYearId, int $groupId): void
    {
        $this->years->lockForShare($academicYearId);
        $this->groups->lockAliveForShare($groupId) ?? throw ApiException::notFound();
        InfantGroup::query()->where('group_id', $groupId)->sharedLock()->first();
    }

    /** Bloqueos de un plan existente y su relectura `FOR UPDATE`, con el alcance de este momento. */
    private function lockPlan(AdaptationPlan $found, User $actor, PermissionDecision $decision): AdaptationPlan
    {
        $this->lockStructure((int) $found->academic_year_id, (int) $found->group_id);
        $this->roster->lockForShare([$this->enrollmentPublicId($found)]);

        return $this->scoped($actor, $decision)->whereKey($found->id)->lockForUpdate()->firstOrFail();
    }

    private function enrollmentPublicId(AdaptationPlan $plan): string
    {
        $entry = $this->roster->entriesByIds([(int) $plan->enrollment_id])[(int) $plan->enrollment_id] ?? throw ApiException::notFound();

        return $entry->publicId;
    }

    private function student(string $enrollment, string $date): ?EnrollmentDayEntry
    {
        return $this->roster->dayEntriesByPublicIds([$enrollment], CarbonImmutable::createFromFormat('!Y-m-d', $date, $this->settings->timezone()))[$enrollment] ?? null;
    }

    private function notActive(): ApiException
    {
        return InfErrors::invalid('enrollment', 'inf.validation.enrollment_not_active_on_date');
    }

    /**
     * Fila `read` antes de devolver un plan guardado.
     *
     * @return array<string, mixed>
     */
    private function readPlan(AdaptationPlan $plan): array
    {
        $detail = $this->presenter->detail($plan->load('days'));
        $this->recordPlanRead($plan);

        return $detail;
    }

    private function recordPlanRead(AdaptationPlan $plan): void
    {
        $this->guard->recordPlans('infant_adaptation_plan', (int) $plan->id, (string) $plan->public_id, [(string) $plan->public_id], 1);
    }

    /**
     * §13.5.2 punto 7: sujeto, el alumno si se filtra por él; si no, el grupo si se filtra por él; sin filtro, una fila por
     * cada grupo de la página. Página vacía sin sujeto: ninguna.
     *
     * @param  list<AdaptationPlan>  $page
     */
    private function recordPageRead(?InfantGroup $band, ?int $personId, array $page): void
    {
        $ids = static fn (array $plans): array => array_values(array_map(static fn (AdaptationPlan $p): string => (string) $p->public_id, $plans));
        $students = static fn (array $plans): int => count(array_unique(array_map(static fn (AdaptationPlan $p): int => (int) $p->student_person_id, $plans)));

        if ($personId !== null) {
            $publicId = $this->people->refsByIds([$personId])[$personId]->publicId ?? null;
            $this->guard->recordPlans('person', $personId, $publicId, $ids($page), $students($page));

            return;
        }

        if ($band !== null) {
            $this->guard->recordPlans('infant_group', (int) $band->id, (string) $band->public_id, $ids($page), $students($page));

            return;
        }

        $byGroup = [];

        foreach ($page as $plan) {
            $byGroup[(int) $plan->group_id][] = $plan;
        }

        foreach ($byGroup as $groupId => $plans) {
            $row = InfantGroup::query()->where('group_id', $groupId)->first();
            // Un grupo con planes vivos tiene tramo (vetos); si faltara, el sujeto es cada plan.
            if ($row === null) {
                array_map($this->recordPlanRead(...), $plans);

                continue;
            }

            $this->guard->recordPlans('infant_group', (int) $row->id, (string) $row->public_id, $ids($plans), $students($plans));
        }
    }
}
