<?php

namespace App\Modules\Inf\Application;

use App\Models\User;
use App\Modules\Acad\Domain\GroupDirectory;
use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Core\Domain\UserDirectory;
use App\Modules\Curso\Domain\AcademicYearSummary;
use App\Modules\Inf\Domain\ExceptionState;
use App\Modules\Inf\Domain\Models\InfantGroup;
use App\Modules\Inf\Domain\Models\InfantRatioException;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF/api.md §1.5, funcional.md `RN-INF-07`, §13.2.2 puntos 5 y 9 (1.18-a2, `REQ-INF-001`): concesión, consulta y
 * anulación de excepciones de ratio. Tabla de solo anexar: no hay edición ni borrado. El consumo es de la contribución
 * posterior a guardar la matrícula.
 *
 * Bloqueos: curso (`FOR SHARE`) → grupo de `acad` → tramo, en la concesión; curso → bloqueo por grupo de la ratio, en la
 * anulación (el mismo del consumo: se mira si sigue vigente **después** de obtenerlo).
 */
final class InfantRatioExceptionService
{
    public function __construct(
        private readonly InfYears $years,
        private readonly GroupDirectory $groups,
        private readonly InfantRatioCapacity $capacity,
        private readonly UserDirectory $users,
        private readonly EnrollmentRoster $roster,
    ) {}

    /**
     * @param  array{group: string, justification: string}  $input
     */
    public function grant(array $input, User $actor): InfantRatioException
    {
        return DB::transaction(function () use ($input, $actor): InfantRatioException {
            $notFound = fn () => InfErrors::invalid('group', 'inf.validation.group_not_found');
            $group = $this->groups->findByPublicId($input['group']);

            if ($group === null || ! $this->years->isReadable($group->academicYearId, $actor)) {
                throw $notFound();
            }

            $this->years->lockForShare($group->academicYearId);
            $group = $this->groups->lockAliveForShare($group->id) ?? throw $notFound();

            if (InfantGroup::query()->where('group_id', $group->id)->sharedLock()->first() === null) {
                throw InfErrors::invalid('group', 'inf.validation.group_not_banded');
            }

            return InfantRatioException::create([
                'academic_year_id' => $group->academicYearId,
                'group_id' => $group->id,
                'kind' => InfantRatioException::KIND_GRANT,
                'justification' => $input['justification'],
            ]);
        });
    }

    /** La concesión con ese `public_id` y curso legible; un consumo o una anulación no son recursos (`404`). */
    public function find(string $publicId, User $actor): InfantRatioException
    {
        $row = InfantRatioException::query()->where('public_id', $publicId)->where('kind', InfantRatioException::KIND_GRANT)->firstOrFail();
        $this->years->forRow((int) $row->academic_year_id, $actor);

        return $row;
    }

