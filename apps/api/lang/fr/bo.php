<?php

// REQ-BO/api.md §5 (1.6). Voir lang/es/bo.php pour le commentaire faisant autorité.

return [
    'mfa' => [
        'invalid_code' => 'Le code saisi n\'est pas valide.',
    ],
    'admin' => [
        'self_modification' => 'Vous ne pouvez pas effectuer cette opération sur votre propre compte.',
        'last_superadministrator' => 'Il doit toujours rester au moins un superadministrateur actif.',
        'email_taken' => 'Un administrateur de la plateforme existe déjà avec cette adresse e-mail.',
    ],
    'ip_allowlist' => [
        'invalid_cidr' => 'Saisissez une adresse IP ou une plage CIDR valide, sans bits d’hôte (par exemple 203.0.113.0/24).',
    ],
    'validation' => [
        'cursor_invalid' => 'Le curseur de pagination n\'est pas valide.',
    ],
    'tenant' => [
        'slug_taken' => 'Un établissement existe déjà avec cet identifiant.',
        'slug_reserved' => 'Cet identifiant est réservé par la plateforme.',
        'invalid_transition' => 'Cette transition d\'état n\'est pas autorisée.',
        'name_mismatch' => 'Le nom saisi ne correspond pas exactement au nom de l\'établissement.',
        'clone_source_invalid' => 'Un établissement dans cet état ne peut pas être cloné.',
        'deleted_is_immutable' => 'Un établissement supprimé ne peut pas être modifié.',
    ],
    'dual_auth' => [
        'related_actor' => 'Un compte et la personne qui l’a créé ou réinitialisé ne peuvent pas approuver les demandes l’un de l’autre.',
        'approver_too_new' => 'Ce compte a été créé récemment et ne peut pas encore approuver de demandes.',
        'same_actor' => 'La personne qui approuve une demande ne peut pas être celle qui l\'a faite.',
        'expired' => 'Cette demande de double autorisation a expiré.',
        'already_resolved' => 'Cette demande de double autorisation est déjà résolue.',
        'payload_mismatch' => 'Cette opération ne peut plus être exécutée : ses conditions ont changé depuis la demande.',
    ],
    'tenant_lifecycle' => [
        'reason' => [
            'provisioned' => 'Provisionnement initial de l\'établissement terminé.',
        ],
    ],
    'module_subscription' => [
        'reason' => [
            'cloned' => 'Copié lors du clonage de l\'établissement source.',
        ],
    ],
    // REQ-BO-002 (1.6c) : catalogue d'erreurs de la contractualisation des modules.
    'module' => [
        'essential' => 'Le module « :module_code » est essentiel : il ne peut être ni souscrit ni résilié.',
        'retired' => 'Le module « :module_code » n\'existe plus dans le catalogue : il ne peut pas être souscrit.',
        'reason_required' => 'Le motif est obligatoire et ne peut pas être vide.',
        'tenant_state_invalid' => 'L\'établissement est dans un état qui n\'autorise pas l\'écriture de modules.',
        'missing_dependencies' => 'Des dépendances restent à souscrire : :modules. Confirmez l\'entraînement pour continuer.',
        'dependent_modules' => 'D\'autres modules dépendent de celui-ci : :modules. Confirmez l\'entraînement pour continuer.',
    ],
    // REQ-BO-004 (1.6d) : catalogue d'erreurs de santé et de nouvelle tentative des tâches.
    'job' => [
        'reason_required' => 'Le motif est obligatoire et ne peut pas être vide.',
        'tenant_state_invalid' => 'L\'établissement est dans un état qui n\'autorise pas la nouvelle tentative des tâches.',
        'reason' => [
            'retried_via_console' => 'Remise en file via bo:retry-provisioning.',
        ],
    ],
    // REQ-BO-006 (1.6d) : catalogue d'erreurs des métriques de plateforme.
    'metrics' => [
        'invalid_period' => 'Le début de la période ne peut pas être postérieur à sa fin.',
    ],
    // REQ-BO-005 points 1-2 (1.6e) : catalogue d'erreurs du moteur de feature flags.
    'flag' => [
        'retired' => 'Ce flag a été retiré et n\'accepte plus d\'écriture.',
        'invalid_rule' => 'La règle n\'est pas cohérente : vérifiez qu\'elle porte le champ correspondant à son axe et, si elle nomme un établissement, qu\'il existe.',
        'duplicate_rule' => 'Une règle de ce type existe déjà pour la même cible dans l\'ensemble envoyé.',
        'tenant_state_invalid' => 'L\'établissement est dans un état qui n\'admet pas cette opération.',
    ],
    // Issue #173. Courriel d'invitation d'un administrateur de plateforme.
    'mail' => [
        'invitation' => [
            'subject' => 'Activez votre compte d\'administrateur de plateforme',
            'greeting' => 'Bonjour :name.',
            'body' => 'Vous avez été invité(e) comme administrateur du backoffice de la plateforme de gestion scolaire.',
            'cta' => 'Activer mon compte',
            'expires' => 'Ce lien expire dans :days jours. Si vous ne vous attendiez pas à ce message, vous pouvez l\'ignorer.',
        ],
    ],
];
