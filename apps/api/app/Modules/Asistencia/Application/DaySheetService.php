<?php

namespace App\Modules\Asistencia\Application;

use App\Models\User;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Acad\Domain\TeachingMembership;
use App\Modules\Acad\Domain\TimetableSessionDirectory;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Alum\Domain\RosterEntry;
use App\Modules\Core\Domain\TenantSettingsReader;
use App\Modules\Curso\Domain\AcademicYearContext;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Modules\Curso\Domain\AcademicYearReadAccess;
use App\Support\Api\ApiException;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\Scope;
use Carbon\CarbonImmutable;

/**
 * REQ-ACAD/asistencia.md §6.1 endpoint 1, `RN-ACAD-177` (1.13-a2 T2): hoja del día. Las sesiones del horario del usuario
 * ese día y, con `group`, ese grupo **solo si el actor lo alcanza** (si no, `404`, igual que inexistente). Devuelve la lista
 * del grupo (nombres de menores) aunque no exista pase, así que `group` se comprueba por pertenencia docente directamente
 * (`TeachingMembership` con el curso **del grupo**), no por pases. No consulta modelos de asistencia: los pases existentes
 * los pide a `AttendanceRollService` (el único sancionado por `AR-10`).
 *
 * El curso de las sesiones es el activo si contiene la fecha [DERIVADA]: `AcademicYearDirectory` no ofrece «curso que
 * contiene una fecha». Fuera del curso activo, sin `group`, la hoja va vacía.
 */
final class DaySheetService
{
    public const MAX_ENTRIES = 20;

    public function __construct(
        private readonly AttendanceRollService $rolls,
        private readonly GroupDirectory $groups,
        private readonly AcademicYearContext $yearContext,
        private readonly AcademicYearDirectory $years,
        private readonly AcademicYearReadAccess $readAccess,
        private readonly TimetableSessionDirectory $sessions,
        private readonly TeachingMembership $membership,
        private readonly EnrollmentRoster $roster,
        private readonly SubjectDirectory $subjects,
        private readonly TenantSettingsReader $settings,
    ) {}

    /**
     * @return array{date: string, entries: list<array<string, mixed>>}
     */
    public function build(User $actor, PermissionDecision $decision, ?string $dateParam, ?string $groupPublicId): array
    {
        $tz = $this->settings->timezone();
        $day = $dateParam ?? CarbonImmutable::now($tz)->toDateString();
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $day, $tz);

        // `RN-ACAD-177`: el grupo se comprueba antes de leer nada de él.
        $group = null;

        if ($groupPublicId !== null) {
            $group = $this->groups->findByPublicId($groupPublicId) ?? throw ApiException::notFound();

            if (! $this->reaches($actor, $decision, $group->id, $group->academicYearId)) {
                throw ApiException::notFound();
            }

            $year = $this->years->findById($group->academicYearId) ?? throw ApiException::notFound();
            $this->readAccess->assertCanRead($year, $actor);
        }

        $mine = [];
        $active = $this->yearContext->active();

        if ($active !== null && $day >= $active->startsOn->toDateString() && $day <= $active->endsOn->toDateString()) {
            // Cada sesión propia pasa por el mismo alcance que `group` antes de devolver su lista (`RN-ACAD-177`).
            $mine = array_values(array_filter(
                $this->sessions->sessionsOfUserOn((int) $actor->id, $active->id, $date),
                fn ($s): bool => $this->reaches($actor, $decision, $s->groupId, $active->id),
            ));
        }

        if (count($mine) + ($group === null ? 0 : 1) > self::MAX_ENTRIES) {
            throw AsistenciaErrors::invalid('date', 'asistencia.validation.day_sheet_too_large', ['max' => self::MAX_ENTRIES]);
        }

        $sessionIds = array_map(static fn ($s): int => $s->id, $mine);
        $found = $this->rolls->rollsForSheet($decision, $actor, $day, $sessionIds, $group?->id);
        $presented = $this->rolls->present($found, false);

        $bySession = [];
        $dailyByGroup = [];

        foreach ($found as $i => $roll) {
            if ($roll->timetable_session_id !== null) {
                $bySession[(int) $roll->timetable_session_id] = $presented[$i];
            } else {
                $dailyByGroup[(int) $roll->group_id] = $presented[$i];
            }
        }

        // Grupos y asignaturas de todas las entradas, en lote.
        $groupIds = array_values(array_unique(array_merge(array_map(static fn ($s): int => $s->groupId, $mine), $group === null ? [] : [$group->id])));
        $groupSummaries = $this->groups->findManyById($groupIds);
        $subjectSummaries = $this->subjects->findManyById(array_values(array_unique(array_map(static fn ($s): int => $s->subjectId, $mine))));

        $entries = [];
        $rosterCache = [];
        $rosterOf = function (int $groupId) use (&$rosterCache, $date): array {
            return $rosterCache[$groupId] ??= $this->presentRoster($this->roster->activeEnrollmentsOfGroup($groupId, $date));
        };

        foreach ($mine as $session) {
            $g = $groupSummaries[$session->groupId] ?? null;
            $subject = $subjectSummaries[$session->subjectId] ?? null;

            $entries[] = [
                'kind' => 'sesion',
                'group' => $g === null ? null : ['public_id' => $g->publicId, 'name' => $g->name],
                'subject' => $subject === null ? null : ['public_id' => $subject->publicId, 'code' => $subject->code],
                'timetable_session' => [
                    'public_id' => $session->publicId,
                    'weekday' => $session->weekday,
                    'starts_at' => substr($session->startsAt, 0, 5),
                    'ends_at' => substr($session->endsAt, 0, 5),
                ],
                'roster' => $rosterOf($session->groupId),
                'roll' => $bySession[$session->id] ?? null,
            ];
        }

        if ($group !== null) {
            $entries[] = [
                'kind' => 'diaria',
                'group' => ['public_id' => $group->publicId, 'name' => $group->name],
                'subject' => null,
                'timetable_session' => null,
                'roster' => $rosterOf($group->id),
                'roll' => $dailyByGroup[$group->id] ?? null,
            ];
        }

        return ['date' => $day, 'entries' => $entries];
    }

    /**
     * `RN-ACAD-177`: `todos`, o `grupo` con el grupo en `groupIdsFor(u, curso del grupo)`, o `clase` con el grupo en algún par
     * de `classPairsFor(u, curso del grupo)`. Cualquier otro ámbito (p. ej. `unidad_familiar`) o ninguno ⇒ no.
     */
    private function reaches(User $actor, PermissionDecision $decision, int $groupId, int $yearId): bool
    {
        if ($decision->isUnrestricted()) {
            return true;
        }

        if ($decision->hasScope(Scope::Grupo) && in_array($groupId, $this->membership->groupIdsFor((int) $actor->id, $yearId), true)) {
            return true;
        }

        if ($decision->hasScope(Scope::Clase)) {
            foreach ($this->membership->classPairsFor((int) $actor->id, $yearId) as $pair) {
                if ($pair['group_id'] === $groupId) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  list<RosterEntry>  $entries
     * @return list<array{enrollment: string, name: string}>
     */
    private function presentRoster(array $entries): array
    {
        $names = $this->rolls->namesOf($entries);
        $list = array_map(static fn ($e): array => ['enrollment' => $e->publicId, 'name' => $names[$e->studentPersonId] ?? ''], $entries);
        usort($list, static fn (array $a, array $b): int => mb_strtolower($a['name']) <=> mb_strtolower($b['name']));

        return $list;
    }
}
