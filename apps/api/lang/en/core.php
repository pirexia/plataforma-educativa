<?php

// See lang/es/core.php for the authoritative comment.

return [
    'mail' => [
        'notification' => [
            'greeting' => 'Hello, :name.',
            'cta' => 'Open in the platform',
            'footer' => 'Automatic notice from :tenant. Please do not reply to this email.',
            'footer_reply' => 'Automatic notice from :tenant. If you reply to this email, your reply will reach the school.',
        ],

        'invitation' => [
            'subject' => 'Activate your account at :tenant',
            'greeting' => 'Hello, :name.',
            'body' => 'You have been invited to join :tenant on the school management platform.',
            'cta' => 'Activate my account',
            'expires' => 'This link expires in :days days. If you were not expecting this, you can ignore it.',
        ],
    ],

    'notification' => [
        'category_not_optional' => 'This notification category cannot be changed.',
        'channel_unknown' => 'This notification channel does not exist.',
        'sender_name_invalid' => 'The sender name is not valid: no line breaks, email addresses or web addresses.',
        'reply_to_invalid' => 'The reply address is not a valid email address.',
    ],

    'errors' => [
        'notification_unread_rate_limited' => 'You have requested the notification count too many times. Please try again shortly.',
        'export_rate_limited' => 'You have reached the limit of export requests. Try again in about :minutes minutes.',
    ],

    'validation' => [
        'filter_unknown' => 'This filter does not exist.',
        'locale_not_active' => 'The language ":locale" is not active for this school.',
        'default_locale_not_active' => 'The default language must be among the active languages.',
        'active_locales_empty' => 'At least one language must be active.',
        'mfa_allowed_methods_requires_totp' => 'The TOTP method cannot be disabled: it is the only one that does not depend on an external provider.',
        'mfa_allowed_methods_sms_unavailable' => 'The SMS method is not available yet: no provider is configured.',
        'role_patch_field_not_allowed' => 'This endpoint only accepts the "mfa_required" field.',
        'contrast_insufficient' => 'The palette contrast (:ratio:1) does not reach the required minimum (:required:1, WCAG 2.2 AA).',
        'document_number_invalid' => 'The document number is not valid for the given type.',
        'document_duplicate' => 'A living person with the same document type and number already exists in this school.',
        'document_type_invalid' => 'The given document type is not supported.',
        'document_incomplete' => 'Provide both the document type and the document number, or neither.',
        'email_duplicate' => 'A living user with this access email already exists in this school.',
        'role_not_found' => 'One of the given roles does not exist in this school.',
        'role_permission_exceeds_own' => 'You cannot assign a role that grants permissions you do not have yourself.',
        'file_type_mismatch' => 'The file\'s real type does not match the declared one.',
        'image_dimensions' => 'The image cannot be read or exceeds the maximum dimensions.',
        'svg_unrepairable' => 'The SVG cannot be safely sanitized.',
        'empty_string_not_allowed' => 'To clear this field, send null instead of an empty string.',
        'query_boolean_invalid' => 'The value must be "true" or "false".',
        'cannot_modify_self' => 'You cannot perform this action on your own account.',
        'last_school_administrator' => 'There must always be at least one active School Administrator.',
        'invitation_requires_pending_user' => 'Only a user in pending status can be invited.',
        'invitation_already_accepted' => 'This invitation has already been accepted and cannot be revoked.',
        'enabled_not_editable' => 'The module\'s enabled state cannot be changed through this endpoint.',
        'import_unknown_header' => 'The file header does not match the expected format.',
        'cursor_invalid' => 'The pagination cursor is not valid for this query.',
        'export_range_too_large' => 'The requested range exceeds the allowed row limit; narrow it and try again.',
        'pdf_export_not_available' => 'PDF export is not available yet; use CSV.',
        'filter_value_invalid' => 'The value ":value" is not valid for this filter.',
        'export_search_not_supported' => 'The user export does not support free-text search ("q"); use the structured filters.',
        'export_not_ready' => 'The export is still being generated; try again in a few minutes.',
        'export_failed' => 'The generation of this export has failed.',
        'import_not_validated' => 'The batch must be validated before it can be executed.',
        'import_already_executed' => 'This batch has already been executed or is being executed and cannot be discarded.',

        'role_code_taken' => 'A living role in this school already uses this code.',
        'role_code_immutable' => 'A role\'s code cannot be changed: it is its stable reference.',
        'role_name_system' => 'A predefined role does not accept a literal name: use its translation.',
        'clone_source_not_found' => 'The given source role does not exist in this school.',
        'clone_requires_special_data_access' => 'You cannot clone this role: it grants access to special category data and you cannot activate it.',
        'clone_and_permissions_exclusive' => 'You cannot provide both "clone_from" and "permissions".',
        'scope_not_applicable' => 'The scope ":scope" cannot be granted for this permission.',
        'scope_resolver_missing' => 'The scope ":scope" cannot be granted yet: its resolver is not registered.',
        'permission_not_found' => 'The permission code ":code" does not exist in the catalog.',
        'permission_retired' => 'The permission code ":code" is no longer available.',
        // Issue #359: mensajes genéricos de POST /roles con clone_from (sin código ni ámbito del origen).
        'clone_source_permission_retired' => 'The source role contains a permission that is no longer available; it cannot be cloned.',
        'clone_source_permission_not_found' => 'The source role contains a permission that does not exist in the catalog; it cannot be cloned.',
        'clone_source_scope_not_applicable' => 'The source role contains a grant with a scope that cannot be granted; it cannot be cloned.',
        'clone_source_scope_resolver_missing' => 'The source role contains a grant with a scope that cannot be granted yet; it cannot be cloned.',
        'clone_source_not_clonable' => 'You cannot clone this role: it grants something you cannot activate.',
        'permission_duplicated' => 'The permission code ":code" appears more than once.',
        'role_is_system' => 'A role from the school\'s provisioning cannot be deleted.',
        'role_has_assignments' => 'This role has :users_count assigned user(s) and cannot be deleted.',
        // REQ-PERM/funcional.md §20.2.1 (1.5b, RN-PERM-47).
        'administration_capacity_lost' => 'This operation would leave the school with no active user holding all the administration permissions. Affected permissions: :codes. First grant those permissions to another active person at the school.',
    ],

    'authorization' => [
        'cannot_grant_unheld_permission' => 'You cannot grant permission ":code" with scope ":scope": you do not have it yourself.',
        'cannot_grant_unheld_role_permission' => 'You cannot assign this role: it grants a permission you do not have yourself.',
        'special_data_access_not_held' => 'You cannot activate access to special category data: you do not have it yourself.',
    ],

    'inert_reasons' => [
        'inerte_permiso_retirado' => 'No module declares this permission anymore.',
        'inerte_modulo' => 'This permission\'s module is not enabled for this school.',
        'inerte_datos_especiales' => 'The grant comes from a role without access to special category data.',
        'inerte_sin_resolutor' => 'This grant\'s scope does not apply to this permission.',
    ],

    // REQ-PERM/api.md §14.3 (1.5b, S-PERM-2): name of each resource of the
    // permissions this module declares (`resource_label_key`).
    'permissions' => [
        'resources' => [
            'usuario' => 'Users',
            'invitacion' => 'Invitations',
            'asignacion_rol' => 'Role assignments',
            'rol' => 'Roles',
            'permiso' => 'Permissions',
            'configuracion' => 'Settings',
            'modulo' => 'Modules',
            'auditoria' => 'Audit',
            'rol_datos_especiales' => 'Special-category data of a role',
            'permiso_efectivo' => 'Effective permissions',
            'configuracion_avisos' => 'Notification settings',
            'entrega_aviso' => 'Notification deliveries',
        ],
    ],

    'idempotency' => [
        'missing' => 'The Idempotency-Key header is missing and required for this operation.',
        'malformed' => 'The Idempotency-Key header must be a ULID.',
        'body_mismatch' => 'The same idempotency key was used with a different body.',
        'in_progress' => 'The same idempotency key is still being processed.',
    ],

    'import' => [
        'campo_obligatorio_vacio' => 'The ":column" column is required and is empty.',
        'formato_invalido' => 'The value of the ":column" column has an invalid format.',
        'duplicado_en_fichero' => 'The value of the ":column" column appears more than once in the file.',
        'duplicado_en_base_de_datos' => 'The value of the ":column" column already belongs to another person or user of the school.',
        'idioma_no_activo' => 'The given language is not active for this school.',
        'rol_no_encontrado' => 'One of the given roles does not exist in this school.',
        'rol_no_concedible' => 'Column “:column” includes a role you cannot grant: you do not hold all of its permissions yourself.',
        'limite_filas_superado' => 'The file exceeds the maximum of :max data rows. Split it into several files.',
        'tipo_documento_no_valido' => 'The given document type is not supported.',
        'documento_incompleto' => 'Provide both the document type and the document number, or neither.',
    ],
];
