<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GradingScaleSummary;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Acad\Domain\SubjectSummary;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Calif\Domain\Models\ComponentGrade;
use App\Modules\Calif\Domain\Models\GradingComponent;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Support\Api\ApiException;
use App\Support\Api\ValidationErrorBag;
use App\Support\Audit\AuditRecorder;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\Scope;
use App\Support\Authorization\ScopedQuery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * REQ-CALIF/funcional.md §4.4, §5.5 (`RN-CALIF-40` a `-45`), §14.2 (P1, P2, P5, P7), 1.16-b: elementos ponderados de una
 * clase (evaluación de grupo, asignatura), sus notas y la media propuesta. Fichero sancionado de `AR-10` (recurso
 * `calificacion`): toda lectura y escritura de un actor pasa por `ScopedQuery`.
 *
 * Los `PUT` usan la secuencia de bloqueos de `PUT grades` (`ClassWriteSequence`) y no dejan fila `read`; `view()` sí,
 * **antes** de devolver. La familia no alcanza elementos.
 */
final class ComponentService
{
    public const MAX_COMPONENTS = 30;

    public const MAX_GRADE_ITEMS = 1000;

    public const MAX_NAME_LENGTH = 120;

    public function __construct(
        private readonly GroupEvaluationService $evaluations,
        private readonly CalifScopeService $scope,
        private readonly ScaleResolver $scaleResolver,
        private readonly ClassWriteSequence $sequence,
        private readonly SubjectDirectory $subjects,
        private readonly GradingScaleDirectory $scales,
        private readonly EnrollmentRoster $roster,
        private readonly PersonDirectory $people,
        private readonly TenantSettingsReader $settings,
        private readonly ScopedQuery $scopedQuery,
        private readonly AuditRecorder $audit,
    ) {}

    /**
     * api.md §3.1, `GET …/components`. Sin alcance de personal sobre la clase ⇒ `404` (también la familia).
     *
     * @return array{evaluation: GroupEvaluation, subject: SubjectSummary, scale: GradingScaleSummary|null, components: list<GradingComponent>, rows: list<array<string, mixed>>}
     */
    public function view(string $publicId, string $subjectPublicId, User $actor, PermissionDecision $decision): array
    {
        $evaluation = $this->evaluations->row($publicId, $actor);
        $subject = $this->subjects->findByPublicId($subjectPublicId) ?? throw ApiException::notFound();
        $groupId = (int) $evaluation->group_id;

        $reached = $decision->isUnrestricted()
            || ($decision->hasScope(Scope::Grupo) && in_array($groupId, $this->scope->groupIdsOf($actor), true))
            || ($decision->hasScope(Scope::Clase) && in_array(['group_id' => $groupId, 'subject_id' => $subject->id], $this->scope->classPairsOf($actor), false));
        $taken = array_map(static fn (SubjectSummary $s): int => $s->id, $this->subjects->subjectsOfGroup($groupId));

        if (! $reached || ! in_array($subject->id, $taken, true)) {
            throw ApiException::notFound();
        }

        $components = $this->componentsOf($evaluation, [$subject->id], $actor, $decision);
        $grades = $this->gradesOf($components, $actor, $decision);

        $entries = [];

        foreach ($this->roster->activeEnrollmentsOfGroup($groupId, $this->today()) as $entry) {
            $entries[$entry->enrollmentId] = $entry;
        }

        $active = $entries;

        // Como la rejilla: quien ya no está activo conserva y muestra sus notas de elemento.
        $gone = $grades->pluck('enrollment_id')->map(fn ($id): int => (int) $id)->unique()->reject(fn (int $id): bool => isset($entries[$id]))->values()->all();
        $entries += $gone === [] ? [] : $this->roster->entriesByIds($gone);

        $scaleIds = $this->scaleResolver->scaleIds($this->evaluations->educationLevelOf($evaluation), [$subject->id]);
        $scales = $this->scalesOf([...array_values($scaleIds), ...$components->pluck('grading_scale_id')->all()]);
        $scale = $scales[(int) ($scaleIds[$subject->id] ?? 0)] ?? null;

        $rows = $this->rows(array_values($entries), $components, $grades, $scale, $scales, $active);
        usort($rows, static fn (array $a, array $b): int => [mb_strtolower($a['student']), $a['enrollment']] <=> [mb_strtolower($b['student']), $b['enrollment']]);

        $this->audit->recordRead('group_evaluation', (int) $evaluation->id, (string) $evaluation->public_id, [
            'purpose' => GradeService::PURPOSE_STAFF,
            'entries' => count($rows),
            'subject' => $subject->publicId,
        ]);

        return ['evaluation' => $evaluation, 'subject' => $subject, 'scale' => $scale, 'components' => array_values($components->all()), 'rows' => $rows];
    }

