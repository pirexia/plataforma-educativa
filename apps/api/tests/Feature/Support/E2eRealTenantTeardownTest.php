<?php

use App\Models\Person;
use App\Models\User;
use App\Support\Tenancy\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/*
 * #620: `teardown` de `tests/Support/e2e-real-tenant.php` no retira un centro solo porque se llame como la marca e2e.
 * El script se ejecuta de verdad, como subproceso, contra la base de test de este proceso; por eso los datos se escriben
 * por `pgsql_platform`, confirmados (la transacción de `pgsql` no la vería el subproceso), y se borran al terminar.
 */

const E2E_GUARD_MARK = 'Centro ficticio e2e (CA-PERM-133)';
const E2E_GUARD_SLUG = 'e2e-guard-620';

/** `teardown` borra solo la fila de `tenants` (sin cascada): los ids se recuerdan para no dejar usuarios ni personas. */
function e2eGuardCleanup(?int $created = null): void
{
    static $ids = [];

    if ($created !== null) {
        $ids[] = $created;

        return;
    }

    $platform = DB::connection('pgsql_platform');

    foreach ([...$ids, ...$platform->table('tenants')->where('slug', E2E_GUARD_SLUG)->pluck('id')->all()] as $id) {
        $platform->table('users')->where('tenant_id', $id)->delete();
        $platform->table('people')->where('tenant_id', $id)->delete();
        $platform->table('tenants')->where('id', $id)->delete();
    }

    $ids = [];
}

/** Centro con la marca e2e y, opcionalmente, un usuario con `$email`; devuelve el resultado de `teardown`. */
function e2eGuardTeardown(?string $email): Process
{
    $tenant = Tenant::factory()->create(['slug' => E2E_GUARD_SLUG, 'name' => E2E_GUARD_MARK]);
    e2eGuardCleanup($tenant->id);

    if ($email !== null) {
        $platform = DB::connection('pgsql_platform');
        $person = Person::factory()->make()->getAttributes();
        $personId = $platform->table('people')->insertGetId([...$person, 'tenant_id' => $tenant->id, 'public_id' => (string) Str::ulid()]);
        $platform->table('users')->insert([
            'tenant_id' => $tenant->id, 'public_id' => (string) Str::ulid(), 'person_id' => $personId, 'email' => $email,
            'password' => User::factory()->make(['person_id' => $personId])->getAttributes()['password'],
        ]);
    }

    $process = new Process(['php', 'tests/Support/e2e-real-tenant.php', 'teardown', E2E_GUARD_SLUG], base_path(), [
        'E2E_ALLOW_DESTRUCTIVE' => '1',
        'APP_ENV' => 'testing',
        'DB_DATABASE' => DB::connection()->getDatabaseName(),
    ]);
    $process->run();

    return $process;
}

function e2eGuardTenantExists(): bool
{
    return DB::connection('pgsql_platform')->table('tenants')->where('slug', E2E_GUARD_SLUG)->exists();
}

beforeEach(fn () => e2eGuardCleanup());
afterEach(fn () => e2eGuardCleanup());

it('#620: teardown no borra un centro con la marca e2e que tiene usuarios pero no el administrador e2e', function (): void {
    $process = e2eGuardTeardown('otra.persona@example.com');

    expect($process->getExitCode())->toBe(2, $process->getErrorOutput())
        ->and($process->getErrorOutput())->toContain('no se toca')
        ->and(e2eGuardTenantExists())->toBeTrue();
});

it('#620: teardown borra el centro e2e con su administrador, y el de un setup a medias sin usuarios', function (?string $email): void {
    $process = e2eGuardTeardown($email);

    expect($process->getExitCode())->toBe(0, $process->getErrorOutput())
        ->and($process->getOutput())->toContain('"outcome":"removed"')
        ->and(e2eGuardTenantExists())->toBeFalse();
})->with(['administrador e2e' => 'e2e-admin@example.com', 'sin usuarios' => null]);
