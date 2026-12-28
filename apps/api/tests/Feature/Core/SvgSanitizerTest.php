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

test('RSEC-OWASP-012: una bomba de entidades de parámetro se rechaza sin llegar a parsearla (#54)', function (): void {
    $subset = '<!ENTITY % p0 "'.str_repeat('<!--x-->', 10).'">';

    foreach (range(1, 4) as $level) {
        $subset .= "<!ENTITY % p{$level} \"".str_repeat('&#37;p'.($level - 1).';', 10).'">';
    }

    $started = microtime(true);

    expect(fn () => (new SvgSanitizer)->sanitize("<!DOCTYPE svg [{$subset} %p4;]>".SVG_BODY))->toThrow(ApiException::class);
    expect(microtime(true) - $started)->toBeLessThan(1.0);
});

test('RSEC-OWASP-012: rechaza otra codificación y una entidad que quedaría sin declarar (#54)', function (string $svg): void {
    expect(fn () => (new SvgSanitizer)->sanitize($svg))->toThrow(ApiException::class);
})->with([
    'UTF-16' => [mb_convert_encoding('<?xml version="1.0" encoding="UTF-16"?><!DOCTYPE svg [<!ENTITY a "b">]>'.SVG_BODY, 'UTF-16', 'UTF-8')],
    'UTF-7 declarado' => ['<?xml version="1.0" encoding="UTF-7"?>'.SVG_BODY],
    'entidad de un DTD externo' => ['<!DOCTYPE svg SYSTEM "x.dtd"><svg xmlns="http://www.w3.org/2000/svg"><text>&nbsp;</text></svg>'],
]);

test('RSEC-OWASP-012: un esquema javascript: partido con tabuladores o saltos se elimina', function (string $href): void {
    $clean = (new SvgSanitizer)->sanitize("<svg xmlns=\"http://www.w3.org/2000/svg\"><a href=\"{$href}\"><rect/></a></svg>");

    expect($clean)->not->toContain('href=');
})->with(['java&#9;script:alert(1)', 'java&#10;script:alert(1)', 'java&#13;script:alert(1)']);

test('RSEC-OWASP-012: un relleno que agota la expresión regular no abre la comprobación de codificación', function (): void {
    $svg = '<?xml version="1.0"'.str_repeat(' ', 1_040_000).'encoding="UTF-7"?>'.SVG_BODY;

    expect(fn () => (new SvgSanitizer)->sanitize($svg))->toThrow(ApiException::class);
});

test('RSEC-OWASP-012: javascript: por XLink con otro prefijo o por animación se elimina', function (string $inner): void {
    $clean = (new SvgSanitizer)->sanitize(
        "<svg xmlns=\"http://www.w3.org/2000/svg\" xmlns:xl=\"http://www.w3.org/1999/xlink\">{$inner}</svg>",
    );

    expect($clean)->not->toContain('javascript:');
})->with([
    'xl:href' => ['<a xl:href="javascript:alert(1)"><rect/></a>'],
    'animate values' => ['<a><animate attributeName="href" values="#a;javascript:alert(1)"/><rect/></a>'],
    'set to' => ['<a><set attributeName="href" to="javascript:alert(1)"/><rect/></a>'],
]);
