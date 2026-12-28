<?php

// REQ-INF/operacion.md §1 (1.18-a2): configuración por despliegue (no por centro). Sin variables de entorno. Las longitudes
// se repiten como `CHECK` en la base de datos: si se amplían aquí, se amplía antes el `CHECK` (*expand*).

return [
    // `RN-INF-10`: días antes del fin desde los que la autorización administrativa está `proxima_a_caducar`.
    'authorization_expiry_warning_days' => 60,
    // `RN-INF-30` (1.18-b): lecturas auditadas por hora, por centro y usuario.
    'read_rate_limit' => 600,
    // funcional.md §13.5.2 punto 2 (1.18-d): días por plan de adaptación.
    'adaptation' => [
        'max_days' => 60,
    ],
    'bulk' => [
        // api.md §2: anotaciones por registro masivo.
        'max_entries' => 10,
    ],
    'text' => [
        'detail_max' => 500,
        'day_notes_max' => 2000,
        'evolution_max' => 2000,
        'justification_max' => 1000,
        'notes_max' => 2000,
        // 1.18-c: observación de un área y comentario global del informe.
        'observation_max' => 4000,
        'global_comment_max' => 4000,
        'return_reason_max' => 1000,
    ],
];
