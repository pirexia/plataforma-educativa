<?php

use App\Models\User;
use App\Modules\Inf\Domain\Models\DevelopmentIndicator;
use App\Modules\Inf\Domain\Models\DevelopmentReport;
use App\Modules\Inf\Domain\Models\DevelopmentReportAreaNote;
use App\Modules\Inf\Domain\Models\DevelopmentReportRating;
use App\Support\Authorization\PermissionResolver;
use App\Support\Authorization\ScopedQuery;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\InfReportHelpers as Rep;
use Tests\Support\InfTestHelpers as Inf;

// REQ-INF-002 (1.18-c, tramo 1), funcional.md §13.4, datos.md §1.8, permisos.md §3.1: tablas, inmutabilidad, vetos y
// resolutores del informe de desarrollo. CA-INF-054, -058, -122; RN-INF-49; INV-001, INV-002, INV-003, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Centro con el grupo A con tramo, un alumno, una escala cualitativa y un período. */
function infRepWorld(string $slug): array
{
    $s = Inf::world($slug);
    $s['cycle'] = Inf::mark($s);
    $s['bandA'] = Inf::band($s, $s['groupA']);
    $s['enrollment'] = Inf::enroll($s, $s['groupA'], 'Uno');
    $s['scale'] = Rep::scale($s);
    $s['period'] = Rep::period($s);

    return $s;
}

/** Indicador, valoración y observación de un informe en borrador. */
function infRepContent(array $s, DevelopmentReport $report): array
{
    return Rep::in($s, function () use ($report): array {
        $indicator = DevelopmentIndicator::create(['academic_year_id' => $report->academic_year_id, 'area' => 'armonia', 'age_band' => '1-2', 'text_translations' => ['es-ES' => 'Indicador ficticio'], 'position' => 1]);
        $values = DB::table('grading_scale_values')->where('grading_scale_id', $report->grading_scale_id)->orderBy('position')->pluck('id')->all();
        $rating = DevelopmentReportRating::create(['academic_year_id' => $report->academic_year_id, 'report_id' => $report->id, 'indicator_id' => $indicator->id, 'scale_value_id' => $values[0]]);
        $note = DevelopmentReportAreaNote::create(['academic_year_id' => $report->academic_year_id, 'report_id' => $report->id, 'area' => 'armonia', 'observation' => 'Observación ficticia reservada']);

        return ['indicator' => $indicator, 'rating' => $rating, 'note' => $note, 'values' => $values];
    });
}

/** `true` si el motor rechaza la escritura. */
function infRepRejected(array $s, Closure $fn): bool
{
    try {
        Rep::in($s, fn () => DB::transaction($fn));
    } catch (QueryException) {
        return true;
    }

    return false;
}

test('CA-INF-058 RN-INF-49: publicado o sustituido, la base rechaza cambiar o borrar el informe y sus valoraciones y observaciones; solo admite publicado a sustituido', function (): void {
    $s = infRepWorld('inf-rep-immutable');
    $report = Rep::report($s, $s['enrollment'], $s['scale'], $s['period'], ['global_comment' => 'Comentario']);
    $content = infRepContent($s, $report);
    Rep::publish($s, $report);
    $table = fn (string $name, int $id) => DB::table($name)->where('id', $id);

    foreach (['publicado', 'sustituido'] as $status) {
        if ($status === 'sustituido') {
            expect(infRepRejected($s, fn () => $table('infant_development_reports', $report->id)->update(['status' => 'sustituido', 'global_comment' => 'Otro'])))->toBeTrue();
            Rep::in($s, fn () => $report->fill(['status' => 'sustituido'])->save());
        }

        expect(infRepRejected($s, fn () => $table('infant_development_reports', $report->id)->update(['global_comment' => 'Otro'])))->toBeTrue("{$status}: cambio")
            ->and(infRepRejected($s, fn () => $table('infant_development_reports', $report->id)->update(['status' => 'borrador'])))->toBeTrue("{$status}: estado")
            ->and(infRepRejected($s, fn () => $table('infant_development_reports', $report->id)->update(['deleted_at' => now()])))->toBeTrue("{$status}: baja")
            ->and(infRepRejected($s, fn () => $table('infant_development_reports', $report->id)->delete()))->toBeTrue("{$status}: borrado")
            ->and(infRepRejected($s, fn () => $table('infant_development_report_ratings', $content['rating']->id)->update(['scale_value_id' => $content['values'][1]])))->toBeTrue("{$status}: valoración")
            ->and(infRepRejected($s, fn () => $table('infant_development_report_ratings', $content['rating']->id)->delete()))->toBeTrue()
            ->and(infRepRejected($s, fn () => $table('infant_development_report_area_notes', $content['note']->id)->update(['observation' => 'Otra'])))->toBeTrue("{$status}: observación")
            ->and(infRepRejected($s, fn () => DevelopmentReportAreaNote::create(['academic_year_id' => $report->academic_year_id, 'report_id' => $report->id, 'area' => 'entorno', 'observation' => 'Nueva'])))->toBeTrue("{$status}: alta");
    }
});

