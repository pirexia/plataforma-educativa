<?php

namespace App\Modules\Core\Domain;

/**
 * REQ-CORE-007, `RN-COM-08`: un parámetro del texto de un tipo de aviso, con
 * las dos marcas que la regla necesita.
 */
final class NotificationParameterDescriptor
{
    public function __construct(
        public readonly string $name,
        public readonly bool $student = false,
        public readonly bool $specialCategory = false,
    ) {}
}
