<?php

namespace App\Modules\Acad\Infrastructure;

use App\Modules\Acad\Domain\EducationLevelDirectory;
use App\Modules\Acad\Domain\EducationLevelSummary;
use App\Modules\Acad\Domain\Models\EducationLevel;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * INV-001: la consulta pasa por `TenantScope` y por el borrado lógico. Memoiza por petición y centro (registrado con
 * `scoped()`); solo guarda las encontradas, como `EloquentCourseDirectory`.
 */
final class EloquentEducationLevelDirectory implements EducationLevelDirectory
{
    /** @var array<int, array<int, EducationLevelSummary>> tenant_id => id => resumen */
    private array $byId = [];

    public function __construct(private readonly TenantContext $tenantContext) {}

    public function findByPublicId(string $publicId): ?EducationLevelSummary
    {
        $id = EducationLevel::query()->where('public_id', $publicId)->value('id');

        return $id === null ? null : ($this->findManyById([(int) $id])[(int) $id] ?? null);
    }

    public function lockAliveForShare(int $id): ?EducationLevelSummary
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('lockAliveForShare() exige una transacción abierta.');
        }

        $level = EducationLevel::query()->whereKey($id)->sharedLock()->first();

        return $level === null ? null : $this->summary($level);
    }

    public function findManyById(array $ids): array
    {
        $tenantId = $this->tenantContext->tenantId();
        $unique = array_values(array_unique($ids));
        $missing = array_values(array_filter($unique, fn (int $id): bool => ! isset($this->byId[$tenantId][$id])));

        if ($missing !== []) {
            foreach (EducationLevel::query()->whereIn('id', $missing)->get() as $level) {
                $this->byId[$tenantId][$level->id] = $this->summary($level);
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

    private function summary(EducationLevel $level): EducationLevelSummary
    {
        return new EducationLevelSummary(
            $level->id,
            $level->public_id,
            $level->academic_year_id,
            (string) $level->stage,
            (string) $level->regime,
            (string) $level->code,
            (array) $level->name_translations,
        );
    }
}
