<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `CLAUDE.md §8`, `RSEC-OWASP-005` (issue #704): las cabeceras sin riesgo de romper nada, en toda respuesta. La CSP y
 * HSTS quedan fuera: la primera necesita su diseño y la segunda espera al certificado de producción. No pisa una cabecera
 * que la respuesta ya traiga.
 */
class SecurityHeaders
{
    private const HEADERS = [
        'X-Content-Type-Options' => 'nosniff',
        'X-Frame-Options' => 'DENY',
        'Referrer-Policy' => 'no-referrer',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        foreach (self::HEADERS as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        return $response;
    }
}
