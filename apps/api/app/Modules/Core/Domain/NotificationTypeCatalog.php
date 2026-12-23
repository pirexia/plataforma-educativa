<?php

namespace App\Modules\Core\Domain;

/**
 * REQ-CORE-007, `ADR-079 §4.1.2`: catálogo en memoria de los tipos de aviso
 * declarados por los descriptores de módulo. No se persiste (`OPEN-COM-30`).
 */
interface NotificationTypeCatalog
{
    /**
     * @return list<NotificationTypeDescriptor>
     */
    public function all(): array;

    public function find(string $code): ?NotificationTypeDescriptor;

    /**
     * @throws UnknownNotificationTypeException `RN-COM-01`, `CA-COM-001`
     */
    public function get(string $code): NotificationTypeDescriptor;
}
