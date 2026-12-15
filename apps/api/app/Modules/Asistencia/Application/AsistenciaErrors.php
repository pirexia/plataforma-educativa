<?php

namespace App\Modules\Asistencia\Application;

use App\Support\Api\ApiException;

/**
 * REQ-ACAD/asistencia.md §6.3: errores del módulo. El `code` de cada error es a la vez la clave de su mensaje en
 * `lang/*\/asistencia.php` (`asistencia.<grupo>.<código>`).
 */
final class AsistenciaErrors
{
    /**
     * `422` con un único código en `$field`.
     *
     * @param  array<string, scalar|list<string>>  $params
     */
    public static function invalid(string $field, string $code, array $params = []): ApiException
    {
        $flat = array_map(static fn ($v): string|int|float|bool => is_array($v) ? implode(', ', $v) : $v, $params);

        return ApiException::validation([$field => [['code' => $code, 'message' => __($code, $flat), 'params' => $params]]]);
    }

    /**
     * `409` con el código y los parámetros en `errors.<campo>[0]`.
     *
     * @param  array<string, mixed>  $params
     */
    public static function conflict(string $field, string $code, array $params = []): ApiException
    {
        $flat = [];

        foreach ($params as $key => $value) {
            // `dependents`: claves técnicas en `params` y sus nombres traducidos en el mensaje.
            $flat[$key] = is_scalar($value) ? $value : ($key === 'dependents' && is_array($value) ? implode(', ', array_map(static fn ($d): string => __("asistencia.dependents.{$d}"), $value)) : '');
        }

        return ApiException::conflict($code, $flat, [$field => [['code' => $code, 'message' => __($code, $flat), 'params' => $params]]]);
    }
}
