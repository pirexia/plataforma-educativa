<?php

// REQ-SEED: Konsolenmeldungen des Generators für synthetische Daten (nur Entwicklungs- und Testumgebungen).
return [
    'guard' => [
        'environment' => 'Der Generator für synthetische Daten läuft nicht in der Umgebung „:environment“. Zulässige Umgebungen: :allowed.',
        'non_synthetic' => 'Es gibt :count Schule(n) ohne Kennzeichnung als synthetisch: :slugs. Solange sie vorhanden sind, schreibt der Generator nichts.',
    ],
];
