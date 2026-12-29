<?php

use App\Modules\Alum\Domain\EnrollmentRoster;
use App\Modules\Calif\Domain\Models\ReportCard;
use App\Modules\Calif\Domain\Models\ReportCardRun;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadScaleHelpers as Scales;
use Tests\Support\CalifTestHelpers as Calif;

/**
 * Concurrencia REAL de REQ-CALIF (1.16-a): `CA-CALIF-003` (`RN-CALIF-11`) y la carrera entre el alta de un período de
 * evaluación y el borrado de su período lectivo (`RN-CALIF-14`, `INV-015`). Dos procesos PHP, cada uno con su conexión, y
 * un bloqueo de tabla retenido por el test para que la carrera sea determinista (mismo método que `AcadConcurrencyTest`).
 */
afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

function califPdo(): PDO
{
    $cfg = config('database.connections.pgsql_owner');

    return new PDO("pgsql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['database']}", $cfg['username'], $cfg['password'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
}

/** @return array{process: resource, output: string} */
function califSpawn(array $s, string $operation, string ...$args): array
{
    $output = tempnam(sys_get_temp_dir(), 'calif-');
    $process = proc_open(
        [PHP_BINARY, '-d', 'memory_limit=512M', __DIR__.'/calif-worker.php', (string) $s['tenant']->id, $s['admin']->public_id, $operation, ...$args],
        [0 => ['pipe', 'r'], 1 => ['file', $output, 'w'], 2 => ['file', $output, 'a']],
        $pipes,
    );
    fclose($pipes[0]);

    return ['process' => $process, 'output' => $output];
}

/** @param  list<array{process: resource, output: string}>  $children */
function califWaitBlocked(int $count, array $children): void
{
    $statement = califPdo()->prepare("select count(*) from pg_locks where not granted and locktype in ('relation', 'transactionid', 'tuple', 'advisory')");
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
function califCollect(array $child): array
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

function califLivePeriods(array $s): int
{
    return app(TenantContext::class)->runFor($s['tenant']->id, fn (): int => DB::table('evaluation_periods')->whereNull('deleted_at')->count());
}

test('CA-CALIF-003 RN-CALIF-11: dos altas simultáneas sobre el mismo período lectivo dejan una y la otra es 422 evaluation_period_exists, nunca 500', function (): void {
    $s = Calif::config('calif-conc-unique');
    $holder = califPdo();
    $holder->beginTransaction();
    $holder->exec('lock table evaluation_periods in share row exclusive mode');

    $a = califSpawn($s, 'create-period', $s['api']['level'], $s['t1']);
    $b = califSpawn($s, 'create-period', $s['api']['level'], $s['t1']);

    try {
        califWaitBlocked(2, [$a, $b]);
    } finally {
        $holder->rollBack();
    }

    $results = [califCollect($a), califCollect($b)];
    usort($results, fn (array $x, array $y): int => $x['outcome'] <=> $y['outcome']);

    expect($results)->toBe([
        ['outcome' => 'api_error', 'status' => 422, 'code' => 'calif.validation.evaluation_period_exists'],
        ['outcome' => 'ok'],
    ])->and(califLivePeriods($s))->toBe(1);
});

test('RN-CALIF-14: borrar el período lectivo mientras se crea su período de evaluación espera y queda vetado, sin interbloqueo', function (): void {
    $s = Calif::config('calif-conc-veto');
    $holder = califPdo();
    $holder->beginTransaction();
    $holder->exec('lock table evaluation_periods in share row exclusive mode');

    $create = califSpawn($s, 'create-period', $s['api']['level'], $s['t1']);

    try {
        califWaitBlocked(1, [$create]);
        $delete = califSpawn($s, 'delete-academic-period', $s['t1']);
        califWaitBlocked(2, [$create, $delete]);
    } finally {
        $holder->rollBack();
    }

    expect(califCollect($create))->toBe(['outcome' => 'ok'])
        ->and(califCollect($delete))->toMatchArray(['outcome' => 'api_error', 'status' => 409])
        ->and(califLivePeriods($s))->toBe(1);
});

test('CA-CALIF-028 RN-CALIF-33: dos PUT simultáneos de la misma clase responden ambos sin error, con una fila viva por matrícula y el valor del último', function (): void {
    $s = Calif::world('calif-conc-put');
    $entries = Calif::as($s, fn (): array => app(EnrollmentRoster::class)->entriesByIds($s['enrollments']));
    [$e0, $e1] = array_map(static fn (int $id): string => $entries[$id]->publicId, array_slice($s['enrollments'], 0, 2));
    $args = [$s['evaluations']['A']->public_id, $s['api']['subject']];

    $holder = califPdo();
    $holder->beginTransaction();
    $holder->exec('lock table grades in share row exclusive mode');

    $first = califSpawn($s, 'put-grades', ...[...$args, '6', $e0, $e1]);

    try {
        califWaitBlocked(1, [$first]);
        $second = califSpawn(['admin' => $s['users']['p']] + $s, 'put-grades', ...[...$args, '9', $e0, $e1]);
        califWaitBlocked(2, [$first, $second]);
    } finally {
        $holder->rollBack();
    }

    expect(califCollect($first))->toBe(['outcome' => 'ok'])
        ->and(califCollect($second))->toBe(['outcome' => 'ok']);

    app(TenantContext::class)->runFor($s['tenant']->id, function (): void {
        expect(DB::table('grades')->whereNull('deleted_at')->orderBy('enrollment_id')->pluck('numeric_value')->all())->toBe(['9.00', '9.00'])
            ->and(DB::table('audit_logs')->where('auditable_type', 'grade')->where('event', 'created')->count())->toBe(2)
            ->and(DB::table('audit_logs')->where('auditable_type', 'grade')->where('event', 'updated')->count())->toBe(2);
    });
});

/**
 * `CA-CALIF-036` (`RN-CALIF-23`, funcional.md §14.2 P4). Se retiene una tabla para parar al primero **con sus bloqueos
 * puestos**, se lanza el segundo y se comprueba que espera. Devuelve los resultados en orden de lanzamiento.
 *
 * @param  list<string>  $first  operación y argumentos
 * @param  list<string>  $second
 * @return list<array<string, mixed>>
 */
function califRace(array $s, string $heldTable, array $first, array $second): array
{
    $holder = califPdo();
    $holder->beginTransaction();
    $holder->exec("lock table {$heldTable} in share row exclusive mode");

    $a = califSpawn($s, ...$first);

    try {
        califWaitBlocked(1, [$a]);
        $b = califSpawn($s, ...$second);
        califWaitBlocked(2, [$a, $b]);
    } finally {
        $holder->rollBack();
    }

    return [califCollect($a), califCollect($b)];
}

/** @return array{s: array<string, mixed>, put: list<string>, close: list<string>, table: string} */
function califClosureRace(string $slug, bool $components): array
{
    $s = Calif::world($slug);
    $entries = Calif::as($s, fn (): array => app(EnrollmentRoster::class)->entriesByIds($s['enrollments']));
    $enrollment = $entries[$s['enrollments'][0]]->publicId;
    $evaluation = $s['evaluations']['A']->public_id;
    $put = $components
        ? ['put-component-grades', $evaluation, $s['api']['subject'], Calif::component($s, 'A', 'mat')->public_id, '8', $enrollment]
        : ['put-grades', $evaluation, $s['api']['subject'], '8', $enrollment];

    return ['s' => $s, 'put' => $put, 'close' => ['close', $evaluation], 'table' => $components ? 'component_grades' : 'grades'];
}

dataset('califWrites', ['calificaciones' => [false, 'grades'], 'notas de elemento' => [true, 'component_grades']]);

test('CA-CALIF-036 RN-CALIF-23: el PUT en curso confirma antes del cierre, que lo espera y lo cuenta', function (bool $components, string $table): void {
    ['s' => $s, 'put' => $put, 'close' => $close] = califClosureRace('calif-conc-close-a'.(int) $components, $components);

    $results = califRace($s, $table, $put, $close);

    expect($results)->toBe([['outcome' => 'ok'], ['outcome' => 'ok']]);
    app(TenantContext::class)->runFor($s['tenant']->id, function () use ($table, $components): void {
        $closed = DB::table('group_evaluations')->whereNotNull('closed_at')->sole();
        expect(DB::table($table)->whereNull('deleted_at')->count())->toBe(1)
            ->and((int) DB::table('group_evaluation_transitions')->value('missing_grades'))->toBe($components ? 4 : 3)
            ->and(DB::table($table)->where('created_at', '>', $closed->closed_at)->count())->toBe(0);
    });
})->with('califWrites');

test('CA-CALIF-036 RN-CALIF-22: el PUT que llega mientras se cierra espera y recibe 409 evaluation_closed, sin escribir', function (bool $components, string $table): void {
    ['s' => $s, 'put' => $put, 'close' => $close] = califClosureRace('calif-conc-close-b'.(int) $components, $components);

    $results = califRace($s, 'group_evaluation_transitions', $close, $put);

    expect($results)->toBe([['outcome' => 'ok'], ['outcome' => 'api_error', 'status' => 409, 'code' => 'calif.conflict.evaluation_closed']]);
    app(TenantContext::class)->runFor($s['tenant']->id, function () use ($table): void {
        expect(DB::table($table)->count())->toBe(0);
    });
})->with('califWrites');

test('RN-CALIF-29 RN-CALIF-30 (#975, #976): anular la matrícula o retirar la asignatura mientras se guardan notas espera y queda vetado', function (string $operation): void {
    $s = Calif::world('calif-conc-veto');
    $enrollment = Calif::as($s, fn (): string => app(EnrollmentRoster::class)->entriesByIds($s['enrollments'])[$s['enrollments'][0]]->publicId);
    $group = Calif::as($s, fn (): string => DB::table('groups')->where('id', $s['evaluations']['A']->group_id)->value('public_id'));

    // Con la tabla retenida, el PUT se queda a punto de insertar y con sus bloqueos ya tomados.
    $holder = califPdo();
    $holder->beginTransaction();
    $holder->exec('lock table grades in share row exclusive mode');

    $put = califSpawn($s, 'put-grades', $s['evaluations']['A']->public_id, $s['api']['subject'], '6', $enrollment);

    try {
        califWaitBlocked(1, [$put]);
        $other = califSpawn($s, $operation, $operation === 'annul-enrollment' ? $enrollment : $group);
        califWaitBlocked(2, [$put, $other]);
    } finally {
        $holder->rollBack();
    }

    expect(califCollect($put))->toBe(['outcome' => 'ok'])
        ->and(califCollect($other))->toMatchArray(['outcome' => 'api_error', 'status' => 409]);
})->with(['annul-enrollment', 'remove-subjects']);

test('RN-CALIF-29 RN-CALIF-30 (#975, #976): lo mismo mientras se guardan notas de elemento', function (string $operation): void {
    $s = Calif::world('calif-conc-veto-comp');
    $enrollment = Calif::as($s, fn (): string => app(EnrollmentRoster::class)->entriesByIds($s['enrollments'])[$s['enrollments'][0]]->publicId);
    $group = Calif::as($s, fn (): string => DB::table('groups')->where('id', $s['evaluations']['A']->group_id)->value('public_id'));
    $put = ['put-component-grades', $s['evaluations']['A']->public_id, $s['api']['subject'], Calif::component($s, 'A', 'mat')->public_id, '6', $enrollment];

    $results = califRace($s, 'component_grades', $put, [$operation, $operation === 'annul-enrollment' ? $enrollment : $group]);

    expect($results[0])->toBe(['outcome' => 'ok'])
        ->and($results[1])->toMatchArray(['outcome' => 'api_error', 'status' => 409]);
})->with(['annul-enrollment', 'remove-subjects']);

test('CA-CALIF-100 RN-CALIF-70: dos altas simultáneas de catálogo en la misma etapa dejan uno y la otra es 422 catalog_exists, nunca 500', function (): void {
    $s = Calif::config('calif-conc-catalog');
    $holder = califPdo();
    $holder->beginTransaction();
    $holder->exec('lock table competency_catalogs in share row exclusive mode');

    $a = califSpawn($s, 'create-catalog', $s['api']['level']);
    $b = califSpawn($s, 'create-catalog', $s['api']['level']);

    try {
        califWaitBlocked(2, [$a, $b]);
    } finally {
        $holder->rollBack();
    }

    $results = [califCollect($a), califCollect($b)];
    usort($results, fn (array $x, array $y): int => $x['outcome'] <=> $y['outcome']);

    expect($results)->toBe([
        ['outcome' => 'api_error', 'status' => 422, 'code' => 'calif.validation.catalog_exists'],
        ['outcome' => 'ok'],
    ])->and(app(TenantContext::class)->runFor($s['tenant']->id, fn (): int => DB::table('competency_catalogs')->whereNull('deleted_at')->count()))->toBe(1);
});

test('CA-CALIF-123 RN-CALIF-93: dos PUT simultáneos de la misma celda dejan una valoración; un cierre simultáneo espera al PUT', function (): void {
    $s = Calif::world('calif-conc-results');
    $scale = Calif::send($s, 'POST', '/grading-scales', Scales::qualitative($s['year']->public_id))->assertCreated();
    $catalog = Calif::send($s, 'POST', '/competency-catalogs', ['education_level' => $s['api']['level'], 'grading_scale' => $scale->json('public_id')])->assertCreated()->json('public_id');
    $competency = Calif::send($s, 'POST', "/competency-catalogs/{$catalog}/competencies", ['code' => 'UNO', 'name_translations' => ['es-ES' => 'Uno']])->assertCreated()->json('public_id');
    $enrollment = Calif::as($s, fn (): string => app(EnrollmentRoster::class)->entriesByIds($s['enrollments'])[$s['enrollments'][0]]->publicId);
    $evaluation = $s['evaluations']['A']->public_id;
    $value = fn (int $i): string => $scale->json('values')[$i]['public_id'];
    $live = fn (): int => app(TenantContext::class)->runFor($s['tenant']->id, fn (): int => DB::table('competency_results')->whereNull('deleted_at')->count());
    $hold = function (): PDO {
        $holder = califPdo();
        $holder->beginTransaction();
        $holder->exec('lock table competency_results in share row exclusive mode');

        return $holder;
    };

    $holder = $hold();
    $a = califSpawn($s, 'put-competencies', $evaluation, $enrollment, $competency, $value(0));
    $b = califSpawn($s, 'put-competencies', $evaluation, $enrollment, $competency, $value(1));

    try {
        califWaitBlocked(2, [$a, $b]);
    } finally {
        $holder->rollBack();
    }

    expect(califCollect($a))->toBe(['outcome' => 'ok'])
        ->and(califCollect($b))->toBe(['outcome' => 'ok'])
        ->and($live())->toBe(1);

    $holder = $hold();
    $put = califSpawn($s, 'put-competencies', $evaluation, $enrollment, $competency, $value(2));

    try {
        califWaitBlocked(1, [$put]);
        $close = califSpawn($s, 'close', $evaluation);
        califWaitBlocked(2, [$put, $close]);
    } finally {
        $holder->rollBack();
    }

    expect(califCollect($put))->toBe(['outcome' => 'ok'])
        ->and(califCollect($close))->toBe(['outcome' => 'ok']);
});

/**
 * `CA-CALIF-188` (`boletines-1.17-b.md §5`): validar y reemitir a la vez. Gana quien sea el primero; el boletín nuevo
 * queda sin validar y nunca se registra una validación sobre uno ya sustituido.
 */
test('CA-CALIF-188 RN-CALIF-58 RN-CALIF-59: validar mientras se reemite no deja validado el boletín nuevo ni valida uno ya sustituido', function (string $first): void {
    $s = Calif::world("calif-conc-val-{$first}");
    [$oldId, $newId, $publicId] = Calif::as($s, function () use ($s): array {
        DB::table('group_evaluations')->where('id', $s['evaluations']['A']->id)->update(['status' => 'cerrada', 'closed_at' => now()->subMinute(), 'closed_by' => $s['admin']->id]);
        $card = static function (array $values) use ($s): ReportCard {
            $run = ReportCardRun::create(['academic_year_id' => $s['year']->id, 'group_evaluation_id' => $s['evaluations']['A']->id, 'status' => $values['status'] === 'pendiente' ? 'pendiente' : 'completada', 'requested_by' => $s['admin']->id]);

            return ReportCard::create($values + ['academic_year_id' => $s['year']->id, 'report_card_run_id' => $run->id, 'group_evaluation_id' => $s['evaluations']['A']->id,
                'enrollment_id' => $s['enrollments'][0], 'locale' => 'es-ES', 'validation_required' => true]);
        };
        $old = $card(['status' => 'generado', 'object_key' => 'calif-report-cards/anterior.pdf', 'sha256' => hash('sha256', 'anterior'), 'size_bytes' => 1, 'page_count' => 1, 'generated_at' => now()]);

        return [(int) $old->id, (int) $card(['status' => 'pendiente'])->id, (string) $old->public_id];
    });
    $validate = ['validate-card', $publicId];
    $generate = ['generate-card', (string) $newId];

    [$a, $b] = $first === 'validate'
        ? califRace($s, 'report_card_validations', $validate, $generate)
        : califRace($s, 'report_cards', $generate, $validate);

    expect($a)->toBe(['outcome' => 'ok'])
        ->and($b)->toBe($first === 'validate' ? ['outcome' => 'ok'] : ['outcome' => 'api_error', 'status' => 409, 'code' => 'calif.conflict.report_card_not_validatable']);

    Calif::as($s, function () use ($oldId, $newId, $first): void {
        expect(DB::table('report_cards')->where('id', $oldId)->value('status'))->toBe('sustituido')
            ->and(DB::table('report_cards')->where('id', $newId)->value('status'))->toBe('generado')
            ->and(DB::table('report_card_validations')->pluck('report_card_id')->map(fn ($id): int => (int) $id)->all())->toBe($first === 'validate' ? [$oldId] : []);
    });
})->with(['validate', 'generate']);
