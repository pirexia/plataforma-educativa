<?php

namespace App\Modules\Calif\Application;

use App\Support\Api\ApiException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\RateLimiter;

/**
 * REQ-CALIF/api.md §1 (1.16-a T3a) [DERIVADA, patrón de `AttendanceRollWriteRateLimit`]: límite de las escrituras del
 * módulo. Cubo por centro y usuario (`calif.write_rate_limit`), contando **todos** los intentos, también los que acaban en
 * `404` o `422`. Va **antes** de resolver nada del cuerpo. Al agotarse: `429` con `Retry-After`.
 */
final class CalifWriteRateLimit
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function hit(int $userId): void
    {
        $key = $this->tenant->rateLimitKey("calif-write:{$userId}");
        $attempts = (int) config('calif.write_rate_limit.attempts', 300);

        if (RateLimiter::tooManyAttempts($key, $attempts)) {
            $seconds = RateLimiter::availableIn($key);

            throw ApiException::tooManyRequests($seconds, 'calif.errors.write_rate_limited', ['minutes' => (int) ceil($seconds / 60)]);
        }

        RateLimiter::hit($key, (int) config('calif.write_rate_limit.decay_seconds', 3600));
    }
}
