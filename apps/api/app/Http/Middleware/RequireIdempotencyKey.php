<?php

namespace App\Http\Middleware;

use App\Models\IdempotencyKey;
use App\Support\Api\ApiException;
use App\Support\Api\IdempotencyReplayer;
use App\Support\Api\ProblemResponseFactory;
use Closure;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * ADR-038 §8: primitiva transversal de idempotencia — `datos.md §A.5`
 * insiste en que `idempotency_keys` no es de `REQ-CORE`, así que este
 * middleware vive en `app/Http/Middleware`, no en el módulo, para que
 * cualquier módulo futuro con una escritura idempotente lo reutilice
 * declarando `->middleware('idempotent:mi-modulo.mi-accion')` sin
 * importar nada de Core (`INV-007`).
 *
 * `$endpoint` es el identificador estable que exige ADR-038 §8.3 (p. ej.
 * `user-imports.execute`), no la ruta con parámetros.
 */
class RequireIdempotencyKey
{
    public function handle(Request $request, Closure $next, string $endpoint): Response
    {
        $key = $request->header('Idempotency-Key');

        if ($key === null || $key === '') {
            throw ApiException::malformed('core.idempotency.missing');
        }

        if (! Str::isUlid($key)) {
            throw ApiException::malformed('core.idempotency.malformed');
        }

        $bodyHash = hash('sha256', $request->getContent());

        $replayer = app()->bound("idempotency.replayer.{$endpoint}") ? app("idempotency.replayer.{$endpoint}") : null;
        $replayer = $replayer instanceof IdempotencyReplayer ? $replayer : null;

        // #558: la clave se acota siempre por usuario. El cuerpo guardado puede llevar datos personales de menores, así que otro
        // usuario del mismo centro con la misma clave hace su propio intento en vez de recibir la réplica.
        $userId = $request->user()?->getAuthIdentifier();
        $scoped = $userId === null ? $endpoint : "{$endpoint}#u{$userId}";

        $existing = IdempotencyKey::query()
            ->where('endpoint', $scoped)
            ->where('idempotency_key', $key)
            ->first();

        // Registros sin acotar escritos antes del despliegue (24 h, CLAUDE.md §9): solo valen para quien los creó.
        if ($existing === null && $userId !== null) {
            $existing = IdempotencyKey::query()
                ->where('endpoint', $endpoint)
                ->where('idempotency_key', $key)
                ->where('created_by', $userId)
                ->first();
        }

        if ($existing !== null) {
            return $this->replay($request, $existing, $bodyHash, $replayer);
        }

        return $this->processFirstAttempt($request, $next, $scoped, $key, $bodyHash, $replayer);
    }

    private function replay(Request $request, IdempotencyKey $existing, string $bodyHash, ?IdempotencyReplayer $replayer): Response
    {
        if ($existing->request_body_hash !== $bodyHash) {
            throw ApiException::conflict('core.idempotency.body_mismatch');
        }

        if ($existing->status === 'en_curso') {
            throw ApiException::conflict('core.idempotency.in_progress');
        }

        if ($replayer !== null && (int) $existing->response_status < 300) {
            $response = $replayer->replay($request, (array) $existing->response_body);
            $response->headers->set('Idempotency-Replayed', 'true');

            return $response;
        }

        return response()->json($existing->response_body, (int) $existing->response_status, [
            'Idempotency-Replayed' => 'true',
        ]);
    }

    private function processFirstAttempt(Request $request, Closure $next, string $endpoint, string $key, string $bodyHash, ?IdempotencyReplayer $replayer): Response
    {
        try {
            $record = IdempotencyKey::create([
                'endpoint' => $endpoint,
                'idempotency_key' => $key,
                'request_body_hash' => $bodyHash,
                'status' => 'en_curso',
                'expires_at' => now()->addHours(24),
            ]);
        } catch (QueryException $e) {
            // Cerrojo del índice único (ADR-038 §8.2): dos peticiones
            // concurrentes con la misma clave. La que pierde la carrera de
            // inserción recibe el mismo 409 que "en_curso".
            throw ApiException::conflict('core.idempotency.in_progress');
        }

        try {
            $response = $next($request);
        } catch (ApiException $e) {
            $rendered = ProblemResponseFactory::render($e, $request);
            $this->store($record, $rendered, null, $request);

            throw $e;
        } catch (Throwable $e) {
            // Un fallo no controlado no es un resultado determinista que
            // deba reproducirse en el reintento: se libera la clave para
            // que una nueva petición pueda volver a intentarlo.
            $record->forceDelete();

            throw $e;
        }

        $this->store($record, $response, $replayer, $request);

        return $response;
    }

    private function store(IdempotencyKey $record, Response $response, ?IdempotencyReplayer $replayer, Request $request): void
    {
        // #935: un 5xx es un fallo transitorio, no un resultado: se libera la clave (como con una excepción no
        // controlada) para que el reintento vuelva a ejecutarse en vez de recibir el mismo error durante 24 h.
        if ($response->getStatusCode() >= 500) {
            $record->forceDelete();

            return;
        }

        $content = $response->getContent();
        $body = $content !== false && $content !== '' ? json_decode($content, true) : null;

        if ($replayer !== null && $response->getStatusCode() < 300) {
            $body = $replayer->toStored($request, $response);
        }

        $record->update([
            'status' => 'completado',
            'response_status' => $response->getStatusCode(),
            'response_body' => $body,
        ]);
    }
}
