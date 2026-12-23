<?php

namespace App\Modules\Calif\Application;

use App\Support\Api\ApiException;

/**
 * REQ-CALIF/api.md §8 (1.16-a): errores propios. El `code` es a la vez la clave de su mensaje en `lang/*\/calif.php`
 * (`INV-009`); ningún `params` lleva nombres, documentos ni valores (`ADR-035 §5`).
 */
final class CalifErrors
{
    /**
     * `422` con un único código en `$field`.
     *
     * @param  array<string, int|string>  $params
     */
    public static function invalid(string $field, string $code, array $params = []): ApiException
    {
        return ApiException::validation([$field => [['code' => $code, 'message' => __($code, $params), 'params' => $params]]]);
    }

    /**
     * `409` con un código `calif.conflict.*`.
     *
     * @param  array<string, int|string>  $params  recuentos; nunca datos de personas (`ADR-035 §5`)
     */
    public static function conflict(string $code, array $params = []): ApiException
    {
        return ApiException::conflict($code, $params, ['conflict' => [['code' => $code, 'message' => __($code, $params), 'params' => $params]]]);
    }

    /**
     * `RN-CALIF-13`: `409 calif.conflict.has_dependents`, con los nombres técnicos en `errors.dependents[0].params`.
     *
     * @param  list<string>  $dependents
     */
    public static function hasDependents(array $dependents): ApiException
    {
        $code = 'calif.conflict.has_dependents';

        return ApiException::conflict($code, [], ['dependents' => [['code' => $code, 'message' => __($code), 'params' => ['dependents' => $dependents]]]]);
    }

    /** `404 curso.no_active_year` (mismo cuerpo que el que produce `curso`). */
    public static function noActiveYear(): ApiException
    {
        $key = 'curso.no_active_year';

        return ApiException::notFound($key, [], ['academic_year' => [['code' => $key, 'message' => __($key), 'params' => []]]]);
    }
}
