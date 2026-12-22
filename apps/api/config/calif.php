<?php

/*
 * REQ-CALIF (1.16-a T3a) [DERIVADA, patrón de `config/asistencia.php`].
 * `write_rate_limit`: límite de las escrituras de `calif`, por centro y usuario, contando todos los intentos.
 */
return [
    'write_rate_limit' => ['attempts' => 300, 'decay_seconds' => 3600],
];
