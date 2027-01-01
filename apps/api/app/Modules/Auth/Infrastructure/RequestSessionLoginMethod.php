<?php

namespace App\Modules\Auth\Infrastructure;

use App\Modules\Auth\Domain\LoginMethod;
use App\Modules\Auth\Domain\SessionLoginMethod;

/** La vía guardada en la sesión de la petición en curso. */
final class RequestSessionLoginMethod implements SessionLoginMethod
{
    public function current(): ?LoginMethod
    {
        $request = request();

        return $request->hasSession() ? LoginMethod::tryFrom((string) $request->session()->get(self::SESSION_KEY)) : null;
    }
}
