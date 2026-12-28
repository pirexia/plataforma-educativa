<?php

// Textos del módulo Inf (REQ-INF, 1.18-a1; INV-009). Claves a añadir en los
// cuatro idiomas (es-ES, en, de, fr) a la vez: AR-12 comprueba la paridad.

return [
    'permissions' => [
        'resources' => [
            'ciclo_infantil' => 'Frühkindliche Bildung 0-3',
            'agenda_infantil' => 'Tagesbericht der Krippe',
        ],
    ],
    'conflict' => [
        'level_has_groups' => 'Die Kennzeichnung der Stufe kann nicht entfernt werden: Sie hat Gruppen mit Altersgruppe.',
        'age_band_in_use' => 'Die Altersstufe kann nicht geändert oder entfernt werden: Für die Gruppe gibt es bereits Tagesberichte.',
        'ratio_exceeded' => 'Die Gruppe :group_name kann keine weiteren Schüler aufnehmen: Kapazität :capacity, Belegung :occupancy.',
        'exception_not_open' => 'Die Ausnahme wurde bereits verwendet oder storniert.',
    ],
    'validation' => [
        'academic_year_not_found' => 'Das Schuljahr wurde nicht gefunden.',
        'education_level_not_found' => 'Die Stufe wurde in diesem Schuljahr nicht gefunden.',
        'group_not_found' => 'Die Gruppe wurde nicht gefunden.',
        'level_not_first_cycle' => 'Nur eine privat finanzierte Stufe der frühkindlichen Bildung kann als erster Zyklus gekennzeichnet werden.',
        'level_already_marked' => 'Die Stufe ist bereits als erster Zyklus gekennzeichnet.',
        'cutoff_required' => 'Geben Sie einen gültigen Stichtag an.',
        'cutoff_outside_academic_year' => 'Der Stichtag muss innerhalb des Schuljahres liegen.',
        'group_not_in_first_cycle' => 'Die Gruppe gehört nicht zu einer Stufe des ersten Zyklus.',
        'group_already_banded' => 'Die Gruppe hat bereits eine Altersgruppe.',
        'age_band_invalid' => 'Die Altersgruppe ist ungültig.',
        'max_invalid' => 'Die Höchstzahl der Kinder pro Gruppe muss eine ganze Zahl ab 1 sein.',
        'legal_reference_required' => 'Die Angabe der Rechtsgrundlage ist erforderlich.',
        'rule_already_exists' => 'Für diese Altersgruppe und dieses Schuljahr gibt es bereits eine Betreuungsschlüssel-Regel.',
        'text_invalid' => 'Der Text enthält nicht zulässige Zeichen.',
        'text_too_long' => 'Der Text ist zu lang.',
        'date_in_future' => 'Das Datum darf nicht in der Zukunft liegen.',
        'reference_required' => 'Die Genehmigung benötigt ein Aktenzeichen.',
        'issuing_body_required' => 'Geben Sie die Stelle an, die die Genehmigung erteilt.',
        'valid_from_required' => 'Geben Sie ein gültiges Anfangsdatum an.',
        'valid_until_invalid' => 'Das Enddatum ist ungültig.',
        'validity_range_invalid' => 'Das Enddatum darf nicht vor dem Anfangsdatum liegen.',
        'state_invalid' => 'Der Status ist ungültig.',
        'justification_required' => 'Eine Begründung ist erforderlich.',
        'group_not_banded' => 'Die Gruppe hat keine Altersgruppe.',
    ],
];
