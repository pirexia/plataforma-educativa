<?php

namespace App\Modules\Calif\Application;

use App\Models\User;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GradingScaleSummary;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Acad\Domain\SubjectSummary;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Calif\Domain\Models\Grade;
use App\Modules\Calif\Domain\Models\GroupEvaluation;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Support\Api\ApiException;
use App\Support\Api\ValidationErrorBag;
use App\Support\Audit\AuditRecorder;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\PermissionResolver;
use App\Support\Authorization\Scope;
use App\Support\Authorization\ScopedQuery;
use Carbon\CarbonImmutable;

/**
 * REQ-CALIF/funcional.md §4.3, §5.4 (`RN-CALIF-30` a `-37`), 1.16-a: rejilla, escritura por conjunto y detalle de
 * calificaciones. Fichero sancionado de `AR-10` (recurso `calificacion`): toda lectura y escritura de `Grade` de un actor
 * pasa por `ScopedQuery`.
 *
 * Auditoría de lectura (`RN-CALIF-08`): una fila `read` sin valores por consulta, **antes** de devolver. El `PUT` no es
 * una consulta: devuelve solo lo que se le ha enviado (`CA-CALIF-018`).
 *
 * Bloqueos del `PUT` (`RN-CALIF-33`): los de `ClassWriteSequence`, comunes a los `PUT` de elementos (1.16-b).
 */
final class GradeService
{
    /** Finalidad de la auditoría de lectura (`ADR-035 §5`): personal del centro. */
    public const PURPOSE_STAFF = 'gestion';

    /** Finalidad cuando solo el vínculo familiar (`unidad_familiar`) da acceso. */
    public const PURPOSE_FAMILY = 'consulta_familiar';

    /** Una rejilla con celdas de las dos bases (docente que además es tutor legal): los recuentos van en `purposes`. */
    public const PURPOSE_MIXED = 'mixta';

    public const MAX_ITEMS = 100;

    public const MAX_CELLS = 2000;

    public const MAX_COMMENT_LENGTH = 2000;

    public function __construct(
        private readonly CalifYears $years,
        private readonly GroupEvaluationService $evaluations,
        private readonly CalifScopeService $scope,
        private readonly ScaleResolver $scaleResolver,
        private readonly SubjectDirectory $subjects,
        private readonly GradingScaleDirectory $scales,
        private readonly EnrollmentRoster $roster,
        private readonly PersonDirectory $people,
        private readonly TenantSettingsReader $settings,
        private readonly ClassWriteSequence $sequence,
        private readonly ComponentService $components,
        private readonly ScopedQuery $scopedQuery,
        private readonly AuditRecorder $audit,
        private readonly PermissionResolver $permissions,
    ) {}

