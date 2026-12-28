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
        'client_ref_reused' => 'Diese Eintragskennung wurde bereits verwendet.',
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
        'date_invalid' => 'Geben Sie ein gültiges Datum an.',
        'enrollment_not_found' => 'Die Einschreibung wurde nicht gefunden.',
        'daily_log_exists' => 'Für dieses Kind gibt es an diesem Datum bereits einen Tagesbericht.',
        'enrollment_not_active_on_date' => 'Das Kind hat an diesem Datum keine aktive Einschreibung in einer Gruppe der frühkindlichen Bildung.',
        'mood_invalid' => 'Die Stimmung ist ungültig.',
        'no_changes' => 'Es wurde keine Änderung angegeben.',
        'kind_invalid' => 'Die Art des Eintrags ist ungültig.',
        'value_invalid' => 'Der Wert ist ungültig.',
        'field_not_allowed_for_kind' => 'Diese Angabe passt nicht zu dieser Art von Eintrag.',
        'field_required_for_kind' => 'Diese Angabe ist für diese Art von Eintrag erforderlich.',
        'sleep_minutes_invalid' => 'Die Ruheminuten müssen zwischen 0 und 1440 liegen.',
        'client_ref_invalid' => 'Die Eintragskennung ist ungültig.',
        'field_not_editable' => 'Diese Angabe kann nicht geändert werden.',
        'entries_invalid' => 'Geben Sie zwischen 1 und :max Einträge an.',
        'excluded_not_in_group' => 'Ein ausgeschlossenes Kind gehört an diesem Tag nicht zur Gruppe.',
    ],
    'errors' => [
        'read_rate_limited' => 'Sie haben das Abfragelimit überschritten. Versuchen Sie es in :minutes Minuten erneut.',
    ],
];
