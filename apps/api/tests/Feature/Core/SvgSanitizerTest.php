<?php

use App\Modules\Core\Application\SvgSanitizer;
use App\Support\Api\ApiException;

/**
 * RSEC-OWASP-012, issue #54: un SVG con subconjunto interno de DTD se rechaza de forma explícita; el DOCTYPE simple
 * de un editor se acepta y no sale en el resultado.
 */
const SVG_BODY = '<svg xmlns="http://www.w3.org/2000/svg"><rect width="1" height="1"/></svg>';

test('RSEC-OWASP-012: acepta un SVG con DOCTYPE externo simple y lo retira (#54)', function (): void {
    $doctype = '<!DOCTYPE svg PUBLIC "-//W3C//DTD SVG 1.1//EN" "http://www.w3.org/Graphics/SVG/1.1/DTD/svg11.dtd">';

    $clean = (new SvgSanitizer)->sanitize('<?xml version="1.0"?>'.$doctype.SVG_BODY);

    expect($clean)->toContain('<rect')->not->toContain('DOCTYPE');
});

test('RSEC-OWASP-012: rechaza un DOCTYPE con subconjunto interno (#54)', function (string $subset): void {
    expect(fn () => (new SvgSanitizer)->sanitize("<!DOCTYPE svg [{$subset}]>".SVG_BODY))
        ->toThrow(ApiException::class);
})->with([
    'entidad externa' => ['<!ENTITY xxe SYSTEM "file:///etc/passwd">'],
    'entidad interna' => ['<!ENTITY a "aaaaaaaaaa">'],
    'declaración inocua' => ['<!ELEMENT svg ANY>'],
]);
