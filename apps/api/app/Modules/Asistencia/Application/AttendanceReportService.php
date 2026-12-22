<?php

namespace App\Modules\Asistencia\Application;

use App\Models\User;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Acad\Domain\TimetableSessionDirectory;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Asistencia\Domain\Models\AttendanceMark;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Modules\Curso\Domain\AcademicYearReadAccess;
use App\Support\Api\ApiException;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\Scope;
use App\Support\Authorization\ScopedQuery;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * REQ-ACAD/asistencia.md §3.5, §6.1 endpoints 7 y 8 (1.13-b T2, `RN-ACAD-187` a `-189`, `RN-ACAD-182`, `-183`): informes de
 * asistencia (solo lectura). Fichero sancionado por `AR-10` (recurso `asistencia`, modelos `AttendanceRoll` y `AttendanceMark`).
 * Todo acotado por ámbito con `ScopedQuery`; cada consulta deja su fila `read` antes de devolver (`RN-ACAD-194`).
 *
 * **Por alumno** (`marksOfEnrollment`): las marcas de una matrícula, paginadas, `-fecha`. **Por grupo e intervalo** (`summary`): una
 * fila por matrícula que figura en la **lista guardada** de algún pase del grupo en el intervalo (nunca la lista actual del grupo,
 * `RN-ACAD-167`), con contadores separados de pases diarios y de sesión (no se suman: un día y una sesión no son la misma unidad).
 */
final class AttendanceReportService
{
    public function __construct(
        private readonly ScopedQuery $scopedQuery,
        private readonly AttendanceRollService $rolls,
        private readonly AttendanceScopeService $scope,
        private readonly AttendanceNameResolver $names,
        private readonly AttendanceReadAudit $readAudit,
        private readonly GroupDirectory $groups,
        private readonly AcademicYearDirectory $years,
        private readonly AcademicYearReadAccess $readAccess,
        private readonly TimetableSessionDirectory $sessions,
        private readonly SubjectDirectory $subjects,
        private readonly EnrollmentRoster $roster,
    ) {}

    /**
     * `RN-ACAD-188`: marcas de una matrícula. `enrollment` (`public_id`) obligatorio (`422 required`); inexistente, de otro centro o
     * fuera de ámbito ⇒ `404` idéntico; con marcas de un curso ilegible ⇒ `404`. `from`/`to` opcionales sobre la fecha del pase.
     *
     * @param  array{enrollment?: ?string, from?: ?string, to?: ?string}  $filters
     * @return LengthAwarePaginator<int, AttendanceMark>
     */
    public function marksOfEnrollment(PermissionDecision $decision, User $actor, array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $publicId = $filters['enrollment'] ?? null;

        if ($publicId === null || $publicId === '') {
            throw AsistenciaErrors::invalid('enrollment', 'asistencia.validation.required');
        }

        $entry = $this->roster->entriesByPublicIds([$publicId])[$publicId] ?? throw ApiException::notFound();

        if (! $this->rolls->reachesEnrollment($entry, $decision, $actor)) {
            throw ApiException::notFound();
        }

        $from = $filters['from'] ?? null;
        $to = $filters['to'] ?? null;

        if ($from !== null && $to !== null && $to < $from) {
            throw AsistenciaErrors::invalid('to', 'asistencia.validation.invalid');
        }

        // Cada extremo debe caer en el curso de la matrícula (un solo curso por matrícula).
        foreach ($this->rolls->yearsOfEnrollment($entry) as $enrollmentYearId) {
            $enrollmentYear = $this->years->findById($enrollmentYearId) ?? throw ApiException::notFound();
            $this->readAccess->assertCanRead($enrollmentYear, $actor);

            foreach (['from' => $from, 'to' => $to] as $field => $bound) {
                if ($bound !== null && ($bound < $enrollmentYear->startsOn->toDateString() || $bound > $enrollmentYear->endsOn->toDateString())) {
                    throw AsistenciaErrors::invalid($field, 'asistencia.validation.range_outside_academic_year');
                }
            }
        }

        $query = $this->scopedQuery->constrain(AttendanceMark::query(), 'asistencia', $decision, $actor)
            ->where('enrollment_id', $entry->enrollmentId);

        if (($filters['from'] ?? null) !== null || ($filters['to'] ?? null) !== null) {
            $query->whereIn('roll_id', AttendanceRoll::query()
                ->when($filters['from'] ?? null, fn ($q, string $from) => $q->where('roll_date', '>=', $from))
                ->when($filters['to'] ?? null, fn ($q, string $to) => $q->where('roll_date', '<=', $to))
                ->select('id'));
        }

        // `RN-ACAD-160`: marcas de un curso cerrado sin `curso_historico.leer` ⇒ `404` (un curso es una unidad: la matrícula es de uno).
        foreach (array_map('intval', (clone $query)->distinct()->pluck('academic_year_id')->all()) as $yearId) {
            $year = $this->years->findById($yearId) ?? throw ApiException::notFound();
            $this->readAccess->assertCanRead($year, $actor);
        }

        $marks = $query
            ->orderByDesc(AttendanceRoll::query()->select('roll_date')->whereColumn('attendance_rolls.id', 'attendance_marks.roll_id'))
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);

