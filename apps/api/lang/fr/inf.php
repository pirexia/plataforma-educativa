<?php

// Textos del módulo Inf (REQ-INF, 1.18-a1; INV-009). Claves a añadir en los
// cuatro idiomas (es-ES, en, de, fr) a la vez: AR-12 comprueba la paridad.

return [
    'permissions' => [
        'resources' => [
            'ciclo_infantil' => 'Petite enfance 0-3',
            'agenda_infantil' => 'Cahier de liaison de la petite enfance',
        ],
    ],
    'conflict' => [
        'level_has_groups' => 'Impossible de retirer le marquage du niveau : il comporte des groupes avec une tranche d\'âge.',
        'age_band_in_use' => 'Impossible de modifier ou de retirer la tranche d’âge : le groupe a déjà des comptes rendus quotidiens.',
        'ratio_exceeded' => 'Le groupe :group_name ne peut pas accueillir plus d’élèves : capacité :capacity, effectif :occupancy.',
        'exception_not_open' => 'La dérogation a déjà été utilisée ou annulée.',
        'client_ref_reused' => 'Cet identifiant d’annotation a déjà été utilisé.',
    ],
    'validation' => [
        'academic_year_not_found' => 'L\'année scolaire est introuvable.',
        'education_level_not_found' => 'Le niveau est introuvable dans l\'année scolaire.',
        'group_not_found' => 'Le groupe est introuvable.',
        'level_not_first_cycle' => 'Seul un niveau de la petite enfance en régime privé peut être marqué comme premier cycle.',
        'level_already_marked' => 'Le niveau est déjà marqué comme premier cycle.',
        'cutoff_required' => 'Indiquez une date limite valide.',
        'cutoff_outside_academic_year' => 'La date limite doit être comprise dans l\'année scolaire.',
        'group_not_in_first_cycle' => 'Le groupe n\'appartient pas à un niveau de premier cycle.',
        'group_already_banded' => 'Le groupe a déjà une tranche d\'âge.',
        'age_band_invalid' => 'La tranche d\'âge n\'est pas valide.',
        'max_invalid' => 'Le nombre maximal d\'élèves par groupe doit être un entier égal ou supérieur à 1.',
        'legal_reference_required' => 'La référence réglementaire est obligatoire.',
        'rule_already_exists' => 'Une règle de taux d\'encadrement existe déjà pour cette tranche et cette année.',
        'text_invalid' => 'Le texte contient des caractères non autorisés.',
        'text_too_long' => 'Le texte est trop long.',
        'date_in_future' => 'La date ne peut pas être dans le futur.',
        'reference_required' => 'L’autorisation doit comporter une référence ou un numéro de dossier.',
        'issuing_body_required' => 'Indiquez l’organisme qui délivre l’autorisation.',
        'valid_from_required' => 'Indiquez une date de début valide.',
        'valid_until_invalid' => 'La date de fin n’est pas valide.',
        'validity_range_invalid' => 'La date de fin ne peut pas être antérieure à la date de début.',
        'state_invalid' => 'L’état n’est pas valide.',
        'justification_required' => 'La justification est obligatoire.',
        'group_not_banded' => "Le groupe n'a pas de tranche d'âge.",
        'date_invalid' => 'Indiquez une date valide.',
        'enrollment_not_found' => 'L’inscription est introuvable.',
        'daily_log_exists' => 'Un compte rendu existe déjà pour cet élève à cette date.',
        'enrollment_not_active_on_date' => 'L’élève n’a pas d’inscription active dans un groupe de la petite enfance à cette date.',
        'mood_invalid' => 'L’humeur n’est pas valide.',
        'no_changes' => 'Aucune modification n’a été indiquée.',
        'kind_invalid' => 'Le type d’annotation n’est pas valide.',
        'value_invalid' => 'La valeur n’est pas valide.',
        'field_not_allowed_for_kind' => 'Cette donnée ne correspond pas à ce type d’annotation.',
        'field_required_for_kind' => 'Cette donnée est obligatoire pour ce type d’annotation.',
        'sleep_minutes_invalid' => 'Les minutes de repos doivent être comprises entre 0 et 1440.',
        'client_ref_invalid' => 'L’identifiant de l’annotation n’est pas valide.',
        'field_not_editable' => 'Cette donnée ne peut pas être modifiée.',
        'entries_invalid' => 'Indiquez entre 1 et :max annotations.',
        'excluded_not_in_group' => 'Un élève exclu ne fait pas partie du groupe ce jour-là.',
    ],
    'errors' => [
        'read_rate_limited' => 'Vous avez dépassé la limite de consultations. Réessayez dans :minutes minutes.',
    ],
];