    /**
     * Rejilla de una evaluación de grupo: matrículas × asignaturas, solo las celdas que alcanza el sujeto (unión de sus
     * ámbitos, `RN-CALIF-35`). Sin ninguna asignatura alcanzable ⇒ `404`.
     *
     * @return array{evaluation: GroupEvaluation, subjects: list<SubjectSummary>, scaleIds: array<int, int|null>, scales: array<int, GradingScaleSummary>, rows: list<array{entry: RosterEntry, active: bool, name: string, cells: list<array{subject: SubjectSummary, grade: Grade|null, calculated_value?: string|null}>}>}
     */
    public function grid(string $publicId, ?string $subjectPublicId, User $actor, PermissionDecision $decision): array
    {
        $evaluation = $this->evaluations->row($publicId, $actor);
        $groupId = (int) $evaluation->group_id;
        $all = $this->subjects->subjectsOfGroup($groupId);
        $allIds = array_map(static fn (SubjectSummary $s): int => $s->id, $all);

        ['whole' => $wholeGroup, 'subjects' => $staffSubjects] = $this->staffSubjects($evaluation, $allIds, $actor, $decision);
        $familyIds = $this->familyEnrollments($evaluation, $wholeGroup, $actor, $decision);

        $roster = [];

        foreach ($this->roster->activeEnrollmentsOfGroup($groupId, $this->today()) as $entry) {
            $roster[$entry->enrollmentId] = $entry;
        }

        $grades = $this->scopedQuery->constrain(Grade::query(), 'calificacion', $decision, $actor)
            ->where('group_evaluation_id', $evaluation->id)
            ->get();

        // `RN-CALIF-37`: quien ya no está activo en el grupo conserva y muestra sus notas aquí.
        $gone = $grades->pluck('enrollment_id')->map(fn ($id): int => (int) $id)->unique()->reject(fn (int $id): bool => isset($roster[$id]))->values()->all();
        $entries = $roster + ($gone === [] ? [] : $this->roster->entriesByIds($gone));

        $visible = [];

        foreach ($entries as $enrollmentId => $entry) {
            $subjectIds = isset($familyIds[$enrollmentId]) ? $allIds : $staffSubjects;

            if ($subjectIds !== []) {
                $visible[$enrollmentId] = array_fill_keys($subjectIds, true);
            }
        }

        if ($staffSubjects === [] && $visible === [] && ! $wholeGroup) {
            throw ApiException::notFound();
        }

        $reachable = array_fill_keys($staffSubjects, true);

        foreach ($visible as $subjectIds) {
            $reachable += $subjectIds;
        }

        $subjects = array_values(array_filter(
            $all,
            static fn (SubjectSummary $s): bool => isset($reachable[$s->id]) && ($subjectPublicId === null || $s->publicId === $subjectPublicId),
        ));

        $byCell = $grades->keyBy(static fn (Grade $g): string => "{$g->enrollment_id}:{$g->subject_id}");
        $names = $this->people->refsByIds(array_values(array_map(static fn (RosterEntry $e): int => $e->studentPersonId, $entries)));
        $rows = [];
        $cellCount = 0;
        $staffCellCount = 0;
        $staffSubjectIds = array_fill_keys($staffSubjects, true);
        $scaleIds = $this->scaleResolver->scaleIds($this->evaluations->educationLevelOf($evaluation), array_map(static fn (SubjectSummary $s): int => $s->id, $subjects));
        $scales = $this->scalesOf([...array_values($scaleIds), ...$grades->pluck('grading_scale_id')->all()]);
        // Media propuesta de los elementos (`RN-CALIF-43`): solo para celdas de personal (funcional.md §14.2 P7).
        $proposals = $this->components->proposals($evaluation, array_values(array_intersect(array_map(static fn (SubjectSummary $s): int => $s->id, $subjects), $staffSubjects)), $scaleIds, $scales, $actor, $decision);

        foreach ($visible as $enrollmentId => $subjectIds) {
            $cells = [];

            foreach ($subjects as $subject) {
                if (isset($subjectIds[$subject->id])) {
                    $cell = ['subject' => $subject, 'grade' => $byCell->get("{$enrollmentId}:{$subject->id}")];

                    if (isset($staffSubjectIds[$subject->id])) {
                        $cell['calculated_value'] = $proposals["{$enrollmentId}:{$subject->id}"] ?? null;
                    }

                    $cells[] = $cell;
                }
            }

            if ($cells === []) {
                continue;
            }

            $cellCount += count($cells);
            $staffCellCount += count(array_filter($cells, static fn (array $c): bool => isset($staffSubjectIds[$c['subject']->id])));
            $entry = $entries[$enrollmentId];
            $rows[] = ['entry' => $entry, 'active' => isset($roster[$enrollmentId]), 'name' => $names[$entry->studentPersonId]->displayName ?? '', 'cells' => $cells];
        }

        if ($cellCount > self::MAX_CELLS) {
            throw CalifErrors::invalid('subject', 'calif.validation.view_too_large');
        }

        usort($rows, static fn (array $a, array $b): int => [mb_strtolower($a['name']), $a['entry']->enrollmentId] <=> [mb_strtolower($b['name']), $b['entry']->enrollmentId]);

        // `RN-CALIF-08`: una fila por consulta. Una celda que se alcanza como personal cuenta como `gestion`; el resto, como
        // familia. Si hay de las dos, la fila registra ambas finalidades con sus recuentos.
        $familyCellCount = $cellCount - $staffCellCount;
        $mixed = $staffCellCount > 0 && $familyCellCount > 0;

        $this->audit->recordRead('group_evaluation', (int) $evaluation->id, (string) $evaluation->public_id, array_filter(
            [
                'purpose' => match (true) {
                    $mixed => self::PURPOSE_MIXED,
                    ! $wholeGroup && $staffSubjects === [] => self::PURPOSE_FAMILY,
                    default => self::PURPOSE_STAFF,
                },
                'purposes' => $mixed ? [self::PURPOSE_STAFF => $staffCellCount, self::PURPOSE_FAMILY => $familyCellCount] : null,
                'entries' => $cellCount,
                'subject' => count($subjects) === 1 ? $subjects[0]->publicId : null,
            ],
            static fn ($v): bool => $v !== null,
        ));

        return ['evaluation' => $evaluation, 'subjects' => $subjects, 'scaleIds' => $scaleIds, 'scales' => $scales, 'rows' => $rows];
    }

