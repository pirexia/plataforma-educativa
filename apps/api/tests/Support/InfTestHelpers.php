<?php

namespace Tests\Support;

use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Support\AcadTimetableHelpers as Tt;

/**
 * REQ-INF-001 (1.18-a1): centro de prueba de `inf` (datos ficticios, `REQ-SEED-005`): curso activo, etapa `infantil` privada
 * `INF` con los grupos A y B, etapa `infantil` privada `INF2` sin cursos, etapa `infantil` concertada `INFC` y etapa
 * `primaria` privada `PRI` con un grupo. Devuelve `public_id`.
 */
final class InfTestHelpers
{
    /**
     * @return array<string, mixed>
     */
    public static function world(string $slug, bool $contracted = true): array
    {
        resetSessionState();
        [$tenant, $admin, $year] = AcadApiHelpers::setup($slug);
        contractModule($tenant, 'fam_unit');
        contractModule($tenant, 'alum');

        if ($contracted) {
            contractModule($tenant, 'inf');
        }

        $s = compact('tenant', 'admin', 'year');
        $levels = [];

        foreach (['INF' => ['infantil', 'privado'], 'INF2' => ['infantil', 'privado'], 'INFC' => ['infantil', 'concertado'], 'PRI' => ['primaria', 'privado']] as $code => [$stage, $regime]) {
            $levels[$code] = self::post($s, '/education-levels', [
                'academic_year' => $year->public_id, 'code' => $code, 'name_translations' => ['es-ES' => "Etapa {$code}"], 'stage' => $stage, 'regime' => $regime,
            ]);
        }

        $course = self::post($s, '/courses', ['education_level' => $levels['INF'], 'code' => '1INF', 'name_translations' => ['es-ES' => 'Uno']]);
        $primary = self::post($s, '/courses', ['education_level' => $levels['PRI'], 'code' => '1PRI', 'name_translations' => ['es-ES' => 'Primero']]);

        return $s + [
            'levels' => $levels,
            'course' => $course,
            'groupA' => self::post($s, '/groups', ['course' => $course, 'code' => 'A', 'name' => 'Grupo A']),
            'groupB' => self::post($s, '/groups', ['course' => $course, 'code' => 'B', 'name' => 'Grupo B']),
            'groupPri' => self::post($s, '/groups', ['course' => $primary, 'code' => 'P', 'name' => 'Grupo P']),
        ];
    }

    /** @param  array<string, mixed>  $body */
    public static function send(array $s, string $method, string $path, array $body = [], ?User $user = null): TestResponse
    {
        return Tt::send($s['tenant'], $user ?? $s['admin'], $method, $path, $body);
    }

    /** @param  array<string, mixed>  $body */
    private static function post(array $s, string $path, array $body): string
    {
        return self::send($s, 'POST', $path, $body)->assertCreated()->json('public_id');
    }

    public static function mark(array $s, string $level = 'INF'): string
    {
        return self::post($s, '/infant-cycle-levels', ['academic_year' => $s['year']->public_id, 'education_level' => $s['levels'][$level], 'age_cutoff_date' => '2026-12-31']);
    }

    public static function band(array $s, string $group, string $band = '1-2'): string
    {
        return self::post($s, '/infant-groups', ['group' => $group, 'age_band' => $band]);
    }

    public static function rule(array $s, int $max, string $band = '1-2'): string
    {
        return self::post($s, '/infant-ratio-rules', ['academic_year' => $s['year']->public_id, 'age_band' => $band, 'max_students_per_group' => $max, 'legal_reference' => 'Norma ficticia 1/2026']);
    }

    public static function enroll(array $s, string $group, string $name, string $on = '2026-09-10'): string
    {
        $student = AlumTestHelpers::student($s['tenant'], $s['admin'], ['given_name' => 'Alumno', 'family_name_1' => $name, 'birth_date' => '2025-03-01']);

        return self::post($s, '/enrollments', ['student' => $student['public_id'], 'academic_year' => $s['year']->public_id, 'course' => $s['course'], 'group' => $group, 'enrolled_on' => $on]);
    }

    /** `POST /infant-ratio-exceptions` con una `Idempotency-Key` nueva (o la dada). */
    public static function grant(array $s, string $group, ?User $user = null, ?string $key = null, ?string $justification = 'Justificacion ficticia'): TestResponse
    {
        return AlumTestHelpers::call($s['tenant'], $user ?? $s['admin'], 'post', '/infant-ratio-exceptions', array_filter(
            ['group' => $group, 'justification' => $justification],
            static fn ($value): bool => $value !== null,
        ), ['Idempotency-Key' => $key ?? (string) Str::ulid()]);
    }
}
