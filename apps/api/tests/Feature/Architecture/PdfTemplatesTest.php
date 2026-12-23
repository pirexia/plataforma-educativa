<?php

pest()->group('arch');

/*
 * REQ-CORE/servicio-pdf.md §3.3 (REQ-CALIF-002; controles 1 y 8 de ADR-078 §6.2): en las plantillas de PDF no hay salida
 * sin escapar, JavaScript ni referencias a la red o al disco. Es plantilla de PDF toda vista Blade bajo un directorio
 * `pdf` (de `resources/views` o de un módulo) y la de referencia de las pruebas.
 */

/** @return array{checked: list<string>, violations: list<string>} */
function pdfTemplateViolations(array $roots): array
{
    $checked = [];
    $violations = [];

    foreach ($roots as $root) {
        if (! is_dir($root)) {
            continue;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            $path = str_replace('\\', '/', $file->getPathname());

            if (! str_ends_with($path, '.blade.php') || preg_match('~/pdf/~i', $path) !== 1) {
                continue;
            }

            $checked[] = $path;
            preg_match_all('~\{!!|<script|https?:|file:~i', (string) file_get_contents($path), $matches);

            foreach (array_unique($matches[0]) as $match) {
                $violations[] = "{$path}: «{$match}»";
            }
        }
    }

    return ['checked' => $checked, 'violations' => $violations];
}

test('REQ-CALIF-002: las plantillas de PDF no llevan salida sin escapar, scripts ni URL', function (): void {
    $result = pdfTemplateViolations([resource_path('views'), app_path(), base_path('tests/Support/Pdf')]);

    expect(implode("\n", $result['checked']))
        ->toContain('resources/views/pdf/layout.blade.php')
        ->toContain('resources/views/pdf/partials/base-style.blade.php')
        ->toContain('tests/Support/Pdf/views/reference.blade.php')
        ->and($result['violations'])->toBe([], implode("\n", $result['violations']));
});

test('REQ-CALIF-002, control negativo: la comprobación detecta cada construcción prohibida', function (string $content): void {
    $dir = sys_get_temp_dir().'/pdftpl_'.bin2hex(random_bytes(4));
    mkdir("{$dir}/pdf", 0777, true);
    file_put_contents("{$dir}/pdf/mala.blade.php", $content);

    try {
        expect(pdfTemplateViolations([$dir])['violations'])->toHaveCount(1);
    } finally {
        unlink("{$dir}/pdf/mala.blade.php");
        rmdir("{$dir}/pdf");
        rmdir($dir);
    }
})->with([
    'sin escapar' => ['<p>{!! $nombre !!}</p>'],
    'script' => ['<SCRIPT>x()</SCRIPT>'],
    'http' => ['<img src="http://example.com/a.png">'],
    'https' => ['<img src="https://example.com/a.png">'],
    'file' => ['<img src="file:///etc/passwd">'],
]);
