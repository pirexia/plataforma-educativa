<?php

namespace App\Modules\Asistencia\Application;

use App\Models\User;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Asistencia\Domain\Events\UnjustifiedAbsenceThresholdReached;
use App\Modules\Asistencia\Domain\Models\AttendanceAlert;
use App\Modules\Asistencia\Domain\Models\AttendanceMark;
use App\Modules\Asistencia\Domain\Models\AttendanceRoll;
use App\Modules\Asistencia\Domain\Models\AttendanceSetting;
use App\Modules\Core\Domain\UserDirectory;
use App\Modules\Curso\Domain\AcademicYearDirectory;
use App\Modules\Curso\Domain\AcademicYearReadAccess;
use App\Modules\Curso\Domain\AcademicYearReadOnlyException;
use App\Modules\Curso\Domain\AcademicYearSharedLock;
use App\Support\Api\ApiException;
use App\Support\Authorization\PermissionDecision;
use App\Support\Authorization\ScopedQuery;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * REQ-ACAD/asistencia.md §3.6, §6.1 endpoints 13 y 14 (1.13-b T2, `RN-ACAD-190` a `-193`, `RN-ACAD-183`): alertas de faltas sin
 * justificar. Fichero sancionado por `AR-10` (recurso `asistencia`, modelo `AttendanceAlert`) y el único que escribe alertas.
 *
 * **Evaluación** (`evaluate`, la llama `AttendanceRollService` **dentro de la transacción del pase**, `RN-ACAD-191`): para cada
 * matrícula que ha ganado una falta en esa escritura, si el recuento de faltas vivas sin justificar de la matrícula en su curso
 * pasa a ser múltiplo exacto del umbral por incremento, se crea una alerta con ese recuento; como mucho una por (matrícula,
 * recuento). Cada evaluación toma, **después** de escribir las marcas y en orden de id de matrícula, un bloqueo consultivo por
 * (centro, matrícula): dos pases de fechas distintas con faltas de la misma matrícula no se serializan por el bloqueo de
 * (grupo, fecha), y sin él ambos podrían contar el mismo recuento (dos alertas ⇒ `500` por el único) o saltarse el múltiplo. Cada
 * alerta nueva emite `UnjustifiedAbsenceThresholdReached` tras confirmarse la transacción (`§8.4`); el aviso a las familias lo
 * hace su *listener*, en cola.
 */
final class AttendanceAlertService
{
    public function __construct(
        private readonly ScopedQuery $scopedQuery,
        private readonly AcademicYearDirectory $years,
        private readonly AcademicYearReadAccess $readAccess,
        private readonly AcademicYearSharedLock $sharedLock,
        private readonly GroupDirectory $groups,
        private readonly EnrollmentRoster $roster,
        private readonly UserDirectory $users,
        private readonly AttendanceNameResolver $names,
        private readonly AttendanceReadAudit $readAudit,
    ) {}

    /**
     * `RN-ACAD-190`, `-191`: evalúa el umbral tras escribir las marcas de `$roll`, con los bloqueos por matrícula ya tomados.
     *
     * @param  list<int>  $enrollmentIds  matrículas que han ganado una falta sin justificar en esta escritura
     */
    public function evaluate(AttendanceRoll $roll, array $enrollmentIds): void
    {
        if ($enrollmentIds === []) {
            return;
        }

        $threshold = AttendanceSetting::query()->value('unjustified_absence_threshold');

        if ($threshold === null || (int) $threshold < 1) {
            return;
        }

        $threshold = (int) $threshold;
        sort($enrollmentIds);

        foreach (array_unique($enrollmentIds) as $enrollmentId) {
            $count = AttendanceMark::query()
                ->where('academic_year_id', $roll->academic_year_id)
                ->where('enrollment_id', $enrollmentId)
                ->where('mark_type', 'falta')
                ->whereNull('justified_at')
                ->count();

            if ($count < 1 || $count % $threshold !== 0) {
                continue;
            }

            if (AttendanceAlert::query()->where('enrollment_id', $enrollmentId)->where('absence_count', $count)->exists()) {
                continue;
            }

            $alert = AttendanceAlert::create([
                'academic_year_id' => $roll->academic_year_id,
                'enrollment_id' => $enrollmentId,
                'group_id' => $roll->group_id,
                'absence_count' => $count,
                'threshold' => $threshold,
                'status' => 'abierta',
            ]);

            // §8.4: el evento sale solo si la transacción del pase se confirma (`ShouldDispatchAfterCommit`).
            UnjustifiedAbsenceThresholdReached::dispatch(
                (string) $alert->public_id,
                (int) $enrollmentId,
                (int) $roll->group_id,
                (int) $roll->academic_year_id,
                $count,
            );
        }
    }

