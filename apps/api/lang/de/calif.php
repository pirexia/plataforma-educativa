<?php

// Textos del módulo Calif (ADR-056 §3.5, INV-009). Claves a añadir en los
// cuatro idiomas (es-ES, en, de, fr) a la vez: AR-12 comprueba la paridad.

return [
    'permissions' => [
        'resources' => [
            'configuracion_evaluacion' => 'Bewertungseinstellungen',
            'evaluacion' => 'Gruppenbewertungen',
            'calificacion' => 'Noten',
        ],
    ],
    'conflict' => [
        'has_dependents' => 'Löschen nicht möglich: Der Bewertungszeitraum hat Gruppenbewertungen.',
        'scale_not_assigned' => 'Der Bildungsstufe ist keine Notenskala zugeordnet.',
        'scale_in_use' => 'Ändern oder Löschen nicht möglich: Mit dieser Skala wurden bereits Noten vergeben.',
    ],
    'validation' => [
        'kind_invalid' => 'Die Art des Bewertungszeitraums ist ungültig.',
        'academic_period_required' => 'Ein Teilbewertungszeitraum benötigt einen Unterrichtszeitraum derselben Bildungsstufe.',
        'not_applicable' => 'Diese Art von Bewertungszeitraum erlaubt keinen Unterrichtszeitraum.',
        'evaluation_period_exists' => 'Ein gleichwertiger Bewertungszeitraum ist bereits vorhanden.',
        'assignment_exists' => 'Für diese Bildungsstufe und dieses Fach ist bereits eine Skala zugeordnet.',
        'subject_not_in_level' => 'Das Fach gehört nicht zu der Bildungsstufe.',
        'group_not_in_level' => 'Die Gruppe gehört nicht zur Bildungsstufe des Bewertungszeitraums.',
        'parent_not_found' => 'Das angegebene Element wurde nicht gefunden.',
        'parent_immutable' => 'Dieses Feld kann nicht geändert werden.',
        'academic_year_not_allowed' => 'Das Schuljahr wird nicht angegeben: Es wird vom übergeordneten Element übernommen.',
    ],
    'errors' => [
        'write_rate_limited' => 'Sie haben zu viele Änderungen vorgenommen. Versuchen Sie es in :minutes Minuten erneut.',
    ],
];
