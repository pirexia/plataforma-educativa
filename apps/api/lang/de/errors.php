<?php

// ADR-038 §6. Siehe lang/es/errors.php für den maßgeblichen Kommentar.

return [
    'title' => [
        'malformed' => 'Fehlerhafte Anfrage',
        'unauthenticated' => 'Nicht angemeldet',
        'forbidden' => 'Keine Berechtigung',
        'module-disabled' => 'Modul nicht verfügbar',
        'not-found' => 'Ressource nicht gefunden',
        'method-not-allowed' => 'Methode nicht erlaubt',
        'conflict' => 'Konflikt mit dem aktuellen Zustand',
        'gone' => 'Ressource nicht mehr verfügbar',
        'payload-too-large' => 'Datei zu groß',
        'unsupported-media-type' => 'Dateityp nicht unterstützt',
        'validation' => 'Die gesendeten Daten sind ungültig',
        'too-many-requests' => 'Zu viele Anfragen',
        'internal' => 'Interner Serverfehler',
        'unavailable' => 'Dienst vorübergehend nicht verfügbar',
        'account-locked' => 'Konto gesperrt',
        'reauthentication-required' => 'Bitte melde dich erneut an',
        'ip-not-allowed' => 'Zugriff nicht erlaubt',
        // ADR-067 §5.5 (L5): muro de aceptación de las condiciones de uso.
        'terms-acceptance-required' => 'Sie müssen die Nutzungsbedingungen akzeptieren',
        'mfa-enrollment-required' => 'Sie müssen den zweiten Faktor einrichten',
    ],

    'detail' => [
        'unauthenticated' => 'Du musst dich anmelden, um auf diese Ressource zuzugreifen.',
        'forbidden' => 'Du hast keine Berechtigung für diese Aktion.',
        'module-disabled' => 'Dieses Modul ist für deine Schule nicht aktiv.',
        'not-found' => 'Die angeforderte Ressource existiert nicht.',
        'method-not-allowed' => 'Die HTTP-Methode ist für diese Route nicht erlaubt.',
        'validation' => 'Bitte überprüfe die angegebenen Felder.',
        'internal' => 'Ein unerwarteter Fehler ist aufgetreten. Notiere die Anfrage-ID, falls du den Support kontaktierst.',
        'unavailable' => 'Der Dienst ist vorübergehend nicht verfügbar. Bitte versuche es in ein paar Minuten erneut.',
        'account-locked' => 'Dieses Konto ist wegen zu vieler fehlgeschlagener Versuche vorübergehend gesperrt. Prüfe deine E-Mails oder versuche es später erneut.',
        'reauthentication-required' => 'Diese Aktion verlangt, dass du dein Passwort und deinen zweiten Faktor erneut bestätigst.',
        'terms-acceptance-required' => 'Um fortzufahren, akzeptieren Sie die aktuell gültigen Nutzungsbedingungen der Schule.',
        'mfa-enrollment-required' => 'Um fortzufahren, richten Sie die zweistufige Verifizierung Ihres Kontos ein.',
    ],
];
