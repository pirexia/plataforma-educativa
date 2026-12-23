<?php

namespace App\Modules\Inf\Http;

use App\Models\User;
use App\Modules\Inf\Application\InfantRatioExceptionService;
use App\Modules\Inf\Http\Resources\InfantRatioExceptionResource;
use App\Support\Api\ApiException;
use App\Support\Api\IdempotencyReplayer;
use Illuminate\Http\Request;
use Illuminate\Validation\UnauthorizedException;
use Symfony\Component\HttpFoundation\Response;

/**
 * REQ-INF/api.md §1.5, funcional.md §13.2.2 punto 9 (1.18-a2, `INV-008`): la justificación es texto libre que puede citar a un
 * menor, así que `idempotency_keys` solo guarda el `public_id` de la concesión; al repetir la clave se vuelve a leer con los
 * permisos y el curso legible de ESA petición.
 */
final class InfantRatioExceptionIdempotencyReplayer implements IdempotencyReplayer
{
    public function __construct(private readonly InfantRatioExceptionService $service) {}

    public function toStored(Request $request, Response $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true);

        return ['public_id' => is_array($decoded) ? ($decoded['public_id'] ?? null) : null];
    }

    public function replay(Request $request, array $stored): Response
    {
        $actor = $request->user();

        if (! $actor instanceof User) {
            throw new UnauthorizedException;
        }

        if (! is_string($stored['public_id'] ?? null)) {
            throw ApiException::notFound();
        }

        $grant = $this->service->find($stored['public_id'], $actor);
        $this->service->attachViews([$grant]);

        return (new InfantRatioExceptionResource($grant))
            ->response($request)
            ->setStatusCode(201)
            ->header('Location', url("/api/v1/infant-ratio-exceptions/{$grant->public_id}"));
    }
}
