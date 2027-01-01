<?php

use App\Models\IdempotencyKey;
use App\Modules\Core\Domain\Models\DataExport;
use App\Modules\Core\Domain\Models\TenantSetting;
use App\Modules\Core\Domain\Models\UserImport;
use App\Modules\Core\Domain\Models\UserInvitation;
use App\Modules\Core\Infrastructure\Jobs\PurgeExpiredExports;
use App\Modules\Core\Infrastructure\Jobs\PurgeExpiredIdempotencyKeys;
use App\Modules\Core\Infrastructure\Jobs\PurgeExpiredInvitations;
use App\Modules\Core\Infrastructure\Jobs\PurgeImportArtifacts;
use App\Modules\Core\Infrastructure\Jobs\PurgeOrphanBrandingAssets;
use App\Support\Files\PrivateObjectStore;
use App\Support\Tenancy\PlatformAccessPurpose;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * operacion.md §4. Purgas programadas de REQ-CORE. Cada job se despacha
 * dentro de TenantContext::runFor() para que el listener de
 * TenancyServiceProvider (payload tenant_id) fije el contexto correcto
 * antes de handle() — mismo patrón que PurgeCoreMaintenanceCommand.
 */
beforeEach(function (): void {
    Mail::fake();
    Storage::fake('local');
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
    Cache::flush();
});

test('PurgeExpiredInvitations borra lógicamente las invitaciones caducadas hace más de 30 días', function (): void {
    [$tenant, $admin] = provisionCoreTenant('purge-invitations');

    // provisionCoreTenant() ya emite la invitación del Administrador de
    // Centro (funcional.md §4.7 paso 5): se reutiliza y se envejece en
    // vez de crear una segunda, que violaría la única invitación viva
    // por usuario (RN-CORE-09).
    $invitationId = app(TenantContext::class)->runFor($tenant->id, function () use ($admin) {
        $invitation = UserInvitation::where('user_id', $admin->id)->firstOrFail();
        $invitation->update(['expires_at' => now()->subDays(31)]);

        return $invitation->id;
    });

    app(TenantContext::class)->runFor($tenant->id, function () use ($tenant): void {
        PurgeExpiredInvitations::dispatch($tenant->id);
    });

    app(TenantContext::class)->runFor($tenant->id, function () use ($invitationId): void {
        expect(UserInvitation::find($invitationId))->toBeNull();
        expect(UserInvitation::withTrashed()->find($invitationId))->not->toBeNull();
    });
});

test('PurgeExpiredExports borra el objeto y la fila de una exportación vencida', function (): void {
    [$tenant, $admin] = provisionCoreTenant('purge-exports');

    $objectKey = "tenants/{$tenant->public_id}/exports/test.csv";
    Storage::disk('local')->put($objectKey, 'a,b,c');

    $exportId = app(TenantContext::class)->runFor($tenant->id, function () use ($admin, $objectKey) {
        $export = DataExport::create([
            'kind' => 'audit_logs',
            'format' => 'csv',
            'status' => 'completada',
            'object_key' => $objectKey,
            'requested_by' => $admin->id,
            'expires_at' => now()->subDay(),
        ]);

        return $export->id;
    });

    app(TenantContext::class)->runFor($tenant->id, function () use ($tenant): void {
        PurgeExpiredExports::dispatch($tenant->id);
    });

    Storage::disk('local')->assertMissing($objectKey);

    app(TenantContext::class)->runFor($tenant->id, function () use ($exportId): void {
        expect(DataExport::withTrashed()->find($exportId))->toBeNull();
    });
});

