<?php

use Illuminate\Support\Facades\DB;
use Tests\Support\AsistenciaTestHelpers as Att;

/**
 * Concurrencia REAL de REQ-ACAD-003 (1.13-a2 T2): `CA-ACAD-170` (`RN-ACAD-174`, `RN-ACAD-181`). Dos procesos PHP distintos,
 * cada uno con su propia conexión y transacción, confirmados de verdad (`ConcurrentTestCase`). El test retiene el bloqueo
 * consultivo de (centro, grupo, fecha) que toma `AttendanceRollService`: ambos hijos llegan a él y esperan, de modo que la
 * carrera es determinista; al soltarlo entran de uno en uno.
 */
afterEach(function (): void {
    $owner = DB::connection('pgsql_owner');

    foreach (DB::connection('pgsql_platform')->table('tenants')->pluck('id') as $tenantId) {
        $owner->statement("select set_config('app.tenant_id', ?, false)", [(string) $tenantId]);
        // El propietario está exento del bloqueo de cursos cerrados (ADR-057 §5.2).
        foreach (['attendance_marks', 'attendance_rolls', 'enrollments', 'students', 'timetable_sessions', 'teaching_assignments', 'group_tutors', 'time_slots', 'timetable_frames', 'timetables', 'group_subjects', 'subgroups', 'groups', 'subjects', 'courses', 'education_levels'] as $table) {
            $owner->table($table)->delete();
        }
    }

    $owner->statement("select set_config('app.tenant_id', '', false)");
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

function asisPdo(): PDO
{
    $cfg = config('database.connections.pgsql_owner');

    return new PDO(
        "pgsql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['database']}",
        $cfg['username'],
        $cfg['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION],
    );
}

/** @return array{process: resource, output: string} */
function asisSpawn(int $tenantId, string $operation, string ...$args): array
{
    $output = tempnam(sys_get_temp_dir(), 'asistencia-');
    $process = proc_open(
        [PHP_BINARY, '-d', 'memory_limit=512M', __DIR__.'/asistencia-worker.php', (string) $tenantId, $operation, ...$args],
        [0 => ['pipe', 'r'], 1 => ['file', $output, 'w'], 2 => ['file', $output, 'a']],
        $pipes,
    );
    fclose($pipes[0]);

    return ['process' => $process, 'output' => $output];
}

/**
 * Espera (acotada a 60 s) a que haya exactamente `$count` peticiones de bloqueo sin conceder del tipo `$waitEvent`
 * (`advisory`, `relation`, `transactionid`, `tuple`), o de cualquiera de ellos si es `null`.
 *
 * @param  list<array{process: resource, output: string}>  $children
 */
function asisWaitBlocked(?string $waitEvent, int $count, array $children): void
{
    $pdo = asisPdo();
    $deadline = microtime(true) + 60;
    $statement = $pdo->prepare("select count(*) from pg_locks where not granted and locktype in ('relation', 'transactionid', 'tuple', 'advisory') and (?::text is null or locktype = ?)");

    while (true) {
        $statement->execute([$waitEvent, $waitEvent]);

        if ((int) $statement->fetchColumn() === $count) {
            return;
        }

        foreach ($children as $i => $child) {
            if (! proc_get_status($child['process'])['running']) {
                throw new RuntimeException("El proceso hijo {$i} terminó antes de bloquearse: ".file_get_contents($child['output']));
            }
        }

        if (microtime(true) > $deadline) {
            throw new RuntimeException("No hay {$count} sesiones bloqueadas en «{$waitEvent}» tras 60 s.");
        }

        usleep(20_000);
    }
}

/**
 * @param  array{process: resource, output: string}  $child
 * @return array<string, mixed>
 */
function asisCollect(array $child): array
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

/** Clave del bloqueo de `AttendanceRollService::lockGroupDate()`. */
function asisLockKey(array $s, string $date): string
{
    return "asistencia:{$s['tenant']->id}:{$s['ids']['groupA']}:{$date}";
}

/**
 * Retiene el bloqueo de (grupo, fecha), lanza dos altas y las suelta cuando ambas esperan.
 *
 * @return array{0: array<string, mixed>, 1: array<string, mixed>}
 */
function asisRace(array $s, string $date, array $first, array $second): array
{
    $gate = asisPdo();
    $gate->prepare('select pg_advisory_lock(hashtextextended(?, 0))')->execute([asisLockKey($s, $date)]);

    $groupA = Att::publicOf($s, 'groups', $s['ids']['groupA']);
    $a = asisSpawn($s['tenant']->id, 'create-roll', $groupA, $date, $first[0] === null ? '-' : Att::publicOf($s, 'timetable_sessions', $s['ids'][$first[0]]), $first[1]);
    $b = asisSpawn($s['tenant']->id, 'create-roll', $groupA, $date, $second[0] === null ? '-' : Att::publicOf($s, 'timetable_sessions', $s['ids'][$second[0]]), $second[1]);

    try {
        asisWaitBlocked('advisory', 2, [$a, $b]);
    } finally {
        $gate->prepare('select pg_advisory_unlock_all()')->execute();
    }

    return [asisCollect($a), asisCollect($b)];
}

test('CA-ACAD-170 RN-ACAD-174 RN-ACAD-169: dos altas simultáneas de la misma clave natural: exactamente una ok y un 409 roll_exists, nunca dos pases ni un 500', function (): void {
    $s = Att::world('asis-170a');
    $date = '2026-11-02';

    $results = asisRace($s, $date, ['sessionP', 'admin@example.com'], ['sessionP', 'admin@example.com']);
    $ok = array_values(array_filter($results, fn (array $r): bool => $r['outcome'] === 'ok'));
    $conflicts = array_values(array_filter($results, fn (array $r): bool => $r['outcome'] === 'api_error'));

    expect($ok)->toHaveCount(1)
        ->and($conflicts)->toHaveCount(1)
        ->and($conflicts[0]['status'])->toBe(409)
        ->and($conflicts[0]['code'])->toBe('asistencia.conflict.roll_exists')
        ->and(Att::inTenant($s, fn () => DB::table('attendance_rolls')->whereNull('deleted_at')->count()))->toBe(1);
});

test('CA-ACAD-170 RN-ACAD-163 RN-ACAD-174: un pase diario y uno de sesión simultáneos del mismo grupo y fecha: exactamente una ok y un 422 roll_kind_conflict', function (): void {
    $s = Att::world('asis-170b');
    $date = '2026-11-02';

    $results = asisRace($s, $date, ['sessionP', 'admin@example.com'], [null, 'admin@example.com']);
    $ok = array_values(array_filter($results, fn (array $r): bool => $r['outcome'] === 'ok'));
    $conflicts = array_values(array_filter($results, fn (array $r): bool => $r['outcome'] === 'api_error'));

    expect($ok)->toHaveCount(1)
        ->and($conflicts)->toHaveCount(1)
        ->and($conflicts[0]['status'])->toBe(422)
        ->and($conflicts[0]['code'])->toBe('asistencia.validation.roll_kind_conflict')
        ->and(Att::inTenant($s, fn () => DB::table('attendance_rolls')->whereNull('deleted_at')->count()))->toBe(1);
});

test('CA-ACAD-170 RN-ACAD-176: un borrado de grupo que ya tiene el bloqueo y un alta simultánea: el grupo se borra, el alta es 404 y no queda ningún pase', function (): void {
    $s = Att::world('asis-176a');
    $group = Att::publicOf($s, 'groups', $s['ids']['groupB']);
    $date = '2026-11-02';
    // El deleter (esta conexión) retiene `FOR UPDATE` del grupo; el alta debe esperar su turno y revalidar.
    $pdo = asisPdo();
    $pdo->prepare("select set_config('app.tenant_id', ?, false)")->execute([(string) $s['tenant']->id]);
    $pdo->exec('begin');
    $pdo->prepare('select id from groups where id = ? for update')->execute([$s['ids']['groupB']]);

    $create = asisSpawn($s['tenant']->id, 'create-roll', $group, $date, '-', 'admin@example.com');

    try {
        asisWaitBlocked(null, 1, [$create]);
        $pdo->prepare('update groups set deleted_at = now() where id = ?')->execute([$s['ids']['groupB']]);
    } finally {
        $pdo->exec('commit');
    }

    $result = asisCollect($create);

    expect($result['outcome'])->toBe('api_error')
        ->and($result['status'])->toBe(404)
        ->and(Att::inTenant($s, fn () => DB::table('attendance_rolls')->count()))->toBe(0);
});

test('CA-ACAD-170 RN-ACAD-176: un alta que ya tiene el bloqueo del grupo y un borrado simultáneo: el alta entra y el borrado ve el pase y responde 409 sin borrar el grupo', function (): void {
    $s = Att::world('asis-176b');
    $groupA = Att::publicOf($s, 'groups', $s['ids']['groupA']);
    $date = '2026-11-02';

    // El alta toma `FOR SHARE` del grupo y espera en el bloqueo de (grupo, fecha); el borrado pide `FOR UPDATE` del grupo y queda detrás.
    $gate = asisPdo();
    $gate->prepare('select pg_advisory_lock(hashtextextended(?, 0))')->execute([asisLockKey($s, $date)]);

    $create = asisSpawn($s['tenant']->id, 'create-roll', $groupA, $date, '-', 'admin@example.com');
    asisWaitBlocked('advisory', 1, [$create]);
    $delete = asisSpawn($s['tenant']->id, 'delete-group', $groupA, 'admin@example.com');

    try {
        asisWaitBlocked(null, 2, [$create, $delete]);
    } finally {
        $gate->prepare('select pg_advisory_unlock_all()')->execute();
    }

    $created = asisCollect($create);
    $deleted = asisCollect($delete);

    expect($created['outcome'])->toBe('ok')
        ->and($deleted['outcome'])->toBe('api_error')
        ->and($deleted['status'])->toBe(409)
        // El borrado, que esperó al alta, ve el pase ya confirmado entre sus dependientes.
        ->and($deleted['errors'])->toContain('attendance_rolls')
        ->and(Att::inTenant($s, fn () => DB::table('groups')->where('id', $s['ids']['groupA'])->whereNull('deleted_at')->count()))->toBe(1)
        ->and(Att::inTenant($s, fn () => DB::table('attendance_rolls')->whereNull('deleted_at')->count()))->toBe(1);
});