    /**
     * `RN-CALIF-40`, `-41`, `-45`, funcional.md §14.2 P1 y P2: sincroniza el conjunto completo por `public_id`. Lo omitido
     * se borra con sus notas (lógico, por instancia). Sin cambios no escribe ni audita.
     *
     * @param  array{evaluation: GroupEvaluation, subject: SubjectSummary}  $class  de `GradeService::writableClass()`
     * @param  list<mixed>  $items
     * @return array{evaluation: GroupEvaluation, components: list<GradingComponent>}
     */
    public function writeComponents(array $class, array $items, User $actor, PermissionDecision $decision): array
    {
        $subject = $class['subject'];

        return $this->sequence->run($class, function (GroupEvaluation $evaluation, GradingScaleSummary $scale) use ($subject, $items, $actor, $decision): array {
            $existing = $this->componentsOf($evaluation, [$subject->id], $actor, $decision);

            // P1: con notas de elemento, el conjunto no cambia de escala. Vaciarlo (P2) desbloquea.
            if ($items !== [] && $this->scaleChanged($existing, $scale) && $this->gradesOf($existing, $actor, $decision)->isNotEmpty()) {
                throw CalifErrors::conflict('calif.conflict.scale_in_use');
            }

            if ($items !== [] && $scale->scaleType === 'cualitativa') {
                throw CalifErrors::invalid('components', 'calif.validation.components_not_applicable');
            }

            $plan = $this->validatedComponents($items, $existing);
            $kept = array_filter(array_map(static fn (array $p): ?int => $p['component']?->id, $plan));
            $removed = $existing->reject(fn (GradingComponent $c): bool => in_array($c->id, $kept, true));

            // `RN-CALIF-45`: el borrado arrastra las notas.
            foreach ($this->gradesOf($removed, $actor, $decision) as $grade) {
                $grade->delete();
            }

            foreach ($removed as $component) {
                $component->delete();
            }

            $result = [];

            foreach ($plan as $index => $item) {
                $values = [
                    'name' => $item['name'],
                    'weight' => $item['weight'],
                    'position' => $index + 1,
                    'grading_scale_id' => $scale->id,
                ];
                $component = $item['component'];

                if ($component === null) {
                    $component = GradingComponent::create($values + [
                        'academic_year_id' => $evaluation->academic_year_id,
                        'group_evaluation_id' => $evaluation->id,
                        'subject_id' => $subject->id,
                    ]);
                } else {
                    $component->fill($values);

                    if ($component->isDirty()) {
                        $component->save();
                    }
                }

                $result[] = $component;
            }

            return ['evaluation' => $evaluation, 'components' => $result];
        });
    }

