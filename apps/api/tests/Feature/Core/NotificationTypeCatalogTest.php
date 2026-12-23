<?php

use App\Modules\Core\Domain\InvalidNotificationTypeException;
use App\Modules\Core\Domain\ModuleCatalog;
use App\Modules\Core\Domain\ModuleDescriptor;
use App\Modules\Core\Domain\NotificationCategory;
use App\Modules\Core\Domain\NotificationChannel;
use App\Modules\Core\Domain\NotificationPriority;
use App\Modules\Core\Domain\NotificationTypeCatalog;
use App\Modules\Core\Domain\UnknownNotificationTypeException;
use App\Modules\Core\Infrastructure\DeclaredNotificationTypeCatalog;

/**
 * REQ-CORE-007 (1.19a-1): catálogo de tipos de aviso declarados en los
 * descriptores (`ADR-079 §4.1.2`; `REQ-COM` `RN-COM-01`, `-02`, `-08`, `-17`).
 */

/** @return array<string, mixed> */
function declaredType(array $overrides = []): array
{
    return [
        'code' => 'demo.aviso_nuevo',
        'category' => 'servicio_educativo',
        'priority' => 'normal',
        'channels' => ['email', 'push'],
        'link' => true,
        'params' => [['name' => 'alumno_nombre', 'student' => true], ['name' => 'fecha']],
        'subject_params' => ['fecha'],
        ...$overrides,
    ];
}

/** @param list<array<string, mixed>> $types */
function catalogFor(array $types): DeclaredNotificationTypeCatalog
{
    $descriptor = ModuleDescriptor::fromArray(['code' => 'demo', 'name_key' => 'modules.demo', 'phase' => '1', 'notification_types' => $types]);

    $modules = Mockery::mock(ModuleCatalog::class);
    $modules->shouldReceive('all')->andReturn([$descriptor]);

    return new DeclaredNotificationTypeCatalog($modules);
}

test('REQ-CORE-007 RN-COM-02: un tipo declarado expone categoría, prioridad, canales y enlace', function (): void {
    $type = catalogFor([declaredType()])->get('demo.aviso_nuevo');

    expect($type->category)->toBe(NotificationCategory::ServicioEducativo)
        ->and($type->priority)->toBe(NotificationPriority::Normal)
        ->and($type->channels)->toBe([NotificationChannel::Email, NotificationChannel::Push])
        ->and($type->hasLink)->toBeTrue()
        ->and($type->params[0]->student)->toBeTrue()
        ->and($type->subjectParams)->toBe(['fecha']);
});

test('CA-COM-001 RN-COM-01: pedir un tipo no declarado lanza la excepción del catálogo', function (): void {
    $catalog = catalogFor([declaredType()]);

    expect($catalog->find('demo.otro'))->toBeNull()
        ->and(fn () => $catalog->get('demo.otro'))->toThrow(UnknownNotificationTypeException::class);
});

test('CA-COM-001: el catálogo real del contenedor tampoco admite un tipo no declarado', function (): void {
    expect(fn () => app(NotificationTypeCatalog::class)->get('core.no_existe'))->toThrow(UnknownNotificationTypeException::class);
});

test('CA-COM-008 CA-COM-017 RN-COM-08 RN-COM-17: todos los tipos declarados por los módulos cumplen las reglas', function (): void {
    // Resolver el catálogo construye cada descriptor: una declaración que incumpla las reglas lanza aquí.
    $types = app(NotificationTypeCatalog::class)->all();

    foreach ($types as $type) {
        foreach ($type->params as $param) {
            expect($param->specialCategory)->toBeFalse("{$type->code}: {$param->name}");

            if ($param->student) {
                expect($type->subjectParams)->not->toContain($param->name);
            }
        }

        if ($type->category === NotificationCategory::ObligacionContractualLegal) {
            expect($type->minimumContent)->not->toBeEmpty($type->code);
        }
    }

    expect($types)->toBeArray();
});

test('CA-COM-008 RN-COM-08: un parámetro de alumno en el asunto se rechaza', function (): void {
    expect(fn () => catalogFor([declaredType(['subject_params' => ['alumno_nombre']])]))
        ->toThrow(InvalidNotificationTypeException::class, 'RN-COM-08');
});

test('CA-COM-008 RN-COM-08: un parámetro de categoría especial se rechaza, esté o no en el asunto', function (): void {
    $params = [['name' => 'diagnostico', 'special_category' => true]];

    expect(fn () => catalogFor([declaredType(['params' => $params, 'subject_params' => []])]))
        ->toThrow(InvalidNotificationTypeException::class, 'categoría especial');
});

test('CA-COM-017 RN-COM-17: obligación contractual o legal sin contenido mínimo declarado se rechaza', function (): void {
    $type = declaredType(['category' => 'obligacion_contractual_legal', 'params' => [['name' => 'importe']], 'subject_params' => []]);

    expect(fn () => catalogFor([$type]))->toThrow(InvalidNotificationTypeException::class, 'RN-COM-17')
        ->and(fn () => catalogFor([[...$type, 'minimum_content' => ['importe', 'fecha']]]))->toThrow(InvalidNotificationTypeException::class)
        ->and(catalogFor([[...$type, 'minimum_content' => ['importe']]])->get('demo.aviso_nuevo')->minimumContent)->toBe(['importe']);
});

test('CA-COM-017 RN-COM-17: obligación contractual o legal no admite datos del alumno', function (): void {
    $type = declaredType([
        'category' => 'obligacion_contractual_legal',
        'params' => [['name' => 'alumno_nombre', 'student' => true]],
        'subject_params' => [],
        'minimum_content' => ['alumno_nombre'],
    ]);

    expect(fn () => catalogFor([$type]))->toThrow(InvalidNotificationTypeException::class, 'alumno');
});

test('REQ-CORE-007 RN-COM-02: declaraciones mal formadas se rechazan', function (array $overrides): void {
    expect(fn () => catalogFor([declaredType($overrides)]))->toThrow(InvalidNotificationTypeException::class);
})->with([
    'código de otro módulo' => [['code' => 'otro.aviso']],
    'código sin formato' => [['code' => 'demo.aviso.dos']],
    'código con salto final (#1001)' => [['code' => "demo.aviso\n"]],
    'parámetro con salto final (#1001)' => [['params' => [['name' => "fecha\n"]]]],
    'categoría desconocida' => [['category' => 'publicidad']],
    'prioridad desconocida' => [['priority' => 'alta']],
    'canal desconocido' => [['channels' => ['fax']]],
    'sms reservado (ADR-079 §4.3)' => [['channels' => ['sms']]],
    'canal repetido' => [['channels' => ['email', 'email']]],
    'parámetro repetido' => [['params' => [['name' => 'fecha'], ['name' => 'fecha']]]],
    'asunto con parámetro no declarado' => [['subject_params' => ['otro']]],
]);

test('REQ-CORE-007 RN-COM-01: un código declarado dos veces se rechaza', function (): void {
    expect(fn () => catalogFor([declaredType(), declaredType()])->all())->toThrow(InvalidNotificationTypeException::class);
});
