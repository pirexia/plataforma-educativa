<?php

namespace App\Modules\Inf\Application;

use App\Models\User;
use App\Modules\Acad\Domain\AcademicPeriodDirectory;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\GroupSummary;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Alum\Domain\EnrollmentDayEntry;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\StudentDirectory;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Inf\Domain\Models\DevelopmentIndicator;
use App\Modules\Inf\Domain\Models\DevelopmentReport;
use App\Modules\Inf\Domain\Models\DevelopmentReportAreaNote;
use App\Modules\Inf\Domain\Models\DevelopmentReportRating;
use App\Modules\Inf\Domain\Models\InfantCycleLevel;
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
 * REQ-INF/api.md §3.2, funcional.md §5.3, §13.4 (1.18-c, `REQ-INF-002`): informe de desarrollo en borrador y sus lecturas.
 * Fichero sancionado de `AR-10` para `informe_desarrollo`: los informes existentes se buscan con `ScopedQuery`; el grupo de
 * un alta se comprueba con la pertenencia docente. Lo no alcanzado es `404`.
 *
 * Bloqueos de toda escritura (§13.4.2 punto 11): curso → grupo de `acad` → tramo → matrícula → ciclo → escala → período, en
 * `FOR SHARE`; el informe, en `FOR UPDATE`; los indicadores valorados, en `FOR SHARE`. Escrituras por instancia (`AR-15`).
 */
final class DevelopmentReportService
{
    private const RESOURCE = 'informe_desarrollo';

    public function __construct(
        private readonly InfYears $years,
        private readonly GroupDirectory $groups,
        private readonly EnrollmentRoster $roster,
        private readonly StudentDirectory $students,
        private readonly TeachingMembership $membership,
        private readonly PersonDirectory $people,
        private readonly TenantSettingsReader $settings,
        private readonly GradingScaleDirectory $scales,
        private readonly AcademicPeriodDirectory $periods,
        private readonly ScopedQuery $scopedQuery,
        private readonly DevelopmentReportReader $reader,
        private readonly DevelopmentReportPresenter $presenter,
        private readonly DailyLogReadGuard $guard,
    ) {}

    /**
     * Listado de un curso, ordenado por nombre y versión en memoria sobre el conjunto ya acotado: ni el total revela
     * informes que el actor no alcanza (`CA-INF-047`). `status` e `include_superseded` son solo del personal.
     *
     * @param  array{group: ?string, student: ?string, period: ?string, kind: ?string, status: ?string, include_superseded: bool}  $filters
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function page(string $yearPublicId, array $filters, int $page, int $perPage, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();
        $year = $this->years->forListing($yearPublicId, $actor);
        $query = $this->scoped($actor, $decision)->where('academic_year_id', $year->id);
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

        if ($filters['period'] !== null) {
            $query->where('academic_period_id', $this->periods->findByPublicId($filters['period'])->id ?? 0);
        }

        if ($filters['kind'] !== null) {
            $query->where('kind', $filters['kind']);
        }

        $familyOnly = array_filter($decision->scopes, static fn (Scope $s): bool => $s !== Scope::UnidadFamiliar) === [];

        if (! $familyOnly && $filters['status'] !== null) {
            $query->where('status', $filters['status']);
        } elseif (! $familyOnly && ! $filters['include_superseded']) {
            $query->where('status', '!=', DevelopmentReport::STATUS_SUPERSEDED);
        }

        $reports = array_values($query->orderBy('id')->get()->all());
        // `returned` es solo del personal, fila a fila: quien además es tutor no lo recibe de un grupo que no es suyo.
        $staffGroups = $decision->isUnrestricted() ? null
            : ($decision->hasScope(Scope::Grupo) ? $this->membership->groupIdsFor((int) $actor->id, $year->id) : []);
        $rows = $this->presenter->summaries($reports, $staffGroups);
        $order = array_keys($rows);
        usort($order, static fn (int $a, int $b): int => [mb_strtolower($rows[$a]['student']['display_name'] ?? ''), $reports[$a]->version, (int) $reports[$a]->id]
            <=> [mb_strtolower($rows[$b]['student']['display_name'] ?? ''), $reports[$b]->version, (int) $reports[$b]->id]);
        $slice = array_slice($order, ($page - 1) * $perPage, $perPage);

        $this->recordPageRead($band, $personId, array_map(static fn (int $i): DevelopmentReport => $reports[$i], $slice));

        return ['rows' => array_map(static fn (int $i): array => $rows[$i], $slice), 'total' => count($reports)];
    }

    /**
     * Detalle. Cupo antes de buscar; fila `read` antes de devolver.
     *
     * @return array<string, mixed>
     */
    public function show(string $publicId, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();

        return $this->read($this->find($publicId, $actor, $decision), $actor, $decision);
    }

