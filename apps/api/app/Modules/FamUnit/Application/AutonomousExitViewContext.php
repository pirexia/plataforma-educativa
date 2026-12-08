<?php

namespace App\Modules\FamUnit\Application;

/**
 * REQ-PRL/api.md §8.9.1 (1.14c): los tutores que dieron las autorizaciones que se van a representar, precargados por lote por
 * el controlador. Se registra con `scoped`: solo dura la petición.
 */
final class AutonomousExitViewContext
{
    /** @var array<int, array{guardian: string, person_id: int}> por id de vínculo */
    public array $authorizers = [];
}
