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
        'already_closed' => 'The evaluation is already closed.',
        'not_closed' => 'The evaluation is not closed.',
        'missing_grades' => ':missing grades are missing. Confirm the closure to continue.',
        'unpublished_evaluations' => 'There are group evaluations not yet closed or published (open: :open; closed but unpublished: :unpublished).',
        'evaluation_closed' => 'The assessment is closed and grades cannot be changed.',
        'has_dependents' => 'It cannot be deleted: the assessment period has group assessments.',
        'scale_not_assigned' => 'The stage has no grading scale assigned.',
        'scale_in_use' => 'It cannot be changed or deleted: grades or competency assessments have already been given with this scale.',
        'template_not_available' => 'This stage has no competency template. You can create the catalogue by hand.',
        'template_locale_missing' => 'The template is not available in the school’s main language (:locale). Nothing has been imported.',
    ],
    'validation' => [
        'catalog_exists' => 'There is already a competency catalogue for this stage.',
        'scale_not_qualitative' => 'The scale of a competency catalogue must be qualitative.',
        'code_taken' => 'There is already an item with this code.',
        'reason_required' => 'Enter the reason for reopening.',
        'reason_invalid' => 'The reason must be text between 1 and 500 characters.',
        'subject_not_in_group' => 'The group does not take this subject.',
        'enrollment_not_in_group' => 'The enrolment is not active in this group.',
        'unknown_field' => 'Field not allowed.',
        'duplicate_enrollment' => 'The enrolment appears more than once.',
        'grades_required' => 'Send the list of grades.',
        'too_many_items' => 'No more than :max items are allowed at once.',
        'required' => 'This field is required.',
        'components_required' => 'Provide the list of components.',
        'components_not_applicable' => 'Weighted components can only be used with numeric or mixed scales.',
        'weights_must_sum_100' => 'The component weights must add up to 100.',
        'component_not_in_class' => 'The component does not belong to this class.',
        'name_invalid' => 'The name must be text between 1 and 120 characters.',
        'weight_invalid' => 'The weight must be a whole number between 1 and 100.',
        'value_out_of_range' => 'The mark is outside the range of the scale.',
        'decimal_precision_exceeded' => 'The mark has more decimals than the scale allows.',
        'value_not_in_scale' => 'The value does not belong to the scale.',
        'not_applicable_to_scale_type' => 'This field does not apply to the scale type.',
        'comment_invalid' => 'The comment must be text between 1 and 2000 characters.',
        'view_too_large' => 'The view is too large. Filter by subject or academic year.',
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
    'templates' => [
        'notice_regions' => 'Autonomous communities may add or specify content: review it before using it.',
        'notice_unofficial' => 'Unofficial translation.',
    ],
    'errors' => [
        'write_rate_limited' => 'You have made too many changes. Try again in :minutes minutes.',
    ],
];