    /**
     * Alta en `borrador`. La escala es la del ciclo en este momento; el grupo, el que conste (vale quien estuvo matriculado,
     * §13.4.2 punto 11).
     *
     * @param  array{enrollment: string, kind: string, period: ?string}  $input
     * @return array<string, mixed>
     */
    public function create(array $input, User $actor, PermissionDecision $decision): array
    {
        $student = $this->student($input['enrollment']) ?? throw ApiException::notFound();
        $this->years->forRow($student->academicYearId, $actor);
        $groupId = $this->groupOf($student, $actor, $decision);
        $exists = fn (): ApiException => InfErrors::invalid('enrollment', 'inf.validation.report_exists');

        try {
            $report = DB::transaction(function () use ($input, $student, $groupId, $actor, $decision, $exists): DevelopmentReport {
                $this->lockStructure($student->academicYearId, $groupId);
                $this->roster->lockForShare([$input['enrollment']]);
                $locked = $this->student($input['enrollment']) ?? throw ApiException::notFound();

                // Cambió de grupo entre la comprobación y el bloqueo.
                if ($locked->groupId !== $groupId) {
                    $groupId = $this->groupOf($locked, $actor, $decision);
                    $this->lockStructure($locked->academicYearId, $groupId);
                }

                if (! InfantGroup::query()->where('group_id', $groupId)->exists()) {
                    throw InfErrors::invalid('enrollment', 'inf.validation.group_not_banded');
                }

                $group = $this->groups->findById($groupId) ?? throw ApiException::notFound();
                $scaleId = $this->cycleScale($group);
                $periodId = $input['period'] === null ? null : $this->period($input['period'], $group);

                if ($this->reader->exists($locked->enrollmentId, $periodId, $input['kind'])) {
                    throw $exists();
                }

                return DevelopmentReport::create([
                    'academic_year_id' => $locked->academicYearId,
                    'enrollment_id' => $locked->enrollmentId,
                    'group_id' => $groupId,
                    'student_person_id' => $locked->studentPersonId,
                    'academic_period_id' => $periodId,
                    'kind' => $input['kind'],
                    'grading_scale_id' => $scaleId,
                    'version' => 1,
                    'status' => DevelopmentReport::STATUS_DRAFT,
                    'authored_by' => (int) $actor->id,
                ]);
            });
        } catch (QueryException $e) {
            // Índice único entre filas vivas: un alta simultánea se adelantó.
            throw ($e->errorInfo[0] ?? null) === '23505' ? $exists() : $e;
        }

        return $this->presenter->detail($report, true, (int) $actor->id);
    }

    /**
     * Contenido del borrador: `global_comment`, `ratings[]` (sustituye la de cada indicador; `scale_value: null` la quita) y
     * `area_notes[]` (observación nula o vacía la quita). Devuelve contenido guardado: fila `read` y cupo.
     *
     * @param  array<string, mixed>  $body  cuerpo en crudo
     * @return array<string, mixed>
     */
    public function update(string $publicId, array $body, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();
        $found = $this->find($publicId, $actor, $decision);

        return DB::transaction(function () use ($found, $body, $actor, $decision): array {
            $report = $this->lockReport($found, $actor, $decision);
            $this->assertEditable($report);

            if (! array_key_exists('global_comment', $body) && ! array_key_exists('ratings', $body) && ! array_key_exists('area_notes', $body)) {
                throw InfErrors::invalid('body', 'inf.validation.no_changes');
            }

            $errors = new ValidationErrorBag;
            $comment = array_key_exists('global_comment', $body)
                ? DailyLogEntryFields::text($body['global_comment'], 'global_comment', (int) config('inf.text.global_comment_max'), $errors)
                : null;
            $ratings = array_key_exists('ratings', $body) ? $this->ratings($report, $body['ratings'], $errors) : [];
            $notes = array_key_exists('area_notes', $body) ? $this->notes($body['area_notes'], $errors) : [];
            $errors->throwIfAny();

            $this->saveRatings($report, $ratings);
            $this->saveNotes($report, $notes);

            if (array_key_exists('global_comment', $body)) {
                $report->global_comment = $comment;
            }

            // #1149: quien escribe contenido no lo valida; la devolución no lo olvida.
            $report->content_editor_ids = $this->editors($report, (int) $actor->id);
            $report->save();

            return $this->read($report, $actor, $decision);
        });
    }

