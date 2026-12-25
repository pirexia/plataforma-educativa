<?php

use App\Models\AuditLog;
use App\Modules\Auth\Domain\Models\MfaFactor;
use App\Modules\Auth\Domain\Models\UserIdentity;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Issue #142 (INV-003, `datos.md §C.2` y §E.2): las columnas de «último uso» no
 * generan una fila `updated` en cada acceso — el acceso ya consta como `login`.
 */
afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** @return list<array<string, mixed>> `changes` de cada fila `updated` del modelo */
function updatedChanges(Model $model): array
{
    return AuditLog::query()
        ->where('auditable_type', $model->getMorphClass())
        ->where('auditable_id', $model->getKey())
        ->where('event', 'updated')
        ->orderBy('id')
        ->get()
        ->map(fn (AuditLog $log): array => (array) $log->changes)
        ->all();
}

test('issue #142: usar un factor MFA no audita una modificación, y un cambio real no arrastra last_used_at', function (): void {
    [$tenant, $user] = provisionActiveUser('last-used-142-a');
    createConfirmedTotpFactor($tenant, $user);

    app(TenantContext::class)->runFor($tenant->id, function () use ($user): void {
        $factor = MfaFactor::query()->where('user_id', $user->id)->firstOrFail();
        $before = count(updatedChanges($factor));

        $this->travel(1)->minutes();
        $factor->update(['last_used_at' => now(), 'last_used_step' => 12345]);

        expect(updatedChanges($factor))->toHaveCount($before);

        $this->travel(1)->minutes();
        $factor->update(['last_used_at' => now(), 'is_preferred' => ! $factor->is_preferred]);

        $changes = updatedChanges($factor);
        expect($changes)->toHaveCount($before + 1)
            ->and(array_keys($changes[$before]))->toContain('is_preferred')
            ->not->toContain('last_used_at');
    });
});

test('issue #142: acceder con una identidad vinculada no audita una modificación', function (): void {
    [$tenant, $user] = provisionActiveUser('last-used-142-b');

    app(TenantContext::class)->runFor($tenant->id, function () use ($user): void {
        $identity = UserIdentity::create([
            'user_id' => $user->id,
            'provider' => 'google',
            'subject' => 'sub-142',
            'email_at_link' => $user->email,
            'email_verified_at_link' => true,
            'link_method' => 'perfil',
            'linked_at' => now(),
        ]);

        $this->travel(1)->minutes();
        $identity->update(['last_login_at' => now()]);

        expect(updatedChanges($identity))->toBe([]);
    });
});
