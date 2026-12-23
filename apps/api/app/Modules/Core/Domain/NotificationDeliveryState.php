<?php

namespace App\Modules\Core\Domain;

/**
 * REQ-CORE-007, `RN-COM-19`: lo que el módulo emisor puede saber de una entrega.
 * Sin dirección, a propósito.
 */
final readonly class NotificationDeliveryState
{
    public function __construct(
        public string $notificationPublicId,
        public NotificationChannel $channel,
        public NotificationDeliveryStatus $status,
        public ?NotificationSkipReason $skipReason,
        public ?NotificationFailureReason $failureReason,
    ) {}
}
