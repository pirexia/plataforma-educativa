<?php

// operacion.md §2. REQ-CORE (paso 1.1). Ninguna es secreta.

return [

    /*
    |--------------------------------------------------------------------------
    | Caducidad de la invitación (RN-CORE-10)
    |--------------------------------------------------------------------------
    */
    'invitation_ttl_days' => (int) env('CORE_INVITATION_TTL_DAYS', 7),

    /*
    |--------------------------------------------------------------------------
    | Salud de la cola (issue #128)
    |--------------------------------------------------------------------------
    | `core:queue-health` falla si hay un trabajo disponible sin tomar desde
    | hace este número de minutos. Es la señal de «sin worker».
    */
    'queue_health_max_age_minutes' => (int) env('CORE_QUEUE_HEALTH_MAX_AGE_MINUTES', 5),

    /*
    |--------------------------------------------------------------------------
    | Retención de avisos (REQ-CORE-007, OPEN-079-09)
    |--------------------------------------------------------------------------
    | Avisos y entregas se purgan a los 12 meses, por lotes. Decidido; sin
    | variable de entorno a propósito.
    */
    'notification_retention_months' => 12,
    'notification_purge_batch_size' => 1000,

    /*
    |--------------------------------------------------------------------------
    | Topes del envío masivo (REQ-CORE-007, RN-COM-13, OPEN-COM-14 y -36)
    |--------------------------------------------------------------------------
    | Iguales para todos los centros hasta que haya planes (REQ-SAAS); sin
    | variable de entorno a propósito.
    */
    'notification_limits' => ['massive_recipients' => 2000, 'massive_sends_per_day' => 20],

    /*
    |--------------------------------------------------------------------------
    | Cortacircuitos de envío de avisos (ADR-079 §4.8.5)
    |--------------------------------------------------------------------------
    | Fallos del proveedor que abren el circuito, por centro y en total; la
    | cuenta caduca a los `window_seconds` sin fallos.
    */
    'notification_breaker' => [
        'tenant_threshold' => 5,
        'global_threshold' => 10,
        'window_seconds' => 300,
        'open_seconds' => 60,
    ],

    /*
    |--------------------------------------------------------------------------
    | Límite del sondeo de avisos no leídos (REQ-CORE-007)
    |--------------------------------------------------------------------------
    | Por centro y usuario. La SPA sondea una vez por minuto y por pestaña
    | visible: 60 por minuto deja margen para varias pestañas y para el foco.
    */
    'notification_unread_rate_limit' => ['attempts' => 60, 'decay_seconds' => 60],

    /*
    |--------------------------------------------------------------------------
    | Importación masiva de usuarios
    |--------------------------------------------------------------------------
    */
    'import_max_rows' => (int) env('CORE_IMPORT_MAX_ROWS', 20000),
    'import_retention_days' => (int) env('CORE_IMPORT_RETENTION_DAYS', 30),

    /*
    |--------------------------------------------------------------------------
    | Exportación del registro de auditoría
    |--------------------------------------------------------------------------
    */
    // Issue #296: peticiones de exportación por centro y usuario, un cubo por exportación (usuarios, auditoría).
    'export_rate_limit' => ['attempts' => 10, 'decay_seconds' => 3600],
    'export_max_rows' => (int) env('CORE_EXPORT_MAX_ROWS', 500000),
    'export_retention_days' => (int) env('CORE_EXPORT_RETENTION_DAYS', 7),

    /*
    |--------------------------------------------------------------------------
    | URLs firmadas de activos (branding, informes, exportaciones)
    |--------------------------------------------------------------------------
    */
    'signed_url_ttl_minutes' => (int) env('CORE_SIGNED_URL_TTL_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Validación de documentos (OPEN-CORE-06, decisión (b))
    |--------------------------------------------------------------------------
    |
    | Conmutador por entorno. `production` fuerza esta comprobación a
    | `true` sin excepción — verificado por
    | Core\Infrastructure\CoreServiceProvider::boot() (ver
    | tests/Feature/Core/DocumentValidationConfigTest.php), no solo por
    | esta nota de documentación: REQ-SEED-005 necesita sembrar documentos
    | con dígito de control inválido a propósito, y eso solo puede
    | ocurrir fuera de producción.
    |
    */
    'documents' => [
        'validate_check_digit' => (bool) env('CORE_VALIDATE_DOCUMENT_CHECK_DIGIT', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Motor de feature flags (REQ-BO-005 puntos 1-2, sub-paso 1.6e)
    |--------------------------------------------------------------------------
    |
    | El evaluador vive en REQ-CORE (funcional.md §5.11.8, §12.3) aunque el
    | nombre de la variable de entorno conserve el prefijo `BO_` —
    | operacion.md §4.3 ya la nombra así, y esta clave es la referencia
    | canónica de implementación. OPEN-BO-24, decisión (b): TTL de la
    | única entrada de caché del catálogo completo, no por flag ni por
    | sujeto.
    |
    */
    'feature_flags' => [
        'cache_ttl_seconds' => (int) env('BO_FLAG_CACHE_TTL', 300),
    ],

];
