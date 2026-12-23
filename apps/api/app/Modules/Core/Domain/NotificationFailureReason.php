<?php

namespace App\Modules\Core\Domain;

/**
 * REQ-CORE-007, `datos.md §1.2`: motivo normalizado de un fallo de entrega.
 * Lista cerrada: nunca el texto del proveedor, que puede llevar la dirección.
 */
enum NotificationFailureReason: string
{
    case ProveedorNoDisponible = 'proveedor_no_disponible';
    case RechazoTemporal = 'rechazo_temporal';
    case RechazoPermanente = 'rechazo_permanente';
    case ErrorInterno = 'error_interno';
}
