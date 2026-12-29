<?php

namespace App\Support\Api;

use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * REQ-CORE-008, criterio 1 (`OPEN-CORE-15`, issue #258): «se registra el
 * intento». Con RLS la aplicación no sabe si un recurso es de otro centro o no
 * existe (ADR-033), así que se apunta en el log **todo** `404` de una ruta
 * pedida con un identificador, sin salir del contexto de tenant.
 *
 * Solo se escriben valores con forma de ULID (ADR-029): otros parámetros de
 * ruta o de consulta pueden ser secretos o datos personales. Los **nombres** de
 * los parámetros de consulta los elige el cliente, así que se filtran también
 * (un salto de línea partiría la entrada del log). Del cuerpo no se apunta nada.
 */
final class NotFoundAttemptLog
{
    public const MESSAGE = 'Recurso no encontrado por identificador';

    private const MAX_IDENTIFIERS = 10;

    public static function record(Request $request, ?string $requestId): void
    {
        $route = $request->route();

        if (! $route instanceof Route) {
            return;
        }

        $query = array_filter(
            $request->query->all(),
            static fn (int|string $key): bool => preg_match('/\A[a-z_]{1,40}\z/', (string) $key) === 1,
            ARRAY_FILTER_USE_KEY,
        );

        // La ruta manda sobre la consulta, y hay un tope para que una URL larga no engorde el log.
        $identifiers = array_slice(array_filter(
            array_merge($query, $route->parameters()),
            static fn (mixed $value): bool => is_string($value) && Str::isUlid($value),
        ), 0, self::MAX_IDENTIFIERS, preserve_keys: true);

        if ($identifiers === []) {
            return;
        }

        $tenants = app(TenantContext::class);

        // Si el log no se puede escribir, la respuesta sigue siendo `404`.
        rescue(static fn () => Log::notice(self::MESSAGE, [
            'request_id' => $requestId,
            'method' => $request->method(),
            'route' => $route->uri(),
            'identifiers' => $identifiers,
            'tenant_id' => $tenants->hasTenant() ? $tenants->tenantId() : null,
            // `hasUser()`: no se resuelve la sesión solo para escribir el log.
            'user' => Auth::hasUser() ? Auth::user()?->getAttribute('public_id') : null,
        ]), report: false);
    }
}
