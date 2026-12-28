<?php

use Illuminate\Support\Str;

// INV-009, #1113: ninguna regla ni campo de las peticiones de `/api/platform` queda sin traducción (mensaje en inglés o
// con el nombre interno del campo).
test('INV-009 #1113: toda regla y todo campo de /api/platform tienen traducción en los cuatro idiomas', function (string $locale): void {
    $validation = require lang_path("{$locale}/validation.php");
    $missing = [];

    $files = glob(app_path('Modules/Backoffice/Http/Requests/*.php'));
    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        $class = 'App\\Modules\\Backoffice\\Http\\Requests\\'.basename($file, '.php');

        foreach (app()->call([new $class, 'rules']) as $field => $rules) {
            if (! isset($validation['attributes'][$field])) {
                $missing[] = "attributes.{$field}";
            }

            foreach ((array) (is_string($rules) ? explode('|', $rules) : $rules) as $rule) {
                $name = Str::snake(is_string($rule) ? explode(':', $rule)[0] : class_basename($rule));

                if (! in_array($name, ['bail', 'nullable', 'sometimes'], true) && ! isset($validation[$name])) {
                    $missing[] = $name;
                }
            }
        }
    }

    expect(array_values(array_unique($missing)))->toBe([]);
})->with(['es', 'en', 'de', 'fr']);
