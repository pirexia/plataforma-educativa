<?php

namespace Tests\Support;

use App\Models\Person;
use App\Models\User;
use App\Modules\Alum\Application\EnrollmentService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * REQ-FAM-UNIT-005, REQ-PRL-004 (1.14c-a T2): escenario de salida autónoma. Reloj en 2026-11-02; el alumno 0 (nacido el
 * 2015-04-12, 11 años) matriculado en la ESO; el alumno 1 en Infantil; el alumno 2 sin matrícula. Un tutor con representación
 * legal sobre los tres, el texto publicado y la regla `eso = 10`. Datos sintéticos (`REQ-SEED-005`).
 */
final class AutonomousExitHelpers
{
    /** @return array<string, mixed> */
    public static function scenario(string $slug, bool $withRule = true): array
    {
        FamUnitTestHelpers::freeze('2026-11-02 09:00:00');
        $s = AlumEnrollmentHelpers::scenario($slug);
        ['tenant' => $tenant, 'admin' => $admin] = $s;

        $post = fn (string $path, array $body): string => FamUnitTestHelpers::call($tenant, $admin, 'post', $path, $body)->assertCreated()->json('public_id');
        $level = $post('/education-levels', ['academic_year' => $s['year']->public_id, 'code' => 'INF', 'name_translations' => ['es-ES' => 'Infantil'], 'stage' => 'infantil', 'regime' => 'concertado']);
        $course = $post('/courses', ['education_level' => $level, 'code' => '5INF', 'name_translations' => ['es-ES' => 'Cinco años']]);
        $group = $post('/groups', ['course' => $course, 'code' => 'I', 'name' => 'Grupo I']);

        foreach ([[0, []], [1, ['course' => $course, 'group' => $group]]] as [$index, $overrides]) {
            AlumEnrollmentHelpers::as($tenant, $admin, fn () => app(EnrollmentService::class)->create($admin, AlumEnrollmentHelpers::body($s, $index, $overrides)));
        }

        resetSessionState();
        $people = app(TenantContext::class)->runFor($tenant->id, fn (): array => array_map(
            static fn (array $student): Person => Person::query()->findOrFail(DB::table('students')->where('public_id', $student['public_id'])->value('person_id')),
            $s['students'],
        ));

        $unit = FamUnitTestHelpers::unitId($tenant, $admin);
        $guardian = self::guardian($tenant, $admin, 'madre', $unit);
        $links = [];

        foreach ($people as $index => $person) {
            FamUnitTestHelpers::addStudent($tenant, $admin, $unit, $person)->assertCreated();
            $links[$index] = FamUnitTestHelpers::link($tenant, $admin, $guardian, $person, ['is_legal_guardian' => true])->assertCreated()->json('public_id');
        }

        $text = self::publishText($tenant, $admin);

        if ($withRule) {
            FamUnitTestHelpers::call($tenant, $admin, 'put', '/autonomous-exit-age-rules', ['stage' => 'eso', 'min_age_years' => 10])->assertOk();
        }

        return compact('tenant', 'admin', 'unit', 'people', 'guardian', 'links', 'text') + ['school' => $s];
    }

    /** `public_id` de la faceta de tutor de un usuario nuevo de la unidad. */
    public static function guardian(object $tenant, User $admin, string $local, string $unit): string
    {
        $user = FamUnitTestHelpers::pickupGuardianUser($tenant, $admin, $local);

        return FamUnitTestHelpers::guardian($tenant, $admin, $user, $unit)->assertCreated()->json('public_id');
    }

    public static function publishText(object $tenant, User $admin): string
    {
        $id = FamUnitTestHelpers::call($tenant, $admin, 'post', '/terms-versions', [
            'kind' => 'autorizacion_salida_autonoma',
            'title_translations' => ['es-ES' => 'Salida autónoma'],
            'body_translations' => ['es-ES' => 'Texto de prueba.'],
        ])->assertCreated()->json('public_id');
        FamUnitTestHelpers::call($tenant, $admin, 'post', "/terms-versions/{$id}/publish")->assertOk();

        return $id;
    }

    /** `POST /autonomous-exit-authorizations` para el alumno `$student` del escenario. */
    public static function registerExit(array $f, int $student = 0, array $overrides = [], ?User $actor = null): TestResponse
    {
        return FamUnitTestHelpers::call($f['tenant'], $actor ?? $f['admin'], 'post', '/autonomous-exit-authorizations', $overrides + [
            'student_person' => $f['people'][$student]->public_id,
            'authorized_by' => $f['guardian'],
            'terms_version' => $f['text'],
            'channel' => 'presencial',
        ]);
    }
}
