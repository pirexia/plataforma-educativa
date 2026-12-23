<?php

namespace App\Modules\Core\Application;

use App\Models\User;
use App\Support\Api\ApiException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Issue #296 (`INV-012`): cada petición de `POST /users/exports` y `POST /audit-logs/exports` cuenta filas y encola un
 * trabajo. Límite por centro y usuario, un cubo por exportación, contando las peticiones que llegan al
 * controlador con permiso (en `/users/exports`, además, ya validadas).
 * Límite en `config/core.php` (`export_rate_limit`). Al agotarse: `429 too-many-requests` con `Retry-After` y el texto
 * `core.errors.export_rate_limited` en el idioma de la petición.
 */
final class ExportRateLimit
{
    public function __construct(private readonly TenantContext $tenant) {}

    /** @param  'users'|'audit_logs'  $bucket */
    public function hit(string $bucket, User $actor): void
    {
        $key = $this->tenant->rateLimitKey("core-export-{$bucket}:{$actor->id}");
        $attempts = (int) config('core.export_rate_limit.attempts', 10);
        $decay = (int) config('core.export_rate_limit.decay_seconds', 3600);

        if (RateLimiter::tooManyAttempts($key, $attempts)) {
            throw ApiException::tooManyRequests(RateLimiter::availableIn($key), 'core.errors.export_rate_limited', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]);
        }

        RateLimiter::hit($key, $decay);
    }
}
