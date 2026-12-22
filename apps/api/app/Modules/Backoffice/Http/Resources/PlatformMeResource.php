<?php

namespace App\Modules\Backoffice\Http\Resources;

use App\Modules\Backoffice\Domain\PlatformCapabilityMap;
use Illuminate\Http\Request;

/**
 * api.md §2.1, `GET /me`, `OPEN-BO-UI-02` A (`REQ-BO-007`). Añade `capabilities` calculadas desde el mapa único. Recurso aparte
 * de `PlatformAdminResource` a propósito: el listado y el detalle de `/admins` no exponen las capacidades de otros.
 */
class PlatformMeResource extends PlatformAdminResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'capabilities' => PlatformCapabilityMap::capabilitiesFor($this->roles()),
        ];
    }
}
