<?php

namespace App\Modules\Core\Domain;

/**
 * REQ-CORE-007, `ADR-079 §4.3`: canales externos. El aviso en la aplicación no
 * es un canal de entrega: se crea siempre (`RN-COM-03`). `sms` está reservado y
 * ningún código lo produce.
 */
enum NotificationChannel: string
{
    case Email = 'email';
    case Push = 'push';
    case Sms = 'sms';
}
