<?php

// Textos del módulo Asistencia (ADR-056 §3.5, INV-009). Claves a añadir en los
// cuatro idiomas (es-ES, en, de, fr) a la vez: AR-12 comprueba la paridad.

return [
    'permissions' => [
        'resources' => [
            'asistencia' => 'Asistencia: pases de lista y marcas',
            'configuracion_asistencia' => 'Ajustes de asistencia del centro (umbral de alertas)',
        ],
    ],

    'validation' => [
        'required' => 'Este campo es obligatorio.',
        'invalid' => 'El valor no es válido.',
        'roll_kind_conflict' => 'Para este grupo y fecha ya hay pases de otro tipo: o un pase diario o pases de sesión, no los dos.',
        'roll_outside_academic_year' => 'La fecha queda fuera del curso académico del grupo.',
        'roll_date_in_future' => 'No se puede pasar lista de una fecha futura.',
        'recorded_at_invalid' => 'El instante declarado no es válido: no puede ser futuro ni anterior a la fecha del pase.',
        'session_not_on_date' => 'La sesión del horario no corresponde a este grupo en esta fecha.',
        'parent_not_found' => 'El elemento indicado no existe.',
        'parent_immutable' => 'El grupo, la fecha y la sesión de un pase no se pueden cambiar; anule el pase y cree otro.',
        'academic_year_not_allowed' => 'El curso académico no se indica: lo fija el grupo.',
        'enrollment_not_in_roll_group' => 'La matrícula indicada no figura en la lista del pase.',
        'mark_type_invalid' => 'El tipo de marca no es válido: use falta o retraso.',
        'marks_duplicated' => 'Una matrícula aparece más de una vez entre las marcas.',
        'marks_too_many' => 'Hay demasiadas marcas (máximo :max).',
        'mark_justified' => 'Una marca justificada no se puede quitar ni cambiar de tipo; retire antes la justificación.',
        'day_sheet_too_large' => 'La hoja del día tiene demasiadas entradas (máximo :max).',
        'justification_range_invalid' => 'El intervalo de la justificación no es válido: «hasta» no puede ser anterior a «desde» ni superar :max días.',
        'range_outside_academic_year' => 'El intervalo queda fuera del curso académico del grupo.',
        'threshold_invalid' => 'El umbral debe ser un número entero entre :min y :max, o vacío para desactivar las alertas.',
    ],
    'conflict' => [
        'roll_exists' => 'Ya existe un pase de lista para este grupo, fecha y sesión.',
        'roll_version_conflict' => 'El pase ha sido modificado por otra persona; revise su estado actual.',
        'has_dependents' => 'No se puede anular el pase: tiene datos dependientes (:dependents).',
    ],
    'dependents' => [
        'attendance_justifications' => 'justificaciones de asistencia',
    ],
    'errors' => [
        'roll_write_rate_limited' => 'Demasiados pases enviados. Inténtelo de nuevo en :minutes minutos.',
        'justification_rate_limited' => 'Demasiadas justificaciones enviadas. Inténtelo de nuevo en :minutes minutos.',
    ],
    'staff' => [
        'removed' => 'Usuario dado de baja',
    ],
    'notifications' => [
        'faltas_sin_justificar' => [
            'subject' => 'Faltas de asistencia sin justificar',
            'title' => 'Faltas sin justificar de :alumno',
            'body' => ':alumno acumula :faltas faltas de asistencia sin justificar en este curso. Si alguna está justificada o cree que hay un error, póngase en contacto con el centro.',
        ],
    ],
];
