<?php

namespace App\Modules\Core\Domain\Models;

use App\Modules\Core\Domain\NotificationCategory;
use App\Modules\Core\Domain\NotificationPriority;
use App\Support\Database\HasPublicId;
use App\Support\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * REQ-CORE-007, `REQ-COM` `datos.md §1.1`: aviso en la aplicación. Guarda la
 * clave del tipo y sus parámetros, nunca el texto compuesto (`RN-COM-07`).
 *
 * **No es `Auditable`** y no tiene alias en el *morph map* (`ADR-079 §4.1.8`,
 * `funcional.md §12.8`, excepción de `AR-06` aprobada por el usuario): la traza
 * es su propio registro. Se purga físicamente por retención
 * (`PurgeExpiredNotifications`).
 *
 * @mixin IdeHelperNotification
 */
class Notification extends TenantModel
{
    use HasPublicId;

    protected $table = 'notifications';

    protected $fillable = [
        'recipient_user_id',
        'type_code',
        'category',
        'priority',
        'params',
        'link',
        'origin_key',
        'idempotency_key',
        'read_at',
        'expires_at',
    ];

    protected $casts = [
        'category' => NotificationCategory::class,
        'priority' => NotificationPriority::class,
        'params' => 'array',
        'read_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    /**
     * @return HasMany<NotificationDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(NotificationDelivery::class);
    }
}
