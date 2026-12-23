<?php

namespace App\Modules\FamUnit\Application;

use App\Models\User;
use App\Support\Api\ApiException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Issue #470: freno general de las rutas del módulo (`/family-units`, `/guardians`, `/guardian-links` y el resto), propio de
 * `fam_unit`; no es un limitador global de la API. Un cubo por centro y usuario compartido por todas ellas, contando todos
 * los intentos. Se suma a los límites más estrictos de cada acción (`RN-FAM-UNIT-66`, `-76`, `-92`, `-93`). Límite en
 * `config/fam_unit.php` (`rate_limit`). Al agotarse: `429 too-many-requests` con `Retry-After` y el texto
 * `fam_unit.errors.rate_limited` en el idioma de la petición.
 */
final class FamUnitRateLimit
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function hit(User $actor): void
    {
        $key = $this->tenant->rateLimitKey("fam-unit-api:{$actor->id}");
        $attempts = (int) config('fam_unit.rate_limit.attempts', 240);
        $decay = (int) config('fam_unit.rate_limit.decay_seconds', 60);

        if (RateLimiter::tooManyAttempts($key, $attempts)) {
            throw ApiException::tooManyRequests(RateLimiter::availableIn($key), 'fam_unit.errors.rate_limited', ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]);
        }

        RateLimiter::hit($key, $decay);
    }
}
