<?php

use App\Modules\Core\Domain\Models\UserImport;
use App\Modules\Core\Infrastructure\Jobs\ExecuteUserImport;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

// REQ-CORE-003, INV-003, INV-012 (issue #853): un trabajo que actúa en nombre de un usuario no lo deja autenticado en el
// proceso. El `worker` es de larga vida y `RecordsAuthorship` y la auditoría leen `Auth::id()` en el trabajo siguiente.

beforeEach(function (): void {
    Mail::fake();
    Storage::fake('local');
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
    Cache::flush();
});

test('REQ-CORE-003 INV-003 #853: ExecuteUserImport restaura el usuario que había al terminar, haya o no uno', function (bool $withPrevious): void {
    [$tenant, $admin] = provisionCoreTenant('actor-job-'.($withPrevious ? 'con' : 'sin'));
    [, $other] = provisionCoreTenant('actor-otro-'.($withPrevious ? 'con' : 'sin'));

    $csv = "email;given_name;family_name_1;family_name_2;document_type;document_number;birth_date;contact_email;contact_phone;locale;roles\nuno@example.com;Uno;Test;;;;;;;;";
    $importId = test()->actingAs($admin)
        ->call('POST', coreApiUrl($tenant->slug, '/user-imports'), [], [], ['file' => UploadedFile::fake()->createWithContent('personal.csv', $csv)])
        ->assertStatus(202)
        ->json('public_id');

    app('auth')->forgetGuards();

    if ($withPrevious) {
        Auth::setUser($other);
    }

    app(TenantContext::class)->runFor($tenant->id, function () use ($tenant, $importId): void {
        $import = UserImport::query()->where('public_id', $importId)->firstOrFail();
        app()->call([new ExecuteUserImport($import->id, $tenant->public_id), 'handle']);

        expect($import->refresh()->created_count)->toBe(1);
    });

    expect(Auth::user()?->public_id)->toBe($withPrevious ? $other->public_id : null);
})->with([false, true]);

test('REQ-CORE-003 INV-003 #853: ExecuteUserImport también restaura el usuario si el trabajo falla a medias', function (bool $withPrevious): void {
    [$tenant, $admin] = provisionCoreTenant('actor-falla-'.($withPrevious ? 'con' : 'sin'));
    [, $other] = provisionCoreTenant('actor-previo-'.($withPrevious ? 'con' : 'sin'));

    $csv = "email;given_name;family_name_1;family_name_2;document_type;document_number;birth_date;contact_email;contact_phone;locale;roles\nuno@example.com;Uno;Test;;;;;;;;";
    $importId = test()->actingAs($admin)
        ->call('POST', coreApiUrl($tenant->slug, '/user-imports'), [], [], ['file' => UploadedFile::fake()->createWithContent('personal.csv', $csv)])
        ->assertStatus(202)
        ->json('public_id');

    app('auth')->forgetGuards();

    if ($withPrevious) {
        Auth::setUser($other);
    }

    // El almacén falla después de que el trabajo haya fijado a quien pidió la importación.
    Storage::shouldReceive('disk')->andThrow(new RuntimeException('almacén caído'));

    app(TenantContext::class)->runFor($tenant->id, function () use ($tenant, $importId): void {
        $import = UserImport::query()->where('public_id', $importId)->firstOrFail();

        expect(fn () => app()->call([new ExecuteUserImport($import->id, $tenant->public_id), 'handle']))->toThrow(RuntimeException::class, 'almacén caído');
    });

    expect(Auth::user()?->public_id)->toBe($withPrevious ? $other->public_id : null);
})->with([false, true]);
