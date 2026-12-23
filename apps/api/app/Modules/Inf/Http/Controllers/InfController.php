<?php

namespace App\Modules\Inf\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\UnauthorizedException;

/** Base de los controladores de `inf`. Las rutas ya llevan `permission:` (que responde `401` sin sesión). */
abstract class InfController extends Controller
{
    protected function actor(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User) {
            throw new UnauthorizedException;
        }

        return $user;
    }
}