    /**
     * Las calificaciones vivas de una matrícula en una evaluación, **sin** ámbito de actor: solo para maquetar un boletín
     * ya autorizado al pedir la emisión (`permisos.md §3.2`; el trabajo en cola no vuelve a resolver ámbitos).
     *
     * @return array<int, Grade> por id de asignatura
     */
    public function reportCardGrades(int $groupEvaluationId, int $enrollmentId): array
    {
        return Grade::query()->where('group_evaluation_id', $groupEvaluationId)->where('enrollment_id', $enrollmentId)->get()
            ->keyBy(static fn (Grade $g): int => (int) $g->subject_id)->all();
    }

    /**
     * H2 (`interfaz-1.16-d.md §3`): qué asignaturas del grupo puede leer y escribir el actor, con las mismas reglas que la
     * rejilla (`calificacion.leer`) y que el `PUT` (`calificacion.actualizar`). No mira estado ni curso, y no lee notas
     * salvo para saber si una familia alcanza la rejilla, así que no deja fila `read`.
     *
     * @param  list<SubjectSummary>  $taken  asignaturas del grupo
     * @return array<int, array{readable: bool, writable: bool}> por id de asignatura
     */
    public function subjectAccess(GroupEvaluation $evaluation, array $taken, User $actor): array
    {
        $ids = array_map(static fn (SubjectSummary $s): int => $s->id, $taken);
        $read = $this->permissions->decide($actor, 'calificacion.leer');
        $write = $this->permissions->decide($actor, 'calificacion.actualizar');
        $readable = [];

        if ($read->permitted) {
            ['whole' => $whole, 'subjects' => $staff] = $this->staffSubjects($evaluation, $ids, $actor, $read);
            $readable = array_fill_keys($staff, true);
            $family = $this->familyEnrollments($evaluation, $whole, $actor, $read);

            if ($family !== [] && $this->familySeesGroup($evaluation, $family, $actor, $read)) {
                $readable = array_fill_keys($ids, true);
            }
        }

        $access = [];

        foreach ($ids as $id) {
            $access[$id] = ['readable' => isset($readable[$id]), 'writable' => $write->permitted && $this->inClass($evaluation, $id, $actor, $write)];
        }

        return $access;
    }

    /**
     * Asignaturas que el personal ve para las matrículas del grupo entero (`todos`, `grupo`, `clase`).
     *
     * @param  list<int>  $allIds
     * @return array{whole: bool, subjects: list<int>}
     */
    private function staffSubjects(GroupEvaluation $evaluation, array $allIds, User $actor, PermissionDecision $decision): array
    {
        $groupId = (int) $evaluation->group_id;

        if ($decision->isUnrestricted() || ($decision->hasScope(Scope::Grupo) && in_array($groupId, $this->scope->groupIdsOf($actor), true))) {
            return ['whole' => true, 'subjects' => $allIds];
        }

        $subjects = [];

        if ($decision->hasScope(Scope::Clase)) {
            foreach ($this->scope->classPairsOf($actor) as $pair) {
                if ($pair['group_id'] === $groupId) {
                    $subjects[] = $pair['subject_id'];
                }
            }
        }

        return ['whole' => false, 'subjects' => array_values(array_intersect($allIds, $subjects))];
    }

