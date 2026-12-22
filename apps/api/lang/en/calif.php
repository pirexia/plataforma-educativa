<?php

// Textos del módulo Calif (ADR-056 §3.5, INV-009). Claves a añadir en los
// cuatro idiomas (es-ES, en, de, fr) a la vez: AR-12 comprueba la paridad.

return [
    'permissions' => [
        'resources' => [
            'configuracion_evaluacion' => 'Assessment settings',
            'evaluacion' => 'Group assessments',
            'calificacion' => 'Grades',
        ],
    ],
    'conflict' => [
        'has_dependents' => 'It cannot be deleted: the assessment period has group assessments.',
        'scale_not_assigned' => 'The stage has no grading scale assigned.',
        'scale_in_use' => 'It cannot be changed or deleted: grades have already been given with this scale.',
    ],
    'validation' => [
        'kind_invalid' => 'The assessment period type is not valid.',
        'academic_period_required' => 'A term assessment period needs an academic term of the same stage.',
        'not_applicable' => 'This assessment period type does not take an academic term.',
        'evaluation_period_exists' => 'An equivalent assessment period already exists.',
        'assignment_exists' => 'A scale assignment already exists for this stage and subject.',
        'subject_not_in_level' => 'The subject does not belong to the stage.',
        'group_not_in_level' => 'The group does not belong to the stage of the assessment period.',
        'parent_not_found' => 'The referenced item was not found.',
        'parent_immutable' => 'This field cannot be changed.',
        'academic_year_not_allowed' => 'Do not send the academic year: it is taken from the parent item.',
    ],
    'errors' => [
        'write_rate_limited' => 'You have made too many changes. Try again in :minutes minutes.',
    ],
];
