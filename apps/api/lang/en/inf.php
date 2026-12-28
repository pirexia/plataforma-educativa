<?php

// Textos del módulo Inf (REQ-INF, 1.18-a1; INV-009). Claves a añadir en los
// cuatro idiomas (es-ES, en, de, fr) a la vez: AR-12 comprueba la paridad.

return [
    'permissions' => [
        'resources' => [
            'ciclo_infantil' => 'Early childhood education 0-3',
            'agenda_infantil' => 'Infant daily report',
        ],
    ],
    'conflict' => [
        'level_has_groups' => 'The stage cannot be unmarked: it has groups with an age band.',
        'age_band_in_use' => 'The age band cannot be changed or removed: the group already has daily reports.',
        'ratio_exceeded' => 'Group :group_name cannot take more students: capacity :capacity, occupancy :occupancy.',
        'exception_not_open' => 'The exception has already been used or cancelled.',
        'client_ref_reused' => 'This entry identifier has already been used.',
    ],
    'validation' => [
        'academic_year_not_found' => 'The academic year was not found.',
        'education_level_not_found' => 'The stage was not found in the academic year.',
        'group_not_found' => 'The group was not found.',
        'level_not_first_cycle' => 'Only a privately funded early childhood stage can be marked as first cycle.',
        'level_already_marked' => 'The stage is already marked as first cycle.',
        'cutoff_required' => 'Enter a valid cut-off date.',
        'cutoff_outside_academic_year' => 'The cut-off date must be within the academic year.',
        'group_not_in_first_cycle' => 'The group does not belong to a first-cycle stage.',
        'group_already_banded' => 'The group already has an age band.',
        'age_band_invalid' => 'The age band is not valid.',
        'max_invalid' => 'The maximum number of pupils per group must be a whole number of 1 or more.',
        'legal_reference_required' => 'The regulatory reference is required.',
        'rule_already_exists' => 'A ratio rule already exists for this age band and year.',
        'text_invalid' => 'The text contains characters that are not allowed.',
        'text_too_long' => 'The text is too long.',
        'date_in_future' => 'The date cannot be in the future.',
        'reference_required' => 'The authorisation needs a reference or file number.',
        'issuing_body_required' => 'Enter the body that grants the authorisation.',
        'valid_from_required' => 'Enter a valid start date.',
        'valid_until_invalid' => 'The end date is not valid.',
        'validity_range_invalid' => 'The end date cannot be earlier than the start date.',
        'state_invalid' => 'The status is not valid.',
        'justification_required' => 'A justification is required.',
        'group_not_banded' => 'The group has no age band.',
        'date_invalid' => 'Enter a valid date.',
        'enrollment_not_found' => 'The enrolment was not found.',
        'daily_log_exists' => 'There is already a daily report for this pupil on that date.',
        'enrollment_not_active_on_date' => 'The pupil has no active enrolment in an early childhood group on that date.',
        'mood_invalid' => 'The mood is not valid.',
        'no_changes' => 'No changes were provided.',
        'kind_invalid' => 'The entry type is not valid.',
        'value_invalid' => 'The value is not valid.',
        'field_not_allowed_for_kind' => 'This field does not apply to this type of entry.',
        'field_required_for_kind' => 'This field is required for this type of entry.',
        'sleep_minutes_invalid' => 'Rest minutes must be between 0 and 1440.',
        'client_ref_invalid' => 'The entry identifier is not valid.',
        'field_not_editable' => 'This field cannot be changed.',
        'entries_invalid' => 'Provide between 1 and :max entries.',
        'excluded_not_in_group' => 'An excluded pupil is not in the group on that day.',
    ],
    'errors' => [
        'read_rate_limited' => 'You have exceeded the query limit. Try again in :minutes minutes.',
    ],
];
