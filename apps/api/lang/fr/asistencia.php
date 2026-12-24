<?php

// Textos del módulo Asistencia (ADR-056 §3.5, INV-009). Claves a añadir en los
// cuatro idiomas (es-ES, en, de, fr) a la vez: AR-12 comprueba la paridad.

return [
    'permissions' => [
        'resources' => [
            'asistencia' => 'Assiduité : appels et marques',
            'configuracion_asistencia' => "Paramètres d'assiduité de l'établissement (seuil d'alertes)",
        ],
    ],

    'validation' => [
        'required' => 'Ce champ est obligatoire.',
        'invalid' => 'La valeur n\'est pas valide.',
        'roll_kind_conflict' => 'Ce groupe et cette date ont déjà des appels de l\'autre type : soit un appel journalier, soit des appels par séance, pas les deux.',
        'roll_outside_academic_year' => 'La date est en dehors de l\'année scolaire du groupe.',
        'roll_date_in_future' => 'Vous ne pouvez pas faire l\'appel d\'une date future.',
        'recorded_at_invalid' => 'L\'instant déclaré n\'est pas valide : il ne peut être ni futur ni antérieur à la date de l\'appel.',
        'session_not_on_date' => 'La séance de l\'emploi du temps ne correspond pas à ce groupe à cette date.',
        'parent_not_found' => 'L\'élément indiqué n\'existe pas.',
        'parent_immutable' => 'Le groupe, la date et la séance d\'un appel ne peuvent pas être modifiés ; annulez l\'appel et créez-en un nouveau.',
        'academic_year_not_allowed' => 'L\'année scolaire n\'est pas indiquée : elle est fixée par le groupe.',
        'enrollment_not_in_roll_group' => 'L\'inscription indiquée ne figure pas dans la liste de l\'appel.',
        'mark_type_invalid' => 'Le type de marque n\'est pas valide : utilisez absence ou retard.',
        'marks_duplicated' => 'Une inscription apparaît plusieurs fois parmi les marques.',
        'marks_too_many' => 'Il y a trop de marques (maximum :max).',
        'mark_justified' => 'Une marque justifiée ne peut être ni retirée ni modifiée ; retirez d\'abord la justification.',
        'day_sheet_too_large' => 'La feuille du jour compte trop d’entrées (maximum :max).',
        'justification_range_invalid' => 'La période de la justification n’est pas valide : « jusqu’au » ne peut pas précéder « à partir du » ni dépasser :max jours.',
        'range_outside_academic_year' => 'La période sort de l’année scolaire du groupe.',
        'threshold_invalid' => 'Le seuil doit être un nombre entier compris entre :min et :max, ou vide pour désactiver les alertes.',
    ],
    'conflict' => [
        'roll_exists' => 'Un appel existe déjà pour ce groupe, cette date et cette séance.',
        'roll_version_conflict' => 'L\'appel a été modifié par une autre personne ; vérifiez son état actuel.',
        'has_dependents' => 'L\'appel ne peut pas être annulé : il a des données dépendantes (:dependents).',
    ],
    'dependents' => [
        'attendance_justifications' => 'justifications d\'assiduité',
    ],
    'errors' => [
        'roll_write_rate_limited' => 'Trop d’appels envoyés. Réessayez dans :minutes minutes.',
        'justification_rate_limited' => 'Trop de justifications envoyées. Réessayez dans :minutes minutes.',
    ],
    'staff' => [
        'removed' => 'Utilisateur désactivé',
    ],
    'notifications' => [
        'faltas_sin_justificar' => [
            'subject' => 'Absences non justifiées',
            'title' => 'Absences non justifiées de :alumno',
            'body' => ':alumno cumule :faltas absences non justifiées pour cette année scolaire. Si l’une d’elles est justifiée ou si vous pensez qu’il y a une erreur, veuillez contacter l’établissement.',
        ],
    ],
];
