<?php

namespace App\Modules\Auth\Http;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;

/**
 * Destino de la SPA tras un *callback* de identidad externa (Google, OIDC, SAML).
 *
 * En producción y *staging* SPA y API comparten origen (`ADR-028`) y la URL es
 * **relativa** (`RN-AUTH-93`). El entorno de desarrollo de `ADR-030` las sirve
 * en puertos distintos (issue #141): solo en `local`/`testing`, y solo si se
 * declara `AUTH_SPA_DEV_PORT`, se construye con el mismo host de la petición
 * (el del centro, ya validado por `ResolveTenant`) y ese puerto. Nunca se toma
 * un host de la configuración ni de la entrada del usuario.
 */
final class SpaRedirect
{
    public static function to(Request $request, string $path): RedirectResponse
    {
        $port = config('auth-local.spa_dev_port');

        if ($port === null || ! App::environment(['local', 'testing'])) {
            return redirect()->to($path);
        }

        return redirect()->away($request->getScheme().'://'.$request->getHost().':'.$port.$path);
    }
}
