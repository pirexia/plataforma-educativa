<?php

namespace App\Modules\Core\Http\Resources;

use App\Modules\Core\Domain\ActiveUserRef;
use App\Modules\Core\Domain\Models\NotificationDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * `REQ-COM` `api.md §1.1`, `CA-COM-013`: estado e indicio enmascarado; nunca la
 * dirección, el cuerpo ni los parámetros del aviso.
 *
 * @mixin NotificationDelivery
 */
class NotificationDeliveryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var ActiveUserRef|null $recipient */
        $recipient = $this->resource->getRelation('recipient');

        return [
            'public_id' => $this->public_id,
            'type' => $this->notification?->type_code,
            'channel' => $this->channel,
            'status' => $this->status,
            'skip_reason' => $this->skip_reason,
            'failure_reason' => $this->failure_reason,
            'attempts' => $this->attempts,
            // De un usuario borrado, nombre vacío (`UserDirectory`, #446).
            'recipient' => $recipient === null ? null : ['public_id' => $recipient->publicId, 'display_name' => $recipient->displayName],
            'destination_hint' => $this->destination_hint,
            'created_at' => $this->created_at,
            'queued_at' => $this->queued_at,
            'sent_at' => $this->sent_at,
            'delivered_at' => $this->delivered_at,
            'failed_at' => $this->failed_at,
        ];
    }
}
