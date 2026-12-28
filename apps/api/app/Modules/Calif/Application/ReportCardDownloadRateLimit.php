<?php

namespace App\Modules\Calif\Application;

use App\Support\Api\ApiException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\RateLimiter;

/**
 * REQ-CALIF/api.md §4 (#1061): cupo de descargas de boletines, por centro y usuario
 * (`calif.report_cards.download_rate_limit`), contando **todos** los intentos, también los `404`. Va antes de buscar el
 * boletín. Al agotarse: `429` con `Retry-After`.
 */
final class ReportCardDownloadRateLimit
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function hit(int $userId): void
    {
        $key = $this->tenant->rateLimitKey("calif-report-card-download:{$userId}");

        if (RateLimiter::tooManyAttempts($key, (int) config('calif.report_cards.download_rate_limit.attempts', 300))) {
            $seconds = RateLimiter::availableIn($key);

            throw ApiException::tooManyRequests($seconds, 'calif.errors.download_rate_limited', ['minutes' => (int) ceil($seconds / 60)]);
        }

        RateLimiter::hit($key, (int) config('calif.report_cards.download_rate_limit.decay_seconds', 3600));
    }
}
