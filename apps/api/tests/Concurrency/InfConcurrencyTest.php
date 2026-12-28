<?php

use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers;
use Tests\Support\AlumTestHelpers;
use Tests\Support\InfTestHelpers as Inf;

/**
 * Concurrencia REAL de REQ-INF (1.18-a1): `CA-INF-009`, dos altas simultáneas a la última plaza (`RN-INF-06`), y
 * `CA-INF-017`, marcar una etapa como primer ciclo mientras `acad` la borra (`OPEN-INF-28`, `INV-015`). Dos procesos PHP, cada uno con su conexión, y un bloqueo de tabla retenido por el test para
 * que la carrera sea determinista (mismo método que `CalifConcurrencyTest`).
 */
require_once __DIR__.'/../Support/InfReportApiFunctions.php';

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

function infPdo(): PDO
{
    $cfg = config('database.connections.pgsql_owner');

    return new PDO("pgsql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['database']}", $cfg['username'], $cfg['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

/** Grupo A con máximo 1, lleno, y una concesión vigente; dos alumnos sin matrícula. */
function infFullWithGrant(string $slug): array
{
    $s = Inf::world($slug);
    Inf::mark($s);
    Inf::band($s, $s['groupA']);
    Inf::rule($s, 1);
    Inf::enroll($s, $s['groupA'], 'Primero');
    $s['grant'] = Inf::grant($s, $s['groupA'])->assertCreated()->json('public_id');
    $s['students'] = array_map(
        fn (string $name): string => AlumTestHelpers::student($s['tenant'], $s['admin'], ['given_name' => 'Alumno', 'family_name_1' => $name, 'birth_date' => '2025-03-01'])['public_id'],
        ['Uno', 'Dos'],
    );
    $s['args'] = [$s['year']->public_id, $s['course'], $s['groupA']];

    return $s;
}

function infGrantState(array $s): string
{
    return Inf::send($s, 'GET', "/infant-ratio-exceptions/{$s['grant']}")->assertOk()->json('state');
}

/** @return array{process: resource, output: string} */
function infSpawn(array $s, string $operation, string ...$args): array
{
    $output = tempnam(sys_get_temp_dir(), 'inf-');
    $process = proc_open(
        [PHP_BINARY, '-d', 'memory_limit=512M', __DIR__.'/inf-worker.php', (string) $s['tenant']->id, $s['admin']->public_id, $operation, ...$args],
        [0 => ['pipe', 'r'], 1 => ['file', $output, 'w'], 2 => ['file', $output, 'a']],
        $pipes,
    );
    fclose($pipes[0]);

    return ['process' => $process, 'output' => $output];
}

/** @param  list<array{process: resource, output: string}>  $children */
function infWaitBlocked(int $count, array $children): void
{
    $statement = infPdo()->prepare("select count(*) from pg_locks where not granted and locktype in ('relation', 'transactionid', 'tuple', 'advisory')");
    $deadline = microtime(true) + 60;

    while (true) {
        $statement->execute();

        if ((int) $statement->fetchColumn() === $count) {
            return;
        }

        foreach ($children as $child) {
            if (! proc_get_status($child['process'])['running']) {
                throw new RuntimeException('Un proceso hijo terminó antes de bloquearse: '.file_get_contents($child['output']));
            }
        }

        if (microtime(true) > $deadline) {
            throw new RuntimeException("No hay {$count} sesiones bloqueadas tras 60 s.");
        }

        usleep(20_000);
    }
}

/**
 * @param  array{process: resource, output: string}  $child
 * @return array<string, mixed>
 */
function infCollect(array $child): array
{
    $deadline = microtime(true) + 60;

    while (proc_get_status($child['process'])['running']) {
        if (microtime(true) > $deadline) {
            proc_terminate($child['process'], 9);
            throw new RuntimeException('El proceso hijo no terminó en 60 s.');
        }

        usleep(20_000);
    }

    proc_close($child['process']);
    $raw = trim((string) file_get_contents($child['output']));
    @unlink($child['output']);
    $lines = explode("\n", $raw);
    $decoded = json_decode((string) end($lines), true);

    expect($decoded)->toBeArray("Salida inesperada del proceso hijo: {$raw}");

    return $decoded;
}

function infLive(array $s, string $table, string $publicId): bool
{
    return app(TenantContext::class)->runFor($s['tenant']->id, fn (): bool => DB::table($table)->where('public_id', $publicId)->whereNull('deleted_at')->exists());
}

test('CA-INF-017: si la marca llega primero, se crea y el borrado de la etapa recibe 409', function (): void {
    $s = Inf::world('inf-conc-mark');
    $level = $s['levels']['INF2'];
    $holder = infPdo();
    $holder->beginTransaction();
    // Deja leer pero no insertar: la marca se para ya con la etapa bloqueada `FOR SHARE`.
    $holder->exec('lock table infant_cycle_levels in share row exclusive mode');
    $children = [infSpawn($s, 'mark', $s['year']->public_id, $level)];

    try {
        infWaitBlocked(1, $children);
        $children[] = infSpawn($s, 'delete-level', $level);
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    expect(infCollect($children[0]))->toBe(['outcome' => 'ok'])
        ->and(infCollect($children[1]))->toBe(['outcome' => 'api_error', 'status' => 409, 'code' => 'acad.conflict.has_dependents'])
        ->and(infLive($s, 'education_levels', $level))->toBeTrue();
});

test('CA-INF-017: si el borrado gana, la marca recibe 422 y no queda marcada una etapa borrada', function (): void {
    $s = Inf::world('inf-conc-delete');
    $level = $s['levels']['INF2'];
    $holder = infPdo();
    $holder->beginTransaction();
    // El borrado se para en la consulta del veto, ya con la etapa bloqueada `FOR UPDATE`.
    $holder->exec('lock table infant_cycle_levels in access exclusive mode');
    $children = [infSpawn($s, 'delete-level', $level)];

    try {
        infWaitBlocked(1, $children);
        $children[] = infSpawn($s, 'mark', $s['year']->public_id, $level);
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    expect(infCollect($children[0]))->toBe(['outcome' => 'ok'])
        ->and(infCollect($children[1]))->toBe(['outcome' => 'api_error', 'status' => 422, 'code' => 'inf.validation.education_level_not_found'])
        ->and(infLive($s, 'education_levels', $level))->toBeFalse();
});

test('CA-INF-009: de dos altas simultáneas a la última plaza, una entra y la otra recibe 409', function (): void {
    $s = Inf::world('inf-conc-ratio');
    Inf::mark($s);
    Inf::band($s, $s['groupA']);
    Inf::rule($s, 1);
    $students = array_map(
        fn (string $name): string => AlumTestHelpers::student($s['tenant'], $s['admin'], ['given_name' => 'Alumno', 'family_name_1' => $name, 'birth_date' => '2025-03-01'])['public_id'],
        ['Uno', 'Dos'],
    );
    $args = [$s['year']->public_id, $s['course'], $s['groupA']];
    $holder = infPdo();
    $holder->beginTransaction();
    // Deja contar matrículas pero no insertarlas: la primera alta se para con la plaza ya contada.
    $holder->exec('lock table enrollments in share row exclusive mode');
    $children = [infSpawn($s, 'enroll', $students[0], ...$args)];

    try {
        infWaitBlocked(1, $children);
        $children[] = infSpawn($s, 'enroll', $students[1], ...$args);
        // La segunda espera el bloqueo por grupo; sin él contaría cero y se pararía en la inserción, y entrarían las dos.
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    expect(infCollect($children[0]))->toBe(['outcome' => 'ok'])
        ->and(infCollect($children[1]))->toBe(['outcome' => 'api_error', 'status' => 409, 'code' => 'inf.conflict.ratio_exceeded']);
});

test('CA-INF-102: de dos altas simultáneas con una única excepción, una la consume y la otra recibe 409', function (): void {
    $s = infFullWithGrant('inf-conc-grant');
    $holder = infPdo();
    $holder->beginTransaction();
    $holder->exec('lock table enrollments in share row exclusive mode');
    $children = [infSpawn($s, 'enroll', $s['students'][0], ...$s['args'])];

    try {
        infWaitBlocked(1, $children);
        $children[] = infSpawn($s, 'enroll', $s['students'][1], ...$s['args']);
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    expect(infCollect($children[0]))->toBe(['outcome' => 'ok'])
        ->and(infCollect($children[1]))->toBe(['outcome' => 'api_error', 'status' => 409, 'code' => 'inf.conflict.ratio_exceeded'])
        ->and(infGrantState($s))->toBe('consumida');
});

test('CA-INF-102: si el alta llega antes que la anulación de la excepción, la anulación recibe 409', function (): void {
    $s = infFullWithGrant('inf-conc-use');
    $holder = infPdo();
    $holder->beginTransaction();
    $holder->exec('lock table enrollments in share row exclusive mode');
    $children = [infSpawn($s, 'enroll', $s['students'][0], ...$s['args'])];

    try {
        infWaitBlocked(1, $children);
        $children[] = infSpawn($s, 'cancel-exception', $s['grant']);
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    expect(infCollect($children[0]))->toBe(['outcome' => 'ok'])
        ->and(infCollect($children[1]))->toBe(['outcome' => 'api_error', 'status' => 409, 'code' => 'inf.conflict.exception_not_open'])
        ->and(infGrantState($s))->toBe('consumida');
});

test('CA-INF-102: si la anulación llega antes, el alta recibe 409 y no hay consumo', function (): void {
    $s = infFullWithGrant('inf-conc-cancel');
    $holder = infPdo();
    $holder->beginTransaction();
    // Deja mirar si sigue vigente pero no anexar: la anulación se para con el bloqueo por grupo ya tomado.
    $holder->exec('lock table infant_ratio_exceptions in share row exclusive mode');
    $children = [infSpawn($s, 'cancel-exception', $s['grant'])];

    try {
        infWaitBlocked(1, $children);
        $children[] = infSpawn($s, 'enroll', $s['students'][0], ...$s['args']);
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    expect(infCollect($children[0]))->toBe(['outcome' => 'ok'])
        ->and(infCollect($children[1]))->toBe(['outcome' => 'api_error', 'status' => 409, 'code' => 'inf.conflict.ratio_exceeded'])
        ->and(infGrantState($s))->toBe('anulada');
});

/** Grupo con tramo y un alumno matriculado. */
function infLogRace(string $slug): array
{
    $s = Inf::world($slug);
    Inf::mark($s);
    Inf::band($s, $s['groupA']);
    $s['enrollment'] = Inf::enroll($s, $s['groupA'], 'Uno');

    return $s;
}

/** @return array{0: int, 1: int} partes y anotaciones vivos del centro */
function infLogCounts(array $s): array
{
    return app(TenantContext::class)->runFor($s['tenant']->id, fn (): array => [
        DB::table('infant_daily_logs')->whereNull('deleted_at')->count(),
        DB::table('infant_daily_log_entries')->whereNull('deleted_at')->count(),
    ]);
}

test('CA-INF-035: dos primeras anotaciones simultáneas del mismo alumno dejan un parte y dos anotaciones', function (): void {
    $s = infLogRace('inf-conc-log');
    $holder = infPdo();
    $holder->beginTransaction();
    // Las dos ven que no hay parte y se paran al insertarlo.
    $holder->exec('lock table infant_daily_logs in share row exclusive mode');
    $children = [infSpawn($s, 'entry', $s['enrollment'], '2026-10-05'), infSpawn($s, 'entry', $s['enrollment'], '2026-10-05')];

    try {
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    expect(infCollect($children[0]))->toBe(['outcome' => 'ok'])
        ->and(infCollect($children[1]))->toBe(['outcome' => 'ok'])
        ->and(infLogCounts($s))->toBe([1, 2]);
});

test('CA-INF-035: si la anotación llega antes que la anulación de la matrícula, la anulación recibe 409', function (): void {
    $s = infLogRace('inf-conc-log-first');
    $holder = infPdo();
    $holder->beginTransaction();
    $holder->exec('lock table infant_daily_logs in share row exclusive mode');
    $children = [infSpawn($s, 'entry', $s['enrollment'], '2026-10-05')];

    try {
        infWaitBlocked(1, $children);
        $children[] = infSpawn($s, 'annul', $s['enrollment']);
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    expect(infCollect($children[0]))->toBe(['outcome' => 'ok'])
        ->and(infCollect($children[1]))->toMatchArray(['outcome' => 'api_error', 'status' => 409])
        ->and(infLive($s, 'enrollments', $s['enrollment']))->toBeTrue()
        ->and(infLogCounts($s))->toBe([1, 1]);
});

test('CA-INF-035: si la anulación llega antes, la anotación recibe 404 y no queda ningún parte', function (): void {
    $s = infLogRace('inf-conc-annul-first');
    $holder = infPdo();
    $holder->beginTransaction();
    // La anulación se para al borrar, ya con la matrícula bloqueada `FOR UPDATE`.
    $holder->exec('lock table enrollments in share row exclusive mode');
    $children = [infSpawn($s, 'annul', $s['enrollment'])];

    try {
        infWaitBlocked(1, $children);
        $children[] = infSpawn($s, 'entry', $s['enrollment'], '2026-10-05');
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    expect(infCollect($children[0]))->toBe(['outcome' => 'ok'])
        ->and(infCollect($children[1]))->toMatchArray(['outcome' => 'api_error', 'status' => 404])
        ->and(infLogCounts($s))->toBe([0, 0]);
});

/** Anotaciones vivas que cuelgan de un parte borrado (#1124): nunca debe haber ninguna. */
function infOrphanEntries(array $s): int
{
    return app(TenantContext::class)->runFor($s['tenant']->id, fn (): int => DB::table('infant_daily_log_entries as e')
        ->join('infant_daily_logs as l', 'l.id', '=', 'e.daily_log_id')->whereNull('e.deleted_at')->whereNotNull('l.deleted_at')->count());
}

test('REQ-INF-003 RN-INF-27 RN-INF-29 (#1124): anotar o hacer el masivo mientras se borra el parte no deja anotaciones bajo un parte eliminado', function (string $operation): void {
    $s = infLogRace('inf-conc-del-'.$operation);
    $log = Inf::send($s, 'POST', '/infant-daily-log-entries', ['enrollment' => $s['enrollment'], 'date' => '2026-10-05', 'kind' => 'higiene', 'hygiene_kind' => 'panal'])
        ->assertCreated()->json('daily_log.public_id');
    $holder = infPdo();
    $holder->beginTransaction();
    // El borrado se para al borrar las anotaciones, ya con el parte `FOR UPDATE`.
    $holder->exec('lock table infant_daily_log_entries in share row exclusive mode');
    $children = [infSpawn($s, 'delete-log', $log)];

    try {
        infWaitBlocked(1, $children);
        $children[] = infSpawn($s, $operation, $operation === 'bulk' ? $s['groupA'] : $s['enrollment'], '2026-10-05');
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    expect(infCollect($children[0]))->toBe(['outcome' => 'ok'])
        ->and(infCollect($children[1]))->toBe(['outcome' => 'ok'])
        ->and(infOrphanEntries($s))->toBe(0)
        ->and(infLogCounts($s))->toBe([1, 1]);
})->with(['entry', 'bulk']);

/** @return array{0: int, 1: int} planes y días vivos del centro */
function infPlanCounts(array $s): array
{
    return app(TenantContext::class)->runFor($s['tenant']->id, fn (): array => [
        DB::table('infant_adaptation_plans')->whereNull('deleted_at')->count(),
        DB::table('infant_adaptation_plan_days')->whereNull('deleted_at')->count(),
    ]);
}

test('REQ-INF-004 CA-INF-067: de dos altas simultáneas de plan de la misma matrícula, una entra y la otra recibe 422', function (): void {
    $s = infLogRace('inf-conc-plan');
    $holder = infPdo();
    $holder->beginTransaction();
    // Las dos ven que no hay plan y se paran al insertarlo.
    $holder->exec('lock table infant_adaptation_plans in share row exclusive mode');
    $children = [infSpawn($s, 'plan', $s['enrollment'], '2026-10-05'), infSpawn($s, 'plan', $s['enrollment'], '2026-10-05')];

    try {
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    $results = [infCollect($children[0]), infCollect($children[1])];
    usort($results, static fn (array $a, array $b): int => strcmp($a['outcome'], $b['outcome']));

    expect($results)->toBe([['outcome' => 'api_error', 'status' => 422, 'code' => 'inf.validation.plan_exists'], ['outcome' => 'ok']])
        ->and(infPlanCounts($s))->toBe([1, 1]);
});

test('REQ-INF-004 CA-INF-067: alta de plan y anulación de la matrícula a la vez, solo una prospera', function (bool $planFirst): void {
    $s = infLogRace('inf-conc-plan-annul-'.($planFirst ? 'p' : 'a'));
    $holder = infPdo();
    $holder->beginTransaction();
    $holder->exec('lock table '.($planFirst ? 'infant_adaptation_plans' : 'enrollments').' in share row exclusive mode');
    $first = $planFirst ? ['plan', $s['enrollment'], '2026-10-05'] : ['annul', $s['enrollment']];
    $second = $planFirst ? ['annul', $s['enrollment']] : ['plan', $s['enrollment'], '2026-10-05'];
    $children = [infSpawn($s, ...$first)];

    try {
        infWaitBlocked(1, $children);
        $children[] = infSpawn($s, ...$second);
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    expect(infCollect($children[0]))->toBe(['outcome' => 'ok'])
        ->and(infCollect($children[1]))->toMatchArray(['outcome' => 'api_error', 'status' => $planFirst ? 409 : 404])
        ->and(infPlanCounts($s))->toBe($planFirst ? [1, 1] : [0, 0]);
})->with([true, false]);

test('REQ-INF-004 CA-INF-067: anotar un día mientras se quita, solo una operación prospera', function (bool $evolutionFirst): void {
    $s = infLogRace('inf-conc-day-'.($evolutionFirst ? 'e' : 'r'));
    $plan = Inf::send($s, 'POST', '/infant-adaptation-plans', ['enrollment' => $s['enrollment'], 'days' => [['date' => '2026-10-05', 'planned_entry' => '09:00', 'planned_exit' => '11:00']]])->assertCreated();
    [$id, $day] = [$plan->json('public_id'), $plan->json('days.0.public_id')];
    $holder = infPdo();
    $holder->beginTransaction();
    // La primera se para al escribir el día, ya con el plan `FOR UPDATE`.
    $holder->exec('lock table infant_adaptation_plan_days in share row exclusive mode');
    $operations = [['plan-evolution', $day], ['plan-days', $id, '2026-10-06']];
    [$first, $second] = $evolutionFirst ? $operations : array_reverse($operations);
    $children = [infSpawn($s, ...$first)];

    try {
        infWaitBlocked(1, $children);
        $children[] = infSpawn($s, ...$second);
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    expect(infCollect($children[0]))->toBe(['outcome' => 'ok'])
        ->and(infCollect($children[1]))->toMatchArray(['outcome' => 'api_error', 'status' => $evolutionFirst ? 409 : 404])
        ->and(infPlanCounts($s))->toBe([1, 1]);
})->with([true, false]);

function infReportCount(array $s): int
{
    return app(TenantContext::class)->runFor($s['tenant']->id, fn (): int => DB::table('infant_development_reports')->whereNull('deleted_at')->count());
}

/** Informe de `a` con las tres observaciones y una valoración, escrito por el administrador. */
function infReportReady(array $s): string
{
    $report = infDevCreate($s, $s['a'])->assertCreated()->json('public_id');
    infDevPatch($s, $report, [
        'ratings' => [['indicator' => $s['indicator'], 'scale_value' => $s['values'][0]]],
        'area_notes' => array_map(static fn (string $area): array => ['area' => $area, 'observation' => 'Observación ficticia'], ['armonia', 'entorno', 'comunicacion']),
    ])->assertOk();

    return $report;
}

test('REQ-INF-002 CA-INF-056: de dos altas simultáneas del mismo informe, una entra y la otra recibe 422', function (): void {
    $s = infDevWorld('inf-conc-report');
    $holder = infPdo();
    $holder->beginTransaction();
    $holder->exec('lock table infant_development_reports in share row exclusive mode');
    $children = [infSpawn($s, 'report', $s['a'], $s['period']), infSpawn($s, 'report', $s['a'], $s['period'])];

    try {
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    $results = [infCollect($children[0]), infCollect($children[1])];
    usort($results, static fn (array $a, array $b): int => strcmp($a['outcome'], $b['outcome']));

    expect($results)->toBe([['outcome' => 'api_error', 'status' => 422, 'code' => 'inf.validation.report_exists'], ['outcome' => 'ok']])
        ->and(infReportCount($s))->toBe(1);
});

test('REQ-INF-002 CA-INF-056: de dos publicaciones simultáneas, una sola prospera', function (): void {
    $s = infDevWorld('inf-conc-publish');
    $report = infReportReady($s);
    Inf::send($s, 'POST', "/infant-development-reports/{$report}/submission", [], $s['teacherA'])->assertOk();
    $director = AcadApiHelpers::userWithScopes($s['tenant'], $s['admin'], 'validador', ['informe_desarrollo.leer' => 'todos', 'informe_desarrollo.aprobar' => 'todos']);
    Inf::send($s, 'POST', "/infant-development-reports/{$report}/validation", [], $director)->assertOk();
    $holder = infPdo();
    $holder->beginTransaction();
    $holder->exec('lock table infant_development_reports in share row exclusive mode');
    $children = [infSpawn($s, 'publish-report', $report), infSpawn($s, 'publish-report', $report)];

    try {
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    $results = [infCollect($children[0]), infCollect($children[1])];
    usort($results, static fn (array $a, array $b): int => strcmp($a['outcome'], $b['outcome']));

    expect($results)->toBe([['outcome' => 'api_error', 'status' => 409, 'code' => 'inf.conflict.report_invalid_transition'], ['outcome' => 'ok']]);
});

test('REQ-INF-002 CA-INF-056: alta de informe y anulación de la matrícula a la vez, solo una prospera', function (bool $reportFirst): void {
    $s = infDevWorld('inf-conc-report-annul-'.($reportFirst ? 'r' : 'a'));
    $holder = infPdo();
    $holder->beginTransaction();
    $holder->exec('lock table '.($reportFirst ? 'infant_development_reports' : 'enrollments').' in share row exclusive mode');
    $report = ['report', $s['a'], $s['period']];
    $annul = ['annul', $s['a']];
    $children = [infSpawn($s, ...($reportFirst ? $report : $annul))];

    try {
        infWaitBlocked(1, $children);
        $children[] = infSpawn($s, ...($reportFirst ? $annul : $report));
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    expect(infCollect($children[0]))->toBe(['outcome' => 'ok'])
        ->and(infCollect($children[1]))->toMatchArray(['outcome' => 'api_error', 'status' => $reportFirst ? 409 : 404])
        ->and(infReportCount($s))->toBe($reportFirst ? 1 : 0);
})->with([true, false]);

test('REQ-INF-002 CA-INF-057: el envío bloquea los indicadores valorados y el cambio de texto simultáneo recibe 409', function (): void {
    $s = infDevWorld('inf-conc-submit');
    $report = infReportReady($s);
    $holder = infPdo();
    $holder->beginTransaction();
    // El envío se para al escribir el informe, ya con los indicadores `FOR SHARE`.
    $holder->exec('lock table infant_development_reports in share row exclusive mode');
    $children = [infSpawn($s, 'submit-report', $report)];

    try {
        infWaitBlocked(1, $children);
        $children[] = infSpawn($s, 'indicator-text', $s['indicator']);
        infWaitBlocked(2, $children);
    } finally {
        $holder->rollBack();
    }

    expect(infCollect($children[0]))->toBe(['outcome' => 'ok'])
        ->and(infCollect($children[1]))->toBe(['outcome' => 'api_error', 'status' => 409, 'code' => 'inf.conflict.indicator_in_use']);
});
