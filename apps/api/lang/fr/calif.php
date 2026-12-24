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
        'already_closed' => 'L\'évaluation est déjà clôturée.',
        'not_closed' => 'L\'évaluation n\'est pas clôturée.',
        'missing_grades' => 'Il manque :missing notes. Confirmez la clôture pour continuer.',
        'unpublished_evaluations' => 'Des évaluations de groupe ne sont pas encore clôturées ou publiées (ouvertes : :open ; clôturées non publiées : :unpublished).',
        'evaluation_closed' => 'L’évaluation est close : les notes ne peuvent plus être modifiées.',
        'has_dependents' => 'Suppression impossible : la période d’évaluation comporte des évaluations de groupe.',
        'scale_not_assigned' => 'Aucun barème de notation n’est attribué au cycle.',
        'scale_in_use' => 'Modification ou suppression impossible : des notes ou des évaluations de compétences ont déjà été attribuées avec ce barème.',
        'template_not_available' => 'Ce niveau d’enseignement n’a pas de modèle de compétences. Vous pouvez créer le catalogue manuellement.',
        'template_locale_missing' => 'Le modèle n’est pas disponible dans la langue principale de l’établissement (:locale). Rien n’a été importé.',
    ],
    'validation' => [
        'catalog_exists' => 'Un catalogue de compétences existe déjà pour ce niveau d’enseignement.',
        'scale_not_qualitative' => 'Le barème d’un catalogue de compétences doit être qualitatif.',
        'code_taken' => 'Un élément avec ce code existe déjà.',
        'reason_required' => 'Indiquez le motif de la réouverture.',
        'reason_invalid' => 'Le motif doit être un texte de 1 à 500 caractères.',
        'subject_not_in_group' => 'Le groupe ne suit pas cette matière.',
        'enrollment_not_in_group' => 'L’inscription n’est pas active dans ce groupe.',
        'unknown_field' => 'Champ non autorisé.',
        'duplicate_enrollment' => 'L’inscription figure plusieurs fois.',
        'grades_required' => 'Indiquez la liste des notes.',
        'too_many_items' => 'Vous ne pouvez pas envoyer plus de :max éléments à la fois.',
        'required' => 'Ce champ est obligatoire.',
        'components_required' => 'Indiquez la liste des éléments.',
        'components_not_applicable' => 'Les éléments pondérés ne sont utilisables qu’avec des barèmes numériques ou mixtes.',
        'weights_must_sum_100' => 'La somme des pondérations des éléments doit être égale à 100.',
        'component_not_in_class' => 'L’élément n’appartient pas à cette classe.',
        'name_invalid' => 'Le nom doit être un texte de 1 à 120 caractères.',
        'weight_invalid' => 'La pondération doit être un nombre entier compris entre 1 et 100.',
        'value_out_of_range' => 'La note est hors de l’intervalle du barème.',
        'decimal_precision_exceeded' => 'La note a plus de décimales que le barème n’en admet.',
        'value_not_in_scale' => 'La valeur n’appartient pas au barème.',
        'not_applicable_to_scale_type' => 'Ce champ ne correspond pas au type de barème.',
        'comment_invalid' => 'Le commentaire doit être un texte de 1 à 2000 caractères.',
        'view_too_large' => 'La vue est trop grande. Filtrez par matière ou par année scolaire.',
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
    'templates' => [
        'notice_regions' => 'Les communautés autonomes peuvent ajouter ou préciser des contenus : vérifiez-les avant de les utiliser.',
        'notice_unofficial' => 'Traduction non officielle.',
    ],
    'errors' => [
        'write_rate_limited' => 'Vous avez effectué trop de modifications. Réessayez dans :minutes minutes.',
    ],
];
