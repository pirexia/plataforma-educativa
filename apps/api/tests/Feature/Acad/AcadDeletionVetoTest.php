<?php

use App\Modules\Acad\Domain\StructureDeletionVeto;
use App\Modules\Acad\Domain\StructureDeletionVetoRegistry;
use App\Modules\Acad\Domain\StructureEntity;
use App\Modules\Acad\Domain\VetoFailure;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;

// RN-ACAD-21 (vetos de borrado de otros módulos), RN-ALUM-26, CA-ALUM-027,
// INV-007, INV-015. Los dobles de test se suman a los vetos reales de `alum` (1.15-b T1b; sus pruebas, en `tests/Feature/Alum/EnrollmentDeletionVetoTest.php`).

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

/** Veto de prueba: bloquea mientras `$blocked` contenga la entidad; cuenta las veces que se ejecuta. */
function vetoDouble(string $module, StructureEntity $entity, bool $blocks = true): object
{
    return new class($module, $entity, $blocks) implements StructureDeletionVeto
    {
        public int $calls = 0;

        public function __construct(private string $module, private StructureEntity $entity, private bool $blocks) {}

        public function moduleCode(): string
        {
            return $this->module;
        }

        public function appliesTo(): StructureEntity
        {
            return $this->entity;
        }

        public function check(int $internalId): ?VetoFailure
        {
            $this->calls++;

            return $this->blocks ? new VetoFailure('enrollments', 3) : null;
        }
    };
}

function vetoDelete(object $tenant, object $admin, string $path)
{
    resetSessionState();

    return test()->actingAs($admin)->deleteJson(Api::url($tenant, $path));
}

test('RN-ACAD-21: el registro de vetos de borrado es un singleton y solo trae los tres vetos de alum (matrículas de grupo y de curso de etapa, y solicitudes de cambio de grupo, RN-ALUM-47) el de asistencia (pases de lista de un grupo, RN-ACAD-176) y los seis de calif (catálogo de competencias de etapa, 1.16-c1; evaluaciones de grupo, calificaciones y, RN-CALIF-38, períodos y asignaciones de escala de etapa y de asignatura) y los cinco de inf (marca de primer ciclo de una etapa, tramo de un grupo, partes diarios, planes de adaptación e informes de desarrollo de un grupo, 1.18-b, -c y -d, CA-INF-015)', function (): void {
    $registry = app(StructureDeletionVetoRegistry::class);

    expect(array_map(fn (StructureDeletionVeto $v): array => [$v->moduleCode(), $v->appliesTo()], $registry->all()))
        ->toBe([['alum', StructureEntity::Group], ['alum', StructureEntity::Course], ['alum', StructureEntity::Group], ['asistencia', StructureEntity::Group], ['calif', StructureEntity::Group], ['calif', StructureEntity::Subject], ['calif', StructureEntity::EducationLevel], ['calif', StructureEntity::EducationLevel], ['calif', StructureEntity::Subject], ['calif', StructureEntity::EducationLevel], ['inf', StructureEntity::EducationLevel], ['inf', StructureEntity::Group], ['inf', StructureEntity::Group], ['inf', StructureEntity::Group], ['inf', StructureEntity::Group]])
        ->and(app(StructureDeletionVetoRegistry::class))->toBe($registry);

    $registry->register(vetoDouble('alum', StructureEntity::Group));

    expect($registry->all())->toHaveCount(16);
});

test('CA-ALUM-027 RN-ALUM-26 RN-ACAD-21: un veto de curso de etapa bloquea su borrado con enrollments y no el del grupo; son independientes', function (): void {
    [$tenant, $admin, $year] = Api::setup('veto-course');
    contractModule($tenant, 'alum');
    $tree = Api::tree($tenant, $admin, $year);
    $veto = vetoDouble('alum', StructureEntity::Course);
    app(StructureDeletionVetoRegistry::class)->register($veto);

    // El grupo no tiene veto propio (y sus subgrupos lo bloquean antes: se quitan).
    vetoDelete($tenant, $admin, "/subgroups/{$tree['subgroup']}")->assertNoContent();
    vetoDelete($tenant, $admin, "/subjects/{$tree['subject']}")->assertNoContent();
    vetoDelete($tenant, $admin, "/groups/{$tree['group']}")->assertNoContent();
    expect($veto->calls)->toBe(0);

    $response = vetoDelete($tenant, $admin, "/courses/{$tree['course']}")->assertStatus(409);

    expect($response->json('errors.dependents.0.code'))->toBe('acad.conflict.has_dependents')
        ->and($response->json('errors.dependents.0.params.dependents'))->toBe(['enrollments'])
        ->and($response->json('errors.dependents.0.message'))->toContain('matrículas')
        ->and($veto->calls)->toBe(1)
        ->and(Api::row($tenant, 'courses', $tree['course'])->deleted_at)->toBeNull();
});

