<?php

// REQ-SEED : messages de console du générateur de données synthétiques (environnements de développement et de test uniquement).
return [
    'guard' => [
        'environment' => 'Le générateur de données synthétiques ne s’exécute pas dans l’environnement « :environment ». Environnements autorisés : :allowed.',
        'non_synthetic' => 'Il y a :count établissement(s) sans la marque « synthétique » : :slugs. Tant qu’ils existent, le générateur n’écrit rien.',
    ],
];
