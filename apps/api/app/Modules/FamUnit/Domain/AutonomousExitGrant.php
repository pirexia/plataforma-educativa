<?php

namespace App\Modules\FamUnit\Domain;

/**
 * REQ-PRL/funcional.md «Paso 1.14c», `RN-PRL-28`: el alumno puede salir solo ahora, respaldado por esta autorización. Solo el
 * id interno (la referencia de evidencia que guarda quien registra la salida): sin datos personales.
 */
final class AutonomousExitGrant
{
    public function __construct(public readonly int $authorizationId) {}
}
