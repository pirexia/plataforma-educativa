<?php

/*
 * REQ-ACAD/asistencia.md §6.1 y §11.4 (1.13-a2 T2, `RN-ACAD-181` C5): configuración del módulo `asistencia`.
 *
 * `roll_write_rate_limit`: límite del alta de un pase (`POST /attendance-rolls`), por centro y usuario, contando todos los
 * intentos (también los rechazados por ámbito o validación) para que el alta no sirva de sondeo de grupos o sesiones ajenos
 * (`ADR-044 §4.2`). Al agotarse: `429 too-many-requests` con `Retry-After`. Valor por defecto [DERIVADA]: sobra para una
 * jornada (~8 pases, una cola sin conexión de varios días) y frena a una cuenta comprometida; revisable.
 */
return [
    'roll_write_rate_limit' => ['attempts' => 300, 'decay_seconds' => 3600],
];