test('REQ-INF-002: la base exige período solo en `periodo`, fechas coherentes con el estado, y un informe y un publicado vivos', function (): void {
    $s = infRepWorld('inf-rep-checks');
    $make = fn (array $over, ?string $period = null): bool => infRepRejected($s, fn () => Rep::report($s, $s['enrollment'], $s['scale'], $period ?? $s['period'], $over));
    $report = Rep::report($s, $s['enrollment'], $s['scale'], $s['period']);

    expect($make([]))->toBeTrue()
        ->and($make(['version' => 2, 'academic_period_id' => null]))->toBeTrue()
        ->and($make(['version' => 2, 'status' => 'pendiente_validacion']))->toBeTrue()
        ->and($make(['version' => 2, 'return_reason' => str_repeat('a', 1001)]))->toBeTrue()
        ->and($make(['version' => 2]))->toBeFalse();

    Rep::in($s, fn () => $report->delete());
    expect($make([]))->toBeFalse()
        ->and(Rep::report($s, $s['enrollment'], $s['scale'], null)->academic_period_id)->toBeNull()
        ->and(infRepRejected($s, fn () => Rep::report($s, $s['enrollment'], $s['scale'], null)))->toBeTrue();
});

test('CA-INF-054 CA-INF-122: con informes, período, escala, matrícula, grupo y tramo no se borran ni cambian; eliminado el borrador, sí', function (): void {
    $s = infRepWorld('inf-rep-veto');
    $report = Rep::report($s, $s['enrollment'], $s['scale'], $s['period']);
    $dependents = fn (string $method, string $path, array $body = []): array => Inf::send($s, $method, $path, $body)->assertStatus(409)->json('errors.dependents.0.params.dependents') ?? [];

    expect($dependents('DELETE', "/academic-periods/{$s['period']}"))->toContain('infant_development_reports')
        ->and($dependents('PATCH', "/academic-periods/{$s['period']}", ['period_type' => 'cuatrimestre']))->toContain('infant_development_reports')
        ->and($dependents('DELETE', "/grading-scales/{$s['scale']}"))->toBe(['infant_development_reports'])
        ->and($dependents('DELETE', "/enrollments/{$s['enrollment']}"))->toBe(['infant_development_reports']);
    Inf::send($s, 'PATCH', "/academic-periods/{$s['period']}", ['ends_on' => '2026-12-21'])->assertOk();
    Inf::send($s, 'PATCH', "/infant-groups/{$s['bandA']}", ['age_band' => '2-3'])->assertStatus(409)->assertJsonPath('errors.conflict.0.code', 'inf.conflict.age_band_in_use');
    Inf::send($s, 'DELETE', "/infant-groups/{$s['bandA']}")->assertStatus(409);

    // El grupo, con el informe en otro grupo sin tramo: el veto actúa por sí solo.
    Rep::in($s, fn () => $report->fill(['group_id' => DB::table('groups')->where('public_id', $s['groupB'])->value('id')])->save());
    expect($dependents('DELETE', "/groups/{$s['groupB']}"))->toBe(['infant_development_reports']);

    Rep::in($s, fn () => $report->delete());
    Inf::send($s, 'DELETE', "/academic-periods/{$s['period']}")->assertNoContent();
    Inf::send($s, 'DELETE', "/grading-scales/{$s['scale']}")->assertNoContent();
    Inf::send($s, 'DELETE', "/enrollments/{$s['enrollment']}")->assertNoContent();
    Inf::send($s, 'DELETE', "/groups/{$s['groupB']}")->assertNoContent();
});

