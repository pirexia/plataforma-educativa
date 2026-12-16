<?php

/**
 * Proceso hijo de `tests/Concurrency/AsistenciaConcurrencyTest.php` (REQ-ACAD-003, 1.13-a2 T2; CA-ACAD-170). No es un test:
 * arranca la aplicación en su propio proceso (y, por tanto, en su propia conexión a PostgreSQL) y ejecuta UNA operación
 * llamando al mismo servicio que la API. Imprime una línea JSON con el resultado.
 *
 * Uso: php asistencia-worker.php <tenantId> create-roll <groupPublicId> <date> <sessionPublicId|-> <actorEmail> [<enrollmentPublicId>]
 *   Alta de un pase (`AttendanceRollService::create`) con la decisión de `asistencia.crear` del actor; sin marcas, o con una
 *   `falta` de la matrícula indicada (1.13-b T2: el umbral de alertas se evalúa en la misma transacción).
 *
 *       php asistencia-worker.php <tenantId> put-setting <valor|null>
 *   Fija el umbral de alertas (`AttendanceSettingsService::put`, el mismo que el endpoint 12).
 *
 *       php asistencia-worker.php <tenantId> delete-group <groupPublicId> <actorEmail>
 *   Borrado estructural del grupo (`Acad\Application\GroupService::delete`, el mismo que el endpoint).
 */

use App\Models\User;
use App\Modules\Acad\Application\GroupService;
use App\Modules\Asistencia\Application\AttendanceRollService;
use App\Modules\Asistencia\Application\AttendanceSettingsService;
use App\Support\Api\ApiException;
use App\Support\Audit\AuditActor;
use App\Support\Authorization\PermissionResolver;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

[, $tenantId, $operation] = $argv;
$args = array_slice($argv, 3);

foreach ($_ENV as $key => $value) {
    $_SERVER[$key] = $value;
}

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Escribe de verdad: solo contra la base de test.
$database = DB::connection()->selectOne('select current_database() as name')->name;

if (! $app->environment('testing') || $database !== 'plataforma_test') {
    fwrite(STDERR, "asistencia-worker.php aborta: entorno «{$app->environment()}» y base «{$database}», se esperaba «testing» y «plataforma_test».\n");
    exit(2);
}

$result = app(TenantContext::class)->runFor((int) $tenantId, function () use ($operation, $args): array {
    try {
        return AuditActor::actingAs('console', function () use ($operation, $args): array {
            if ($operation === 'delete-group') {
                [$group, $email] = $args;
                app(GroupService::class)->delete($group, User::query()->where('email', $email)->firstOrFail());

                return ['outcome' => 'ok'];
            }

            if ($operation === 'put-setting') {
                app(AttendanceSettingsService::class)->put($args[0] === 'null' ? null : (int) $args[0]);

                return ['outcome' => 'ok'];
            }

            if ($operation !== 'create-roll') {
                return ['outcome' => 'unknown_operation'];
            }

            [$group, $date, $session, $email] = $args;
            $actor = User::query()->where('email', $email)->firstOrFail();
            $decision = app(PermissionResolver::class)->decide($actor, 'asistencia.crear');
            $roll = app(AttendanceRollService::class)->create($actor, $decision, [
                'group' => $group,
                'date' => $date,
                'timetable_session' => $session === '-' ? null : $session,
                'recorded_at' => null,
                'marks' => isset($args[4]) ? [['enrollment' => $args[4], 'type' => 'falta']] : [],
            ]);

            return ['outcome' => 'ok', 'public_id' => $roll->public_id];
        });
    } catch (ApiException $e) {
        $first = collect($e->errors)->flatten(1)->first();

        return ['outcome' => 'api_error', 'status' => $e->status, 'code' => $first['code'] ?? $e->detailKey, 'errors' => json_encode($e->errors)];
    } catch (QueryException $e) {
        return ['outcome' => 'sql_error', 'sqlstate' => $e->errorInfo[0] ?? null];
    }
});

echo json_encode($result), "\n";