test('CA-ALUM-027 RN-ALUM-26 RN-ACAD-21: un veto de grupo se fusiona con los dependientes de acad y bloquea el borrado del grupo, no el del curso', function (): void {
    [$tenant, $admin, $year] = Api::setup('veto-group');
    contractModule($tenant, 'alum');
    $tree = Api::tree($tenant, $admin, $year);
    app(StructureDeletionVetoRegistry::class)->register(vetoDouble('alum', StructureEntity::Group));

    // Con subgrupo vivo: dependientes propios primero, el del veto al final.
    expect(vetoDelete($tenant, $admin, "/groups/{$tree['group']}")->assertStatus(409)->json('errors.dependents.0.params.dependents'))
        ->toBe(['subgroups', 'enrollments']);

    vetoDelete($tenant, $admin, "/subgroups/{$tree['subgroup']}")->assertNoContent();
    expect(vetoDelete($tenant, $admin, "/groups/{$tree['group']}")->assertStatus(409)->json('errors.dependents.0.params.dependents'))
        ->toBe(['enrollments'])
        ->and(Api::row($tenant, 'groups', $tree['group'])->deleted_at)->toBeNull();
});

test('#1143 RN-ACAD-21: el veto de un módulo no contratado en el centro también se ejecuta', function (): void {
    [$tenant, $admin, $year] = Api::setup('veto-module');
    $tree = Api::tree($tenant, $admin, $year);
    $veto = vetoDouble('alum', StructureEntity::Group);
    app(StructureDeletionVetoRegistry::class)->register($veto);

    vetoDelete($tenant, $admin, "/subgroups/{$tree['subgroup']}")->assertNoContent();

    $refused = vetoDelete($tenant, $admin, "/groups/{$tree['group']}")->assertStatus(409)->json('errors.dependents.0');

    expect($refused['params']['dependents'])->toBe(['enrollments'])
        // #1171: el mensaje avisa de que hay que reactivar el módulo para borrarlos.
        ->and($refused['message'])->toContain('que lo reactive')
        ->and($veto->calls)->toBe(1)
        ->and(Api::row($tenant, 'groups', $tree['group'])->deleted_at)->toBeNull();
});

test('RN-ACAD-21: sin fallo en el veto (matrículas inexistentes) el borrado procede', function (): void {
    [$tenant, $admin, $year] = Api::setup('veto-free');
    contractModule($tenant, 'alum');
    $tree = Api::tree($tenant, $admin, $year);
    $groupVeto = vetoDouble('alum', StructureEntity::Group, blocks: false);
    $courseVeto = vetoDouble('alum', StructureEntity::Course, blocks: false);
    app(StructureDeletionVetoRegistry::class)->register($groupVeto);
    app(StructureDeletionVetoRegistry::class)->register($courseVeto);

    vetoDelete($tenant, $admin, "/subgroups/{$tree['subgroup']}")->assertNoContent();
    vetoDelete($tenant, $admin, "/subjects/{$tree['subject']}")->assertNoContent();
    vetoDelete($tenant, $admin, "/groups/{$tree['group']}")->assertNoContent();
    vetoDelete($tenant, $admin, "/courses/{$tree['course']}")->assertNoContent();

    expect($groupVeto->calls)->toBe(1)->and($courseVeto->calls)->toBe(1);
});

test('REQ-INF-001 CA-INF-015 RN-ACAD-21: un veto de etapa bloquea su borrado aunque no tenga cursos; retirado el veto, se borra', function (): void {
    [$tenant, $admin, $year] = Api::setup('veto-level');
    contractModule($tenant, 'alum');
    $tree = Api::tree($tenant, $admin, $year);
    vetoDelete($tenant, $admin, "/subgroups/{$tree['subgroup']}")->assertNoContent();
    vetoDelete($tenant, $admin, "/subjects/{$tree['subject']}")->assertNoContent();
    vetoDelete($tenant, $admin, "/groups/{$tree['group']}")->assertNoContent();
    vetoDelete($tenant, $admin, "/courses/{$tree['course']}")->assertNoContent();
    $veto = vetoDouble('alum', StructureEntity::EducationLevel);
    app(StructureDeletionVetoRegistry::class)->register($veto);

    $response = vetoDelete($tenant, $admin, "/education-levels/{$tree['level']}")->assertStatus(409);

    expect($response->json('errors.dependents.0.params.dependents'))->toBe(['enrollments'])
        ->and($veto->calls)->toBe(1);

    app()->forgetInstance(StructureDeletionVetoRegistry::class);
    vetoDelete($tenant, $admin, "/education-levels/{$tree['level']}")->assertNoContent();
});
