<?php

use App\Models\ModuleSubscription;
use App\Modules\Core\Infrastructure\TenantSettingsCache;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\CalifTestHelpers as Calif;

// REQ-CALIF-002 (1.17-a T1), api.md §4, datos.md §1.8, RN-CALIF-54, ADR-062 §5.2, CA-CALIF-023, INV-001, INV-002,
// INV-003, INV-010, INV-015: ajustes del boletín.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

test('REQ-CALIF-002 api.md §4: sin ajustes el pie está vacío; el primer PATCH crea la fila y los siguientes fusionan por idioma, con rastro', function (): void {
    $s = Calif::config('calif-rcs-merge');
    Calif::as($s, function (): void {
        DB::table('tenant_settings')->update(['active_locales' => json_encode(['es-ES', 'fr'])]);
        app(TenantSettingsCache::class)->forget();
    });
    $patch = fn (array $body) => Calif::send($s, 'PATCH', '/report-card-settings', $body);

    Calif::send($s, 'GET', '/report-card-settings')->assertOk()->assertExactJson(['footer' => null, 'footer_translations' => [], 'tutor_validation_required' => false, 'updated_at' => null]);
    $patch([])->assertOk()->assertJsonPath('footer', null);
    expect(Calif::as($s, fn (): int => DB::table('report_card_settings')->count()))->toBe(0);

    $patch(['footer_translations' => ['es-ES' => '  Pie <b>del centro</b>  ']])->assertOk()->assertJsonPath('footer_translations.es-ES', 'Pie <b>del centro</b>');
    $patch(['footer_translations' => ['fr' => 'Pied']])->assertOk()->assertJsonPath('footer_translations', ['es-ES' => 'Pie <b>del centro</b>', 'fr' => 'Pied']);
    $patch(['footer_translations' => ['fr' => 'Pied']])->assertOk();
    $patch(['footer_translations' => ['fr' => null]])->assertOk()->assertJsonPath('footer_translations', ['es-ES' => 'Pie <b>del centro</b>']);
    Calif::send($s, 'GET', '/report-card-settings')->assertOk()->assertJsonPath('footer', 'Pie <b>del centro</b>');

    expect(Calif::as($s, fn (): int => DB::table('report_card_settings')->count()))->toBe(1)
        ->and(Alum::audit($s['tenant'], 'report_card_settings', 'created'))->toHaveCount(1)
        ->and(Alum::audit($s['tenant'], 'report_card_settings', 'updated'))->toHaveCount(2);
});

test('REQ-CALIF-002 INV-010 datos.md §1.8: pie demasiado largo, idioma no activo, sin el idioma por defecto o que no es objeto ⇒ 422 sin escribir', function (): void {
    $s = Calif::config('calif-rcs-invalid');
    $patch = fn (mixed $footer) => Calif::send($s, 'PATCH', '/report-card-settings', ['footer_translations' => $footer]);

    $tooLong = $patch(['es-ES' => str_repeat('a', 501)])->assertStatus(422);
    expect($tooLong->json('errors')['footer_translations.es-ES'][0]['code'] ?? null)->toBe('translations.too_long');
    $patch(['es-ES' => 'Pie', 'de' => 'Fuss'])->assertStatus(422);
    $patch(['es-ES' => ''])->assertStatus(422);
    $patch(null)->assertStatus(422);
    $patch('Pie')->assertStatus(422);
    expect(Calif::as($s, fn (): int => DB::table('report_card_settings')->count()))->toBe(0);

    $patch(['es-ES' => str_repeat('a', 500)])->assertOk();
    // ADR-062 §5.2: quitar el idioma por defecto del centro es un error.
    $patch(['es-ES' => null])->assertStatus(422);
});

test('CA-CALIF-023 INV-001 INV-002: cada centro ve y cambia solo su pie; sin el permiso, 403; sin el módulo, 403', function (): void {
    $a = Calif::config('calif-rcs-iso-a');
    $b = Calif::config('calif-rcs-iso-b');
    Calif::send($a, 'PATCH', '/report-card-settings', ['footer_translations' => ['es-ES' => 'Pie de A']])->assertOk();
    Calif::send($b, 'GET', '/report-card-settings')->assertOk()->assertJsonPath('footer', null);
    Calif::send($b, 'PATCH', '/report-card-settings', ['footer_translations' => ['es-ES' => 'Pie de B']])->assertOk();
    Calif::send($a, 'GET', '/report-card-settings')->assertOk()->assertJsonPath('footer', 'Pie de A');

    $reader = Alum::userWithScopes($a['tenant'], $a['admin'], 'lectora', ['configuracion_evaluacion.leer' => 'todos']);
    Calif::send($a, 'GET', '/report-card-settings', user: $reader)->assertOk();
    Calif::send($a, 'PATCH', '/report-card-settings', ['footer_translations' => ['es-ES' => 'No']], $reader)->assertForbidden();

    $nobody = Alum::userWithScopes($a['tenant'], $a['admin'], 'nadie', ['boletin.leer' => 'todos']);
    Calif::send($a, 'GET', '/report-card-settings', user: $nobody)->assertForbidden();

    app(TenantContext::class)->runFor($a['tenant']->id, function (): void {
        ModuleSubscription::on('pgsql_platform')->where('module_code', 'calif')->update(['enabled' => false]);
        Cache::forget('modules:calif:enabled');
    });
    app()->forgetScopedInstances();
    Calif::send($a, 'GET', '/report-card-settings')->assertForbidden()->assertJsonPath('type', 'urn:pge:error:module-disabled');
});
