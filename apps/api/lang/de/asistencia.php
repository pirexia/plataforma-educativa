<?php

// Textos del módulo Asistencia (ADR-056 §3.5, INV-009). Claves a añadir en los
// cuatro idiomas (es-ES, en, de, fr) a la vez: AR-12 comprueba la paridad.

return [
    'permissions' => [
        'resources' => [
            'asistencia' => 'Anwesenheit: Anwesenheitskontrollen und Einträge',
            'configuracion_asistencia' => 'Anwesenheitseinstellungen der Schule (Warnschwelle)',
        ],
    ],

    'validation' => [
        'required' => 'Dieses Feld ist erforderlich.',
        'invalid' => 'Der Wert ist ungültig.',
        'roll_kind_conflict' => 'Für diese Gruppe und dieses Datum gibt es bereits Kontrollen der anderen Art: entweder eine Tageskontrolle oder Stundenkontrollen, nicht beides.',
        'roll_outside_academic_year' => 'Das Datum liegt außerhalb des Schuljahres der Gruppe.',
        'roll_date_in_future' => 'Für ein zukünftiges Datum kann keine Anwesenheit erfasst werden.',
        'recorded_at_invalid' => 'Der angegebene Zeitpunkt ist ungültig: Er darf weder in der Zukunft noch vor dem Datum der Kontrolle liegen.',
        'session_not_on_date' => 'Die Stundenplan-Einheit gehört an diesem Datum nicht zu dieser Gruppe.',
        'parent_not_found' => 'Das angegebene Element existiert nicht.',
        'parent_immutable' => 'Gruppe, Datum und Einheit einer Kontrolle können nicht geändert werden; stornieren Sie die Kontrolle und legen Sie eine neue an.',
        'academic_year_not_allowed' => 'Das Schuljahr wird nicht angegeben: Es ergibt sich aus der Gruppe.',
        'enrollment_not_in_roll_group' => 'Die angegebene Einschreibung steht nicht in der Liste der Kontrolle.',
        'mark_type_invalid' => 'Die Art des Eintrags ist ungültig: Verwenden Sie Fehlzeit oder Verspätung.',
        'marks_duplicated' => 'Eine Einschreibung kommt mehrfach unter den Einträgen vor.',
        'marks_too_many' => 'Es gibt zu viele Einträge (höchstens :max).',
        'mark_justified' => 'Ein entschuldigter Eintrag kann weder entfernt noch geändert werden; nehmen Sie zuerst die Entschuldigung zurück.',
        'day_sheet_too_large' => 'Das Tagesblatt hat zu viele Einträge (höchstens :max).',
        'justification_range_invalid' => 'Der Zeitraum der Entschuldigung ist ungültig: „bis“ darf nicht vor „von“ liegen und höchstens :max Tage umfassen.',
        'range_outside_academic_year' => 'Der Zeitraum liegt außerhalb des Schuljahres der Gruppe.',
        'threshold_invalid' => 'Der Schwellenwert muss eine ganze Zahl zwischen :min und :max sein, oder leer, um die Warnungen zu deaktivieren.',
    ],
    'conflict' => [
        'roll_exists' => 'Für diese Gruppe, dieses Datum und diese Einheit existiert bereits eine Kontrolle.',
        'roll_version_conflict' => 'Die Kontrolle wurde von jemand anderem geändert; prüfen Sie den aktuellen Stand.',
        'has_dependents' => 'Die Kontrolle kann nicht storniert werden: Es gibt abhängige Daten (:dependents).',
    ],
    'dependents' => [
        'attendance_justifications' => 'Entschuldigungen der Anwesenheit',
    ],
    'errors' => [
        'roll_write_rate_limited' => 'Zu viele Kontrollen gesendet. Versuchen Sie es in :minutes Minuten erneut.',
        'justification_rate_limited' => 'Zu viele Entschuldigungen gesendet. Versuchen Sie es in :minutes Minuten erneut.',
    ],
    'staff' => [
        'removed' => 'Deaktivierter Benutzer',
    ],
    'notifications' => [
        'faltas_sin_justificar' => [
            'subject' => 'Unentschuldigte Fehlzeiten',
            'title' => 'Unentschuldigte Fehlzeiten von :alumno',
            'body' => 'Für :alumno liegen in diesem Schuljahr :faltas unentschuldigte Fehlzeiten vor. Falls eine davon entschuldigt ist oder Sie einen Fehler vermuten, wenden Sie sich bitte an die Schule.',
        ],
    ],
];