    /**
     * `borrador → pendiente_validacion` (`RN-INF-45`, `-46`): exige observación en las tres áreas.
     *
     * @return array<string, mixed>
     */
    public function submit(string $publicId, User $actor, PermissionDecision $decision): array
    {
        return $this->transition($publicId, $actor, $decision, function (DevelopmentReport $report) use ($actor): void {
            $this->assertStatus($report, DevelopmentReport::STATUS_DRAFT);

            // `FOR SHARE` de los indicadores valorados: el cambio de su texto espera al envío y lo ve (`indicator_in_use`).
            DevelopmentIndicator::query()->whereIn('id', $report->ratings()->pluck('indicator_id')->all())->orderBy('id')->sharedLock()->get(['id']);

            if ($report->areaNotes()->whereIn('area', DevelopmentIndicator::AREAS)->count() < count(DevelopmentIndicator::AREAS)) {
                throw InfErrors::invalid('area_notes', 'inf.validation.area_notes_incomplete');
            }

            $report->fill([
                'status' => DevelopmentReport::STATUS_PENDING,
                'submitted_at' => now(),
                'submitted_by' => (int) $actor->id,
                'return_reason' => null,
            ])->save();
        });
    }

    /**
     * `pendiente_validacion → validado`. No valida quien lo redactó, lo envió o escribió su contenido (`RN-INF-47`, #1149).
     *
     * @return array<string, mixed>
     */
    public function validate(string $publicId, User $actor, PermissionDecision $decision): array
    {
        return $this->transition($publicId, $actor, $decision, function (DevelopmentReport $report) use ($actor): void {
            $this->assertStatus($report, DevelopmentReport::STATUS_PENDING);

            if ($report->excludesFromValidation((int) $actor->id)) {
                throw ApiException::forbidden('inf.forbidden.self_validation');
            }

            $report->fill(['status' => DevelopmentReport::STATUS_VALIDATED, 'validated_at' => now(), 'validated_by' => (int) $actor->id])->save();
        });
    }

    /**
     * Devolución con motivo a `borrador`, desde `pendiente_validacion` o `validado` (`OPEN-INF-37` = A).
     *
     * @param  array<string, mixed>  $body  cuerpo en crudo
     * @return array<string, mixed>
     */
    public function return(string $publicId, array $body, User $actor, PermissionDecision $decision): array
    {
        return $this->transition($publicId, $actor, $decision, function (DevelopmentReport $report) use ($body): void {
            $this->assertStatus($report, DevelopmentReport::STATUS_PENDING, DevelopmentReport::STATUS_VALIDATED);
            $errors = new ValidationErrorBag;
            $reason = DailyLogEntryFields::text($body['reason'] ?? null, 'reason', (int) config('inf.text.return_reason_max'), $errors);

            if ($reason === null && $errors->isEmpty()) {
                $errors->add('reason', 'inf.validation.reason_required', 'inf.validation.reason_required');
            }

            $errors->throwIfAny();
            $report->fill([
                'status' => DevelopmentReport::STATUS_DRAFT,
                'return_reason' => $reason,
                'submitted_at' => null,
                'submitted_by' => null,
                'validated_at' => null,
                'validated_by' => null,
            ])->save();
        });
    }

