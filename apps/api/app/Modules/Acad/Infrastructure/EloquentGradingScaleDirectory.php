<?php

namespace App\Modules\Acad\Infrastructure;

use App\Modules\Acad\Application\ScaleDecimal;
use App\Modules\Acad\Domain\GradingScaleDirectory;
use App\Modules\Acad\Domain\GradingScaleSummary;
use App\Modules\Acad\Domain\GradingScaleValueSummary;
use App\Modules\Acad\Domain\Models\GradingScale;
use App\Modules\Acad\Domain\Models\GradingScaleValue;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * INV-001: las consultas pasan por `TenantScope` y por el borrado lógico (también la de los valores). Memoiza por
 * petición y centro (registrado con `scoped()`); solo guarda las encontradas.
 */
final class EloquentGradingScaleDirectory implements GradingScaleDirectory
{
    /** @var array<int, array<int, GradingScaleSummary>> tenant_id => id => resumen */
    private array $byId = [];

    public function __construct(private readonly TenantContext $tenantContext) {}

    public function findByPublicId(string $publicId): ?GradingScaleSummary
    {
        $scale = GradingScale::query()->with('values')->where('public_id', $publicId)->first();

        return $scale === null ? null : $this->remember($scale);
    }

    public function findById(int $id): ?GradingScaleSummary
    {
        $tenantId = $this->tenantContext->tenantId();

        if (isset($this->byId[$tenantId][$id])) {
            return $this->byId[$tenantId][$id];
        }

        $scale = GradingScale::query()->with('values')->whereKey($id)->first();

        return $scale === null ? null : $this->remember($scale);
    }

    public function findManyById(array $ids): array
    {
        $tenantId = $this->tenantContext->tenantId();
        $unique = array_values(array_unique($ids));
        $missing = array_values(array_filter($unique, fn (int $id): bool => ! isset($this->byId[$tenantId][$id])));

        if ($missing !== []) {
            foreach (GradingScale::query()->with('values')->whereIn('id', $missing)->get() as $model) {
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

    public function lockAliveForShare(int $id): ?GradingScaleSummary
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('lockAliveForShare() exige una transacción abierta.');
        }

        $model = GradingScale::query()->with('values')->whereKey($id)->sharedLock()->first();

        return $model === null ? null : $this->remember($model);
    }

    private function remember(GradingScale $scale): GradingScaleSummary
    {
        $isMixta = $scale->scale_type === GradingScale::TYPE_MIXTA;
        $passing = ScaleDecimal::fromStored($scale->passing_min_value);
        $values = $scale->values->map(function (GradingScaleValue $value) use ($isMixta, $passing): GradingScaleValueSummary {
            $rangeMin = ScaleDecimal::fromStored($value->range_min);

            return new GradingScaleValueSummary(
                (int) $value->id,
                (string) $value->public_id,
                (string) $value->code,
                array_map('strval', (array) $value->label_translations),
                (int) $value->position,
                // RN-ACAD-87: en la mixta «aprobado» se deriva del umbral; en la cualitativa es la columna.
                $isMixta ? ($rangeMin !== null && $passing !== null && $rangeMin >= $passing) : (bool) $value->is_passing,
                $value->range_min === null ? null : (string) $value->range_min,
                $value->range_max === null ? null : (string) $value->range_max,
            );
        });

        return $this->byId[$this->tenantContext->tenantId()][(int) $scale->id] = new GradingScaleSummary(
            (int) $scale->id,
            (string) $scale->public_id,
            (int) $scale->academic_year_id,
            (string) $scale->scale_type,
            $scale->min_value === null ? null : (string) $scale->min_value,
            $scale->max_value === null ? null : (string) $scale->max_value,
            $scale->decimals,
            $scale->passing_min_value === null ? null : (string) $scale->passing_min_value,
            array_values($values->all()),
            array_map('strval', (array) $scale->name_translations),
        );
    }
}