test('CA-STO-13 INV-001 #612: PurgeExpiredExports no borra el objeto de otro centro, conserva la fila y sigue purgando lo propio', function (): void {
    [$a, $adminA] = provisionCoreTenant('purge-exports-a');
    [$b] = provisionCoreTenant('purge-exports-b');

    $foreignKey = "tenants/{$b->public_id}/exports/de-b.csv";
    $ownKey = "tenants/{$a->public_id}/exports/de-a.csv";
    Storage::disk('local')->put($foreignKey, 'de B');
    Storage::disk('local')->put($ownKey, 'de A');

    // La fila con la clave ajena va primero: el fallo no puede detener la purga de la siguiente.
    [$foreign, $own] = app(TenantContext::class)->runFor($a->id, fn (): array => array_map(
        fn (string $key): DataExport => DataExport::create([
            'kind' => 'audit_logs', 'format' => 'csv', 'status' => 'completada', 'object_key' => $key,
            'requested_by' => $adminA->id, 'expires_at' => now()->subDay(),
        ]),
        [$foreignKey, $ownKey],
    ));

    Log::spy();

    // `OPEN-CORE-71` = A: el trabajo purga lo demás y termina fallando.
    expect(fn () => app(TenantContext::class)->runFor($a->id, function () use ($a): void {
        PurgeExpiredExports::dispatch($a->id);
    }))->toThrow(RuntimeException::class, 'ajena(s) al centro');

    Storage::disk('local')->assertExists($foreignKey);
    Storage::disk('local')->assertMissing($ownKey);

    app(TenantContext::class)->runFor($a->id, function () use ($foreign, $own): void {
        expect(DataExport::withTrashed()->find($foreign->id))->not->toBeNull()
            ->and(DataExport::withTrashed()->find($own->id))->toBeNull();
    });

    Log::shouldHaveReceived('error')->once()->withArgs(
        fn (string $message, array $context): bool => $context === ['tenant_id' => $a->id, 'data_export' => $foreign->public_id],
    );
});

test('CA-STO-14 INV-001 #612: PurgeImportArtifacts no borra el objeto de otro centro ni modifica su fila, y purga lo propio', function (): void {
    [$a, $adminA] = provisionCoreTenant('purge-imports-a');
    [$b] = provisionCoreTenant('purge-imports-b');

    $foreignKey = "tenants/{$b->public_id}/imports/1/source.csv";
    $ownReportKey = "tenants/{$a->public_id}/imports/1/report.csv";
    $ownSourceKey = "tenants/{$a->public_id}/imports/2/source.csv";

    foreach ([$foreignKey, $ownReportKey, $ownSourceKey] as $key) {
        Storage::disk('local')->put($key, 'a,b,c');
    }

    [$mixed, $own] = app(TenantContext::class)->runFor($a->id, function () use ($adminA, $foreignKey, $ownReportKey, $ownSourceKey): array {
        $create = function (string $source, ?string $report) use ($adminA): UserImport {
            $import = UserImport::create(['original_filename' => 'personal.csv', 'status' => 'validando', 'requested_by' => $adminA->id]);
            $import->forceFill(['source_object_key' => $source, 'report_object_key' => $report, 'created_at' => now()->subDays(31)])->saveQuietly();

            return $import;
        };

        return [$create($foreignKey, $ownReportKey), $create($ownSourceKey, null)];
    });

    Log::spy();

    // `OPEN-CORE-71` = A: el trabajo purga lo demás y termina fallando.
    expect(fn () => app(TenantContext::class)->runFor($a->id, function () use ($a): void {
        PurgeImportArtifacts::dispatch($a->id);
    }))->toThrow(RuntimeException::class, 'ajena(s) al centro');

    Storage::disk('local')->assertExists($foreignKey);
    Storage::disk('local')->assertMissing($ownReportKey);
    Storage::disk('local')->assertMissing($ownSourceKey);

    app(TenantContext::class)->runFor($a->id, function () use ($mixed, $own, $foreignKey, $ownReportKey): void {
        expect($mixed->refresh()->source_object_key)->toBe($foreignKey)
            ->and($mixed->report_object_key)->toBe($ownReportKey)
            ->and($own->refresh()->source_object_key)->toBeNull();
    });

    Log::shouldHaveReceived('error')->once()->withArgs(
        fn (string $message, array $context): bool => $context === ['tenant_id' => $a->id, 'user_import' => $mixed->public_id, 'column' => 'source_object_key'],
    );
});

