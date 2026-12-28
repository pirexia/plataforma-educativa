<?php

// REQ-INF-002 (1.18-c): funciones compartidas por las pruebas HTTP del informe de desarrollo.

use App\Models\User;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadApiHelpers;
use Tests\Support\AcadTimetableHelpers as Tt;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\InfReportHelpers as Rep;
use Tests\Support\InfTestHelpers as Inf;

const INF_REPORT_TEACHER = ['informe_desarrollo.leer' => 'grupo', 'informe_desarrollo.crear' => 'grupo', 'informe_desarrollo.actualizar' => 'grupo'];

/** Centro con los grupos A y B con tramo, escala del ciclo, período, un indicador y una educadora por grupo. */
function infDevWorld(string $slug): array
{
    $s = Inf::world($slug);
    AcadApiHelpers::setLocales($s['tenant'], $s['admin'], 'es-ES', ['es-ES', 'de', 'fr']);
    $s['cycle'] = Inf::mark($s);
    Inf::band($s, $s['groupA']);
    Inf::band($s, $s['groupB']);
    $s['a'] = Inf::enroll($s, $s['groupA'], 'Alfa');
    $s['b'] = Inf::enroll($s, $s['groupB'], 'Beta');
    $s['scale'] = Rep::scale($s);
    Inf::send($s, 'PATCH', "/infant-cycle-levels/{$s['cycle']}", ['development_scale' => $s['scale']])->assertOk();
    $s['period'] = Rep::period($s);
    $s['indicator'] = infDevIndicator($s)->assertCreated()->json('public_id');
    $s['values'] = Inf::send($s, 'GET', "/grading-scales/{$s['scale']}")->assertOk()->json('values.*.public_id');
    $s['teacherA'] = infDevTeacher($s, 'educadora_a', $s['groupA']);
    $s['teacherB'] = infDevTeacher($s, 'educadora_b', $s['groupB']);

    return $s;
}

function infDevTeacher(array $s, string $code, string $group): User
{
    $teacher = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], $code, INF_REPORT_TEACHER);
    Tt::send($s['tenant'], $s['admin'], 'PUT', "/groups/{$group}/tutors", ['tutors' => [$teacher->public_id]])->assertOk();

    return $teacher;
}

function infDevIndicator(array $s, array $body = [], ?User $user = null): TestResponse
{
    return Inf::send($s, 'POST', '/infant-development-indicators', $body + [
        'academic_year' => $s['year']->public_id, 'area' => 'armonia', 'age_band' => '1-2', 'position' => 1,
        'text' => ['es-ES' => 'Come solo', 'de' => 'Isst selbstständig'],
    ], $user);
}

function infDevCreate(array $s, string $enrollment, ?User $user = null, array $body = []): TestResponse
{
    return Inf::send($s, 'POST', '/infant-development-reports', $body + ['enrollment' => $enrollment, 'kind' => 'periodo', 'period' => $s['period']], $user);
}

function infDevPatch(array $s, string $report, array $body, ?User $user = null): TestResponse
{
    return Inf::send($s, 'PATCH', "/infant-development-reports/{$report}", $body, $user);
}

/** @return list<array<string, mixed>> filas `read` de informes */
function infDevReads(array $s): array
{
    $rows = [];

    foreach (['infant_development_report', 'infant_group', 'person'] as $type) {
        foreach (Alum::audit($s['tenant'], $type, 'read') as $row) {
            $rows[] = $row;
        }
    }

    return $rows;
}

function infDevCode(TestResponse $response, string $field): ?string
{
    return $response->assertStatus(422)->json('errors')[$field][0]['code'] ?? null;
}
