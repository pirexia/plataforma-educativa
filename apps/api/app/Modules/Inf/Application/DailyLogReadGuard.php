<?php

namespace App\Modules\Inf\Application;

use App\Support\Api\ApiException;
use App\Support\Audit\AuditActor;
use App\Support\Audit\AuditRecorder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\RateLimiter;

/**
 * REQ-INF/funcional.md `RN-INF-30`, §13.3.2 puntos 6 y 7 (1.18-b, `REQ-INF-003`; patrón `PrlReadGuard`), y §13.5.2 punto 7
 * (1.18-c y -d, con el **mismo contador**): toda respuesta que devuelve contenido guardado de un parte, de un informe o de un plan deja una fila `read` **sin valores** antes de devolverlo (si falla, no sale nada) y
 * consume un cupo por centro y usuario (`429` con `Retry-After`), que cuenta **todos** los intentos, también los `404`.
 */
final class DailyLogReadGuard
{
    public const PURPOSE_DAY = 'inf_daily_log_day';

    public const PURPOSE_HISTORY = 'inf_daily_log_history';

    public const PURPOSE_ADAPTATION = 'inf_adaptation_plan';

    public const PURPOSE_REPORT = 'inf_development_report';

    private const DECAY_SECONDS = 3600;

    public function __construct(
        private readonly TenantContext $tenant,
        private readonly AuditRecorder $audit,
    ) {}

    public function limit(): void
    {
        $key = $this->tenant->rateLimitKey('inf-read:'.(AuditActor::resolveUserId() ?? 'system'));

        if (RateLimiter::tooManyAttempts($key, (int) config('inf.read_rate_limit'))) {
            $seconds = RateLimiter::availableIn($key);

            throw ApiException::tooManyRequests($seconds, 'inf.errors.read_rate_limited', ['minutes' => (int) ceil($seconds / 60)]);
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);
    }

    /**
     * La fila `read`: finalidad, recuentos y fechas; los `public_id` de los partes solo si caben en `audit.max_value_length`.
     *
     * @param  list<string>  $logPublicIds
     * @param  array<string, string>  $dates  `date` (día) o `from`/`to` (histórico)
     */
    public function record(string $alias, int $id, ?string $publicId, array $dates, array $logPublicIds, int $students, string $purpose = self::PURPOSE_DAY): void
    {
        $this->write($alias, $id, $publicId, ['purpose' => $purpose, 'entries' => count($logPublicIds), 'students' => $students] + $dates, 'logs', $logPublicIds);
    }

    /**
     * La fila `read` del plan de adaptación (`RN-INF-63`, §13.5.2 punto 7): mismo cupo, finalidad y recuentos.
     *
     * @param  list<string>  $planPublicIds
     */
    public function recordPlans(string $alias, int $id, ?string $publicId, array $planPublicIds, int $students): void
    {
        $this->write($alias, $id, $publicId, ['purpose' => self::PURPOSE_ADAPTATION, 'plans' => count($planPublicIds), 'students' => $students], 'plan_ids', $planPublicIds);
    }

    /**
     * La fila `read` del informe de desarrollo (`RN-INF-51`, §13.4.2 punto 8): mismo cupo, finalidad y recuentos.
     *
     * @param  list<string>  $reportPublicIds
     */
    public function recordReports(string $alias, int $id, ?string $publicId, array $reportPublicIds, int $students): void
    {
        $this->write($alias, $id, $publicId, ['purpose' => self::PURPOSE_REPORT, 'reports' => count($reportPublicIds), 'students' => $students], 'report_ids', $reportPublicIds);
    }

    /**
     * @param  array<string, string|int>  $context
     * @param  list<string>  $ids
     */
    private function write(string $alias, int $id, ?string $publicId, array $context, string $idsKey, array $ids): void
    {
        $withIds = $context + [$idsKey => $ids];

        $this->audit->recordRead(
            $alias,
            $id,
            $publicId,
            mb_strlen((string) json_encode($withIds)) <= (int) config('audit.max_value_length') ? $withIds : $context,
        );
    }
}
