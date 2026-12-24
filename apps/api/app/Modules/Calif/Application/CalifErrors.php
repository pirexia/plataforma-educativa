<?php

namespace App\Modules\Calif\Application;

use App\Support\Api\ApiException;

/**
 * REQ-CALIF/api.md §8 (1.16-a): errores propios. El `code` es a la vez la clave de su mensaje en `lang/*\/calif.php`
 * (`INV-009`); ningún `params` lleva nombres, documentos ni valores (`ADR-035 §5`).
 */
final class CalifErrors
{
    /** Tope de errores `unknown_field` por petición y longitud de la clave ecoada: es entrada arbitraria (issue #1047). */
    public const MAX_UNKNOWN_FIELD_ERRORS = 5;

    private const MAX_ECHOED_KEY_LENGTH = 40;

    /**
     * Claves de `$item` que no están en `$known`, acotadas en número (acumulado en `$reported`) y en longitud.
     *
     * @param  array<array-key, mixed>  $item
     * @param  list<string>  $known
     * @return list<string>
     */
    public static function unknownKeys(array $item, array $known, int &$reported): array
    {
        $echoed = [];

        foreach (array_keys($item) as $key) {
            if ($reported >= self::MAX_UNKNOWN_FIELD_ERRORS) {
                break;
            }

            if (! in_array((string) $key, $known, true)) {
                $echoed[] = mb_substr((string) $key, 0, self::MAX_ECHOED_KEY_LENGTH);
                $reported++;
            }
        }

        return $echoed;
    }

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
