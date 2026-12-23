<?php

namespace App\Modules\Acad\Infrastructure;

use App\Modules\Acad\Domain\Models\GroupSubject;
use App\Modules\Acad\Domain\Models\Subject;
use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Acad\Domain\SubjectSummary;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * INV-001: la consulta pasa por `TenantScope` y por el borrado lógico. Memoiza por petición y centro (registrado con
 * `scoped()`); solo guarda los encontrados.
 */
final class EloquentSubjectDirectory implements SubjectDirectory
{
    /** @var array<int, array<int, SubjectSummary>> tenant_id => id => resumen */
    private array $byId = [];

    public function __construct(private readonly TenantContext $tenantContext) {}

    public function findByPublicId(string $publicId): ?SubjectSummary
    {
        $id = Subject::query()->where('public_id', $publicId)->value('id');

        return $id === null ? null : ($this->findManyById([(int) $id])[(int) $id] ?? null);
    }

    public function lockAliveForShare(int $id): ?SubjectSummary
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('lockAliveForShare() exige una transacción abierta.');
        }

        if (Subject::query()->whereKey($id)->sharedLock()->value('id') === null) {
            return null;
        }

        // Sin la memoria de la petición: lo leído antes del bloqueo pudo cambiar.
        unset($this->byId[$this->tenantContext->tenantId()][$id]);

        return $this->findManyById([$id])[$id] ?? null;
    }

    public function findManyById(array $ids): array
    {
        $tenantId = $this->tenantContext->tenantId();
        $unique = array_values(array_unique($ids));
        $missing = array_values(array_filter($unique, fn (int $id): bool => ! isset($this->byId[$tenantId][$id])));

        if ($missing !== []) {
            foreach (Subject::query()->with('course')->whereIn('id', $missing)->get() as $subject) {
                $this->byId[$tenantId][(int) $subject->id] = new SubjectSummary(
                    (int) $subject->id,
                    (string) $subject->public_id,
                    (string) $subject->code,
                    array_map('strval', (array) $subject->name_translations),
                    (int) $subject->course_id,
                    (int) $subject->course->education_level_id,
                );
            }
        }

        $result = [];

        foreach ($unique as $id) {
            if (isset($this->byId[$tenantId][$id])) {
                $result[$id] = $this->byId[$tenantId][$id];
            }
        }

        return $result;
    }

    public function subjectsOfGroup(int $groupId): array
    {
        $ids = Subject::query()
            ->whereIn('id', GroupSubject::query()->where('group_id', $groupId)->select('subject_id'))
            ->orderBy('position')
            ->orderBy('code')
            ->orderBy('id')
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return array_values($this->findManyById($ids));
    }
}
