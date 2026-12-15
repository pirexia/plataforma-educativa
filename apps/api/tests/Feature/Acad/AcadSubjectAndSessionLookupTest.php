<?php

use App\Modules\Acad\Domain\SubjectDirectory;
use App\Modules\Acad\Domain\TimetableSessionDirectory;
use Illuminate\Support\Facades\DB;
use Tests\Support\AsistenciaTestHelpers as Att;

// REQ-ACAD-003 (1.13-a2), asistencia.md §8.2 (ampliación aprobada 2026-12-15), RN-ACAD-165, INV-001, INV-007, INV-015:
// `SubjectDirectory::findManyById` y `TimetableSessionDirectory::findManyById`.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

test('§8.2 INV-001: findManyById de asignaturas y sesiones devuelve las vivas del centro por id y omite desconocidas y de otro centro', function (): void {
    $s = Att::world('lookup-a');
    $other = Att::world('lookup-b');
    $ids = $s['ids'];

    $subjects = Att::inTenant($s, fn () => app(SubjectDirectory::class)->findManyById([$ids['mat'], $ids['len'], 999999999]));
    $sessions = Att::inTenant($s, fn () => app(TimetableSessionDirectory::class)->findManyById([$ids['sessionP'], $ids['sessionQ'], 999999999]));

    expect(array_keys($subjects))->toBe([$ids['mat'], $ids['len']])
        ->and($subjects[$ids['mat']]->publicId)->toBe($s['api']['subject'])
        ->and($subjects[$ids['len']]->code)->toBe('LEN')
        ->and($subjects[$ids['len']]->nameTranslations['es-ES'])->toBe('Lengua')
        ->and(array_keys($sessions))->toBe([$ids['sessionP'], $ids['sessionQ']])
        ->and($sessions[$ids['sessionP']]->subjectId)->toBe($ids['mat'])
        ->and($sessions[$ids['sessionP']]->groupId)->toBe($ids['groupA'])
        ->and($sessions[$ids['sessionP']]->weekday)->toBe(1)
        ->and($sessions[$ids['sessionQ']]->weekday)->toBe(2)
        ->and(Att::inTenant($s, fn () => app(SubjectDirectory::class)->findManyById([])))->toBe([])
        ->and(Att::inTenant($s, fn () => app(TimetableSessionDirectory::class)->findManyById([])))->toBe([])
        // INV-001: el otro centro no resuelve ids del primero.
        ->and(Att::inTenant($other, fn () => app(SubjectDirectory::class)->findManyById([$ids['mat'], $ids['len']])))->toBe([])
        ->and(Att::inTenant($other, fn () => app(TimetableSessionDirectory::class)->findManyById([$ids['sessionP']])))->toBe([]);
});
