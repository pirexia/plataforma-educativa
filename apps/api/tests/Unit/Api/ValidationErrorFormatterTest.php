<?php

use App\Modules\Acad\Http\Requests\Rules\PlainText as AcadPlainText;
use App\Modules\Calif\Http\Requests\Rules\PlainText as CalifPlainText;
use App\Modules\FamUnit\Http\Requests\Rules\ListOfUlids;
use App\Modules\FamUnit\Http\Requests\Rules\PlainText as FamUnitPlainText;
use App\Support\Api\Rules\InList;
use App\Support\Api\ValidationErrorFormatter;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\MessageBag;

/**
 * INV-007, ADR-038 §6.3, issue #60: el `code` de un error de validación lleva el prefijo del módulo que declara la
 * regla, y los `code` ya publicados no cambian.
 */
function validationCodeOf(string $rule): string
{
    $validator = Mockery::mock(Validator::class);
    $validator->shouldReceive('failed')->andReturn(['campo' => [$rule => []]]);
    $validator->shouldReceive('errors')->andReturn(new MessageBag(['campo' => ['mensaje']]));

    return ValidationErrorFormatter::fromValidator($validator)['campo'][0]['code'];
}

test('INV-007: las reglas de Laravel y las compartidas son vocabulario de core', function (): void {
    expect(validationCodeOf('Required'))->toBe('core.validation.required')
        ->and(validationCodeOf(InList::class))->toBe('core.validation.in_list');
});

test('INV-007: una regla de clase de un módulo sale con el prefijo de su módulo (#60)', function (): void {
    expect(validationCodeOf('App\\Modules\\FamUnit\\Http\\Requests\\Rules\\SiblingLimit'))
        ->toBe('fam_unit.validation.sibling_limit')
        ->and(validationCodeOf('App\\Modules\\Auth\\Rules\\PasswordPolicy'))->toBe('auth.validation.password_policy');
});

test('ADR-038 §6.3: los code publicados antes de #60 no cambian', function (string $rule, string $code): void {
    expect(validationCodeOf($rule))->toBe($code);
})->with([
    [AcadPlainText::class, 'core.validation.plain_text'],
    [CalifPlainText::class, 'core.validation.plain_text'],
    [FamUnitPlainText::class, 'core.validation.plain_text'],
    [ListOfUlids::class, 'core.validation.list_of_ulids'],
]);
