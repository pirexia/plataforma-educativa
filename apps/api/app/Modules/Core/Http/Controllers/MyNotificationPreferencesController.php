<?php

namespace App\Modules\Core\Http\Controllers;

use App\Models\User;
use App\Modules\Core\Application\MyNotificationPreferences;
use App\Modules\Core\Http\Requests\PutNotificationPreferencesRequest;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * REQ-CORE-007 (1.19a-2), `REQ-COM` `api.md §1.1`: autoservicio por identidad,
 * sin permiso (`permisos.md §1`, `OPEN-COM-04`).
 */
class MyNotificationPreferencesController extends Controller
{
    public function __construct(private readonly MyNotificationPreferences $preferences) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->preferences->matrix($this->currentUser($request))]);
    }

    public function update(PutNotificationPreferencesRequest $request): JsonResponse
    {
        /** @var list<array{category: string, channel: string, enabled: bool}> $preferences */
        $preferences = $request->validated('preferences');
        $this->preferences->replace($this->currentUser($request), $preferences);

        return $this->show($request);
    }

    private function currentUser(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw ApiException::unauthenticated();
        }

        return $user;
    }
}
