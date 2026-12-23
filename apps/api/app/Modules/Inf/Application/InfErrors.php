<?php

namespace App\Modules\Inf\Application;

use App\Support\Api\ApiException;

/**
 * REQ-INF/api.md §9 (1.18-a1): errores propios. El `code` es a la vez la clave de su mensaje en `lang/*\/inf.php`
 * (`INV-009`); ningún `params` lleva nombres ni datos personales (`ADR-035 §5`).
 */
final class InfErrors
{
    /** `422` con un único código en `$field`. */
    public static function invalid(string $field, string $code): ApiException
    {
        return ApiException::validation([$field => [['code' => $code, 'message' => __($code), 'params' => []]]]);
    }

    /** `409` con un código `inf.conflict.*`. */
    public static function conflict(string $code): ApiException
    {
        return ApiException::conflict($code, [], ['conflict' => [['code' => $code, 'message' => __($code), 'params' => []]]]);
    }

    /** `404 curso.no_active_year` (mismo cuerpo que el que produce `curso`). */
    public static function noActiveYear(): ApiException
    {
        $key = 'curso.no_active_year';

        return ApiException::notFound($key, [], ['academic_year' => [['code' => $key, 'message' => __($key), 'params' => []]]]);
    }
}
