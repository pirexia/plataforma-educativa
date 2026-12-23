<?php

namespace App\Modules\Inf\Domain;

use Carbon\CarbonImmutable;

/**
 * REQ-INF/funcional.md `RN-INF-10`, §13.2.2 punto 8, `OPEN-INF-35` (1.18-a2): estado **calculado** de una autorización.
 * Caduca al día siguiente de `valid_until`; ese día aún es `proxima_a_caducar`. Comparación por fecha civil.
 */
enum AuthorizationState: string
{
    case NotStarted = 'no_iniciada';
    case Valid = 'vigente';
    case ExpiringSoon = 'proxima_a_caducar';
    case Expired = 'caducada';

    /**
     * @param  string  $from  `AAAA-MM-DD`
     * @param  string|null  $until  `AAAA-MM-DD`; nula si no caduca
     * @param  CarbonImmutable  $today  fecha civil del centro
     */
    public static function on(string $from, ?string $until, CarbonImmutable $today, int $warningDays): self
    {
        $day = $today->toDateString();

        return match (true) {
            $day < $from => self::NotStarted,
            $until !== null && $day > $until => self::Expired,
            $until !== null && $until <= $today->addDays($warningDays)->toDateString() => self::ExpiringSoon,
            default => self::Valid,
        };
    }
}