    /**
     * Matrículas que se alcanzan como familia: solo de una evaluación `cerrada` y publicada (`RN-CALIF-26`).
     *
     * @return array<int, true>
     */
    private function familyEnrollments(GroupEvaluation $evaluation, bool $wholeGroup, User $actor, PermissionDecision $decision): array
    {
        if ($wholeGroup || ! $decision->hasScope(Scope::UnidadFamiliar) || $evaluation->status !== 'cerrada' || $evaluation->published_at === null) {
            return [];
        }

        return array_fill_keys($this->scope->familyEnrollmentIdsOf($actor), true);
    }

    /**
     * ¿Tendría la rejilla alguna fila de la familia? Alumno activo en el grupo, o que ya no lo está y tiene notas aquí.
     *
     * @param  array<int, true>  $family
     */
    private function familySeesGroup(GroupEvaluation $evaluation, array $family, User $actor, PermissionDecision $decision): bool
    {
        foreach ($this->roster->activeEnrollmentsOfGroup((int) $evaluation->group_id, $this->today()) as $entry) {
            if (isset($family[$entry->enrollmentId])) {
                return true;
            }
        }

        return $this->scopedQuery->constrain(Grade::query(), 'calificacion', $decision, $actor)
            ->where('group_evaluation_id', $evaluation->id)
            ->whereIn('enrollment_id', array_keys($family))
            ->exists();
    }

    /** `RN-CALIF-34`: ¿escribe el sujeto en el par (grupo de la evaluación, asignatura)? El ámbito `grupo` no basta. */
    private function inClass(GroupEvaluation $evaluation, int $subjectId, User $actor, PermissionDecision $decision): bool
    {
        return $decision->isUnrestricted() || ($decision->hasScope(Scope::Clase) && in_array(
            ['group_id' => (int) $evaluation->group_id, 'subject_id' => $subjectId],
            $this->scope->classPairsOf($actor),
            false,
        ));
    }

    /**
     * La clase de la ruta de un `PUT`, con su ámbito comprobado **antes** de leer el cuerpo (`RN-CALIF-34`): evaluación,
     * asignatura y, con solo `clase`, el par (grupo, asignatura) del sujeto. Fuera de ámbito ⇒ `404`.
     *
     * @return array{evaluation: GroupEvaluation, subject: SubjectSummary}
     */
    public function writableClass(string $publicId, string $subjectPublicId, User $actor, PermissionDecision $decision): array
    {
        $evaluation = $this->evaluations->row($publicId, $actor);
        $subject = $this->subjects->findByPublicId($subjectPublicId) ?? throw ApiException::notFound();

        if (! $this->inClass($evaluation, $subject->id, $actor, $decision)) {
            throw ApiException::notFound();
        }

        ClassWriteSequence::assertTaught($this->subjects, (int) $evaluation->group_id, $subject);

        return ['evaluation' => $evaluation, 'subject' => $subject];
    }

