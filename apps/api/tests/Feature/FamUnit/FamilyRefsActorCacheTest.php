<?php

use App\Modules\Core\Domain\ActiveUserRef;
use App\Modules\Core\Domain\PersonDirectory;
use App\Modules\Core\Domain\UserDirectory;
use App\Modules\FamUnit\Application\FamilyRefs;
use App\Modules\FamUnit\Application\GuardianService;

// REQ-PRL-004 (1.14c-b, hallazgo Bajo de seguridad): un usuario borrado o de otro centro nunca se resuelve; su resultado
// vacío se memoriza igualmente para no repetir la consulta por fila (N+1).

test('REQ-PRL-004: un recorded_by no resuelto se consulta una sola vez y devuelve cadena vacía', function (): void {
    $directory = Mockery::mock(UserDirectory::class);
    $directory->shouldReceive('refsByIds')->once()->with([99])->andReturn([]);

    $refs = new FamilyRefs(Mockery::mock(PersonDirectory::class), $directory, app(GuardianService::class));

    expect($refs->actorDisplayName(99))->toBe('')
        ->and($refs->actorDisplayName(99))->toBe('')
        ->and($refs->actorPublicId(99))->toBeNull();
});

test('REQ-PRL-004: los resueltos y los no resueltos conviven sin repetir consultas', function (): void {
    $directory = Mockery::mock(UserDirectory::class);
    $directory->shouldReceive('refsByIds')->once()->with([1, 2])
        ->andReturn([1 => new ActiveUserRef(1, '01HABCDEF', 'Ana Ejemplo')]);

    $refs = new FamilyRefs(Mockery::mock(PersonDirectory::class), $directory, app(GuardianService::class));
    $refs->preloadActors([1, 2]);

    expect($refs->actorDisplayName(1))->toBe('Ana Ejemplo')
        ->and($refs->actorPublicId(1))->toBe('01HABCDEF')
        ->and($refs->actorDisplayName(2))->toBe('')
        ->and($refs->actorPublicId(2))->toBeNull();
});
