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

    /**
     * `RN-COM-05`, `RN-COM-06`, `RN-COM-17`: categorías que el usuario y el centro pueden activar o desactivar. Las de
     * cuenta, urgente y obligación contractual o legal son fijas; la informativa o comercial está desactivada y sin
     * consentimiento registrado no se puede activar (`ADR-079 §4.7` regla 3).
     */
    public function isOptional(): bool
    {
        return $this === self::ServicioEducativo || $this === self::AdministracionPlataforma;
    }

    /** `ADR-079 §4.7`: valor de producto, sin preferencia del usuario ni del centro. */
    public function enabledByProduct(): bool
    {
        return $this !== self::InformativaComercial;
    }
}