    /**
     * `RN-CALIF-33`: conjunto de la clase, todo o nada. Cada elemento crea, actualiza o, sin valor ni comentario, borra.
     * Sin cambios no escribe ni audita.
     *
     * @param  array{evaluation: GroupEvaluation, subject: SubjectSummary}  $class  de `writableClass()`
     * @param  list<mixed>  $items
     * @return array{evaluation: GroupEvaluation, scales: array<int, GradingScaleSummary>, grades: list<array{enrollment: RosterEntry, grade: Grade|null}>}
     */
    public function write(array $class, array $items, User $actor, PermissionDecision $decision): array
    {
        $subject = $class['subject'];

        return $this->sequence->run($class, function (GroupEvaluation $evaluation, GradingScaleSummary $scale) use ($subject, $items, $actor, $decision): array {
            $plan = $this->validated($items, (int) $evaluation->group_id, $scale);

            $existing = $this->scopedQuery->constrain(Grade::query(), 'calificacion', $decision, $actor)
                ->where('group_evaluation_id', $evaluation->id)
                ->where('subject_id', $subject->id)
                ->whereIn('enrollment_id', array_map(static fn (array $p): int => $p['entry']->enrollmentId, $plan))
                ->get()
                ->keyBy('enrollment_id');

            $result = [];

            foreach ($plan as $item) {
                /** @var Grade|null $grade */
                $grade = $existing->get($item['entry']->enrollmentId);
                $empty = $item['numeric_value'] === null && $item['scale_value_id'] === null && $item['comment'] === null;

                if ($empty) {
                    $grade?->delete();
                    $grade = null;
                } else {
                    $values = [
                        'grading_scale_id' => $scale->id,
                        'numeric_value' => $item['numeric_value'],
                        'scale_value_id' => $item['scale_value_id'],
                        'comment' => $item['comment'],
                    ];

                    if ($grade === null) {
                        $grade = Grade::create($values + [
                            'academic_year_id' => $evaluation->academic_year_id,
                            'group_evaluation_id' => $evaluation->id,
                            'enrollment_id' => $item['entry']->enrollmentId,
                            'subject_id' => $subject->id,
                        ]);
                    } else {
                        $grade->fill($values);

                        if ($grade->isDirty()) {
                            $grade->save();
                        }
                    }
                }

                $result[] = ['enrollment' => $item['entry'], 'grade' => $grade];
            }

            return ['evaluation' => $evaluation, 'scales' => [$scale->id => $scale], 'grades' => $result];
        }, $items);
    }

    /**
     * Detalle. Fuera de ámbito, sin publicar para la familia o de un curso ilegible ⇒ `404`.
     *
     * @return array{evaluation: GroupEvaluation, grade: Grade, entry: RosterEntry|null, name: string, subject: SubjectSummary|null, scales: array<int, GradingScaleSummary>, calculated_value?: string|null}
     */
    public function detail(string $publicId, User $actor, PermissionDecision $decision): array
    {
        $grade = $this->scopedQuery->constrain(Grade::query(), 'calificacion', $decision, $actor)
            ->where('public_id', $publicId)
            ->firstOrFail();
        $this->years->forRow((int) $grade->academic_year_id, $actor);
        $evaluation = $this->evaluations->byId((int) $grade->group_evaluation_id);

        $entry = $this->roster->entriesByIds([(int) $grade->enrollment_id])[(int) $grade->enrollment_id] ?? null;
        $name = $entry === null ? '' : ($this->people->refsByIds([$entry->studentPersonId])[$entry->studentPersonId]->displayName ?? '');
        $subject = $this->subjects->findManyById([(int) $grade->subject_id])[(int) $grade->subject_id] ?? null;

        $asStaff = $this->scope->reachesAsStaff($actor, $decision, (int) $evaluation->group_id, (int) $grade->subject_id);
        $calculated = [];

        // funcional.md §14.2 P7: la media propuesta solo llega al personal.
        if ($asStaff) {
            $subjectId = (int) $grade->subject_id;
            $scaleIds = $this->scaleResolver->scaleIds($this->evaluations->educationLevelOf($evaluation), [$subjectId]);
            $proposals = $this->components->proposals($evaluation, [$subjectId], $scaleIds, $this->scalesOf(array_values($scaleIds)), $actor, $decision);
            $calculated = ['calculated_value' => $proposals["{$grade->enrollment_id}:{$subjectId}"] ?? null];
        }

        $this->audit->recordRead('grade', (int) $grade->id, (string) $grade->public_id, [
            'purpose' => $asStaff ? self::PURPOSE_STAFF : self::PURPOSE_FAMILY,
            'entries' => 1,
        ]);

        return $calculated + [
            'evaluation' => $evaluation,
            'grade' => $grade,
            'entry' => $entry,
            'name' => $name,
            'subject' => $subject,
            'scales' => $this->scalesOf([$grade->grading_scale_id]),
        ];
    }

