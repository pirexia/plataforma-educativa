<?php

namespace App\Modules\FamUnit\Http\Middleware;

use App\Models\User;
use App\Modules\FamUnit\Application\FamUnitRateLimit;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Issue #470: aplica `FamUnitRateLimit` a las rutas del módulo, antes de la comprobación de permiso, para que las
 * peticiones denegadas o inexistentes también cuenten.
 */
final class ThrottleFamUnitRequests
{
    public function __construct(private readonly FamUnitRateLimit $limit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            $this->limit->hit($user);
        }

        return $next($request);
    }
}