    /**
     * `validado → publicado`. En una rectificación, con ambas filas bloqueadas, primero la anterior pasa a `sustituido`
     * (§13.4.2 punto 4: lo exige el índice único del publicado).
     *
     * @return array<string, mixed>
     */
    public function publish(string $publicId, User $actor, PermissionDecision $decision): array
    {
        try {
            return $this->transition($publicId, $actor, $decision, function (DevelopmentReport $report) use ($actor, $decision): void {
                $this->assertStatus($report, DevelopmentReport::STATUS_VALIDATED);

                if ($report->supersedes_id !== null) {
                    $previous = $this->scoped($actor, $decision)->whereKey($report->supersedes_id)->lockForUpdate()->first();

                    if ($previous !== null && $previous->status === DevelopmentReport::STATUS_PUBLISHED) {
                        $previous->fill(['status' => DevelopmentReport::STATUS_SUPERSEDED])->save();
                    }
                }

                $report->fill(['status' => DevelopmentReport::STATUS_PUBLISHED, 'published_at' => now(), 'published_by' => (int) $actor->id])->save();
            });
        } catch (QueryException $e) {
            throw ($e->errorInfo[0] ?? null) === '23505' ? InfErrors::conflict('inf.conflict.report_invalid_transition') : $e;
        }
    }

    /**
     * Versión `n+1` en `borrador` de un publicado vigente, con su contenido; grupo, tramo y escala se conservan
     * (`RN-INF-49`, §13.4.2 punto 11).
     *
     * @return array<string, mixed>
     */
    public function rectify(string $publicId, User $actor, PermissionDecision $decision): array
    {
        $this->guard->limit();
        $found = $this->find($publicId, $actor, $decision);
        $refused = static fn (): ApiException => InfErrors::conflict('inf.conflict.report_not_rectifiable');

        try {
            return DB::transaction(function () use ($found, $actor, $decision, $refused): array {
                $report = $this->lockReport($found, $actor, $decision);

                // El publicado vigente es la última versión viva: cualquier otra por encima es una rectificación abierta.
                if ($report->status !== DevelopmentReport::STATUS_PUBLISHED || $this->reader->lastVersion($report) !== (int) $report->version) {
                    throw $refused();
                }

                $copy = DevelopmentReport::create([
                    'academic_year_id' => $report->academic_year_id,
                    'enrollment_id' => $report->enrollment_id,
                    'group_id' => $report->group_id,
                    'student_person_id' => $report->student_person_id,
                    'academic_period_id' => $report->academic_period_id,
                    'kind' => $report->kind,
                    'grading_scale_id' => $report->grading_scale_id,
                    'version' => (int) $report->version + 1,
                    'supersedes_id' => $report->id,
                    'status' => DevelopmentReport::STATUS_DRAFT,
                    'global_comment' => $report->global_comment,
                    'authored_by' => (int) $actor->id,
                    // El contenido copiado conserva a sus editores y a su autor original.
                    'content_editor_ids' => $this->editors($report, (int) $report->authored_by),
                ]);

                foreach ($report->ratings()->orderBy('indicator_id')->get() as $rating) {
                    DevelopmentReportRating::create([
                        'academic_year_id' => $copy->academic_year_id, 'report_id' => $copy->id,
                        'indicator_id' => $rating->indicator_id, 'scale_value_id' => $rating->scale_value_id,
                    ]);
                }

                foreach ($report->areaNotes()->orderBy('area')->get() as $note) {
                    DevelopmentReportAreaNote::create([
                        'academic_year_id' => $copy->academic_year_id, 'report_id' => $copy->id,
                        'area' => $note->area, 'observation' => $note->observation,
                    ]);
                }

                return $this->read($copy, $actor, $decision);
            });
        } catch (QueryException $e) {
            throw ($e->errorInfo[0] ?? null) === '23505' ? $refused() : $e;
        }
    }

    /**
     * Cupo, informe alcanzado, bloqueos, cambio y lectura auditada de lo que se devuelve.
     *
     * @param  \Closure(DevelopmentReport): void  $change
     * @return array<string, mixed>
     */
    private function transition(string $publicId, User $actor, PermissionDecision $decision, \Closure $change): array
    {
        $this->guard->limit();
        $found = $this->find($publicId, $actor, $decision);

        return DB::transaction(function () use ($found, $actor, $decision, $change): array {
            $report = $this->lockReport($found, $actor, $decision);
            $change($report);

            return $this->read($report, $actor, $decision);
        });
    }

    /**
     * Editores del contenido de la versión, más `$userId` si se indica.
     *
     * @return list<int>
     */
    private function editors(DevelopmentReport $report, ?int $userId = null): array
    {
        $ids = array_map(intval(...), $report->content_editor_ids ?? []);

        if ($userId !== null && $userId > 0) {
            $ids[] = $userId;
        }

        return array_values(array_unique($ids));
    }

