<?php

// Textos del módulo Inf (REQ-INF, 1.18-a1; INV-009). Claves a añadir en los
// cuatro idiomas (es-ES, en, de, fr) a la vez: AR-12 comprueba la paridad.

return [
    'permissions' => [
        'resources' => [
            'ciclo_infantil' => 'Ciclo de Infantil 0-3',
            'agenda_infantil' => 'Parte diario de Infantil',
        ],
    ],
    'conflict' => [
        'level_has_groups' => 'No se puede desmarcar la etapa: tiene grupos con tramo de edad.',
        'age_band_in_use' => 'No se puede cambiar ni quitar el tramo de edad: el grupo ya tiene partes diarios.',
        'ratio_exceeded' => 'El grupo :group_name no admite más alumnos: capacidad :capacity, ocupación :occupancy.',
        'exception_not_open' => 'La excepción ya está consumida o anulada.',
    ],
    'validation' => [
        'academic_year_not_found' => 'No se ha encontrado el curso académico.',
        'education_level_not_found' => 'No se ha encontrado la etapa en el curso académico.',
        'group_not_found' => 'No se ha encontrado el grupo.',
        'level_not_first_cycle' => 'Solo una etapa de Infantil de régimen privado puede marcarse como primer ciclo.',
        'level_already_marked' => 'La etapa ya está marcada como primer ciclo.',
        'cutoff_required' => 'Indica una fecha de corte válida.',
        'cutoff_outside_academic_year' => 'La fecha de corte debe estar dentro del curso académico.',
        'group_not_in_first_cycle' => 'El grupo no es de una etapa de primer ciclo.',
        'group_already_banded' => 'El grupo ya tiene tramo de edad.',
        'age_band_invalid' => 'El tramo de edad no es válido.',
        'max_invalid' => 'El máximo de alumnos por grupo debe ser un número entero igual o mayor que 1.',
        'legal_reference_required' => 'La referencia normativa es obligatoria.',
        'rule_already_exists' => 'Ya existe una regla de ratio para este tramo y curso.',
        'text_invalid' => 'El texto contiene caracteres no admitidos.',
        'text_too_long' => 'El texto es demasiado largo.',
        'date_in_future' => 'La fecha no puede ser futura.',
        'reference_required' => 'La autorización necesita una referencia o número de expediente.',
        'issuing_body_required' => 'Indica el organismo que concede la autorización.',
        'valid_from_required' => 'Indica una fecha de inicio válida.',
        'valid_until_invalid' => 'La fecha de fin no es válida.',
        'validity_range_invalid' => 'La fecha de fin no puede ser anterior a la de inicio.',
        'state_invalid' => 'El estado no es válido.',
        'justification_required' => 'La justificación es obligatoria.',
        'group_not_banded' => 'El grupo no tiene tramo de edad.',
    ],
];
