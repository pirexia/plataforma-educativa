<?php

namespace App\Modules\Auth\Domain;

/**
 * Vía con la que se abrió la sesión en curso, para quien tenga que dejar constancia de ella en una evidencia
 * (`ADR-082 §4.5`; primer consumidor, la validación de boletines de `calif`, 1.17-b1). `null` si la sesión no la
 * conserva (abierta antes de que se guardara) o no hay sesión: quien la exija pide volver a iniciar sesión.
 */
interface SessionLoginMethod
{
    /** Clave de sesión donde la deja `AuthenticatedSessionEstablisher`. */
    public const SESSION_KEY = 'pge_login_method';

    public function current(): ?LoginMethod;
}