    /**
     * api.md §3.1, `PUT …/component-grades`: cada elemento pone o, con `value: null`, borra la nota de un par (elemento,
     * matrícula). Todo o nada; lo no enviado no se toca ni se devuelve.
     *
     * @param  array{evaluation: GroupEvaluation, subject: SubjectSummary}  $class  de `GradeService::writableClass()`
     * @param  list<mixed>  $items
     * @return array{evaluation: GroupEvaluation, rows: list<array<string, mixed>>}
     */
    public function writeGrades(array $class, array $items, User $actor, PermissionDecision $decision): array
    {
        $subject = $class['subject'];

        return $this->sequence->run($class, function (GroupEvaluation $evaluation, GradingScaleSummary $scale) use ($subject, $items, $actor, $decision): array {
            $components = $this->componentsOf($evaluation, [$subject->id], $actor, $decision);

            // P1: con otra escala vigente no se escriben notas; antes hay que rehacer el conjunto.
            if ($this->scaleChanged($components, $scale)) {
                throw CalifErrors::conflict('calif.conflict.scale_in_use');
            }

            $plan = $this->validatedGrades($items, (int) $evaluation->group_id, $scale, $components);
            $grades = $this->gradesOf($components, $actor, $decision);
            $byPair = $grades->keyBy(static fn (ComponentGrade $g): string => "{$g->grading_component_id}:{$g->enrollment_id}");
            $entries = [];

            foreach ($plan as $item) {
                $key = "{$item['component']->id}:{$item['entry']->enrollmentId}";
                /** @var ComponentGrade|null $grade */
                $grade = $byPair->get($key);
                $entries[$item['entry']->enrollmentId] = $item['entry'];

                if ($item['numeric_value'] === null) {
                    $grade?->delete();
                } elseif ($grade === null) {
                    ComponentGrade::create([
                        'academic_year_id' => $evaluation->academic_year_id,
                        'grading_component_id' => $item['component']->id,
                        'enrollment_id' => $item['entry']->enrollmentId,
                        'numeric_value' => $item['numeric_value'],
                    ]);
                } else {
                    $grade->fill(['numeric_value' => $item['numeric_value']]);

                    if ($grade->isDirty()) {
                        $grade->save();
                    }
                }
            }

            $rows = $this->rows(array_values($entries), $components, $this->gradesOf($components, $actor, $decision), $scale, [$scale->id => $scale], $entries);

            // #996: el `PUT` no deja fila `read` (P8), así que solo devuelve las celdas enviadas. `calculated_value` sale de todas.
            $sent = [];

            foreach ($plan as $item) {
                $sent[$item['entry']->publicId][(string) $item['component']->public_id] = true;
            }

            $rows = array_map(static function (array $row) use ($sent): array {
                $row['grades'] = array_values(array_filter($row['grades'], static fn (array $cell): bool => isset($sent[$row['enrollment']][$cell['component']])));

                return $row;
            }, $rows);

            return ['evaluation' => $evaluation, 'rows' => $rows];
        }, $items);
    }

    /**
     * Media propuesta (`RN-CALIF-43`, `-44`) por «matrícula:asignatura»; solo las que se pueden calcular. Quien llama decide
     * a quién se le muestra (P7).
     *
     * @param  list<int>  $subjectIds
     * @param  array<int, int|null>  $scaleIds  escala vigente por asignatura
     * @param  array<int, GradingScaleSummary>  $scales
     * @return array<string, string>
     */
    public function proposals(GroupEvaluation $evaluation, array $subjectIds, array $scaleIds, array $scales, User $actor, PermissionDecision $decision): array
    {
        if ($subjectIds === []) {
            return [];
        }

        $components = $this->componentsOf($evaluation, $subjectIds, $actor, $decision);

        if ($components->isEmpty()) {
            return [];
        }

        $byComponent = $this->byEnrollment($this->gradesOf($components, $actor, $decision));
        $result = [];

        foreach ($components->groupBy('subject_id') as $subjectId => $ofClass) {
            $scale = $scales[(int) ($scaleIds[(int) $subjectId] ?? 0)] ?? null;

            foreach ($byComponent as $enrollmentId => $values) {
                $mean = $this->mean($ofClass->all(), $values, $scale);

                if ($mean !== null) {
                    $result["{$enrollmentId}:{$subjectId}"] = $mean;
                }
            }
        }

        return $result;
    }

    /**
     * `null` si falta una nota de elemento o si la escala vigente no es la del conjunto (P1).
     *
     * @param  array<int, GradingComponent>  $components
     * @param  array<int, int>  $values  centésimas por id de elemento
     */
    private function mean(array $components, array $values, ?GradingScaleSummary $scale): ?string
    {
        if ($scale === null || $components === []) {
            return null;
        }

        $terms = [];

        foreach ($components as $component) {
            if ((int) $component->grading_scale_id !== $scale->id || ! isset($values[$component->id])) {
                return null;
            }

            $terms[] = ['hundredths' => $values[$component->id], 'weight' => (int) $component->weight];
        }

        $decimals = (int) $scale->decimals;

        return CalifDecimal::format(CalifDecimal::weightedMean($terms, $decimals), $decimals);
    }

    /**
     * @param  Collection<int, ComponentGrade>  $grades
     * @return array<int, array<int, int>> centésimas por matrícula y elemento
     */
    private function byEnrollment(Collection $grades): array
    {
        $result = [];

        foreach ($grades as $grade) {
            $result[(int) $grade->enrollment_id][(int) $grade->grading_component_id] = (int) CalifDecimal::hundredths((string) $grade->numeric_value);
        }

        return $result;
    }

