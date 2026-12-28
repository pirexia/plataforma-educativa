<?php

// Siehe lang/es/core.php für den maßgeblichen Kommentar.

return [
    'mail' => [
        'notification' => [
            'greeting' => 'Guten Tag, :name.',
            'cta' => 'In der Plattform öffnen',
            'footer' => 'Automatische Mitteilung von :tenant. Bitte antworten Sie nicht auf diese E-Mail.',
            'footer_reply' => 'Automatische Mitteilung von :tenant. Wenn Sie auf diese E-Mail antworten, erreicht Ihre Antwort die Schule.',
        ],

        'invitation' => [
            'subject' => 'Aktiviere dein Konto bei :tenant',
            'greeting' => 'Hallo, :name.',
            'body' => 'Du wurdest eingeladen, :tenant auf der Bildungsverwaltungsplattform beizutreten.',
            'cta' => 'Mein Konto aktivieren',
            'expires' => 'Dieser Link läuft in :days Tagen ab. Falls du dies nicht erwartet hast, kannst du die Nachricht ignorieren.',
        ],
    ],

    'notification' => [
        'category_not_optional' => 'Diese Mitteilungskategorie kann nicht geändert werden.',
        'channel_unknown' => 'Dieser Mitteilungskanal existiert nicht.',
        'sender_name_invalid' => 'Der Absendername ist ungültig: keine Zeilenumbrüche, E-Mail-Adressen oder Webadressen.',
        'reply_to_invalid' => 'Die Antwortadresse ist keine gültige E-Mail-Adresse.',
    ],

    'errors' => [
        'notification_unread_rate_limited' => 'Sie haben die Anzahl der Benachrichtigungen zu oft abgefragt. Bitte versuchen Sie es in Kürze erneut.',
        'export_rate_limited' => 'Sie haben das Limit für Exportanfragen erreicht. Versuchen Sie es in etwa :minutes Minuten erneut.',
    ],

    'validation' => [
        'filter_unknown' => 'Dieser Filter existiert nicht.',
        'locale_not_active' => 'Die Sprache „:locale" ist für diese Schule nicht aktiv.',
        'default_locale_not_active' => 'Die Standardsprache muss unter den aktiven Sprachen sein.',
        'active_locales_empty' => 'Es muss mindestens eine aktive Sprache geben.',
        'mfa_allowed_methods_requires_totp' => 'Die TOTP-Methode kann nicht deaktiviert werden: Sie ist die einzige, die nicht von einem externen Anbieter abhängt.',
        'mfa_allowed_methods_sms_unavailable' => 'Die SMS-Methode ist noch nicht verfügbar: Es ist kein Anbieter konfiguriert.',
        'role_patch_field_not_allowed' => 'Dieser Endpunkt akzeptiert nur das Feld „mfa_required".',
        'contrast_insufficient' => 'Der Kontrast der Farbpalette (:ratio:1) erreicht nicht das erforderliche Minimum (:required:1, WCAG 2.2 AA).',
        'document_number_invalid' => 'Die Dokumentnummer ist für den angegebenen Typ ungültig.',
        'document_duplicate' => 'In dieser Schule existiert bereits eine lebende Person mit demselben Dokumenttyp und derselben Nummer.',
        'document_type_invalid' => 'Der angegebene Dokumenttyp wird nicht unterstützt.',
        'document_incomplete' => 'Geben Sie Dokumenttyp und Dokumentnummer gemeinsam an oder keines von beiden.',
        'email_duplicate' => 'In dieser Schule existiert bereits ein aktiver Benutzer mit dieser Zugangs-E-Mail.',
        'role_not_found' => 'Eine der angegebenen Rollen existiert in dieser Schule nicht.',
        'role_permission_exceeds_own' => 'Du kannst keine Rolle zuweisen, die Berechtigungen gewährt, die du selbst nicht besitzt.',
        'file_type_mismatch' => 'Der tatsächliche Dateityp stimmt nicht mit dem angegebenen überein.',
        'image_dimensions' => 'Das Bild kann nicht gelesen werden oder überschreitet die maximalen Abmessungen.',
        'svg_unrepairable' => 'Das SVG kann nicht sicher bereinigt werden.',
        'empty_string_not_allowed' => 'Um dieses Feld zu leeren, sende null anstelle einer leeren Zeichenkette.',
        'query_boolean_invalid' => 'Der Wert muss „true" oder „false" sein.',
        'cannot_modify_self' => 'Du kannst diese Aktion nicht auf dein eigenes Konto anwenden.',
        'last_school_administrator' => 'Es muss jederzeit mindestens eine aktive Schulverwaltung geben.',
        'invitation_requires_pending_user' => 'Nur ein Benutzer im Status „ausstehend" kann eingeladen werden.',
        'invitation_already_accepted' => 'Diese Einladung wurde bereits angenommen und kann nicht widerrufen werden.',
        'enabled_not_editable' => 'Der Aktivierungsstatus des Moduls kann über diesen Weg nicht geändert werden.',
        'import_unknown_header' => 'Die Dateikopfzeile entspricht nicht dem erwarteten Format.',
        'cursor_invalid' => 'Der Paginierungs-Cursor ist für diese Abfrage nicht gültig.',
        'export_range_too_large' => 'Der angeforderte Bereich überschreitet das zulässige Zeilenlimit; grenze ihn ein und versuche es erneut.',
        'pdf_export_not_available' => 'Der PDF-Export ist noch nicht verfügbar; verwende CSV.',
        'filter_value_invalid' => 'Der Wert „:value“ ist für diesen Filter nicht gültig.',
        'export_search_not_supported' => 'Der Benutzerexport unterstützt keine Freitextsuche („q“); verwende die strukturierten Filter.',
        'export_not_ready' => 'Der Export wird noch erstellt; versuche es in ein paar Minuten erneut.',
        'export_failed' => 'Die Erstellung dieses Exports ist fehlgeschlagen.',
        'import_not_validated' => 'Der Stapel muss validiert sein, bevor er ausgeführt werden kann.',
        'import_already_executed' => 'Dieser Stapel wurde bereits ausgeführt oder wird gerade ausgeführt und kann nicht verworfen werden.',

        'role_code_taken' => 'Es gibt in dieser Schule bereits eine aktive Rolle mit diesem Code.',
        'role_code_immutable' => 'Der Code einer Rolle kann nicht geändert werden: Er ist ihre stabile Referenz.',
        'role_name_system' => 'Eine vordefinierte Rolle akzeptiert keinen literalen Namen: Verwende ihre Übersetzung.',
        'clone_source_not_found' => 'Die angegebene Ursprungsrolle existiert in dieser Schule nicht.',
        'clone_requires_special_data_access' => 'Du kannst diese Rolle nicht klonen: Sie gewährt Zugriff auf besonders geschützte Daten, den du nicht aktivieren kannst.',
        'clone_and_permissions_exclusive' => 'Du kannst nicht gleichzeitig „clone_from" und „permissions" angeben.',
        'scope_not_applicable' => 'Der Geltungsbereich „:scope" kann für diese Berechtigung nicht vergeben werden.',
        'scope_resolver_missing' => 'Der Geltungsbereich „:scope" kann noch nicht vergeben werden: Sein Resolver ist nicht registriert.',
        'permission_not_found' => 'Der Berechtigungscode „:code" existiert nicht im Katalog.',
        'permission_retired' => 'Der Berechtigungscode „:code" ist nicht mehr verfügbar.',
        // Issue #359: mensajes genéricos de POST /roles con clone_from (sin código ni ámbito del origen).
        'clone_source_permission_retired' => 'Die Quellrolle enthält eine Berechtigung, die nicht mehr verfügbar ist; sie kann nicht geklont werden.',
        'clone_source_permission_not_found' => 'Die Quellrolle enthält eine Berechtigung, die im Katalog nicht existiert; sie kann nicht geklont werden.',
        'clone_source_scope_not_applicable' => 'Die Quellrolle enthält eine Vergabe mit einem Geltungsbereich, der nicht vergeben werden kann; sie kann nicht geklont werden.',
        'clone_source_scope_resolver_missing' => 'Die Quellrolle enthält eine Vergabe mit einem Geltungsbereich, der noch nicht vergeben werden kann; sie kann nicht geklont werden.',
        'clone_source_not_clonable' => 'Du kannst diese Rolle nicht klonen: Sie gewährt etwas, das du nicht aktivieren kannst.',
        'permission_duplicated' => 'Der Berechtigungscode „:code" kommt mehr als einmal vor.',
        'role_is_system' => 'Eine Rolle aus der Bereitstellung der Schule kann nicht gelöscht werden.',
        'role_has_assignments' => 'Dieser Rolle sind :users_count Benutzer zugewiesen und sie kann nicht gelöscht werden.',
        // REQ-PERM/funcional.md §20.2.1 (1.5b, RN-PERM-47).
        'administration_capacity_lost' => 'Dieser Vorgang würde die Schule ohne aktive Person zurücklassen, die alle Verwaltungsberechtigungen besitzt. Betroffene Berechtigungen: :codes. Vergib diese Berechtigungen zuerst an eine andere aktive Person der Schule.',
    ],

    'authorization' => [
        'cannot_grant_unheld_permission' => 'Du kannst die Berechtigung „:code" mit Geltungsbereich „:scope" nicht vergeben: Du besitzt sie selbst nicht.',
        'cannot_grant_unheld_role_permission' => 'Du kannst diese Rolle nicht zuweisen: Sie gewährt eine Berechtigung, die Du selbst nicht besitzt.',
        'special_data_access_not_held' => 'Du kannst den Zugriff auf besonders geschützte Daten nicht aktivieren: Du besitzt ihn selbst nicht.',
    ],

    'inert_reasons' => [
        'inerte_permiso_retirado' => 'Diese Berechtigung wird von keinem Modul mehr deklariert.',
        'inerte_modulo' => 'Das Modul dieser Berechtigung ist für diese Schule nicht aktiviert.',
        'inerte_datos_especiales' => 'Die Gewährung stammt von einer Rolle ohne Zugriff auf besonders geschützte Daten.',
        'inerte_sin_resolutor' => 'Der Geltungsbereich dieser Gewährung gilt nicht für diese Berechtigung.',
    ],

    // REQ-PERM/api.md §14.3 (1.5b, S-PERM-2): Name jedes Ressourcentyps der
    // Berechtigungen dieses Moduls (`resource_label_key`).
    'permissions' => [
        'resources' => [
            'usuario' => 'Benutzer',
            'invitacion' => 'Einladungen',
            'asignacion_rol' => 'Rollenzuweisungen',
            'rol' => 'Rollen',
            'permiso' => 'Berechtigungen',
            'configuracion' => 'Konfiguration',
            'modulo' => 'Module',
            'auditoria' => 'Audit',
            'rol_datos_especiales' => 'Besondere Datenkategorien einer Rolle',
            'permiso_efectivo' => 'Wirksame Berechtigungen',
            'configuracion_avisos' => 'Benachrichtigungseinstellungen',
            'entrega_aviso' => 'Zustellungen von Benachrichtigungen',
        ],
    ],

    'idempotency' => [
        'missing' => 'Der Header Idempotency-Key fehlt und ist für diesen Vorgang erforderlich.',
        'malformed' => 'Der Header Idempotency-Key muss eine ULID sein.',
        'body_mismatch' => 'Derselbe Idempotenzschlüssel wurde mit einem anderen Inhalt verwendet.',
        'in_progress' => 'Derselbe Idempotenzschlüssel wird noch verarbeitet.',
    ],

    'import' => [
        'campo_obligatorio_vacio' => 'Die Spalte „:column" ist erforderlich und leer.',
        'formato_invalido' => 'Der Wert der Spalte „:column" hat kein gültiges Format.',
        'duplicado_en_fichero' => 'Der Wert der Spalte „:column" kommt mehr als einmal in der Datei vor.',
        'duplicado_en_base_de_datos' => 'Der Wert der Spalte „:column" gehört bereits zu einer anderen Person oder einem anderen Benutzer der Schule.',
        'idioma_no_activo' => 'Die angegebene Sprache ist für diese Schule nicht aktiv.',
        'rol_no_encontrado' => 'Eine der angegebenen Rollen existiert in dieser Schule nicht.',
        'rol_no_concedible' => 'Die Spalte „:column“ enthält eine Rolle, die du nicht vergeben kannst: Du besitzt nicht alle ihre Berechtigungen.',
        'limite_filas_superado' => 'Die Datei überschreitet das Maximum von :max Datenzeilen. Teile sie in mehrere Dateien auf.',
        'tipo_documento_no_valido' => 'Der angegebene Dokumenttyp wird nicht unterstützt.',
        'documento_incompleto' => 'Geben Sie Dokumenttyp und Dokumentnummer gemeinsam an oder keines von beiden.',
    ],
];
