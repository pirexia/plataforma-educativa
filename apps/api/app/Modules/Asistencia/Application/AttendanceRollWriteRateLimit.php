<?php

namespace App\Modules\Asistencia\Application;

use App\Support\Api\ApiException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\RateLimiter;

/**
 * REQ-ACAD/asistencia.md `RN-ACAD-181` (C5, 1.13-a2 T2) [DERIVADA, patrón de `PhotoReadRateLimit` de `alum`]: límite del alta
 * de pases y, desde `1.13-b` T2, de la justificación [DERIVADA, mismo patrón]. Cubo por centro y usuario (`asistencia.roll_write_rate_limit`), contando **todos** los intentos, también los que
 * acaban en `404` o `422`, para que el alta no sirva de sondeo. Va **antes** de resolver nada del cuerpo. Al agotarse:
 * `429 too-many-requests` con `Retry-After` y `asistencia.errors.roll_write_rate_limited`.
 */
final class AttendanceRollWriteRateLimit
{
    public function __construct(private readonly TenantContext $tenant) {}

    /**
     * `$bucket` elige el cubo y su configuración (`asistencia.<bucket>_rate_limit`) y su mensaje
     * (`asistencia.errors.<bucket>_rate_limited`): `roll_write` (el alta de un pase) o `justification` (`1.13-b`, justificar y
     * retirar la justificación: reciben una matrícula por `public_id` en el cuerpo o la ruta, así que también podrían sondearse).
     */
    public function hit(?int $userId, string $bucket = 'roll_write'): void
    {
        $key = $this->tenant->rateLimitKey("asistencia-{$bucket}:".($userId ?? 'system'));
        $attempts = (int) config("asistencia.{$bucket}_rate_limit.attempts", 300);
        $decay = (int) config("asistencia.{$bucket}_rate_limit.decay_seconds", 3600);

        if (RateLimiter::tooManyAttempts($key, $attempts)) {
            throw ApiException::tooManyRequests(RateLimiter::availableIn($key), "asistencia.errors.{$bucket}_rate_limited", ['minutes' => (int) ceil(RateLimiter::availableIn($key) / 60)]);
        }

        RateLimiter::hit($key, $decay);
    }
}
