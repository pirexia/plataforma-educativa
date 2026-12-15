<?php

use App\Modules\FamUnit\Domain\AuthorizedPickupList;
use App\Modules\FamUnit\Domain\AutonomousExitGrant;
use App\Modules\FamUnit\Domain\StudentStageReader;
use App\Modules\FamUnit\Infrastructure\AbsentStudentStageReader;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Support\AlumEnrollmentHelpers as En;
use Tests\Support\AlumTestHelpers as Alum;
use Tests\Support\AutonomousExitHelpers as Exit_;
use Tests\Support\FamUnitTestHelpers as Fam;

// REQ-FAM-UNIT-005, REQ-PRL-004 (1.14c-a T2), RN-PRL-24, RN-PRL-28, RN-PRL-32. CA-PRL-043 (equivalencia y transacción),
// CA-PRL-050 (la interfaz entre centros). INV-001, INV-015.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** `[sin bloqueo, con bloqueo]` como id de autorización o `null`. */
function exitBoth(array $f, int $personId): array
{
    return En::as($f['tenant'], $f['admin'], function () use ($personId): array {
        $list = app(AuthorizedPickupList::class);
        $plain = $list->autonomousExitFor($personId);
        $locked = DB::transaction(fn (): ?AutonomousExitGrant => $list->autonomousExitForLocked($personId));

        return [$plain?->authorizationId, $locked?->authorizationId];
    });
}

/** Aplica el cambio, evalúa las dos versiones y lo deshace. */
function exitAfter(array $f, Closure $change): array
{
    return app(TenantContext::class)->runFor($f['tenant']->id, function () use ($f, $change): array {
        DB::beginTransaction();

        try {
            $change();

            return exitBoth($f, $f['people'][0]->id);
        } finally {
            DB::rollBack();
        }
    });
}

test('CA-PRL-043 RN-PRL-24: las dos versiones coinciden en cada causa y fallan en cerrado', function (): void {
    $f = Exit_::scenario('exl-causas');
    $student = $f['people'][0]->id;

    // Sin autorización.
    expect(exitBoth($f, $student))->toBe([null, null]);

    $public = Exit_::registerExit($f)->assertCreated()->json('public_id');
    $id = (int) app(TenantContext::class)->runFor($f['tenant']->id, fn () => DB::table('autonomous_exit_authorizations')->where('public_id', $public)->value('id'));
    $authorization = fn (array $values) => fn () => DB::table('autonomous_exit_authorizations')->where('id', $id)->update($values);
    $link = fn (array $values) => fn () => DB::table('guardian_student_links')->where('public_id', $f['links'][0])->update($values);
    $rule = fn (array $values) => fn () => DB::table('autonomous_exit_age_rules')->where('stage', 'eso')->update($values);
    $birth = fn (?string $date) => fn () => DB::table('people')->where('id', $student)->update(['birth_date' => $date]);

    expect(exitBoth($f, $student))->toBe([$id, $id]);

    $denied = [
        'retirada' => $authorization(['withdrawn_at' => now(), 'withdrawn_by' => $f['admin']->id]),
        'aún no vigente' => $authorization(['valid_from' => '2026-11-03']),
        'caducada' => $authorization(['valid_from' => '2026-10-01', 'valid_until' => '2026-11-01']),
        'vínculo revocado' => $link(['status' => 'revocado', 'revoked_at' => now(), 'revoked_by' => $f['admin']->id, 'revocation_reason' => 'resolucion_judicial']),
        'sin representación legal' => $link(['is_legal_guardian' => false, 'legal_guardian_verified_at' => null, 'legal_guardian_verified_by' => null]),
        'vínculo dado de baja' => $link(['deleted_at' => now()]),
        'tutor dado de baja' => fn () => DB::table('guardians')->where('public_id', $f['guardian'])->update(['deleted_at' => now()]),
        'regla borrada' => $rule(['deleted_at' => now()]),
        'edad insuficiente' => $rule(['min_age_years' => 12]),
        'cumple mañana' => $birth('2016-11-03'),
        'sin fecha de nacimiento' => $birth(null),
        'sin matrícula' => fn () => DB::table('enrollments')->update(['deleted_at' => now()]),
        'etapa infantil' => fn () => DB::table('education_levels')->where('code', 'ESO')->update(['stage' => 'infantil']),
        'sin faceta de alumno' => fn () => DB::table('students')->where('person_id', $student)->update(['deleted_at' => now()]),
    ];

    foreach ($denied as $case => $change) {
        expect(exitAfter($f, $change))->toBe([null, null], $case);
    }

    // En los límites sí: cumple hoy los años que pide la regla, y la vigencia termina hoy.
    expect(exitAfter($f, $birth('2016-11-02')))->toBe([$id, $id])
        ->and(exitAfter($f, $authorization(['valid_until' => '2026-11-02'])))->toBe([$id, $id])
        ->and(exitBoth($f, $f['people'][1]->id))->toBe([null, null])
        ->and(exitBoth($f, $f['people'][2]->id))->toBe([null, null])
        ->and(exitBoth($f, 999999999))->toBe([null, null]);

    Alum::disableModule($f['tenant']);
    expect(exitBoth($f, $student))->toBe([null, null]);
    DB::connection('pgsql_platform')->table('module_subscriptions')->where('module_code', 'alum')->update(['enabled' => true]);
    app(TenantContext::class)->runFor($f['tenant']->id, fn () => Cache::forget('modules:alum:enabled'));
    expect(exitBoth($f, $student))->toBe([$id, $id]);

    Fam::disableModule($f['tenant']);
    expect(exitBoth($f, $student))->toBe([null, null]);
});

