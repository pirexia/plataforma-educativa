<?php

/*
 * REQ-CALIF (1.16-a T3a) [DERIVADA, patrón de `config/asistencia.php`].
 * `write_rate_limit`: límite de las escrituras de `calif`, por centro y usuario, contando todos los intentos.
 * `competency_templates` (1.16-c1, competencias-1.16-c.md §4): `path`, las plantillas publicadas del módulo;
 * `test_path`, sustitución **solo** en `local` y `testing` (`JsonCompetencyTemplateSource`), para E2E y Pest.
 */
return [
    'write_rate_limit' => ['attempts' => 300, 'decay_seconds' => 3600],
    'competency_templates' => [
        'path' => app_path('Modules/Calif/Infrastructure/CompetencyTemplates'),
        'test_path' => storage_path('app/competency-templates-test'),
    ],
];
