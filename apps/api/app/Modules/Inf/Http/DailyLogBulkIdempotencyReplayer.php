<?php

namespace App\Modules\Inf\Http;

use App\Models\User;
use App\Modules\Inf\Application\DailyLogService;
use App\Support\Api\ApiException;
use App\Support\Api\IdempotencyReplayer;
use App\Support\Authorization\PermissionDecision;
use Illuminate\Http\Request;
use Illuminate\Validation\UnauthorizedException;
use Symfony\Component\HttpFoundation\Response;

/**
 * REQ-INF/funcional.md §13.3.2 punto 9 (1.18-b, `REQ-INF-003`, `INV-008`): `idempotency_keys` solo guarda recuentos y
 * `public_id` del masivo; al repetir la clave se vuelve a comprobar que el grupo sigue al alcance (`404`).
 */
final class DailyLogBulkIdempotencyReplayer implements IdempotencyReplayer
{
    public function __construct(private readonly DailyLogService $service) {}

    public function toStored(Request $request, Response $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true);
        $decoded = is_array($decoded) ? $decoded : [];

        return [
            'affected' => $decoded['affected'] ?? 0,
            'excluded' => $decoded['excluded'] ?? 0,
            'daily_logs' => $decoded['daily_logs'] ?? [],
        ];
    }

    public function replay(Request $request, array $stored): Response
    {
        $actor = $request->user();
        $decision = $request->attributes->get('permission_decision');
        $group = $request->json('group');

        if (! $actor instanceof User || ! $decision instanceof PermissionDecision) {
            throw new UnauthorizedException;
        }

        if (! is_string($group)) {
            throw ApiException::notFound();
        }

        $this->service->assertGroupReachable($group, $actor, $decision);

        return response()->json($stored, 201);
    }
}
