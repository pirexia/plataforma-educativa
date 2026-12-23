<?php

namespace App\Modules\Core\Domain;

/**
 * REQ-CORE-007, `REQ-COM` `datos.md §1.2`: estado de una entrega por canal.
 */
enum NotificationDeliveryStatus: string
{
    case Pendiente = 'pendiente';
    case Enviado = 'enviado';
    case Entregado = 'entregado';
    case Rebotado = 'rebotado';
    case Queja = 'queja';
    case Fallido = 'fallido';
    case Omitido = 'omitido';
}
