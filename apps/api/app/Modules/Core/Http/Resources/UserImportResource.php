<?php

namespace App\Modules\Core\Http\Resources;

use App\Modules\Core\Domain\Models\UserImport;
use App\Support\Files\PrivateObjectStore;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * api.md §7. Recurso desnudo (ADR-038 §3.1). `report_url` es una URL
 * firmada de caducidad corta, regenerada en cada respuesta — nunca se
 * cachea (mismo criterio que `TenantSettingsResource` con el branding).
 * Solo va con `withReportUrl()` (#1100): quien la pide audita la entrega.
 *
 * @mixin UserImport
 */
class UserImportResource extends JsonResource
{
    private bool $withReportUrl = false;

    public function withReportUrl(): self
    {
        $this->withReportUrl = true;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'public_id' => $this->public_id,
            'original_filename' => $this->original_filename,
            'status' => $this->status,
            'send_invitations' => $this->send_invitations,
            'row_count' => $this->row_count,
            'error_count' => $this->error_count,
            'created_count' => $this->created_count,
            'error_summary' => $this->error_summary,
            'report_url' => $this->withReportUrl && $this->report_object_key !== null
                ? app(PrivateObjectStore::class)->temporaryUrl(
                    $this->report_object_key,
                    now()->addMinutes((int) config('core.signed_url_ttl_minutes')),
                )
                : null,
            'created_at' => $this->created_at,
            'validated_at' => $this->validated_at,
            'executed_at' => $this->executed_at,
        ];
    }
}
