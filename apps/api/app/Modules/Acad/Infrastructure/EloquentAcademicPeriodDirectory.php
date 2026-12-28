<?php

namespace App\Modules\Acad\Infrastructure;

use App\Modules\Acad\Domain\AcademicPeriodDirectory;
use App\Modules\Acad\Domain\AcademicPeriodSummary;
use App\Modules\Acad\Domain\Models\AcademicPeriod;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * INV-001: la consulta pasa por `TenantScope` y por el borrado lógico. Memoiza por petición y centro (registrado con
 * `scoped()`); solo guarda los encontrados y las listas por etapa.
 */
final class EloquentAcademicPeriodDirectory implements AcademicPeriodDirectory
{
    /** @var array<int, array<int, AcademicPeriodSummary>> tenant_id => id => resumen */
    private array $byId = [];

    /** @var array<int, array<int, list<AcademicPeriodSummary>>> tenant_id => etapa => resúmenes */
    private array $byLevel = [];

    public function __construct(private readonly TenantContext $tenantContext) {}

    public function findByPublicId(string $publicId): ?AcademicPeriodSummary
    {
        $period = AcademicPeriod::query()->where('public_id', $publicId)->first();

        return $period === null ? null : $this->remember($period);
    }

    public function findById(int $id): ?AcademicPeriodSummary
    {
        $tenantId = $this->tenantContext->tenantId();

        if (isset($this->byId[$tenantId][$id])) {
            return $this->byId[$tenantId][$id];
        }

        $period = AcademicPeriod::query()->whereKey($id)->first();

        return $period === null ? null : $this->remember($period);
    }

    public function liveOfLevel(int $educationLevelId): array
    {
        $tenantId = $this->tenantContext->tenantId();

        return $this->byLevel[$tenantId][$educationLevelId] ??= array_values(
            AcademicPeriod::query()
                ->where('education_level_id', $educationLevelId)
                ->orderBy('starts_on')
                ->orderBy('id')
                ->get()
                ->map(fn (AcademicPeriod $period): AcademicPeriodSummary => $this->remember($period))
                ->all(),
        );
    }

    public function containing(int $educationLevelId, CarbonInterface $date): ?AcademicPeriodSummary
    {
        $day = $date->toDateString();

        foreach ($this->liveOfLevel($educationLevelId) as $period) {
            if ($period->startsOn->toDateString() <= $day && $day <= $period->endsOn->toDateString()) {
                return $period;
            }
        }

        return null;
    }

    public function findManyById(array $ids): array
    {
        $tenantId = $this->tenantContext->tenantId();
        $unique = array_values(array_unique($ids));
        $missing = array_values(array_filter($unique, fn (int $id): bool => ! isset($this->byId[$tenantId][$id])));

        if ($missing !== []) {
            foreach (AcademicPeriod::query()->whereIn('id', $missing)->get() as $model) {
                $this->remember($model);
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

    public function lockAliveForShare(int $id): ?AcademicPeriodSummary
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('lockAliveForShare() exige una transacción abierta.');
        }

        $model = AcademicPeriod::query()->whereKey($id)->sharedLock()->first();

        return $model === null ? null : $this->remember($model);
    }

    private function remember(AcademicPeriod $period): AcademicPeriodSummary
    {
        return $this->byId[$this->tenantContext->tenantId()][(int) $period->id] = new AcademicPeriodSummary(
            (int) $period->id,
            (string) $period->public_id,
            (int) $period->academic_year_id,
            (int) $period->education_level_id,
            (string) $period->period_type,
            CarbonImmutable::parse($period->starts_on->toDateString()),
            CarbonImmutable::parse($period->ends_on->toDateString()),
            array_map('strval', (array) $period->name_translations),
        );
    }
}
