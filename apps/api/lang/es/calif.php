<?php

// Textos del módulo Calif (ADR-056 §3.5, INV-009). Claves a añadir en los
// cuatro idiomas (es-ES, en, de, fr) a la vez: AR-12 comprueba la paridad.

return [
    'permissions' => [
        'resources' => [
            'configuracion_evaluacion' => 'Configuración de la evaluación',
            'evaluacion' => 'Evaluaciones de grupo',
            'calificacion' => 'Calificaciones',
        ],
    ],
    'conflict' => [
        'already_closed' => 'La evaluación ya está cerrada.',
        'not_closed' => 'La evaluación no está cerrada.',
        'missing_grades' => 'Faltan :missing calificaciones. Confirma el cierre para continuar.',
        'unpublished_evaluations' => 'Hay evaluaciones de grupo sin cerrar o sin publicar (abiertas: :open; cerradas sin publicar: :unpublished).',
        'evaluation_closed' => 'La evaluación está cerrada y no admite cambios en las calificaciones.',
        'has_dependents' => 'No se puede borrar: el período de evaluación tiene evaluaciones de grupo.',
        'scale_not_assigned' => 'La etapa no tiene una escala de calificación asignada.',
        'scale_in_use' => 'No se puede cambiar ni borrar: ya hay calificaciones o valoraciones de competencias puestas con esta escala.',
        'template_not_available' => 'Esta etapa no tiene plantilla de competencias. Puedes crear el catálogo a mano.',
        'template_locale_missing' => 'La plantilla no está disponible en el idioma principal del centro (:locale). No se ha importado nada.',
    ],
    'validation' => [
        'catalog_exists' => 'Ya existe un catálogo de competencias para esta etapa.',
        'scale_not_qualitative' => 'La escala de un catálogo de competencias debe ser cualitativa.',
        'code_taken' => 'Ya existe un elemento con este código.',
        'reason_required' => 'Indica el motivo de la reapertura.',
        'reason_invalid' => 'El motivo debe ser texto de entre 1 y 500 caracteres.',
        'subject_not_in_group' => 'El grupo no cursa esta asignatura.',
        'enrollment_not_in_group' => 'La matrícula no está activa en este grupo.',
        'unknown_field' => 'Campo no admitido.',
        'duplicate_enrollment' => 'La matrícula aparece más de una vez.',
        'grades_required' => 'Indica la lista de calificaciones.',
        'too_many_items' => 'No se admiten más de :max elementos a la vez.',
        'required' => 'Este campo es obligatorio.',
        'components_required' => 'Indica la lista de elementos.',
        'components_not_applicable' => 'Los elementos ponderados solo se usan con escalas numéricas o mixtas.',
        'weights_must_sum_100' => 'Los pesos de los elementos deben sumar 100.',
        'component_not_in_class' => 'El elemento no pertenece a esta clase.',
        'name_invalid' => 'El nombre debe ser texto de entre 1 y 120 caracteres.',
        'weight_invalid' => 'El peso debe ser un número entero entre 1 y 100.',
        'value_out_of_range' => 'La nota está fuera del rango de la escala.',
        'decimal_precision_exceeded' => 'La nota tiene más decimales de los que admite la escala.',
        'value_not_in_scale' => 'El valor no pertenece a la escala.',
        'not_applicable_to_scale_type' => 'Este campo no corresponde al tipo de escala.',
        'comment_invalid' => 'El comentario debe ser texto de entre 1 y 2000 caracteres.',
        'view_too_large' => 'La vista es demasiado grande. Filtra por asignatura o por curso académico.',
        'kind_invalid' => 'El tipo de período de evaluación no es válido.',
        'academic_period_required' => 'Un período parcial necesita un período lectivo de la misma etapa.',
        'not_applicable' => 'Este tipo de período de evaluación no admite período lectivo.',
        'evaluation_period_exists' => 'Ya existe un período de evaluación equivalente.',
        'assignment_exists' => 'Ya existe una asignación de escala para esta etapa y asignatura.',
        'subject_not_in_level' => 'La asignatura no pertenece a la etapa.',
        'group_not_in_level' => 'El grupo no pertenece a la etapa del período de evaluación.',
        'parent_not_found' => 'No se ha encontrado el elemento indicado.',
        'parent_immutable' => 'Este campo no se puede cambiar.',
        'academic_year_not_allowed' => 'El curso académico no se indica: es el del elemento padre.',
    ],
    'templates' => [
        'notice_regions' => 'Las comunidades autónomas pueden añadir o concretar contenido: revísalo antes de usarlo.',
        'notice_unofficial' => 'Traducción no oficial.',
    ],
    'errors' => [
        'write_rate_limited' => 'Has hecho demasiados cambios. Vuelve a intentarlo en :minutes minutos.',
    ],
];
