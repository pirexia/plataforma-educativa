<?php

namespace App\Support\Files;

use Carbon\CarbonInterface;

/**
 * Almacén de objetos del centro en curso (`ADR-076 §3.3`, REQ-CORE/almacen-objetos.md §3). Los módulos dependen de esta
 * interfaz, nunca de la implementación (`RNF-MANT-007`).
 *
 * `INV-001`: ningún método recibe el centro ni un prefijo; salen de `TenantContext` y, sin centro en curso, toda operación
 * falla sin tocar el disco. Quien lee, firma o borra entrega la clave completa que guardó, y una clave que no cuelgue del
 * prefijo del centro en curso se rechaza con `ForeignObjectKeyException` (`RN-STO-03`). No hay borrado masivo ni listado
 * fuera de un área (`RN-STO-04`).
 */
interface TenantObjectStore
{
    /** Escribe `$contents` en el área y devuelve la clave del objeto. */
    public function put(string $area, string $contents, string $extension): string;

    /** URL firmada de caducidad corta, recortada al máximo global. Se genera en cada respuesta y no se cachea. */
    public function temporaryUrl(string $key, CarbonInterface $expiresAt): string;

    public function exists(string $key): bool;

    /** Contenido del objeto, o `null` si no existe. */
    public function get(string $key): ?string;

    /** Instante (marca de tiempo Unix) de la última modificación. */
    public function lastModified(string $key): int;

    /**
     * @throws ForeignObjectKeyException si la clave no es del centro en curso
     * @throws ObjectDeletionFailedException si el almacén no lo borra; borrar un objeto que ya no está no es un fallo
     */
    public function delete(string $key): void;

    /**
     * Claves de un área del centro en curso, sin subcarpetas.
     *
     * @return list<string>
     */
    public function keysIn(string $area): array;
}
