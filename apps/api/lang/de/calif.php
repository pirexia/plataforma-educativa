<?php

// Textos del módulo Calif (ADR-056 §3.5, INV-009). Claves a añadir en los
// cuatro idiomas (es-ES, en, de, fr) a la vez: AR-12 comprueba la paridad.

return [
    'permissions' => [
        'resources' => [
            'configuracion_evaluacion' => 'Bewertungseinstellungen',
            'evaluacion' => 'Gruppenbewertungen',
            'calificacion' => 'Noten',
        ],
    ],
    'conflict' => [
        'already_closed' => 'Die Bewertung ist bereits abgeschlossen.',
        'not_closed' => 'Die Bewertung ist nicht abgeschlossen.',
        'missing_grades' => 'Es fehlen :missing Noten. Bestätigen Sie den Abschluss, um fortzufahren.',
        'unpublished_evaluations' => 'Es gibt Gruppenbewertungen, die noch nicht abgeschlossen oder veröffentlicht sind (offen: :open; abgeschlossen, aber nicht veröffentlicht: :unpublished).',
        'evaluation_closed' => 'Die Beurteilung ist abgeschlossen; die Noten können nicht mehr geändert werden.',
        'has_dependents' => 'Löschen nicht möglich: Der Bewertungszeitraum hat Gruppenbewertungen.',
        'scale_not_assigned' => 'Der Bildungsstufe ist keine Notenskala zugeordnet.',
        'scale_in_use' => 'Ändern oder Löschen nicht möglich: Mit dieser Skala wurden bereits Noten oder Kompetenzbewertungen vergeben.',
        'template_not_available' => 'Für diese Schulstufe gibt es keine Kompetenzvorlage. Sie können den Katalog selbst anlegen.',
        'template_locale_missing' => 'Die Vorlage ist in der Hauptsprache der Schule (:locale) nicht verfügbar. Es wurde nichts importiert.',
    ],
    'validation' => [
        'catalog_exists' => 'Für diese Schulstufe gibt es bereits einen Kompetenzkatalog.',
        'scale_not_qualitative' => 'Die Skala eines Kompetenzkatalogs muss qualitativ sein.',
        'code_taken' => 'Es gibt bereits ein Element mit diesem Code.',
        'reason_required' => 'Geben Sie den Grund für die Wiedereröffnung an.',
        'reason_invalid' => 'Der Grund muss ein Text mit 1 bis 500 Zeichen sein.',
        'subject_not_in_group' => 'Die Gruppe belegt dieses Fach nicht.',
        'enrollment_not_in_group' => 'Die Einschreibung ist in dieser Gruppe nicht aktiv.',
        'unknown_field' => 'Feld nicht zulässig.',
        'duplicate_enrollment' => 'Die Einschreibung ist mehrfach angegeben.',
        'grades_required' => 'Geben Sie die Liste der Noten an.',
        'too_many_items' => 'Es sind höchstens :max Einträge gleichzeitig zulässig.',
        'required' => 'Dieses Feld ist erforderlich.',
        'components_required' => 'Geben Sie die Liste der Teilleistungen an.',
        'components_not_applicable' => 'Gewichtete Teilleistungen sind nur bei numerischen oder gemischten Skalen möglich.',
        'weights_must_sum_100' => 'Die Gewichtungen der Teilleistungen müssen zusammen 100 ergeben.',
        'component_not_in_class' => 'Die Teilleistung gehört nicht zu dieser Klasse.',
        'name_invalid' => 'Der Name muss ein Text mit 1 bis 120 Zeichen sein.',
        'weight_invalid' => 'Die Gewichtung muss eine ganze Zahl zwischen 1 und 100 sein.',
        'value_out_of_range' => 'Die Note liegt außerhalb des Bereichs der Skala.',
        'decimal_precision_exceeded' => 'Die Note hat mehr Nachkommastellen, als die Skala zulässt.',
        'value_not_in_scale' => 'Der Wert gehört nicht zur Skala.',
        'not_applicable_to_scale_type' => 'Dieses Feld passt nicht zum Skalentyp.',
        'comment_invalid' => 'Der Kommentar muss ein Text mit 1 bis 2000 Zeichen sein.',
        'view_too_large' => 'Die Ansicht ist zu groß. Filtern Sie nach Fach oder Schuljahr.',
        'kind_invalid' => 'Die Art des Bewertungszeitraums ist ungültig.',
        'academic_period_required' => 'Ein Teilbewertungszeitraum benötigt einen Unterrichtszeitraum derselben Bildungsstufe.',
        'not_applicable' => 'Diese Art von Bewertungszeitraum erlaubt keinen Unterrichtszeitraum.',
        'evaluation_period_exists' => 'Ein gleichwertiger Bewertungszeitraum ist bereits vorhanden.',
        'assignment_exists' => 'Für diese Bildungsstufe und dieses Fach ist bereits eine Skala zugeordnet.',
        'subject_not_in_level' => 'Das Fach gehört nicht zu der Bildungsstufe.',
        'group_not_in_level' => 'Die Gruppe gehört nicht zur Bildungsstufe des Bewertungszeitraums.',
        'parent_not_found' => 'Das angegebene Element wurde nicht gefunden.',
        'parent_immutable' => 'Dieses Feld kann nicht geändert werden.',
        'academic_year_not_allowed' => 'Das Schuljahr wird nicht angegeben: Es wird vom übergeordneten Element übernommen.',
    ],
    'templates' => [
        'notice_regions' => 'Die autonomen Gemeinschaften können Inhalte ergänzen oder konkretisieren: Prüfen Sie diese vor der Verwendung.',
        'notice_unofficial' => 'Nicht amtliche Übersetzung.',
    ],
    'errors' => [
        'write_rate_limited' => 'Sie haben zu viele Änderungen vorgenommen. Versuchen Sie es in :minutes Minuten erneut.',
    ],
];
