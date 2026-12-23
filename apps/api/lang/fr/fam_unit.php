<?php

// REQ-FAM-UNIT (pasos 1.14-a y 1.14-b), docs/modulos/REQ-FAM-UNIT/api.md §7. INV-009: ningún literal visible vive fuera de aquí.
// El `code` de cada error de api.md §7 es a la vez la clave de su mensaje. Los enumerados (`relationship`,
// `access_level`, `status`...) viajan como código técnico (`ADR-038 §3.2`) y la SPA traduce su etiqueta.

return [
    'permissions' => [
        'resources' => [
            'familia' => 'Unités familiales, tuteurs et élèves',
            'vinculo_tutor' => 'Liens tuteur-élève',
            'revocacion_tutor' => 'Révocation de l\'accès d\'un tuteur',
            'consentimiento_imagen' => 'Consentement à l\'utilisation de l\'image',
            'texto_legal' => 'Textes juridiques de l\'établissement',
            'aceptacion_condiciones' => 'Acceptations des conditions d\'utilisation',
            'autorizado_recogida' => 'Personnes autorisées à récupérer un mineur',
            'salida_autonoma' => 'Autorisations de sortie autonome d’un mineur',
            'regla_salida_autonoma' => 'Âges minimaux de sortie autonome',
        ],
    ],

    'family_unit' => [
        'code_taken' => 'Une unité familiale avec ce code existe déjà.',
        'code_invalid' => 'Le code de l\'unité familiale doit comporter entre 1 et 40 caractères et ne peut pas contenir de caractères de contrôle.',
        'principal_not_member' => 'Le tuteur principal doit être un tuteur de cette même unité familiale.',
        'has_members' => 'L\'unité familiale a des tuteurs ou des élèves : retirez-les avant de la supprimer.',
    ],

    'guardian' => [
        'already_exists' => 'Cette personne est déjà tuteur d\'une unité familiale.',
        'not_editable' => 'Un tuteur ne change pas d\'unité : supprimez-le et recréez-le dans l\'autre unité.',
        'user_not_eligible' => 'L\'utilisateur doit être en attente d\'activation ou actif pour devenir tuteur.',
    ],

    'student' => [
        'already_in_unit' => 'Cet élève appartient déjà à une unité familiale.',
    ],

    'link' => [
        'already_exists' => 'Un lien entre ce tuteur et cet élève existe déjà.',
        'self_link' => 'Une personne ne peut pas être son propre tuteur.',
        'emergency_contact_taken' => 'Cet élève a déjà un autre contact d\'urgence.',
        'invalid_transition' => 'Le lien n\'est pas dans un état qui permet cette opération.',
        'not_editable' => 'Le statut du lien et sa révocation ne sont pas modifiables : utilisez la ressource de révocation.',
        'emergency_contact_revoked' => 'Un lien révoqué ne peut pas être un contact d\'urgence.',
        'revoked_not_deletable' => 'Un lien révoqué ne peut pas être supprimé : levez d\'abord la révocation.',
    ],

    'image_consent' => [
        'text_version_outdated' => 'La version du texte affichée n\'est plus la version en vigueur : relisez le texte publié avant d\'autoriser.',
        'not_legal_guardian' => 'Seul un tuteur ayant la représentation légale de l\'élève peut décider du consentement à l\'utilisation de l\'image.',
        'guardian_required' => 'Indiquez le tuteur qui a décidé (on_behalf_of) lorsque vous enregistrez sa décision au nom de la famille.',
        'guardian_not_linked' => 'Le tuteur indiqué n\'est pas lié à cet élève.',
        'text_not_published' => 'L\'établissement n\'a pas publié le texte du consentement pour ce niveau : on ne peut pas autoriser sans texte.',
        'text_version_invalid' => 'La version du texte indiquée n\'est pas valide pour ce niveau ou ce canal.',
    ],

    'terms' => [
        'kind_not_editable' => 'Le type d\'un texte juridique ne peut pas être modifié après sa création.',
        'kind_invalid' => 'Le type de texte juridique n\'est pas valide.',
        'requires_reacceptance_not_allowed' => 'La nouvelle acceptation ne peut être exigée que pour les conditions d\'utilisation, pas pour le consentement à l\'image.',
        'version_not_current' => 'La version des conditions affichée n\'est plus la version en vigueur : relisez le texte publié avant d\'accepter.',
        'not_draft' => 'Seule une version en brouillon peut être modifiée, supprimée ou publiée.',
        'default_locale_missing' => 'Le titre et le texte doivent être rédigés dans la langue par défaut de l\'établissement (:locale) avant publication.',
        'markup_not_allowed' => 'Le texte ne peut pas contenir de balisage (HTML) dans la langue :locale : veuillez le rédiger en texte brut, avec des sauts de ligne.',
    ],

    'pickup' => [
        'principal_required' => 'Seul le tuteur principal de l\'unité familiale, ayant un lien actif et la représentation légale sur l\'élève, peut autoriser une personne à le récupérer.',
        'text_not_published' => 'L\'établissement n\'a pas publié le texte de l\'autorisation de récupération : on ne peut autoriser personne sans texte.',
        'text_version_invalid' => 'La version du texte indiquée n\'est pas valide : elle doit être une version publiée ou retirée du texte de l\'autorisation de récupération.',
        'text_version_outdated' => 'La version du texte affichée n\'est plus la version en vigueur : relisez le texte publié avant d\'autoriser.',
        'person_not_eligible' => 'Cette personne ne peut pas être autorisée pour cet élève.',
        'already_exists' => 'Une autorisation en vigueur de cette personne pour cet élève existe déjà.',
        'channel_requires_puntual' => 'Une autorisation enregistrée par téléphone ne peut être que ponctuelle.',
        'withdrawn' => 'L\'autorisation a été retirée et ne peut pas être modifiée.',
        'invalid_transition' => 'L\'autorisation a déjà été retirée.',
        'not_editable' => 'Cette donnée de l\'autorisation ne peut pas être modifiée : retirez-la et créez-en une nouvelle.',
        'document_not_editable' => 'Le type et le numéro de document d\'identité d\'une personne ne peuvent pas être modifiés ici.',
    ],

    'autonomous_exit' => [
        'guardian_not_eligible' => 'Ce responsable ne peut pas autoriser la sortie autonome de cet élève : un lien actif avec représentation légale est requis.',
        'student_not_eligible' => 'Une autorisation de sortie autonome ne peut pas être enregistrée pour cette personne.',
        'text_not_published' => 'La version indiquée n\'est pas la version publiée du texte d\'autorisation de sortie autonome. Veuillez publier le texte ou utiliser la version en vigueur.',
        'valid_from_in_past' => 'L\'autorisation ne peut pas commencer avant aujourd\'hui.',
        'already_active' => 'Cet élève dispose déjà d\'une autorisation de sortie autonome non retirée.',
        'invalid_transition' => 'L\'autorisation a déjà été retirée.',
        'stage_not_allowed' => 'Ce cycle n\'admet pas la sortie autonome.',
    ],

    'photo' => [
        'type_mismatch' => 'Le contenu de l\'image ne correspond pas à son extension ou ne peut pas être lu.',
        'dimensions' => 'Les dimensions de l\'image dépassent le maximum admis ou ne peuvent pas être lues.',
    ],

    'export' => [
        'q_not_allowed' => 'Le rapport de consentements n\'accepte pas la recherche libre (q).',
    ],

    'errors' => [
        'rate_limited' => 'Vous avez atteint la limite de requêtes sur les familles et les tuteurs. Réessayez dans environ :minutes minutes.',
        'consent_rate_limited' => 'Vous avez atteint la limite de décisions d\'image ou de rapports de consentements. Réessayez dans environ :minutes minutes.',
        'revocation_rate_limited' => 'Vous avez atteint la limite de révocations ou de levées de révocation. Réessayez dans environ :minutes minutes.',
        'pickup_read_rate_limited' => 'Vous avez atteint la limite de consultations de la liste de récupération et des photographies. Réessayez dans environ :minutes minutes.',
        'pickup_person_rate_limited' => 'Vous avez atteint la limite de recherches de personnes de récupération par document ou de créations de personnes. Réessayez dans environ :minutes minutes.',
    ],

    'validation' => [
        'terms_version_not_found' => 'La version indiquée des conditions d\'utilisation n\'existe pas.',
        'user_not_found' => 'L\'utilisateur indiqué n\'existe pas.',
        'student_not_found' => 'L\'élève indiqué n\'existe pas.',
        'guardian_not_found' => 'Le tuteur indiqué n\'existe pas.',
        'family_unit_not_found' => 'L\'unité familiale indiquée n\'existe pas.',
        'principal_guardian_not_found' => 'Le tuteur principal indiqué n\'existe pas.',
        'relationship_invalid' => 'Le type de relation n\'est pas valide.',
        'access_level_invalid' => 'Le niveau d\'accès n\'est pas valide.',
        'restricted_category_invalid' => 'La catégorie restreinte n\'est pas valide.',
        'reason_invalid' => 'Le motif de révocation n\'est pas valide.',
        'required' => 'Ce champ est obligatoire.',
        'boolean_invalid' => 'La valeur doit être vrai ou faux.',
        'reference_invalid' => 'L\'identifiant indiqué n\'est pas valide.',
        'filter_forbidden' => 'Vous n\'êtes pas autorisé à utiliser ce filtre.',
        'level_invalid' => 'Le niveau de consentement n\'est pas valide.',
        'decision_invalid' => 'La décision n\'est pas valide.',
        'channel_invalid' => 'Le canal n\'est pas valide pour cet enregistrement.',
        'state_invalid' => 'L\'état n\'est pas valide.',
        'cursor_invalid' => 'Le curseur n\'est pas valide pour cette requête.',
        'person_not_found' => 'La personne indiquée n\'existe pas.',
        'pickup_relationship_invalid' => 'Le lien avec l\'élève n\'est pas valide.',
        'pickup_kind_invalid' => 'Le type d\'autorisation n\'est pas valide.',
        'date_invalid' => 'La date n\'est pas valide (format AAAA-MM-JJ).',
        'date_range_invalid' => 'La date de fin ne peut pas être antérieure à la date de début (pour une autorisation ponctuelle, il doit s\'agir du même jour).',
        'datetime_invalid' => 'La date et l\'heure ne sont pas valides (format ISO 8601).',
        'authorized_at_future' => 'La date et l\'heure de l\'autorisation ne peuvent pas être futures.',
        'reason_too_long' => 'Le motif ne peut pas dépasser :max caractères.',
        'text_invalid' => 'La valeur doit être un texte.',
        'integer_out_of_range' => 'La valeur doit être un nombre entier compris entre :min et :max.',
        'text_too_long' => 'Le texte ne peut pas dépasser :max caractères.',
        'at_least_one_field' => 'Indiquez au moins une donnée à corriger.',
    ],
];
