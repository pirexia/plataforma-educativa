<?php

namespace App\Support\Api;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Opcional por endpoint idempotente (`RequireIdempotencyKey`, `ADR-038 §8`): un endpoint cuya respuesta lleva datos personales no
 * guarda el cuerpo en `idempotency_keys.response_body`. Guarda solo una referencia (`toStored()`) y, al repetir la clave, rehace
 * la respuesta con el alcance y los permisos de ESA petición (`replay()`). Se registra en el contenedor con la clave
 * `idempotency.replayer.<endpoint>`; los endpoints sin registro conservan el comportamiento anterior (cuerpo guardado tal cual).
 */
interface IdempotencyReplayer
{
    /**
     * Referencia mínima (sin datos personales) de una respuesta de éxito (< 300).
     *
     * @return array<string, mixed>
     */
    public function toStored(Request $request, Response $response): array;

    /**
     * Respuesta de éxito rehecha a partir de la referencia; lanza `ApiException` (p. ej. `404`) si el actor ya no la alcanza.
     *
     * @param  array<string, mixed>  $stored
     */
    public function replay(Request $request, array $stored): Response;
}
