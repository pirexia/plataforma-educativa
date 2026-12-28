<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `CLAUDE.md §8`, `RSEC-OWASP-005` (issues #704 y #677): las cabeceras sin riesgo de romper nada en toda respuesta, y en las
 * JSON además una CSP que no permite cargar ni enmarcar nada. La CSP de la SPA va en su nginx; HSTS espera al certificado
 * de producción. No pisa una cabecera que la respuesta ya traiga.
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

        // Solo JSON (incluido `application/problem+json`): una respuesta HTML de la API necesitaría su propia política.
        if (str_contains((string) $response->headers->get('Content-Type'), 'json') && ! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
        }

        return $response;
    }
}