    private function assertStatus(DevelopmentReport $report, string ...$allowed): void
    {
        if (! in_array($report->status, $allowed, true)) {
            throw InfErrors::conflict('inf.conflict.report_invalid_transition');
        }
    }

    /** Solo un `borrador` se elimina, con sus valoraciones y observaciones (borrado lógico). */
    public function delete(string $publicId, User $actor, PermissionDecision $decision): void
    {
        $found = $this->find($publicId, $actor, $decision);

        DB::transaction(function () use ($found, $actor, $decision): void {
            $report = $this->lockReport($found, $actor, $decision);
            $this->assertEditable($report);

            foreach ($report->ratings()->get() as $rating) {
                $rating->delete();
            }

            foreach ($report->areaNotes()->get() as $note) {
                $note->delete();
            }

            $report->delete();
        });
    }

    /** `RN-INF-46`, `-49`. */
    private function assertEditable(DevelopmentReport $report): void
    {
        if (in_array($report->status, [DevelopmentReport::STATUS_PUBLISHED, DevelopmentReport::STATUS_SUPERSEDED], true)) {
            throw InfErrors::conflict('inf.conflict.report_immutable');
        }

        if ($report->status !== DevelopmentReport::STATUS_DRAFT) {
            throw InfErrors::conflict('inf.conflict.report_not_editable');
        }
    }

    /**
     * `RN-INF-43`, `-44`: valida cada valoración contra el tramo del grupo y la escala del informe.
     *
     * @return array<int, ?int> id de indicador => id de valor de escala, o `null` para quitarla
     */
    private function ratings(DevelopmentReport $report, mixed $input, ValidationErrorBag $errors): array
    {
        $fail = static fn (string $field, string $code) => $errors->add($field, $code, $code);

        if (! is_array($input) || ! array_is_list($input)) {
            $fail('ratings', 'inf.validation.ratings_invalid');

            return [];
        }

        $band = InfantGroup::query()->where('group_id', $report->group_id)->first()?->age_band;
        $scale = $this->scales->lockAliveForShare((int) $report->grading_scale_id);
        $values = [];

        foreach ($scale->values ?? [] as $value) {
            $values[$value->publicId] = $value->id;
        }

        $sent = array_values(array_filter(array_map(static fn (mixed $row): ?string => is_array($row) && is_string($row['indicator'] ?? null) ? $row['indicator'] : null, $input)));
        $indicators = DevelopmentIndicator::query()->whereIn('public_id', $sent)->where('academic_year_id', $report->academic_year_id)
            ->orderBy('id')->sharedLock()->get()->keyBy('public_id');
        $result = [];

        foreach ($input as $index => $row) {
            $indicator = is_array($row) && is_string($row['indicator'] ?? null) ? $indicators->get($row['indicator']) : null;

            if ($indicator === null || ! array_key_exists('scale_value', $row)) {
                $indicator === null
                    ? $fail("ratings.{$index}.indicator", 'inf.validation.indicator_not_found')
                    : $fail("ratings.{$index}.scale_value", 'inf.validation.scale_value_wrong_scale');

                continue;
            }

            if ($indicator->age_band !== $band) {
                $fail("ratings.{$index}.indicator", 'inf.validation.indicator_wrong_band');

                continue;
            }

            $value = $row['scale_value'];

            if ($value !== null && (! is_string($value) || ! isset($values[$value]))) {
                $fail("ratings.{$index}.scale_value", 'inf.validation.scale_value_wrong_scale');

                continue;
            }

            $result[(int) $indicator->id] = $value === null ? null : $values[$value];
        }

        return $result;
    }

    /** @return array<string, ?string> área => observación, o `null` para quitarla */
    private function notes(mixed $input, ValidationErrorBag $errors): array
    {
        if (! is_array($input) || ! array_is_list($input)) {
            $errors->add('area_notes', 'inf.validation.area_notes_invalid', 'inf.validation.area_notes_invalid');

            return [];
        }

        $result = [];

        foreach ($input as $index => $row) {
            $area = is_array($row) ? ($row['area'] ?? null) : null;

            if (! in_array($area, DevelopmentIndicator::AREAS, true)) {
                $errors->add("area_notes.{$index}.area", 'inf.validation.area_invalid', 'inf.validation.area_invalid');

                continue;
            }

            $result[$area] = DailyLogEntryFields::text($row['observation'] ?? null, "area_notes.{$index}.observation", (int) config('inf.text.observation_max'), $errors);
        }

        return $result;
    }

