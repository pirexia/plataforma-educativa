<?php

/*
 * REQ-ACAD/asistencia.md §6.1 y §11.4 (1.13-a2 T2, `RN-ACAD-181` C5): configuración del módulo `asistencia`.
 *
 * `roll_write_rate_limit`: límite del alta de un pase (`POST /attendance-rolls`), por centro y usuario, contando todos los
 * intentos (también los rechazados por ámbito o validación) para que el alta no sirva de sondeo de grupos o sesiones ajenos
 * (`ADR-044 §4.2`). Al agotarse: `429 too-many-requests` con `Retry-After`. Valor por defecto [DERIVADA]: sobra para una
 * jornada (~8 pases, una cola sin conexión de varios días) y frena a una cuenta comprometida; revisable.
 *
 * `justification_rate_limit` (1.13-b T2) [DERIVADA, mismo patrón]: justificar un intervalo y retirar una justificación, por centro y
 * usuario, contando todos los intentos (también los `404` y `422`). Una persona de secretaría justifica de golpe a los alumnos de
 * una jornada o de una semana; 120 por hora sobra y frena una cuenta que sondee matrículas ajenas.
 */
return [
    'roll_write_rate_limit' => ['attempts' => 300, 'decay_seconds' => 3600],
    'justification_rate_limit' => ['attempts' => 120, 'decay_seconds' => 3600],
];
