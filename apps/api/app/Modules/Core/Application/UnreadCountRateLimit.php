<?php

namespace App\Modules\Core\Application;

use App\Models\User;
use App\Support\Api\ApiException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\RateLimiter;

/**
 * REQ-CORE-007, `REQ-COM` `api.md §1.1`: límite de ritmo del sondeo de no
 * leídos, por centro y usuario (`config/core.php`,
 * `notification_unread_rate_limit`). Al agotarse: `429` con `Retry-After`.
 */
final class UnreadCountRateLimit
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function hit(User $actor): void
    {
        $key = $this->tenant->rateLimitKey("core-notifications-unread:{$actor->id}");
        $attempts = (int) config('core.notification_unread_rate_limit.attempts');

        if (RateLimiter::tooManyAttempts($key, $attempts)) {
            throw ApiException::tooManyRequests(RateLimiter::availableIn($key), 'core.errors.notification_unread_rate_limited');
        }

        RateLimiter::hit($key, (int) config('core.notification_unread_rate_limit.decay_seconds'));
    }
}