    /** @param  array<int, ?int>  $ratings */
    private function saveRatings(DevelopmentReport $report, array $ratings): void
    {
        $current = $report->ratings()->get()->keyBy('indicator_id');

        foreach ($ratings as $indicatorId => $valueId) {
            $row = $current->get($indicatorId);

            if ($valueId === null) {
                $row?->delete();
            } elseif ($row === null) {
                DevelopmentReportRating::create(['academic_year_id' => $report->academic_year_id, 'report_id' => $report->id, 'indicator_id' => $indicatorId, 'scale_value_id' => $valueId]);
            } else {
                $row->fill(['scale_value_id' => $valueId])->save();
            }
        }
    }

    /** @param  array<string, ?string>  $notes */
    private function saveNotes(DevelopmentReport $report, array $notes): void
    {
        $current = $report->areaNotes()->get()->keyBy('area');

        foreach ($notes as $area => $text) {
            $row = $current->get($area);

            if ($text === null) {
                $row?->delete();
            } elseif ($row === null) {
                DevelopmentReportAreaNote::create(['academic_year_id' => $report->academic_year_id, 'report_id' => $report->id, 'area' => $area, 'observation' => $text]);
            } else {
                $row->fill(['observation' => $text])->save();
            }
        }
    }

    /** La escala del ciclo de la etapa del grupo, bloqueada: elegida, viva y cualitativa. */
    private function cycleScale(GroupSummary $group): int
    {
        $invalid = static fn (string $code): ApiException => InfErrors::invalid('enrollment', $code);
        $cycle = InfantCycleLevel::query()->where('education_level_id', $group->educationLevelId)->sharedLock()->first();
        $scale = $cycle?->development_scale_id === null ? null : $this->scales->lockAliveForShare((int) $cycle->development_scale_id);

        if ($scale === null) {
            throw $invalid('inf.validation.scale_not_configured');
        }

        return $scale->scaleType === 'cualitativa' ? $scale->id : throw $invalid('inf.validation.scale_not_qualitative');
    }

    /** El período, bloqueado: del curso y de la etapa del grupo (§13.4.2 punto 2). */
    private function period(string $publicId, GroupSummary $group): int
    {
        $invalid = static fn (string $code): ApiException => InfErrors::invalid('period', $code);
        $found = $this->periods->findByPublicId($publicId);
        $period = $found === null ? null : $this->periods->lockAliveForShare($found->id);

        if ($period === null || $period->academicYearId !== $group->academicYearId) {
            throw $invalid('inf.validation.period_not_in_academic_year');
        }

        return $period->educationLevelId === $group->educationLevelId ? $period->id : throw $invalid('inf.validation.period_not_in_level');
    }

    /** El grupo de un alta: sin grupo o no alcanzado es `404` para el ámbito `grupo`. */
    private function groupOf(EnrollmentDayEntry $student, User $actor, PermissionDecision $decision): int
    {
        if ($student->groupId === null) {
            throw $decision->isUnrestricted() ? InfErrors::invalid('enrollment', 'inf.validation.group_not_banded') : ApiException::notFound();
        }

        return $this->reaches($student->groupId, $student->academicYearId, $actor, $decision) ? $student->groupId : throw ApiException::notFound();
    }

    /** El informe vivo que el actor alcanza y cuyo curso puede leer. */
    private function find(string $publicId, User $actor, PermissionDecision $decision): DevelopmentReport
    {
        $report = $this->scoped($actor, $decision)->where('public_id', $publicId)->firstOrFail();
        $this->years->forRow((int) $report->academic_year_id, $actor);

        return $report;
    }

    /** @return Builder<DevelopmentReport> */
    private function scoped(User $actor, PermissionDecision $decision): Builder
    {
        return $this->scopedQuery->constrain(DevelopmentReport::query(), self::RESOURCE, $decision, $actor);
    }

    private function reaches(int $groupId, int $academicYearId, User $actor, PermissionDecision $decision): bool
    {
        return $decision->isUnrestricted()
            || ($decision->hasScope(Scope::Grupo) && in_array($groupId, $this->membership->groupIdsFor((int) $actor->id, $academicYearId), true));
    }

