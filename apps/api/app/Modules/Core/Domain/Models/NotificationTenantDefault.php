<?php

namespace App\Modules\Core\Domain\Models;

use App\Modules\Core\Domain\NotificationCategory;
use App\Modules\Core\Domain\NotificationChannel;
use App\Support\Audit\Auditable;
use App\Support\Audit\AuditValuePolicy;
use App\Support\Audit\HasAuditableAttributes;
use App\Support\Audit\RecordsAuditTrail;
use App\Support\Tenancy\TenantModel;

/**
 * REQ-CORE-007, `REQ-COM` `datos.md §1.3`: valor por defecto del centro por categoría y
 * canal. Sin fila = valor por defecto. Las categorías obligatorias no se pueden
 * guardar desactivadas (`CHECK`, `RN-COM-06`, `RN-COM-17`). `Full`: ningún campo es
 * dato personal (`CA-COM-014`). Toda escritura pasa por el modelo (`INV-003`).
 *
 * @mixin IdeHelperNotificationTenantDefault
 */
class NotificationTenantDefault extends TenantModel implements Auditable
{
    use HasAuditableAttributes;
    use RecordsAuditTrail;

    protected $table = 'notification_tenant_defaults';

    /** @var array<int, string> */
    protected array $auditRecordedAttributes = [];

    /** @var array<int, string> */
    protected array $auditSecretAttributes = [];

    public function auditValuePolicy(): AuditValuePolicy
    {
        return AuditValuePolicy::Full;
    }

    protected $fillable = [
        'category',
        'channel',
        'enabled',
    ];

    protected $casts = [
        'category' => NotificationCategory::class,
        'channel' => NotificationChannel::class,
        'enabled' => 'boolean',
    ];
}
