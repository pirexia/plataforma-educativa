<?php

namespace App\Modules\Core\Http\Controllers;

use App\Models\User;
use App\Modules\Core\Application\MyNotifications;
use App\Modules\Core\Application\UnreadCountRateLimit;
use App\Modules\Core\Http\Requests\IndexMyNotificationsRequest;
use App\Modules\Core\Http\Resources\NotificationResource;
use App\Support\Api\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * REQ-CORE-007, `REQ-COM` `api.md §1.1`: autoservicio por identidad, sin
 * permiso (`permisos.md §1`, `OPEN-COM-04`): el aviso es tuyo o no existe.
 */
class MyNotificationsController extends Controller
{
    public function __construct(private readonly MyNotifications $notifications) {}

    public function index(IndexMyNotificationsRequest $request): JsonResponse
    {
        $result = $this->notifications->page(
            $this->currentUser($request),
            $request->input('unread') === 'true',
            $request->input('cursor'),
            $request->integer('limit', 50),
        );

        return response()->json([
            'data' => NotificationResource::collection($result['notifications'])->resolve($request),
            'meta' => ['next_cursor' => $result['next_cursor'], 'has_more' => $result['has_more']],
        ]);
    }

    /** `RN-COM-18`: esta ruta no refresca la sesión (`EnforceSessionIdleTimeout`, por nombre). */
    public function unreadCount(Request $request, UnreadCountRateLimit $rateLimit): JsonResponse
    {
        $user = $this->currentUser($request);
        $rateLimit->hit($user);

        return response()
            ->json(['data' => ['count' => $this->notifications->unreadCount($user)]])
            ->header('Cache-Control', 'no-store');
    }

    public function read(Request $request, string $publicId): JsonResponse
    {
        $notification = $this->notifications->markRead($this->currentUser($request), $publicId);

        return response()->json(['data' => (new NotificationResource($notification))->resolve($request)]);
    }

    public function readAll(Request $request): JsonResponse
    {
        return response()->json(['data' => ['updated' => $this->notifications->markAllRead($this->currentUser($request))]]);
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
