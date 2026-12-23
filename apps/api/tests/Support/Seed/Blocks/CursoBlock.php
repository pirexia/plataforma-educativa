<?php

namespace Tests\Support\Seed\Blocks;

use App\Modules\Curso\Application\AcademicYearAdministration;
use App\Modules\Curso\Application\AcademicYearTransitions;
use App\Modules\Curso\Domain\AcademicYearStatus;
use Illuminate\Support\Facades\DB;
use Random\Randomizer;

/**
 * REQ-SEED bloque `curso`: el curso académico de referencia, activo, de septiembre a agosto. Es lo que `REQ-CURSO` tiene de
 * calendario; los períodos lectivos son de `acad` (bloque `estructura`). Usa los servicios de dominio (`RN-SEED-14`).
 */
final class CursoBlock implements SeedBlock
{
    public function __construct(
        private readonly AcademicYearAdministration $years,
        private readonly AcademicYearTransitions $transitions,
    ) {}

    public function code(): string
    {
        return 'curso';
    }

    public function moduleCode(): ?string
    {
        return null;
    }

    public function previousBlocks(): array
    {
        return ['centros'];
    }

    public function runsInline(): bool
    {
        return false;
    }

    public function writesPlatformRows(): bool
    {
        return false;
    }

    public function batches(BlockContext $context): int
    {
        return 1;
    }

    public function generate(BlockContext $context, int $batch, Randomizer $random): array
    {
        $start = (int) $context->referenceYear;
        $year = $this->years->create([
            'code' => $start.'-'.($start + 1), 'starts_on' => "{$start}-09-01", 'ends_on' => ($start + 1).'-08-31',
        ]);
        $this->transitions->transition($year->public_id, AcademicYearStatus::Activo);

        return ['academic_years' => 1];
    }

    public function afterBatch(BlockContext $context): void {}

    public function export(BlockContext $context): array
    {
        return ['academic_years' => DB::table('academic_years')->where('tenant_id', $context->tenantId)->orderBy('code')
            ->get(['code', 'starts_on', 'ends_on', 'status'])->map(fn (object $row): array => (array) $row)->all()];
    }

    public function verify(BlockContext $context): array
    {
        $active = DB::table('academic_years')->where('tenant_id', $context->tenantId)->where('status', 'activo')->count();

        return $active === 1 ? [] : ['curso.active_year_count'];
    }
}
