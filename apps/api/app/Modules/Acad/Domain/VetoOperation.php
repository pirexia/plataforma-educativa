<?php

namespace App\Modules\Acad\Domain;

/**
 * RN-ACAD-63, RN-ACAD-77 (1.16-a): operación sobre un período lectivo o una escala referenciados que otro módulo puede
 * vetar.
 */
enum VetoOperation: string
{
    case Deletion = 'deletion';
    case Update = 'update';
}
