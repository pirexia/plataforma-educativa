<?php

namespace App\Modules\Core\Http\Controllers;

use App\Modules\Core\Application\CentreNotificationSettings;
use App\Modules\Core\Http\Requests\PutNotificationSettingsRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;

/**
 * REQ-CORE-007 (1.19a-2), `REQ-COM` `api.md §1.1`: ajustes de avisos del centro.
 * El permiso (`configuracion_avisos.*`) lo exige la ruta (`INV-002`).
 */
class NotificationSettingsController extends Controller
{
    public function __construct(private readonly CentreNotificationSettings $settings) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => $this->settings->read()]);
    }

    public function update(PutNotificationSettingsRequest $request): JsonResponse
    {
        // `sender_name` y `reply_to` presentes con `null` vacían (`ADR-038 §9.2`).
        $this->settings->update($request->validated());

        return $this->show();
    }
}
