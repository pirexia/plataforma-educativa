<?php

// CLAUDE.md §8, RSEC-OWASP-005 (issue #704): cabeceras de seguridad en toda respuesta de la API.

test('RSEC-OWASP-005: toda respuesta de la API, también la de error, lleva las cabeceras de seguridad (issue #704)', function (): void {
    foreach (['/api/health' => 200, '/api/v1/me' => 404] as $path => $status) {
        $this->getJson('http://no-existe.'.config('tenancy.base_domain').$path)
            ->assertStatus($status)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }
});

test('RSEC-OWASP-006: las respuestas JSON de la API, también las de error, llevan una CSP que no permite cargar nada (issue #677)', function (): void {
    foreach (['/api/health' => 200, '/api/v1/me' => 404] as $path => $status) {
        $this->getJson('http://no-existe.'.config('tenancy.base_domain').$path)
            ->assertStatus($status)
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
    }
});
