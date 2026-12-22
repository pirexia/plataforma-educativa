<?php

namespace App\Modules\Asistencia\Http;

use App\Models\User;
use App\Modules\Asistencia\Application\AttendanceReadAudit;
use App\Modules\Asistencia\Application\AttendanceRollService;
use App\Modules\Asistencia\Http\Resources\AttendanceRollResource;
use App\Support\Api\ApiException;
use App\Support\Api\IdempotencyReplayer;
use App\Support\Authorization\PermissionDecision;
use Illuminate\Http\Request;
use Illuminate\Validation\UnauthorizedException;
use Symfony\Component\HttpFoundation\Response;

/**
 * `RN-ACAD-181`, `INV-008` (1.13-a2, revisión): el alta de un pase devuelve nombres de menores (lista guardada y marcas). La
 * respuesta guardada en `idempotency_keys` solo lleva el `public_id` del pase (sin nombres); al repetir la clave se vuelve a
 * leer con el ámbito y el curso legible de ESA petición (`findScoped`), así que un alcance retirado, un pase anulado o un curso
 * ya ilegible dan `404` en vez de la respuesta antigua.
 */
final class AttendanceRollIdempotencyReplayer implements IdempotencyReplayer
{
    public function __construct(
        private readonly AttendanceRollService $service,
        private readonly AttendanceReadAudit $readAudit,
    ) {}

    public function toStored(Request $request, Response $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true);

        return ['public_id' => is_array($decoded) ? ($decoded['public_id'] ?? null) : null];
    }

    public function replay(Request $request, array $stored): Response
    {
        $actor = $request->user();
        $decision = $request->attributes->get('permission_decision');

        if (! $actor instanceof User) {
            throw new UnauthorizedException;
        }

        if (! $decision instanceof PermissionDecision || ! is_string($stored['public_id'] ?? null)) {
            throw ApiException::notFound();
        }

        $roll = $this->service->findScoped($stored['public_id'], $decision, $actor);

        // Repetir la clave vuelve a leer el pase, quizá ya corregido por otra persona: es una lectura (`RN-ACAD-194`).
        $view = $this->service->present([$roll], true)[0];
        $this->readAudit->roll($roll, count($view['marks']));

        return (new AttendanceRollResource($view))
            ->response($request)
            ->setStatusCode(201)
            ->header('Location', url("/api/v1/attendance-rolls/{$roll->public_id}"));
    }
}