    /**
     * @param  list<RosterEntry>  $entries
     * @param  Collection<int, GradingComponent>  $components
     * @param  Collection<int, ComponentGrade>  $grades
     * @param  array<int, GradingScaleSummary>  $scales
     * @param  array<int, RosterEntry>  $active  matrículas activas en el grupo, por id (H5)
     * @return list<array{enrollment: string, enrollment_active: bool, student: string, grades: list<array{component: string, value: string|null}>, calculated_value: string|null}>
     */
    private function rows(array $entries, Collection $components, Collection $grades, ?GradingScaleSummary $scale, array $scales, array $active): array
    {
        $names = $this->people->refsByIds(array_map(static fn (RosterEntry $e): int => $e->studentPersonId, $entries));
        $values = $this->byEnrollment($grades);
        $rows = [];

        foreach ($entries as $entry) {
            $own = $values[$entry->enrollmentId] ?? [];
            $cells = [];

            foreach ($components as $component) {
                // La nota se muestra con las cifras de la escala con la que se puso.
                $decimals = (int) ($scales[(int) $component->grading_scale_id] ?? null)?->decimals;
                $cells[] = [
                    'component' => (string) $component->public_id,
                    'value' => isset($own[$component->id]) ? CalifDecimal::format($own[$component->id], $decimals) : null,
                ];
            }

            $rows[] = [
                'enrollment' => $entry->publicId,
                'enrollment_active' => isset($active[$entry->enrollmentId]),
                'student' => $names[$entry->studentPersonId]->displayName ?? '',
                'grades' => $cells,
                'calculated_value' => $this->mean($components->all(), $own, $scale),
            ];
        }

        return $rows;
    }

