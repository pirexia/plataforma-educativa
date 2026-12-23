<?php

// REQ-SEED: mensajes de consola del generador de datos sintéticos (solo entornos de desarrollo y pruebas).
return [
    'guard' => [
        'environment' => 'El generador de datos sintéticos no se ejecuta en el entorno «:environment». Entornos permitidos: :allowed.',
        'non_synthetic' => 'Hay :count centro(s) sin la marca de sintético: :slugs. El generador no escribe nada mientras existan.',
    ],
];
