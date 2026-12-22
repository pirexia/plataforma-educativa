<?php

// Textos del módulo Calif (ADR-056 §3.5, INV-009). Claves a añadir en los
// cuatro idiomas (es-ES, en, de, fr) a la vez: AR-12 comprueba la paridad.

return [
    'permissions' => [
        'resources' => [
            'configuracion_evaluacion' => 'Paramètres de l\'évaluation',
            'evaluacion' => 'Évaluations de groupe',
            'calificacion' => 'Notes',
        ],
    ],
    'conflict' => [
        'has_dependents' => 'Suppression impossible : la période d’évaluation comporte des évaluations de groupe.',
        'scale_not_assigned' => 'Aucun barème de notation n’est attribué au cycle.',
        'scale_in_use' => 'Modification ou suppression impossible : des notes ont déjà été attribuées avec ce barème.',
    ],
    'validation' => [
        'kind_invalid' => 'Le type de période d’évaluation n’est pas valide.',
        'academic_period_required' => 'Une période d’évaluation intermédiaire nécessite une période scolaire du même cycle.',
        'not_applicable' => 'Ce type de période d’évaluation n’admet pas de période scolaire.',
        'evaluation_period_exists' => 'Une période d’évaluation équivalente existe déjà.',
        'assignment_exists' => 'Un barème est déjà attribué à ce cycle et à cette matière.',
        'subject_not_in_level' => 'La matière n’appartient pas au cycle.',
        'group_not_in_level' => 'Le groupe n’appartient pas au cycle de la période d’évaluation.',
        'parent_not_found' => 'L’élément indiqué est introuvable.',
        'parent_immutable' => 'Ce champ ne peut pas être modifié.',
        'academic_year_not_allowed' => 'N’indiquez pas l’année scolaire : elle est celle de l’élément parent.',
    ],
    'errors' => [
        'write_rate_limited' => 'Vous avez effectué trop de modifications. Réessayez dans :minutes minutes.',
    ],
];