test('CA-PRL-043 RN-PRL-28: fuera de transacción es LogicException, y bloquea con FOR SHARE autorización, vínculo y regla en ese orden', function (): void {
    // La suite envuelve cada test en una transacción (`DatabaseTransactions`): se sale de ella antes de crear datos.
    DB::rollBack();

    try {
        expect(DB::transactionLevel())->toBe(0)
            ->and(fn () => app(AuthorizedPickupList::class)->autonomousExitForLocked(1))->toThrow(LogicException::class);
    } finally {
        DB::beginTransaction();
    }

    $f = Exit_::scenario('exl-bloqueo');
    Exit_::registerExit($f)->assertCreated();
    $student = $f['people'][0]->id;

    En::as($f['tenant'], $f['admin'], function () use ($student): void {
        $locked = [];
        DB::listen(function ($query) use (&$locked): void {
            if (str_contains($query->sql, 'FOR SHARE')) {
                preg_match('/FROM (\w+)/', $query->sql, $m);
                $locked[] = $m[1];
            }
        });

        DB::transaction(fn () => app(AuthorizedPickupList::class)->autonomousExitForLocked($student));

        expect($locked)->toBe(['autonomous_exit_authorizations', 'guardian_student_links', 'autonomous_exit_age_rules']);
    });
});

test('CA-PRL-050 INV-001 RN-PRL-32: desde otro centro el alumno autorizado del primero no puede salir', function (): void {
    $a = Exit_::scenario('exl-a');
    Exit_::registerExit($a)->assertCreated();
    $b = Exit_::scenario('exl-b');

    expect(exitBoth($a, $a['people'][0]->id)[0])->not->toBeNull()
        ->and(exitBoth($b, $a['people'][0]->id))->toBe([null, null]);
});

test('CA-PRL-050 INV-001 RN-PRL-32 api.md §8.9.3: autonomousExitPublicIds da el public_id de las del centro actual, también retiradas, en una consulta; nada de otro centro ni con fam_unit descontratado', function (): void {
    $a = Exit_::scenario('exl-pub-a');
    $b = Exit_::scenario('exl-pub-b');
    $idOf = fn (array $f, string $public): int => (int) app(TenantContext::class)->runFor($f['tenant']->id, fn () => DB::table('autonomous_exit_authorizations')->where('public_id', $public)->value('id'));

    $withdrawn = Exit_::registerExit($a)->assertCreated()->json('public_id');
    Fam::call($a['tenant'], $a['admin'], 'post', "/autonomous-exit-authorizations/{$withdrawn}/withdrawal")->assertOk();
    $live = Exit_::registerExit($a)->assertCreated()->json('public_id');
    $foreign = Exit_::registerExit($b)->assertCreated()->json('public_id');
    $ids = [$idOf($a, $withdrawn), $idOf($a, $live), $idOf($b, $foreign), 999999999];

    $ask = fn (array $f, array $asked): array => En::as($f['tenant'], $f['admin'], fn (): array => app(AuthorizedPickupList::class)->autonomousExitPublicIds($asked));

    $queries = [];
    DB::listen(function ($query) use (&$queries): void {
        if (str_contains($query->sql, 'autonomous_exit_authorizations')) {
            $queries[] = $query->sql;
        }
    });

    expect($ask($a, $ids))->toEqual([$ids[0] => $withdrawn, $ids[1] => $live])
        ->and($queries)->toHaveCount(1)
        ->and($ask($b, $ids))->toEqual([$ids[2] => $foreign])
        ->and($ask($a, []))->toBe([]);

    app(TenantContext::class)->runFor($a['tenant']->id, function (): void {
        DB::connection('pgsql_platform')->table('module_subscriptions')->where('module_code', 'fam_unit')->update(['enabled' => false]);
        Cache::forget('modules:fam_unit:enabled');
    });

    expect($ask($a, $ids))->toBe([]);
});

test('CA-PRL-043 RN-PRL-24: sin implementación del puerto de etapa, o si falla, nadie sale solo', function (): void {
    $f = Exit_::scenario('exl-puerto');
    Exit_::registerExit($f)->assertCreated();
    $student = $f['people'][0]->id;

    app()->instance(StudentStageReader::class, new AbsentStudentStageReader);
    expect(exitBoth($f, $student))->toBe([null, null]);

    app()->instance(StudentStageReader::class, new class implements StudentStageReader
    {
        public function studentsAmong(array $personIds): array
        {
            throw new RuntimeException('puerto caído');
        }

        public function studentPersonIds(): array
        {
            return [];
        }

        public function stagesOn(array $studentPersonIds, CarbonImmutable $date): array
        {
            return [];
        }
    });
    expect(exitBoth($f, $student))->toBe([null, null]);
});

test('RN-PRL-16 RN-PRL-28: con bloqueo, un error de base de datos llega al llamador y no se convierte en «no autorizado»', function (): void {
    $f = Exit_::scenario('exl-espera');
    Exit_::registerExit($f)->assertCreated();
    $student = $f['people'][0]->id;

    app()->instance(StudentStageReader::class, new class implements StudentStageReader
    {
        public function studentsAmong(array $personIds): array
        {
            throw new QueryException('pgsql', 'select 1', [], new PDOException('lock timeout'));
        }

        public function studentPersonIds(): array
        {
            return [];
        }

        public function stagesOn(array $studentPersonIds, CarbonImmutable $date): array
        {
            return [];
        }
    });

    En::as($f['tenant'], $f['admin'], function () use ($student): void {
        $list = app(AuthorizedPickupList::class);

        expect($list->autonomousExitFor($student))->toBeNull()
            ->and(fn () => DB::transaction(fn () => $list->autonomousExitForLocked($student)))->toThrow(QueryException::class);
    });
});
