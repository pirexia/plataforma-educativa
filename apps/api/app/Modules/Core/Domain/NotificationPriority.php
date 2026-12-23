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
}
