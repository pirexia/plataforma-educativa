<?php

namespace App\Modules\Core\Domain;

use RuntimeException;

/**
 * REQ-CORE-007, `RN-COM-13`, `CA-COM-009`: un envío masivo supera un tope del
 * centro. Se lanza antes de crear avisos o encolar; nunca se trunca. El módulo
 * emisor la traduce a su error (`com.circular.audience_limit_exceeded`, 1.19c).
 */
final class NotificationLimitExceededException extends RuntimeException
{
    public const RECIPIENTS = 'destinatarios_por_envio';

    public const DAILY_SENDS = 'envios_masivos_por_dia';

    public function __construct(public readonly string $limit, public readonly int $maximum)
    {
        parent::__construct("Límite de envío masivo superado: {$limit} (máximo {$maximum}).");
    }
}
