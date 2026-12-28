<?php

/*
 * REQ-CALIF (1.16-a T3a) [DERIVADA, patrón de `config/asistencia.php`].
 * `write_rate_limit`: límite de las escrituras de `calif`, por centro y usuario, contando todos los intentos.
 * `competency_templates` (1.16-c1, competencias-1.16-c.md §4): `path`, las plantillas publicadas del módulo;
 * `test_path`, sustitución **solo** en `local` y `testing` (`JsonCompetencyTemplateSource`), para E2E y Pest.
 */
return [
    'write_rate_limit' => ['attempts' => 300, 'decay_seconds' => 3600],
    // 1.17-a: URL firmada del boletín; emisión sin progreso que se da por huérfana (P7, se ajusta con la medición de T3) y
    // edad mínima de un PDF sin fila para que el barrido lo borre (P4).
    'report_cards' => ['signed_url_ttl_minutes' => 5, 'stale_run_minutes' => 120, 'orphan_grace_hours' => 24,
        // #1061: cupo de descargas por centro y usuario; un logotipo que tarde al menos `slow_logo_seconds` en fallar en el
        // último intento se quita (el servicio `pdf` corta a los 60 s).
        'download_rate_limit' => ['attempts' => 300, 'decay_seconds' => 3600], 'slow_logo_seconds' => 30],
    'competency_templates' => [
        'path' => app_path('Modules/Calif/Infrastructure/CompetencyTemplates'),
        'test_path' => storage_path('app/competency-templates-test'),
    ],
];
