<?php

namespace App\Modules\Core\Domain;

/**
 * REQ-CORE-007, `REQ-COM` `api.md §1.1`: resultado de `Notifier::notify()`.
 */
final readonly class NotificationBatchResult
{
    /**
     * @param  array<int, string>  $notificationIds  id de usuario => `public_id` del aviso (creado ahora o ya existente)
     * @param  array<int, NotificationSkipReason>  $discarded  id de usuario descartado => motivo (`RN-COM-04`)
     */
    public function __construct(
        public array $notificationIds,
        public array $discarded,
    ) {}
}