        $this->readAudit->enrollment($entry, count($marks->items()), $from, $to);

        return $marks;
    }

    /**
     * Presentación de las marcas de una matrícula: fecha, tipo, si está justificada, asignatura y, en pases de sesión, franja.
     * Nunca quién pasó lista, otros alumnos, foto ni contacto (`RN-ACAD-162`, `-182`). La franja solo la ve quien no tiene
     * únicamente `unidad_familiar` (la familia recibe «fecha, tipo, asignatura, si está justificada y nada más»).
     *
     * @param  list<AttendanceMark>  $marks
     * @return list<array<string, mixed>>
     */
    public function presentMarks(array $marks, PermissionDecision $decision): array
    {
        if ($marks === []) {
            return [];
        }

        $rolls = [];

        foreach (AttendanceRoll::query()->whereIn('id', array_values(array_unique(array_map(static fn (AttendanceMark $m): int => (int) $m->roll_id, $marks))))->get() as $roll) {
            $rolls[(int) $roll->id] = $roll;
        }

        $sessions = $this->sessions->findManyById(array_values(array_unique(array_filter(array_map(static fn (AttendanceRoll $r): ?int => $r->timetable_session_id === null ? null : (int) $r->timetable_session_id, $rolls)))));
        $subjects = $this->subjects->findManyById(array_values(array_unique(array_filter(array_map(static fn (AttendanceRoll $r): ?int => $r->subject_id === null ? null : (int) $r->subject_id, $rolls)))));
        $staffView = $decision->isUnrestricted() || $decision->hasScope(Scope::Grupo) || $decision->hasScope(Scope::Clase);

        $out = [];

        foreach ($marks as $mark) {
            $roll = $rolls[(int) $mark->roll_id] ?? null;
            $session = $roll === null || $roll->timetable_session_id === null ? null : ($sessions[(int) $roll->timetable_session_id] ?? null);
            $subject = $roll === null || $roll->subject_id === null ? null : ($subjects[(int) $roll->subject_id] ?? null);

            $view = [
                'public_id' => $mark->public_id,
                'date' => $roll?->roll_date->format('Y-m-d'),
                'kind' => $roll === null || $roll->timetable_session_id === null ? 'diaria' : 'sesion',
                'type' => $mark->mark_type,
                'justified' => $mark->justified_at !== null,
                'subject' => $subject === null ? null : [
                    'public_id' => $subject->publicId,
                    'code' => $subject->code,
                    'name' => $this->names->localized($subject->nameTranslations, $subject->code),
                ],
            ];

            if ($staffView) {
                $view['timetable_session'] = $session === null ? null : [
                    'public_id' => $session->publicId,
                    'weekday' => $session->weekday,
                    'starts_at' => substr($session->startsAt, 0, 5),
                    'ends_at' => substr($session->endsAt, 0, 5),
                ];
            }

            $out[] = $view;
        }

        return $out;
    }

    /**
     * `RN-ACAD-187`, `-189`: resumen de un grupo en un intervalo. `group` (`public_id`), `from` y `to` obligatorios. Grupo
     * inexistente, de otro centro o que el actor no alcanza (`RN-ACAD-177`: incluido quien solo tiene `unidad_familiar`) ⇒ `404`
     * idéntico; curso ilegible ⇒ `404`; intervalo fuera del curso del grupo ⇒ `422 range_outside_academic_year`. Con ámbito
     * `clase` solo cuentan los pases alcanzados.
     *
     * @param  array{group?: ?string, from?: ?string, to?: ?string}  $filters
     * @return array<string, mixed>
     */
    public function summary(PermissionDecision $decision, User $actor, array $filters): array
    {
        foreach (['group', 'from', 'to'] as $field) {
            if (($filters[$field] ?? null) === null || $filters[$field] === '') {
                throw AsistenciaErrors::invalid($field, 'asistencia.validation.required');
            }
        }

        $group = $this->groups->findByPublicId((string) $filters['group']) ?? throw ApiException::notFound();

        if (! $this->scope->reachesGroup($actor, $decision, $group->id, $group->academicYearId)) {
            throw ApiException::notFound();
        }

        $year = $this->years->findById($group->academicYearId) ?? throw ApiException::notFound();
        $this->readAccess->assertCanRead($year, $actor);

        $from = (string) $filters['from'];
        $to = (string) $filters['to'];

        if ($to < $from) {
            throw AsistenciaErrors::invalid('to', 'asistencia.validation.invalid');
        }

        if ($from < $year->startsOn->toDateString() || $to > $year->endsOn->toDateString()) {
            throw AsistenciaErrors::invalid('from', 'asistencia.validation.range_outside_academic_year');
        }

        $rolls = $this->scopedQuery->constrain(AttendanceRoll::query(), 'asistencia', $decision, $actor)
            ->where('academic_year_id', $year->id)->where('group_id', $group->id)
            ->whereBetween('roll_date', [$from, $to])
            ->orderBy('id')->get(['id', 'timetable_session_id', 'roster_enrollment_ids', 'roster_size']);

        // Denominadores y totales: de la lista guardada de cada pase (`RN-ACAD-167`), nunca de la lista actual del grupo.
        $empty = static fn (): array => ['rolls' => 0, 'roster_total' => 0];
        $totals = ['daily' => $empty(), 'session' => $empty()];
        /** @var array<int, array{daily: int, session: int}> $denominator por id de matrícula */
        $denominator = [];
        $rollIds = ['daily' => [], 'session' => []];

        foreach ($rolls as $roll) {
            $kind = $roll->timetable_session_id === null ? 'daily' : 'session';
            $totals[$kind]['rolls']++;
            $totals[$kind]['roster_total'] += (int) $roll->roster_size;
            $rollIds[$kind][] = (int) $roll->id;

            foreach ($roll->roster_enrollment_ids as $enrollmentId) {
                $denominator[(int) $enrollmentId] ??= ['daily' => 0, 'session' => 0];
                $denominator[(int) $enrollmentId][$kind]++;
            }
        }

        /** @var array<int, array<string, array{absences_unjustified: int, absences_justified: int, tardies: int}>> $counters */
        $counters = [];

        foreach ($rollIds as $kind => $ids) {
            if ($ids === []) {
                continue;
            }

            $rows = AttendanceMark::query()->whereIn('roll_id', $ids)
                ->selectRaw('enrollment_id, mark_type, (justified_at IS NOT NULL) AS justified, count(*) AS total')
                ->groupBy('enrollment_id', 'mark_type', 'justified')->get();

            foreach ($rows as $row) {
                $enrollmentId = (int) $row->enrollment_id;
                $counters[$enrollmentId][$kind] ??= ['absences_unjustified' => 0, 'absences_justified' => 0, 'tardies' => 0];
                $slot = &$counters[$enrollmentId][$kind];
                $total = (int) $row->getAttribute('total');

                if ($row->mark_type === 'retraso') {
                    $slot['tardies'] += $total;
                } elseif ($row->getAttribute('justified')) {
                    $slot['absences_justified'] += $total;
                } else {
                    $slot['absences_unjustified'] += $total;
                }

                unset($slot);
            }
        }

        $entries = $this->roster->entriesByIds(array_keys($denominator));
        $names = $this->names->namesOf($entries);
        $zero = static fn (): array => ['absences_unjustified' => 0, 'absences_justified' => 0, 'tardies' => 0];
        $out = [];

        foreach ($denominator as $enrollmentId => $count) {
            $entry = $entries[$enrollmentId] ?? null;

            if ($entry === null) {
                continue;
            }

            $out[] = [
                'enrollment' => $entry->publicId,
                'name' => $names[$entry->studentPersonId] ?? '',
                'daily' => ['rolls' => $count['daily']] + ($counters[$enrollmentId]['daily'] ?? $zero()),
                'session' => ['rolls' => $count['session']] + ($counters[$enrollmentId]['session'] ?? $zero()),
            ];
        }

        usort($out, static fn (array $a, array $b): int => mb_strtolower($a['name']) <=> mb_strtolower($b['name']));

        $this->readAudit->group($group, count($out), $from, $to);

        return [
            'group' => ['public_id' => $group->publicId, 'name' => $group->name],
            'academic_year' => ['public_id' => $year->publicId],
            'from' => $from,
            'to' => $to,
            'totals' => $totals,
            'rows' => $out,
        ];
    }
}
