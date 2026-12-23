<?php

// REQ-INF/operacion.md §1 (1.18-a2): configuración por despliegue (no por centro). Sin variables de entorno. Las longitudes
// se repiten como `CHECK` en la base de datos: si se amplían aquí, se amplía antes el `CHECK` (*expand*).

return [
    // `RN-INF-10`: días antes del fin desde los que la autorización administrativa está `proxima_a_caducar`.
    'authorization_expiry_warning_days' => 60,
    'text' => [
        'justification_max' => 1000,
        'notes_max' => 2000,
    ],
];