test('PurgeOrphanBrandingAssets borra el activo huérfano con más de 24h y conserva el referenciado', function (): void {
    [$tenant, $admin] = provisionCoreTenant('purge-branding-2');

    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=');

    $first = UploadedFile::fake()->createWithContent('logo.png', $png);
    test()->actingAs($admin)
        ->call('PUT', coreApiUrl($tenant->slug, '/tenant/settings/assets/logo'), [], [], ['file' => $first])
        ->assertOk();

    $orphanKey = app(TenantContext::class)->runFor(
        $tenant->id,
        fn () => TenantSetting::query()->first()->logo_object_key,
    );

    $second = UploadedFile::fake()->createWithContent('logo.png', $png);
    test()->actingAs($admin)
        ->call('PUT', coreApiUrl($tenant->slug, '/tenant/settings/assets/logo'), [], [], ['file' => $second])
        ->assertOk();

    $currentKey = app(TenantContext::class)->runFor(
        $tenant->id,
        fn () => TenantSetting::query()->first()->logo_object_key,
    );

    // El primer objeto queda huérfano; se envejece su mtime más allá de
    // las 24h que exige la purga (Storage::fake() escribe en disco real
    // bajo storage/framework/testing, así que touch() sí lo modifica).
    touch(Storage::disk('local')->path($orphanKey), time() - 90000);

    app(TenantContext::class)->runFor($tenant->id, function () use ($tenant): void {
        PurgeOrphanBrandingAssets::dispatch($tenant->id);
    });

    Storage::disk('local')->assertMissing($orphanKey);
    Storage::disk('local')->assertExists($currentKey);
});

test('PurgeExpiredIdempotencyKeys borra físicamente las claves vencidas de cualquier tenant', function (): void {
    [$tenant] = provisionCoreTenant('purge-idem');

    $id = app(TenantContext::class)->runFor($tenant->id, function () {
        $key = IdempotencyKey::create([
            'endpoint' => 'user-imports.execute',
            'idempotency_key' => (string) Str::ulid(),
            'request_body_hash' => hash('sha256', ''),
            'status' => 'completado',
            'response_status' => 202,
            'response_body' => ['status' => 'ok'],
            'expires_at' => now()->subHour(),
        ]);

        return $key->id;
    });

    PurgeExpiredIdempotencyKeys::dispatch();

    app(TenantContext::class)->runAsPlatform(PlatformAccessPurpose::Mantenimiento, function () use ($id): void {
        expect(IdempotencyKey::find($id))->toBeNull();
    });
});

test('RN-CORE-21: si el almacén no borra el objeto, la purga conserva la fila y falla (issue #912)', function (): void {
    [$tenant, $admin] = provisionCoreTenant('purge-exports-fail');
    $objectKey = "tenants/{$tenant->public_id}/exports/test.csv";
    Storage::disk('local')->put($objectKey, 'a,b,c');

    $id = app(TenantContext::class)->runFor($tenant->id, fn () => DataExport::create([
        'kind' => 'audit_logs', 'format' => 'csv', 'status' => 'completada', 'object_key' => $objectKey,
        'requested_by' => $admin->id, 'expires_at' => now()->subDay(),
    ])->id);

    $disk = Mockery::mock(Storage::disk('local'))->makePartial();
    $disk->shouldReceive('delete')->andReturn(false);
    Storage::set('local', $disk);

    app(TenantContext::class)->runFor($tenant->id, function () use ($tenant, $id): void {
        expect(fn () => (new PurgeExpiredExports($tenant->id))->handle(app(PrivateObjectStore::class), app(TenantContext::class)))->toThrow(RuntimeException::class, 'sin borrar');
        expect(DataExport::find($id))->not->toBeNull();
    });
});

test('CA-STO-14 INV-001: PurgeImportArtifacts tampoco borra un informe de errores ajeno', function (): void {
    [$a, $adminA] = provisionCoreTenant('purge-report-a');
    [$b] = provisionCoreTenant('purge-report-b');

    $foreignKey = "tenants/{$b->public_id}/imports/1/report.csv";
    Storage::disk('local')->put($foreignKey, 'de B');

    $import = app(TenantContext::class)->runFor($a->id, function () use ($adminA, $foreignKey): UserImport {
        $import = UserImport::create(['original_filename' => 'personal.csv', 'status' => 'validado', 'requested_by' => $adminA->id]);
        $import->forceFill(['report_object_key' => $foreignKey, 'created_at' => now()->subDays(31)])->saveQuietly();

        return $import;
    });

    expect(fn () => app(TenantContext::class)->runFor($a->id, function () use ($a): void {
        PurgeImportArtifacts::dispatch($a->id);
    }))->toThrow(RuntimeException::class, 'ajena(s) al centro');

    Storage::disk('local')->assertExists($foreignKey);
    app(TenantContext::class)->runFor($a->id, fn () => expect($import->refresh()->report_object_key)->toBe($foreignKey));
});

