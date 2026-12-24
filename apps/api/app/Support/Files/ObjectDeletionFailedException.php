<?php

namespace App\Support\Files;

use RuntimeException;

/**
 * El almacén no ha borrado el objeto (issue #912). Los discos van con `throw => false`: sin esto, una purga daba por
 * borrado un objeto con datos personales que seguía allí. No lleva la clave: acaba en registros (`ADR-068 §5.3`).
 */
class ObjectDeletionFailedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('El almacén no ha borrado el objeto.');
    }
}
