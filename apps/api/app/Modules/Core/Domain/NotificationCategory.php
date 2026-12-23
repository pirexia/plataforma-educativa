<?php

namespace App\Modules\Core\Domain;

/**
 * REQ-CORE-007, `ADR-079 §4.7`, `REQ-COM` `RN-COM-02`, `RN-COM-17`: categoría
 * de un tipo de aviso. La declara el módulo dueño del tipo; el centro no la
 * reclasifica. Los mismos valores están en el `CHECK` de `notifications`.
 */
enum NotificationCategory: string
{
    case SeguridadCuenta = 'seguridad_cuenta';
    case Urgente = 'urgente';
    case ObligacionContractualLegal = 'obligacion_contractual_legal';
    case ServicioEducativo = 'servicio_educativo';
    case AdministracionPlataforma = 'administracion_plataforma';
    case InformativaComercial = 'informativa_comercial';
}