test('CA-INF-057: la escala elegida para un ciclo no se puede borrar', function (): void {
    $s = infRepWorld('inf-rep-cycle');
    Rep::in($s, fn () => DB::table('infant_cycle_levels')->update(['development_scale_id' => DB::table('grading_scales')->where('public_id', $s['scale'])->value('id')]));

    $response = Inf::send($s, 'DELETE', "/grading-scales/{$s['scale']}")->assertStatus(409);
    expect($response->json('errors.dependents.0.params.dependents'))->toBe(['infant_cycle_levels']);
});

test('REQ-INF-002 INV-002 RN-INF-48: el resolutor de grupo alcanza informes y contenido de sus grupos; el de familia, solo lo publicado vigente', function (): void {
    $s = infRepWorld('inf-rep-scope');
    $mine = Rep::report($s, $s['enrollment'], $s['scale'], $s['period']);
    $other = Rep::report($s, Inf::enroll($s, $s['groupB'], 'Dos'), $s['scale'], $s['period']);
    $content = infRepContent($s, $mine);
    $teacher = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], 'educadora', ['informe_desarrollo.leer' => 'grupo']);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$s['groupA']}/tutors", ['tutors' => [$teacher->public_id]])->assertOk();
    $stranger = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], 'sin_grupo', ['informe_desarrollo.leer' => 'grupo']);
    $visible = fn (User $user, string $model): array => Rep::in($s, fn (): array => app(ScopedQuery::class)
        ->constrain($model::query(), 'informe_desarrollo', app(PermissionResolver::class)->decide($user, 'informe_desarrollo.leer'), $user)
        ->orderBy('id')->pluck('public_id')->all());

    expect($visible($teacher, DevelopmentReport::class))->toBe([$mine->public_id])
        ->and($visible($teacher, DevelopmentReportRating::class))->toBe([$content['rating']->public_id])
        ->and($visible($teacher, DevelopmentReportAreaNote::class))->toBe([$content['note']->public_id])
        ->and($visible($stranger, DevelopmentReport::class))->toBe([])
        ->and($other->public_id)->not->toBe($mine->public_id);
});

test('REQ-INF-002 INV-001 INV-003: el informe de un centro no existe en otro y su auditoría no lleva textos, valores ni persona', function (): void {
    $s = infRepWorld('inf-rep-audit');
    $report = Rep::report($s, $s['enrollment'], $s['scale'], $s['period'], ['global_comment' => 'Comentario ficticio reservado']);
    infRepContent($s, $report);

    foreach (['infant_development_report', 'infant_development_report_rating', 'infant_development_report_area_note'] as $type) {
        $rows = Alum::audit($s['tenant'], $type, 'created');
        expect($rows)->not->toBeEmpty()->and(json_encode($rows))->not->toContain('reservad');
    }

    $b = infRepWorld('inf-rep-audit-b');

    foreach (['infant_development_reports', 'infant_development_report_ratings', 'infant_development_report_area_notes', 'infant_development_indicators'] as $table) {
        expect(Rep::in($b, fn (): int => DB::table($table)->count()))->toBe(0);
    }
});
