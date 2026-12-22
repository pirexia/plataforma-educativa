<?php

/*
 * Issue #89, RN-AUTH-26, RN-AUTH-30, RN-AUTH-49 (ADR-037 §7.2): la plantilla de `EnvironmentFile=` recoge las variables de
 * sesión y de REQ-AUTH que REQ-AUTH/operacion.md dice que recoge, y ninguna opcional queda vacía (se leería como 0).
 */
test('issue #89 (RN-AUTH-26, RN-AUTH-30, RN-AUTH-49): plataforma.env.example recoge las variables de sesión y de REQ-AUTH', function (): void {
    $template = (string) file_get_contents(base_path('../../infra/quadlet/plataforma.env.example'));
    $defaults = (string) file_get_contents(base_path('config/auth-local.php'));

    expect($template)->toMatch('/^SESSION_DRIVER=database$/m')
        ->toMatch('/^SESSION_LIFETIME=480$/m')
        ->not->toMatch('/^SESSION_DOMAIN=/m');

    foreach ([
        'AUTH_SESSION_TIMEOUT_MAX_MINUTES', 'AUTH_LOCKOUT_MINUTES', 'AUTH_DEVICE_COOKIE_TTL_DAYS',
        'AUTH_NEW_DEVICE_ALERTS_PER_DAY', 'AUTH_USER_SESSION_RETENTION_DAYS', 'AUTH_KNOWN_DEVICE_RETENTION_DAYS',
        'AUTH_USER_AGENT_MAX_LENGTH',
    ] as $variable) {
        // Comentada y con el mismo valor por defecto que el código.
        expect($template)->toMatch("/^# {$variable}=\d+$/m")->not->toMatch("/^{$variable}=$/m");

        preg_match("/^# {$variable}=(\d+)$/m", $template, $documented);
        preg_match("/env\('{$variable}', (\d+)\)/", $defaults, $code);
        expect($documented[1])->toBe($code[1], $variable);
    }
})->skip(fn () => ! is_file(base_path('../../infra/quadlet/plataforma.env.example')), 'La raíz del repositorio no está montada.');
