<?php

use App\Models\AuditLog;
use App\Modules\Acad\Domain\Models\Group;
use App\Modules\Curso\Domain\Models\YearRolloverItem;
use App\Support\Audit\AuditChangeBuilder;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcadApiHelpers as Api;

// #455, ADR-102, ADR-029, INV-003: `audit_logs.changes` guarda el `public_id` de la fila enlazada, nunca la clave interna.

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

test('#455 INV-003: el alta de un grupo audita el public_id del curso, del año y del autor, sin claves internas', function (): void {
    [$tenant, $admin, $year] = Api::setup('audit-fk');
    $tree = Api::tree($tenant, $admin, $year);

    $log = app(TenantContext::class)->runFor($tenant->id, fn (): AuditLog => AuditLog::query()
        ->where('auditable_type', 'group')->where('event', 'created')
        ->where('auditable_public_id', $tree['group'])->sole());

    expect($log->changes['course_id'])->toEqual(['from' => null, 'to' => $tree['course']])
        ->and($log->changes['academic_year_id']['to'])->toBe($year->public_id)
        ->and($log->changes['created_by']['to'])->toBe($admin->public_id);

    foreach ($log->changes as $attribute => $entry) {
        if (str_ends_with($attribute, '_id') || str_ends_with($attribute, '_by')) {
            expect($entry['to'] ?? null)->not->toBeInt();
        }
    }
});

test('#455 INV-003: GET /audit-logs devuelve el public_id y no la clave interna', function (): void {
    [$tenant, $admin, $year] = Api::setup('audit-fk-api');
    $tree = Api::tree($tenant, $admin, $year);

    resetSessionState();
    $response = test()->actingAs($admin)
        ->getJson(Api::url($tenant, "/audit-logs?auditable_type=group&auditable_public_id={$tree['group']}"))
        ->assertOk();

    expect($response->json('data.0.changes.course_id.to'))->toBe($tree['course']);
});

test('#455 ADR-102: una referencia sin clave foránea, inexistente o de otro centro se redacta como identificador y la transacción sigue', function (): void {
    [$tenant] = Api::setup('audit-fk-redact');
    [, $foreignAdmin] = Api::setup('audit-fk-otro');

    app(TenantContext::class)->runFor($tenant->id, function () use ($foreignAdmin): void {
        DB::transaction(function () use ($foreignAdmin): void {
            $builder = app(AuditChangeBuilder::class);

            // `year_rollover_items.source_id` es polimórfica: `bigint` sin clave foránea.
            $polymorphic = $builder->build(new YearRolloverItem, ['source_id' => [null, 5]]);
            // La fila de otro centro no se ve (RLS).
            $foreign = $builder->build(new Group, ['created_by' => [null, $foreignAdmin->id]]);

            foreach ([$polymorphic['source_id'], $foreign['created_by']] as $entry) {
                expect($entry)->toEqual(['redacted' => 'identifier', 'from_empty' => true, 'to_empty' => false]);
            }

            expect(DB::table('users')->count())->toBeGreaterThan(0);
        });
    });
});
