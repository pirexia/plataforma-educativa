<?php

namespace Tests\Support;

use App\Modules\Inf\Domain\Models\DevelopmentReport;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * REQ-INF-002 (1.18-c): escala, período e informe de prueba sobre `InfTestHelpers::world()` (datos ficticios,
 * `REQ-SEED-005`).
 */
final class InfReportHelpers
{
    /** Escala cualitativa viva del curso del mundo; devuelve su `public_id`. */
    public static function scale(array $s, string $code = 'DES', array $overrides = []): string
    {
        return InfTestHelpers::send($s, 'POST', '/grading-scales', AcadScaleHelpers::qualitative($s['year']->public_id, $overrides + ['code' => $code]))
            ->assertCreated()->json('public_id');
    }

    /** Primer trimestre de una etapa; devuelve su `public_id`. */
    public static function period(array $s, string $level = 'INF', array $overrides = []): string
    {
        return InfTestHelpers::send($s, 'POST', '/academic-periods', AcadPeriodHelpers::body($s['levels'][$level], $overrides))
            ->assertCreated()->json('public_id');
    }

    public static function in(array $s, \Closure $fn): mixed
    {
        return app(TenantContext::class)->runFor($s['tenant']->id, $fn);
    }

    /** Informe escrito por el modelo (para los tramos que aún no tienen endpoint). */
    public static function report(array $s, string $enrollment, string $scale, ?string $period, array $overrides = []): DevelopmentReport
    {
        return self::in($s, function () use ($enrollment, $scale, $period, $overrides): DevelopmentReport {
            $row = DB::table('enrollments')->where('public_id', $enrollment)->first();

            return DevelopmentReport::create($overrides + [
                'academic_year_id' => $row->academic_year_id,
                'enrollment_id' => $row->id,
                'group_id' => $row->group_id,
                'student_person_id' => DB::table('students')->where('id', $row->student_id)->value('person_id'),
                'academic_period_id' => $period === null ? null : DB::table('academic_periods')->where('public_id', $period)->value('id'),
                'kind' => $period === null ? DevelopmentReport::KIND_FINAL : DevelopmentReport::KIND_PERIOD,
                'grading_scale_id' => DB::table('grading_scales')->where('public_id', $scale)->value('id'),
                'version' => 1,
                'status' => DevelopmentReport::STATUS_DRAFT,
            ]);
        });
    }

    /** Lleva un informe en borrador a `publicado` (y de ahí, con `$to`, a otro estado admitido). */
    public static function publish(array $s, DevelopmentReport $report): DevelopmentReport
    {
        return self::in($s, function () use ($s, $report): DevelopmentReport {
            $report->fill([
                'status' => DevelopmentReport::STATUS_PUBLISHED,
                'submitted_at' => now(), 'submitted_by' => $s['admin']->id,
                'validated_at' => now(), 'validated_by' => $s['admin']->id,
                'published_at' => now(), 'published_by' => $s['admin']->id,
            ])->save();

            return $report;
        });
    }
}