    /**
     * @param  list<int>  $subjectIds
     * @return Collection<int, GradingComponent>
     */
    private function componentsOf(GroupEvaluation $evaluation, array $subjectIds, User $actor, PermissionDecision $decision): Collection
    {
        return $this->scopedQuery->constrain(GradingComponent::query(), 'calificacion', $decision, $actor)
            ->where('group_evaluation_id', $evaluation->id)
            ->whereIn('subject_id', $subjectIds)
            ->orderBy('position')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, GradingComponent>  $components
     * @return Collection<int, ComponentGrade>
     */
    private function gradesOf(\Illuminate\Support\Collection $components, User $actor, PermissionDecision $decision): Collection
    {
        return $this->scopedQuery->constrain(ComponentGrade::query(), 'calificacion', $decision, $actor)
            ->whereIn('grading_component_id', $components->pluck('id')->all())
            ->get();
    }

    /** @param  Collection<int, GradingComponent>  $components */
    private function scaleChanged(Collection $components, GradingScaleSummary $scale): bool
    {
        return $components->contains(fn (GradingComponent $c): bool => (int) $c->grading_scale_id !== $scale->id);
    }

    /**
     * @param  array<int, mixed>  $ids
     * @return array<int, GradingScaleSummary>
     */
    private function scalesOf(array $ids): array
    {
        return $this->scales->findManyById(array_values(array_unique(array_map('intval', array_filter($ids, static fn ($id): bool => $id !== null)))));
    }

    /** Fecha civil del centro (`EnrollmentRoster`). */
    private function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->settings->timezone())->startOfDay();
    }

    /**
     * `RN-CALIF-40`, `-41` (`INV-010`): errores en `components.<n>.<campo>`; la suma, en `components`.
     *
     * @param  list<mixed>  $items
     * @param  Collection<int, GradingComponent>  $existing
     * @return list<array{component: GradingComponent|null, name: string, weight: int}>
     */
    private function validatedComponents(array $items, Collection $existing): array
    {
        $byPublicId = $existing->keyBy('public_id');
        $errors = new ValidationErrorBag;
        $seen = [];
        $plan = [];
        $add = static function (string $field, string $code) use ($errors): void {
            $errors->add($field, $code, $code);
        };

        $unknownReported = 0;

        foreach ($items as $n => $item) {
            $item = is_array($item) ? $item : [];

            // Como `PUT grades` (issue #978): una clave mal escrita no puede pasar por omisión.
            foreach (CalifErrors::unknownKeys($item, ['public_id', 'name', 'weight'], $unknownReported) as $unknown) {
                $add("components.{$n}.{$unknown}", 'calif.validation.unknown_field');
            }

            $publicId = $item['public_id'] ?? null;
            $component = null;

            if ($publicId !== null) {
                $component = is_string($publicId) ? $byPublicId->get($publicId) : null;

                // `RN-ACAD-88`: ajeno, borrado, inexistente o repetido.
                if ($component === null || isset($seen[$component->id])) {
                    $add("components.{$n}.public_id", 'calif.validation.component_not_in_class');
                } else {
                    $seen[$component->id] = true;
                }
            }

            $name = $item['name'] ?? null;

            if (! is_string($name) || ! CalifInput::isSafeText($name) || trim($name) === '' || mb_strlen(trim($name)) > self::MAX_NAME_LENGTH) {
                $add("components.{$n}.name", 'calif.validation.name_invalid');
                $name = '';
            }

            $weight = $item['weight'] ?? null;

            if (! is_int($weight) || $weight < 1 || $weight > 100) {
                $add("components.{$n}.weight", 'calif.validation.weight_invalid');
                $weight = 0;
            }

            $plan[] = ['component' => $component, 'name' => trim($name), 'weight' => $weight];
        }

        $errors->throwIfAny();

        if ($plan !== [] && array_sum(array_column($plan, 'weight')) !== 100) {
            throw CalifErrors::invalid('components', 'calif.validation.weights_must_sum_100');
        }

        return $plan;
    }

    /**
     * `RN-CALIF-42` (`INV-010`): errores en `grades.<n>.<campo>`.
     *
     * @param  list<mixed>  $items
     * @param  Collection<int, GradingComponent>  $components
     * @return list<array{component: GradingComponent, entry: RosterEntry, numeric_value: string|null}>
     */
    private function validatedGrades(array $items, int $groupId, GradingScaleSummary $scale, Collection $components): array
    {
        $roster = [];

        foreach ($this->roster->activeEnrollmentsOfGroup($groupId, $this->today()) as $entry) {
            $roster[$entry->publicId] = $entry;
        }

        $byPublicId = $components->keyBy('public_id');
        $errors = new ValidationErrorBag;
        $seen = [];
        $plan = [];
        $add = static function (string $field, string $code) use ($errors): void {
            $errors->add($field, $code, $code);
        };

        $unknownReported = 0;

        foreach ($items as $n => $item) {
            $item = is_array($item) ? $item : [];

            // Issue #978: omitir `value` borra la nota; una clave mal escrita no puede pasar por omisión.
            foreach (CalifErrors::unknownKeys($item, ['component', 'enrollment', 'value'], $unknownReported) as $unknown) {
                $add("grades.{$n}.{$unknown}", 'calif.validation.unknown_field');
            }

            $componentId = $item['component'] ?? null;
            $component = is_string($componentId) ? $byPublicId->get($componentId) : null;
            $enrollmentId = $item['enrollment'] ?? null;
            $entry = is_string($enrollmentId) ? ($roster[$enrollmentId] ?? null) : null;

            if ($component === null) {
                $add("grades.{$n}.component", 'calif.validation.component_not_in_class');
            }

            if ($entry === null) {
                $add("grades.{$n}.enrollment", 'calif.validation.enrollment_not_in_group');
            } elseif ($component !== null) {
                if (isset($seen["{$component->id}:{$entry->enrollmentId}"])) {
                    $add("grades.{$n}.enrollment", 'calif.validation.duplicate_enrollment');
                }

                $seen["{$component->id}:{$entry->enrollmentId}"] = true;
            }

            $value = $item['value'] ?? null;
            $numeric = null;

            if ($value !== null) {
                $read = CalifDecimal::read($value);
                $min = CalifDecimal::hundredths($scale->minValue);
                $max = CalifDecimal::hundredths($scale->maxValue);

                if ($read === null || $min === null || $max === null || $read['hundredths'] < $min || $read['hundredths'] > $max) {
                    $add("grades.{$n}.value", 'calif.validation.value_out_of_range');
                } elseif ($read['decimals'] > (int) $scale->decimals) {
                    $add("grades.{$n}.value", 'calif.validation.decimal_precision_exceeded');
                } else {
                    $numeric = CalifDecimal::format($read['hundredths'], 2);
                }
            }

            if ($component !== null && $entry !== null) {
                $plan[] = ['component' => $component, 'entry' => $entry, 'numeric_value' => $numeric];
            }
        }

        $errors->throwIfAny();

        return $plan;
    }
}
