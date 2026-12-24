<?php

namespace App\Modules\Core\Infrastructure;

use App\Modules\Core\Domain\NotificationLimitExceededException;
use Illuminate\Support\Facades\Cache;

/**
 * REQ-CORE-007, `RN-COM-13`, `OPEN-COM-14`/`-36` = A: topes del envío masivo,
 * iguales para todos los centros (`config('core.notification_limits')`).
 *
 * **Envío masivo** = una llamada a `Notifier::notify()` con un tipo de prioridad
 * `masiva` cuya categoría no sea `urgente` ni `seguridad_cuenta`: la audiencia
 * se pasa entera en una llamada. El cupo diario es por centro y día natural UTC,
 * en la caché (Redis); se vacía si se vacía la caché.
 */
final class MassiveSendQuota
{
    public function assertRecipients(int $count): void
    {
        $maximum = (int) config('core.notification_limits.massive_recipients');

        if ($count > $maximum) {
            throw new NotificationLimitExceededException(NotificationLimitExceededException::RECIPIENTS, $maximum);
        }
    }

    /** Consume un envío del día o lanza sin consumir. */
    public function consume(int $tenantId): void
    {
        $maximum = (int) config('core.notification_limits.massive_sends_per_day');
        $key = $this->key($tenantId);
        Cache::add($key, 0, now()->addDays(2));

        if ((int) Cache::increment($key) > $maximum) {
            Cache::decrement($key);

            throw new NotificationLimitExceededException(NotificationLimitExceededException::DAILY_SENDS, $maximum);
        }
    }

    /** El envío no llegó a crearse. */
    public function release(int $tenantId): void
    {
        Cache::decrement($this->key($tenantId));
    }

    private function key(int $tenantId): string
    {
        return "notify:massive:{$tenantId}:".now()->utc()->format('Y-m-d');
    }
}
