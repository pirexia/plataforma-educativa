<?php

namespace App\Modules\Core\Infrastructure;

use App\Modules\Core\Domain\NotificationChannel;
use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Throwable;

/**
 * REQ-CORE-007, `ADR-079 §4.8.5`, `operacion.md §2`: cortacircuitos por canal,
 * global y por centro (`t{tenant_id}:`, `ADR-033 §9`), en Redis. Abierto, los
 * trabajos vuelven a la cola con retraso sin gastar intentos. Si Redis no
 * responde se da por cerrado: nunca bloquea el envío.
 */
final class NotificationCircuitBreaker
{
    public function isOpen(NotificationChannel $channel, int $tenantId): bool
    {
        try {
            foreach ($this->scopes($channel, $tenantId) as $key => $threshold) {
                if ($this->redis()->get("{$key}:open") !== null && $this->redis()->get("{$key}:open") !== false) {
                    return true;
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        return false;
    }

    /** Fallo atribuible al proveedor. La cuenta sobrevive a la apertura: el siguiente fallo vuelve a abrir. */
    public function recordFailure(NotificationChannel $channel, int $tenantId): void
    {
        try {
            foreach ($this->scopes($channel, $tenantId) as $key => $threshold) {
                $failures = (int) $this->redis()->incr("{$key}:failures");
                $this->redis()->expire("{$key}:failures", (int) config('core.notification_breaker.window_seconds'));

                if ($failures >= $threshold) {
                    $this->redis()->setex("{$key}:open", $this->openSeconds(), '1');
                    Log::warning('Cortacircuitos de avisos abierto', ['key' => $key, 'failures' => $failures]);
                }
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function recordSuccess(NotificationChannel $channel, int $tenantId): void
    {
        try {
            foreach (array_keys($this->scopes($channel, $tenantId)) as $key) {
                $this->redis()->del("{$key}:failures", "{$key}:open");
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    public function openSeconds(): int
    {
        return (int) config('core.notification_breaker.open_seconds');
    }

    /** @return array<string, int> clave => fallos que la abren */
    private function scopes(NotificationChannel $channel, int $tenantId): array
    {
        return [
            "notify:circuit:{$channel->value}" => (int) config('core.notification_breaker.global_threshold'),
            "t{$tenantId}:notify:circuit:{$channel->value}" => (int) config('core.notification_breaker.tenant_threshold'),
        ];
    }

    private function redis(): Connection
    {
        return Redis::connection((string) config('cache.stores.redis.connection', 'cache'));
    }
}