    /** La familia solo alcanza el grupo en el que hay algún informe que puede ver. */
    private function reachesForListing(GroupSummary $group, User $actor, PermissionDecision $decision): bool
    {
        return $this->reaches($group->id, $group->academicYearId, $actor, $decision)
            || ($decision->hasScope(Scope::UnidadFamiliar) && $this->scoped($actor, $decision)->where('group_id', $group->id)->exists());
    }

    private function lockStructure(int $academicYearId, int $groupId): void
    {
        $this->years->lockForShare($academicYearId);
        $this->groups->lockAliveForShare($groupId) ?? throw ApiException::notFound();
        InfantGroup::query()->where('group_id', $groupId)->sharedLock()->first();
    }

    /** Bloqueos de un informe existente y su relectura `FOR UPDATE`, con el alcance de este momento. */
    private function lockReport(DevelopmentReport $found, User $actor, PermissionDecision $decision): DevelopmentReport
    {
        $this->lockStructure((int) $found->academic_year_id, (int) $found->group_id);
        $entry = $this->roster->entriesByIds([(int) $found->enrollment_id])[(int) $found->enrollment_id] ?? throw ApiException::notFound();
        $this->roster->lockForShare([$entry->publicId]);

        return $this->scoped($actor, $decision)->whereKey($found->id)->lockForUpdate()->firstOrFail();
    }

    private function student(string $enrollment): ?EnrollmentDayEntry
    {
        return $this->roster->dayEntriesByPublicIds([$enrollment], CarbonImmutable::now($this->settings->timezone())->startOfDay())[$enrollment] ?? null;
    }

    /**
     * Fila `read` antes de devolver un informe guardado. La vista de personal (motivo de devolución y versiones) solo si se
     * alcanza el grupo como personal: un docente que además es tutor ve lo de su hijo como una familia.
     *
     * @return array<string, mixed>
     */
    private function read(DevelopmentReport $report, User $actor, PermissionDecision $decision): array
    {
        $staff = $this->reaches((int) $report->group_id, (int) $report->academic_year_id, $actor, $decision);
        $versions = ! $staff ? [] : array_values($this->scoped($actor, $decision)
            ->where('enrollment_id', $report->enrollment_id)->where('academic_period_id', $report->academic_period_id)
            ->where('kind', $report->kind)->orderBy('version')->get()->all());
        $detail = $this->presenter->detail($report, $staff, (int) $actor->id, $versions);
        $this->recordReportRead($report);

        return $detail;
    }

    private function recordReportRead(DevelopmentReport $report): void
    {
        $this->guard->recordReports('infant_development_report', (int) $report->id, (string) $report->public_id, [(string) $report->public_id], 1);
    }

    /**
     * §13.4.2 punto 8: sujeto, el alumno si se filtra por él; si no, el grupo si se filtra por él; sin filtro, una fila por
     * cada grupo de la página. Página vacía sin sujeto: ninguna.
     *
     * @param  list<DevelopmentReport>  $page
     */
    private function recordPageRead(?InfantGroup $band, ?int $personId, array $page): void
    {
        $ids = static fn (array $rows): array => array_values(array_map(static fn (DevelopmentReport $r): string => (string) $r->public_id, $rows));
        $students = static fn (array $rows): int => count(array_unique(array_map(static fn (DevelopmentReport $r): int => (int) $r->student_person_id, $rows)));

        if ($personId !== null) {
            $publicId = $this->people->refsByIds([$personId])[$personId]->publicId ?? null;
            $this->guard->recordReports('person', $personId, $publicId, $ids($page), $students($page));

            return;
        }

        if ($band !== null) {
            $this->guard->recordReports('infant_group', (int) $band->id, (string) $band->public_id, $ids($page), $students($page));

            return;
        }

        $byGroup = [];

        foreach ($page as $report) {
            $byGroup[(int) $report->group_id][] = $report;
        }

        foreach ($byGroup as $groupId => $rows) {
            $row = InfantGroup::query()->where('group_id', $groupId)->first();

            // Un grupo con informes vivos tiene tramo (vetos); si faltara, el sujeto es cada informe.
            if ($row === null) {
                array_map($this->recordReportRead(...), $rows);

                continue;
            }

            $this->guard->recordReports('infant_group', (int) $row->id, (string) $row->public_id, $ids($rows), $students($rows));
        }
    }
}
