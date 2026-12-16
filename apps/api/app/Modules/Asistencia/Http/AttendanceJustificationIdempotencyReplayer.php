<?php

namespace App\Modules\Asistencia\Http;

use App\Support\Api\ApiException;
use App\Support\Api\IdempotencyReplayer;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `RN-ACAD-184`, `ADR-038 §8` (1.13-b, revisión de seguridad): al registrar un `IdempotencyReplayer` la clave del alta de
 * justificaciones queda acotada por usuario (otro usuario con la misma clave y cuerpo hace su propio intento y no recibe el
 * resultado ajeno). Solo se guarda el recuento (`justified`), nunca datos de menores; la repetición devuelve ese recuento.
 */
final class AttendanceJustificationIdempotencyReplayer implements IdempotencyReplayer
{
    public function toStored(Request $request, Response $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true);

        return ['justified' => is_array($decoded) && is_int($decoded['justified'] ?? null) ? $decoded['justified'] : 0];
    }

    public function replay(Request $request, array $stored): Response
    {
        if (! is_int($stored['justified'] ?? null)) {
            throw ApiException::notFound();
        }

        return response()->json(['justified' => $stored['justified']]);
    }
}