    /**
     * Listado acotado por ámbito (`RN-ACAD-192`: `todos` y `grupo`; `clase` y `unidad_familiar` no alcanzan ninguna). `academic_year`
     * obligatorio y legible; `status` y `group` opcionales (un grupo que no resuelve da lista vacía). Orden `-created_at`, `-id`.
     *
     * @param  array{academic_year?: ?string, status?: ?string, group?: ?string}  $filters
     * @return LengthAwarePaginator<int, AttendanceAlert>
     */
    public function page(PermissionDecision $decision, User $subject, array $filters, int $page, int $perPage): LengthAwarePaginator
    {
        $yearPublicId = $filters['academic_year'] ?? null;

        if ($yearPublicId === null || $yearPublicId === '') {
            throw AsistenciaErrors::invalid('academic_year', 'asistencia.validation.required');
        }

        $year = $this->years->findByPublicId($yearPublicId) ?? throw ApiException::notFound();
        $this->readAccess->assertCanRead($year, $subject);

        $status = $filters['status'] ?? null;

        if ($status !== null && ! in_array($status, ['abierta', 'atendida'], true)) {
            throw AsistenciaErrors::invalid('status', 'asistencia.validation.invalid');
        }

        $query = $this->scopedQuery->constrain(AttendanceAlert::query(), 'asistencia', $decision, $subject)
            ->where('academic_year_id', $year->id);

        if ($status !== null) {
            $query->where('status', $status);
        }

        if (($filters['group'] ?? null) !== null) {
            $group = $this->groups->findByPublicId($filters['group']);
            $query->where('group_id', $group === null ? 0 : $group->id);
        }

        $alerts = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);

        // `RN-ACAD-194`: la fila `read` va antes de devolver ninguna alerta.
        $this->readAudit->alerts(array_values($alerts->items()));

        return $alerts;
    }

    /** Alerta acotada por ámbito y por curso legible: `404` idéntico si no existe, es ajena o su curso es ilegible (`RN-ACAD-183`). */
    public function findScoped(string $publicId, PermissionDecision $decision, User $subject): AttendanceAlert
    {
        $alert = $this->scopedQuery->constrain(AttendanceAlert::query(), 'asistencia', $decision, $subject)
            ->where('public_id', $publicId)->first() ?? throw ApiException::notFound();

        $year = $this->years->findById((int) $alert->academic_year_id) ?? throw ApiException::notFound();
        $this->readAccess->assertCanRead($year, $subject);

        return $alert;
    }

    /**
     * `RN-ACAD-192`: atiende la alerta (`atendida`, quién y cuándo); atenderla otra vez no cambia nada y no se reabre. Curso de
     * solo lectura ⇒ `409 academic-year-closed`. `$decision` es la de `asistencia.actualizar`.
     */
    public function attend(User $actor, PermissionDecision $decision, string $publicId): AttendanceAlert
    {
        $found = $this->findScoped($publicId, $decision, $actor);

        return DB::transaction(function () use ($actor, $decision, $found): AttendanceAlert {
            $year = $this->sharedLock->lockForShareById((int) $found->academic_year_id) ?? throw ApiException::notFound();

            if ($year->isReadOnly()) {
                throw new AcademicYearReadOnlyException($year);
            }

            $alert = $this->scopedQuery->constrain(AttendanceAlert::query(), 'asistencia', $decision, $actor)
                ->whereKey($found->getKey())->lockForUpdate()->first() ?? throw ApiException::notFound();

            if ($alert->status !== 'atendida') {
                $alert->status = 'atendida';
                $alert->attended_by = $actor->id;
                $alert->attended_at = Carbon::now();
                $alert->save();
            }

            // La respuesta lleva nombre y recuento aunque la alerta ya estuviera atendida (`RN-ACAD-194`).
            $this->readAudit->alerts([$alert]);

            return $alert->refresh();
        });
    }

    /**
     * Presentación de un lote de alertas: matrículas, nombres, grupos, cursos y quien las atendió, una consulta por tipo
     * (`RN-ACAD-162`: solo nombre visible y `public_id`).
     *
     * @param  list<AttendanceAlert>  $alerts
     * @return list<array<string, mixed>>
     */
    public function present(array $alerts): array
    {
        if ($alerts === []) {
            return [];
        }

        $entries = $this->roster->entriesByIds(array_values(array_unique(array_map(static fn (AttendanceAlert $a): int => (int) $a->enrollment_id, $alerts))));
        $names = $this->names->namesOf($entries);
        $groups = $this->groups->findManyById(array_values(array_unique(array_map(static fn (AttendanceAlert $a): int => (int) $a->group_id, $alerts))));
        $years = $this->years->findManyById(array_values(array_unique(array_map(static fn (AttendanceAlert $a): int => (int) $a->academic_year_id, $alerts))));
        $userRefs = $this->users->refsByIds(array_values(array_unique(array_filter(array_map(static fn (AttendanceAlert $a): ?int => $a->attended_by === null ? null : (int) $a->attended_by, $alerts)))));

        $out = [];

        foreach ($alerts as $alert) {
            $entry = $entries[(int) $alert->enrollment_id] ?? null;
            $group = $groups[(int) $alert->group_id] ?? null;
            $by = $alert->attended_by === null ? null : ($userRefs[(int) $alert->attended_by] ?? null);

            $out[] = [
                'public_id' => $alert->public_id,
                'academic_year' => ['public_id' => ($years[(int) $alert->academic_year_id] ?? null)?->publicId],
                'enrollment' => $entry?->publicId,
                'name' => $entry === null ? '' : ($names[$entry->studentPersonId] ?? ''),
                'group' => $group === null ? null : ['public_id' => $group->publicId, 'name' => $group->name],
                'absence_count' => (int) $alert->absence_count,
                'threshold' => (int) $alert->threshold,
                'status' => $alert->status,
                'attended_by' => $by === null ? null : [
                    'public_id' => $by->publicId,
                    'display_name' => $by->removed ? __('asistencia.staff.removed') : $by->displayName,
                ],
                'attended_at' => $alert->attended_at?->toIso8601String(),
                'created_at' => $alert->created_at?->toIso8601String(),
            ];
        }

        return $out;
    }
}