    /**
     * Celdas **pendientes** de una evaluación de grupo (`RN-CALIF-23`, funcional.md §14.2 P6): matrícula activa hoy
     * (fecha del centro) × asignatura del grupo sin nota numérica ni valor de escala; un comentario solo no es una nota.
     * Como los vetos, cuenta el grupo entero, sin ámbito de actor, y no devuelve filas: quien llama ya ha autorizado el
     * cierre y retiene `FOR UPDATE` sobre la evaluación.
     */
    public function pendingCount(GroupEvaluation $evaluation): int
    {
        $groupId = (int) $evaluation->group_id;
        $enrollmentIds = array_map(static fn (RosterEntry $e): int => $e->enrollmentId, $this->roster->activeEnrollmentsOfGroup($groupId, $this->today()));
        $subjectIds = array_map(static fn (SubjectSummary $s): int => $s->id, $this->subjects->subjectsOfGroup($groupId));
        $graded = Grade::query()
            ->where('group_evaluation_id', $evaluation->id)
            ->whereIn('enrollment_id', $enrollmentIds)
            ->whereIn('subject_id', $subjectIds)
            ->where(fn ($q) => $q->whereNotNull('numeric_value')->orWhereNotNull('scale_value_id'))
            ->count();

        return count($enrollmentIds) * count($subjectIds) - $graded;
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
     * `RN-CALIF-30` a `-32` (`INV-010`): los errores de todos los elementos en `grades.<n>.<campo>`.
     *
     * @param  list<mixed>  $items
     * @return list<array{entry: RosterEntry, numeric_value: string|null, scale_value_id: int|null, comment: string|null}>
     */
    private function validated(array $items, int $groupId, GradingScaleSummary $scale): array
    {
        $roster = [];

        foreach ($this->roster->activeEnrollmentsOfGroup($groupId, $this->today()) as $entry) {
            $roster[$entry->publicId] = $entry;
        }

        $errors = new ValidationErrorBag;
        $seen = [];
        $plan = [];
        $add = static function (string $field, string $code) use ($errors): void {
            $errors->add($field, $code, $code);
        };

        $unknownReported = 0;

        foreach ($items as $n => $item) {
            $item = is_array($item) ? $item : [];

            // Issue #978: omitir `value`, `scale_value` y `comment` borra la nota; una clave mal escrita no puede pasar por omisión.
            foreach (CalifErrors::unknownKeys($item, ['enrollment', 'value', 'scale_value', 'comment'], $unknownReported) as $unknown) {
                $add("grades.{$n}.{$unknown}", 'calif.validation.unknown_field');
            }

            $publicId = $item['enrollment'] ?? null;
            $entry = is_string($publicId) ? ($roster[$publicId] ?? null) : null;

            if ($entry === null) {
                $add("grades.{$n}.enrollment", 'calif.validation.enrollment_not_in_group');
            } elseif (isset($seen[$entry->enrollmentId])) {
                $add("grades.{$n}.enrollment", 'calif.validation.duplicate_enrollment');
            } else {
                $seen[$entry->enrollmentId] = true;
            }

            $value = $item['value'] ?? null;
            $scaleValue = $item['scale_value'] ?? null;
            $comment = $item['comment'] ?? null;
            $numeric = null;
            $scaleValueId = null;

            if ($value !== null) {
                if ($scale->scaleType === 'cualitativa') {
                    $add("grades.{$n}.value", 'calif.validation.not_applicable_to_scale_type');
                } else {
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
            }

            if ($scaleValue !== null) {
                if ($scale->scaleType !== 'cualitativa') {
                    $add("grades.{$n}.scale_value", 'calif.validation.not_applicable_to_scale_type');
                } else {
                    foreach ($scale->values as $candidate) {
                        if ($candidate->publicId === $scaleValue) {
                            $scaleValueId = $candidate->id;
                        }
                    }

                    if ($scaleValueId === null) {
                        $add("grades.{$n}.scale_value", 'calif.validation.value_not_in_scale');
                    }
                }
            }

            if ($comment !== null && (! is_string($comment) || ! CalifInput::isSafeText($comment)
                || trim($comment) === '' || mb_strlen($comment) > self::MAX_COMMENT_LENGTH)) {
                $add("grades.{$n}.comment", 'calif.validation.comment_invalid');
                $comment = null;
            }

            if ($entry !== null) {
                $plan[] = ['entry' => $entry, 'numeric_value' => $numeric, 'scale_value_id' => $scaleValueId, 'comment' => $comment];
            }
        }

        $errors->throwIfAny();

        return $plan;
    }
}
