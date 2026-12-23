<?php

namespace App\Modules\Core\Domain;

/**
 * REQ-CORE-007, `RN-COM-05`, `datos.md §1.2`: motivo normalizado de una entrega
 * `omitido`.
 */
enum NotificationSkipReason: string
{
    case Preferencia = 'preferencia';
    case CategoriaNoPermitida = 'categoria_no_permitida';
    case SinDireccion = 'sin_direccion';
    case NoEntregable = 'no_entregable';
    case SinSuscripcion = 'sin_suscripcion';
    case UsuarioInactivo = 'usuario_inactivo';
    case Limite = 'limite';
    case CentroInactivo = 'centro_inactivo';
    case Caducado = 'caducado';
}
