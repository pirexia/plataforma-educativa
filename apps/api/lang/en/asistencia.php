<?php

// Textos del módulo Asistencia (ADR-056 §3.5, INV-009). Claves a añadir en los
// cuatro idiomas (es-ES, en, de, fr) a la vez: AR-12 comprueba la paridad.

return [
    'permissions' => [
        'resources' => [
            'asistencia' => 'Attendance: roll calls and marks',
            'configuracion_asistencia' => 'Attendance settings of the school (alert threshold)',
        ],
    ],

    'validation' => [
        'required' => 'This field is required.',
        'invalid' => 'The value is not valid.',
        'roll_kind_conflict' => 'This group and date already have rolls of the other kind: either one daily roll or session rolls, not both.',
        'roll_outside_academic_year' => 'The date is outside the group\'s academic year.',
        'roll_date_in_future' => 'You cannot take attendance for a future date.',
        'recorded_at_invalid' => 'The declared time is not valid: it cannot be in the future or before the roll date.',
        'session_not_on_date' => 'The timetable session does not belong to this group on this date.',
        'parent_not_found' => 'The given item does not exist.',
        'parent_immutable' => 'A roll\'s group, date and session cannot be changed; cancel the roll and create a new one.',
        'academic_year_not_allowed' => 'The academic year is not given: the group sets it.',
        'enrollment_not_in_roll_group' => 'The given enrolment is not in the roll\'s list.',
        'mark_type_invalid' => 'The mark type is not valid: use absence or late arrival.',
        'marks_duplicated' => 'An enrolment appears more than once among the marks.',
        'marks_too_many' => 'There are too many marks (maximum :max).',
        'mark_justified' => 'An excused mark cannot be removed or changed; remove the excuse first.',
        'day_sheet_too_large' => 'The day sheet has too many entries (maximum :max).',
        'justification_range_invalid' => 'The justification range is not valid: “to” cannot be earlier than “from” nor exceed :max days.',
        'range_outside_academic_year' => 'The range falls outside the academic year of the group.',
        'threshold_invalid' => 'The threshold must be a whole number between :min and :max, or empty to turn alerts off.',
    ],
    'conflict' => [
        'roll_exists' => 'A roll already exists for this group, date and session.',
        'roll_version_conflict' => 'The roll was changed by someone else; check its current state.',
        'has_dependents' => 'The roll cannot be cancelled: it has dependent data (:dependents).',
    ],
    'dependents' => [
        'attendance_justifications' => 'attendance excuses',
    ],
    'errors' => [
        'roll_write_rate_limited' => 'Too many rolls submitted. Try again in :minutes minutes.',
        'justification_rate_limited' => 'Too many justifications submitted. Try again in :minutes minutes.',
    ],
    'staff' => [
        'removed' => 'Deactivated user',
    ],
    'notifications' => [
        'faltas_sin_justificar' => [
            'subject' => 'Unexcused absences',
            'title' => 'Unexcused absences for :alumno',
            'body' => ':alumno has accumulated :faltas unexcused absences this school year. If any of them is excused or you think there is a mistake, please contact the school.',
        ],
    ],
];