    /**
     * Concesiones del curso, la más reciente primero. Un `group` que no es de ese curso da lista vacía.
     *
     * @return LengthAwarePaginator<int, InfantRatioException>
     */
    public function page(AcademicYearSummary $year, ?string $groupPublicId, ?ExceptionState $state, int $page, int $perPage): LengthAwarePaginator
    {
        $query = InfantRatioException::query()->where('academic_year_id', $year->id)->where('kind', InfantRatioException::KIND_GRANT);

        if ($groupPublicId !== null) {
            $group = $this->groups->findByPublicId($groupPublicId);
            $query->where('group_id', $group !== null && $group->academicYearId === $year->id ? $group->id : 0);
        }

        if ($state !== null) {
            $outcomes = InfantRatioException::query()->where('academic_year_id', $year->id)->whereNotNull('grant_id')->select('grant_id');

            match ($state) {
                ExceptionState::Open => $query->whereNotIn('id', $outcomes),
                ExceptionState::Consumed => $query->whereIn('id', $outcomes->where('kind', InfantRatioException::KIND_CONSUMPTION)),
                ExceptionState::Cancelled => $query->whereIn('id', $outcomes->where('kind', InfantRatioException::KIND_CANCELLATION)),
            };
        }

        return $query->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);
    }

    /** `RN-INF-07`: solo se anula una concesión sin consumir ni anular; anexa la fila `anulacion` con el motivo. */
    public function cancel(string $publicId, string $reason, User $actor): InfantRatioException
    {
        $found = $this->find($publicId, $actor);
        $notOpen = fn () => InfErrors::conflict('inf.conflict.exception_not_open');

        try {
            DB::transaction(function () use ($found, $reason, $notOpen): void {
                $this->years->lockForShare((int) $found->academic_year_id);
                $this->capacity->lockGroup((int) $found->group_id);

                if (InfantRatioException::query()->where('grant_id', $found->id)->exists()) {
                    throw $notOpen();
                }

                InfantRatioException::create([
                    'academic_year_id' => $found->academic_year_id,
                    'group_id' => $found->group_id,
                    'kind' => InfantRatioException::KIND_CANCELLATION,
                    'grant_id' => $found->id,
                    'justification' => $reason,
                ]);
            });
        } catch (QueryException $e) {
            // Único parcial sobre `grant_id`: otro desenlace se adelantó.
            if (($e->errorInfo[0] ?? null) === '23505') {
                throw $notOpen();
            }

            throw $e;
        }

        return $found;
    }

    /**
     * Pone en cada concesión el atributo efímero `view` (api.md §1.5) con el que la presenta su recurso, con una consulta por
     * tipo para toda la lista.
     *
     * @param  list<InfantRatioException>  $grants
     */
    public function attachViews(array $grants): void
    {
        if ($grants === []) {
            return;
        }

        $outcomes = InfantRatioException::query()->whereIn('grant_id', array_map(static fn (InfantRatioException $g): int => (int) $g->id, $grants))
            ->get()->keyBy(static fn (InfantRatioException $o): int => (int) $o->grant_id);
        $groups = $this->groups->findManyById(array_values(array_unique(array_map(static fn (InfantRatioException $g): int => (int) $g->group_id, $grants))));
        $users = $this->users->refsByIds(array_values(array_unique(array_filter(array_map(
            static fn (InfantRatioException $r): int => (int) $r->created_by,
            [...$grants, ...$outcomes->values()->all()],
        )))));
        $enrollmentIds = array_values($outcomes->pluck('enrollment_id')->filter()->map(static fn ($id): int => (int) $id)->unique()->all());
        $enrollments = $enrollmentIds === [] ? [] : $this->roster->entriesByIds($enrollmentIds);
        $userView = static function (?int $id) use ($users): ?array {
            return $id === null || ! isset($users[$id]) ? null : ['public_id' => $users[$id]->publicId, 'display_name' => $users[$id]->displayName];
        };

        foreach ($grants as $grant) {
            $outcome = $outcomes->get((int) $grant->id);
            $consumed = $outcome?->kind === InfantRatioException::KIND_CONSUMPTION ? $outcome : null;
            $cancelled = $outcome?->kind === InfantRatioException::KIND_CANCELLATION ? $outcome : null;
            $group = $groups[(int) $grant->group_id] ?? null;
            $entry = $consumed === null ? null : ($enrollments[(int) $consumed->enrollment_id] ?? null);

            $grant->setAttribute('view', [
                'public_id' => $grant->public_id,
                'group' => $group === null ? null : ['public_id' => $group->publicId, 'code' => $group->code, 'name' => $group->name],
                'state' => match (true) {
                    $consumed !== null => ExceptionState::Consumed->value,
                    $cancelled !== null => ExceptionState::Cancelled->value,
                    default => ExceptionState::Open->value,
                },
                'justification' => $grant->justification,
                'granted_by' => $userView($grant->created_by === null ? null : (int) $grant->created_by),
                'granted_at' => $grant->created_at,
                'consumed_by_enrollment' => $entry === null ? null : ['public_id' => $entry->publicId],
                'consumed_at' => $consumed?->created_at,
                'cancelled_by' => $userView($cancelled?->created_by === null ? null : (int) $cancelled->created_by),
                'cancelled_at' => $cancelled?->created_at,
                'cancellation_reason' => $cancelled?->justification,
            ]);
        }
    }
}