test('CA-STO-15 RN-STO-08: una purga creada para el centro A falla sin borrar nada con el centro B en curso o sin centro', function (string $jobClass): void {
    [$a, $adminA] = provisionCoreTenant('purge-context-a');
    [$b] = provisionCoreTenant('purge-context-b');

    $keys = [];
    foreach ([$a, $b] as $tenant) {
        foreach (['exports/x.csv', 'imports/1/source.csv', 'branding/logo/x.png'] as $suffix) {
            $key = "tenants/{$tenant->public_id}/{$suffix}";
            Storage::disk('local')->put($key, 'x');
            touch(Storage::disk('local')->path($key), time() - 90000);
            $keys[] = $key;
        }
    }

    [$exportId, $importId] = app(TenantContext::class)->runFor($a->id, function () use ($a, $adminA): array {
        $export = DataExport::create([
            'kind' => 'audit_logs', 'format' => 'csv', 'status' => 'completada',
            'object_key' => "tenants/{$a->public_id}/exports/x.csv", 'requested_by' => $adminA->id, 'expires_at' => now()->subDay(),
        ]);
        $import = UserImport::create(['original_filename' => 'personal.csv', 'status' => 'validando', 'requested_by' => $adminA->id]);
        $import->forceFill(['source_object_key' => "tenants/{$a->public_id}/imports/1/source.csv", 'created_at' => now()->subDays(31)])->saveQuietly();

        return [$export->id, $import->id];
    });

    $run = fn () => app()->call([new $jobClass($a->id), 'handle']);

    expect(fn () => app(TenantContext::class)->runFor($b->id, $run))->toThrow(LogicException::class, 'contexto de centro')
        ->and($run)->toThrow(LogicException::class, 'contexto de centro');

    foreach ($keys as $key) {
        Storage::disk('local')->assertExists($key);
    }

    app(TenantContext::class)->runFor($a->id, function () use ($exportId, $importId): void {
        expect(DataExport::find($exportId))->not->toBeNull()
            ->and(UserImport::find($importId)?->source_object_key)->not->toBeNull();
    });
})->with([PurgeExpiredExports::class, PurgeImportArtifacts::class, PurgeOrphanBrandingAssets::class]);

test('CA-STO-16 INV-001: PurgeOrphanBrandingAssets de A borra sus huérfanos de más de 24 h, conserva referenciados y recientes y no toca los de B', function (): void {
    [$a] = provisionCoreTenant('purge-orphans-a');
    [$b] = provisionCoreTenant('purge-orphans-b');

    $keysOf = fn (string $publicId): array => [
        'referenced' => "tenants/{$publicId}/branding/logo/referenciado.png",
        'logo' => "tenants/{$publicId}/branding/logo/huerfano.png",
        'favicon' => "tenants/{$publicId}/branding/favicon/huerfano.ico",
        'background' => "tenants/{$publicId}/branding/login-background/huerfano.jpg",
        'recent' => "tenants/{$publicId}/branding/logo/reciente.png",
    ];
    $ofA = $keysOf($a->public_id);
    $ofB = $keysOf($b->public_id);

    foreach ([...array_values($ofA), ...array_values($ofB)] as $key) {
        Storage::disk('local')->put($key, 'x');

        if (! str_ends_with($key, 'reciente.png')) {
            touch(Storage::disk('local')->path($key), time() - 90000);
        }
    }

    app(TenantContext::class)->runFor($a->id, function () use ($a, $ofA): void {
        TenantSetting::query()->firstOrFail()->update(['logo_object_key' => $ofA['referenced']]);
        PurgeOrphanBrandingAssets::dispatch($a->id);
    });

    foreach (['logo', 'favicon', 'background'] as $orphan) {
        Storage::disk('local')->assertMissing($ofA[$orphan]);
    }

    foreach ([$ofA['referenced'], $ofA['recent'], ...array_values($ofB)] as $key) {
        Storage::disk('local')->assertExists($key);
    }
});
