<?php

namespace App\Modules\Core\Domain;

/**
 * REQ-CORE-007, `ADR-079 §4.8`, `RN-COM-10`: prioridad de un tipo de aviso
 * (decide la cola).
 */
enum NotificationPriority: string
{
    case Urgente = 'urgente';
    case Normal = 'normal';
    case Masiva = 'masiva';

    /** `RN-COM-10`, `funcional.md §12.3`: cola del `worker` para esta prioridad. */
    public function queue(): string
    {
        return match ($this) {
            self::Urgente => 'notify-urgent',
            self::Normal => 'notify',
            self::Masiva => 'notify-bulk',
        };
    }
}
