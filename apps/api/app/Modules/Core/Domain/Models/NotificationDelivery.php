<?php

namespace App\Modules\Core\Domain\Models;

use App\Modules\Core\Domain\NotificationChannel;
use App\Modules\Core\Domain\NotificationDeliveryStatus;
use App\Modules\Core\Domain\NotificationSkipReason;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * REQ-CORE-007, `REQ-COM` `datos.md §1.2`: traza de la entrega de un aviso por
 * un canal externo, una por (aviso, canal) (`RN-COM-11`). Nunca guarda la
 * dirección completa, solo un indicio enmascarado (`ADR-079 §4.9.3`).
 *
 * **No es `Auditable`**, por el mismo motivo que `Notification`.
 *
 * @mixin IdeHelperNotificationDelivery
 */
class NotificationDelivery extends TenantModel
{
    use HasPublicId;

    protected $table = 'notification_deliveries';

    protected $fillable = [
        'notification_id',
        'channel',
        'status',
        'skip_reason',
        'failure_reason',
        'attempts',
        'destination_hint',
        'opaque_ref',
        'provider_message_id',
        'simulated',
        'queued_at',
        'sent_at',
        'delivered_at',
        'failed_at',
    ];

    protected $casts = [
        'channel' => NotificationChannel::class,
        'status' => NotificationDeliveryStatus::class,
        'skip_reason' => NotificationSkipReason::class,
        'attempts' => 'integer',
        'simulated' => 'boolean',
        'queued_at' => 'datetime',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Notification, $this>
     */
    public function notification(): BelongsTo
    {
        return $this->belongsTo(Notification::class);
    }
}
