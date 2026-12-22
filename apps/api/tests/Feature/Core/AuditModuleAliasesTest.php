<?php

use App\Modules\Core\Domain\AuditCatalog;
use App\Support\Audit\Auditable;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

beforeEach(function (): void {
    Mail::fake();
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
    Cache::flush();
});

// Issues #490 y #318 (REQ-CORE-005, INV-003, INV-007).
test('issues #490/#318 (REQ-CORE-005): todo alias auditable del morph map pertenece exactamente a un módulo del catálogo', function (): void {
    $auditable = array_keys(array_filter(Relation::morphMap(), fn (string $class): bool => is_a($class, Auditable::class, true)));
    $declared = array_column(AuditCatalog::auditableTypes(), 'alias');

    sort($auditable);
    sort($declared);

    expect($declared)->toBe($auditable)
        ->and(AuditCatalog::modules())->toContain('core', 'auth', 'curso', 'fam_unit', 'prl', 'alum', 'acad', 'asistencia')
        ->and(AuditCatalog::aliasesOf(['fam_unit']))->toContain('family_unit', 'guardian', 'guardian_student_link')
        ->and(AuditCatalog::aliasesOf(['auth']))->toContain('mfa_factor', 'user_session', 'identity_provider')
        ->and(AuditCatalog::aliasesOf(['core']))->toContain('permission_role');
});

test('issues #490/#318 (REQ-CORE-005, INV-001): GET /audit-logs?module= devuelve las filas de fam_unit y de core, y las facetas las ofrecen', function (): void {
    [$tenant, $admin] = provisionCoreTenant('audit-alias-a');
    [$other, $otherAdmin] = provisionCoreTenant('audit-alias-b');

    foreach ([[$tenant, $admin], [$other, $otherAdmin]] as [$t, $a]) {
        contractModule($t, 'fam_unit');
        test()->actingAs($a)->postJson(coreApiUrl($t->slug, '/family-units'), ['code' => 'FAM-AUDIT', 'name' => 'Familia ficticia'])->assertCreated();
        resetSessionState();
    }

    $rows = test()->actingAs($admin)->getJson(coreApiUrl($tenant->slug, '/audit-logs?module=fam_unit'))->assertOk()->json('data');

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['auditable_type'])->toBe('family_unit');

    // #318: las concesiones de permisos del aprovisionamiento salen con `module=core`.
    $core = test()->actingAs($admin)->getJson(coreApiUrl($tenant->slug, '/audit-logs?module=core&auditable_type=permission_role'))->assertOk()->json('data');

    expect($core)->not->toBeEmpty();

    expect(test()->actingAs($admin)->getJson(coreApiUrl($tenant->slug, '/audit-logs/facets'))->assertOk()->json('modules'))
        ->toContain('auth', 'fam_unit');
});

test('issues #490/#318 (INV-009): cada módulo y entidad del catálogo tiene su etiqueta en los cuatro idiomas de la pantalla', function (string $locale): void {
    $audit = json_decode((string) file_get_contents(base_path("../web/src/modules/core/locales/{$locale}.json")), true)['core']['audit'];

    expect(array_diff(AuditCatalog::modules(), array_keys($audit['module'])))->toBe([])
        ->and(array_diff(array_column(AuditCatalog::auditableTypes(), 'alias'), array_keys($audit['entity'])))->toBe([]);
})->with(['es', 'en', 'de', 'fr'])->skip(fn () => ! is_dir(base_path('../web/src/modules/core/locales')), 'La raíz del repositorio no está montada.');
