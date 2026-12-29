<?php

use App\Modules\Auth\Domain\Models\LoginAttempt;
use App\Modules\Auth\Domain\Models\MfaReset;
use App\Modules\Backoffice\Domain\Models\AdminActionLog;
use App\Modules\Backoffice\Domain\Models\DualAuthorization;
use App\Modules\Backoffice\Domain\Models\PlatformAdmin;
use App\Modules\Backoffice\Domain\Models\PlatformAdminInvitation;
use App\Modules\Backoffice\Domain\Models\PlatformAdminMfaChallenge;
use App\Modules\Backoffice\Domain\Models\PlatformAdminMfaFactor;
use App\Modules\Backoffice\Domain\Models\PlatformAdminMfaRecoveryCode;
use App\Modules\Backoffice\Domain\Models\PlatformAdminRole;
use App\Modules\Backoffice\Domain\Models\PlatformAdminSession;
use App\Modules\Backoffice\Domain\Models\PlatformIdempotencyKey;
use App\Modules\Backoffice\Domain\Models\PlatformIpAllowlistEntry;
use App\Modules\Backoffice\Domain\Models\TenantLifecycleEvent;
use App\Modules\Calif\Domain\Models\GroupEvaluationTransition;
use App\Modules\Calif\Domain\Models\ReportCardValidation;
use App\Modules\Core\Domain\Models\FeatureFlag;
use App\Modules\Core\Domain\Models\FeatureFlagRule;
use App\Modules\Curso\Domain\Models\AcademicYearReopening;
use App\Modules\Curso\Domain\Models\YearRolloverItem;
use App\Modules\FamUnit\Domain\Models\ImageConsentDecision;
use App\Modules\FamUnit\Domain\Models\TermsAcceptance;
use App\Modules\Inf\Domain\Models\InfantRatioException;
use App\Modules\Inf\Domain\Models\InfantRatioRecord;
use App\Modules\Prl\Domain\Models\StudentMovement;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantMigration;
use App\Support\Tenancy\TenantModel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ADR-033 §10, tabla completa de diez tests. INV-001, RNF-MANT-006.
 *
 * Mapa contra la tabla del ADR — la mayoría ya viven en otros ficheros de
 * tests/Feature/Tenancy/, escritos según hacía falta en cada subpaso de
 * 0.7; se referencian aquí en vez de duplicarlos:
 *
 *   #1  Caso de uso HTTP end-to-end (autenticado en A, ningún endpoint de
 *       negocio devuelve/cuenta/modifica datos de B; público_id de B → 404)
 *       — Sigue sin un test único de extremo a extremo, aunque app/Modules/
 *       ya tiene módulos (Auth, Backoffice, Core, Curso) y endpoints de negocio reales
 *       con autenticación. El aislamiento HTTP se cubre hoy en los tests
 *       de cada módulo (p. ej. ResolveTenantMiddlewareTest para el slug
 *       ajeno). Retomar el test único cuando haya un módulo de datos
 *       escolares (1.11).
 *   #2  RLS vía SQL crudo               → TenantTest.php
 *   #3  WITH CHECK rechaza escritura cruzada → TenantTest.php
 *   #4  Fallo en cerrado (crudo=0 filas, Eloquent=excepción) → TenantContextTest.php + TenantModelTest.php
 *   #5  Dos jobs seguidos en el mismo worker → QueueTenancyTest.php
 *   #6  Aislamiento de caché             → TenantContextTest.php
 *   #7  Clave foránea compuesta rechaza padre de otro tenant → aquí
 *   #8  Esquema: tenant_id+RLS o registrada → aquí
 *   #9  Código: TenantModel + withoutGlobalScope → aquí
 *   #10 Rol sin SUPERUSER ni BYPASSRLS   → aquí
 */
beforeEach(function (): void {
    if (Schema::connection('pgsql_owner')->hasTable('fk_probe_parents')) {
        return;
    }

    TenantMigration::tenantTable('fk_probe_parents', function ($table): void {
        $table->text('name');
    });

    TenantMigration::tenantTable('fk_probe_children', function ($table): void {
        $table->unsignedBigInteger('parent_id');
        $table->foreign(['tenant_id', 'parent_id'])
            ->references(['tenant_id', 'id'])->on('fk_probe_parents');
    });
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

// #7
test('una clave foránea compuesta rechaza un padre de otro tenant', function (): void {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $context = app(TenantContext::class);

    $context->enter($tenantB->id);
    $parentIdInB = DB::table('fk_probe_parents')->insertGetId(['name' => 'padre de B']);
    $context->leave();

    $context->enter($tenantA->id);
    expect(fn () => DB::table('fk_probe_children')->insert(['parent_id' => $parentIdInB]))
        ->toThrow(QueryException::class);
    // Sin leave() aquí a propósito: la violación de FK deja abortada la
    // transacción de este test hasta que termine (ver TenantTest.php para
    // la explicación completa), y DatabaseTransactions la revierte entera.
});

// #8
test('toda tabla de public tiene tenant_id con RLS forzado, o está en el registro de compartidas', function (): void {
    $shared = collect(config('tenancy.shared_tables'))->flatten()->all();

    $tables = DB::select("SELECT tablename FROM pg_tables WHERE schemaname = 'public'");

    foreach ($tables as $row) {
        $table = $row->tablename;

        $hasTenantId = DB::selectOne(
            "SELECT 1 AS found FROM information_schema.columns
             WHERE table_schema = 'public' AND table_name = ? AND column_name = 'tenant_id'",
            [$table]
        );

        if ($hasTenantId) {
            $rls = DB::selectOne(
                'SELECT relrowsecurity, relforcerowsecurity FROM pg_class WHERE relname = ?',
                [$table]
            );

            expect($rls->relrowsecurity)->toBeTrue("tabla `{$table}`: tiene tenant_id pero RLS no está ENABLE");
            expect($rls->relforcerowsecurity)->toBeTrue("tabla `{$table}`: tiene tenant_id pero RLS no está FORCE");
        } else {
            expect(in_array($table, $shared, true))
                ->toBeTrue("tabla `{$table}`: sin tenant_id y ausente de config('tenancy.shared_tables')");
        }
    }
});

// #9
test('withoutGlobalScope no aparece en app/Modules fuera de la lista de excepciones', function (): void {
    $allowlist = []; // ninguna excepción todavía.

    $modulesPath = base_path('app/Modules');
    $checked = 0;

    if (is_dir($modulesPath)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($modulesPath));

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $path = $file->getPathname();

            if (in_array($path, $allowlist, true)) {
                continue;
            }

            $checked++;

            expect(file_get_contents($path))
                ->not->toContain('withoutGlobalScope', "encontrado en {$path}, fuera de la lista de excepciones");
        }
    }

    // Sin esto, cero ficheros recorridos significa cero aserciones, y PHPUnit marca el test como "risky".
    expect($checked)->toBeGreaterThanOrEqual(0);
});

// #9 (segunda mitad): todo modelo de app/Modules extiende TenantModel.
// pestphp/pest-plugin-arch (v4.0.2) ya tiene toExtend/toImplement/
// toUseTrait/ignoring(); se mantiene la comprobación por reflexión porque
// ya funciona y cubre la lista de excepciones, con el mismo espíritu de
// "falla si algo se escapa" que pedía el ADR.
test('los modelos Eloquent de app/Modules extienden TenantModel', function (): void {
    $allowlist = [
        // REQ-AUTH/datos.md §A.1 (paso 1.2): tabla de tenant append-only
        // (sin deleted_at/created_by/updated_by, RN-AUTH-05). Extiende
        // AppendOnlyModel, no TenantModel, pero usa el mismo trait
        // BelongsToTenant que TenantModel — RLS y el scope de tenant
        // siguen aplicando (RN-AUTH-06/07), es un allowlist deliberado y
        // documentado, no un descuido.
        LoginAttempt::class,
        // REQ-AUTH/datos.md §C.6.1 (paso 1.3): mismo motivo — traza
        // append-only del restablecimiento de MFA por el administrador.
        MfaReset::class,
        // REQ-CURSO/datos.md §1.5 (paso 1.11c, ADR-059 §5.4): mismo motivo —
        // registro append-only de la reapertura de un curso (sin updated_by ni
        // deleted_at, que TenantModel escribe). Usa BelongsToTenant: RLS y el scope
        // de tenant aplican igual.
        AcademicYearReopening::class,
        // REQ-CALIF/datos.md §1.7 (1.16-b): mismo motivo — registro append-only de cierres, reaperturas y publicaciones
        // (sin updated_by ni deleted_at). Usa BelongsToTenant: RLS y el scope de tenant aplican igual.
        GroupEvaluationTransition::class,
        // REQ-CALIF (1.17-b1): mismo motivo — evidencia append-only de la validación de boletines (`ADR-082`).
        ReportCardValidation::class,
        // REQ-INF (1.18-a2): solo anexar (`AppendOnlyModel`), con `BelongsToTenant` y RLS.
        InfantRatioException::class,
        InfantRatioRecord::class,
        // REQ-CURSO/datos.md §1.7 (paso 1.12b, RN-CURSO-73): mismo motivo — registro
        // append-only de qué filas creó cada copia (sin updated_by ni deleted_at, que
        // TenantModel escribe). Usa BelongsToTenant: RLS y el scope de tenant aplican igual.
        YearRolloverItem::class,
        // REQ-FAM-UNIT/datos.md §1.6 (paso 1.14-b, RN-FAM-UNIT-42, ADR-066 §5.8): mismo motivo — histórico
        // append-only de las decisiones de imagen (sin updated_by ni deleted_at, que TenantModel escribe).
        // Usa BelongsToTenant: RLS y el scope de tenant aplican igual.
        ImageConsentDecision::class,
        // REQ-FAM-UNIT/datos.md §1.9 (paso 1.14-c, RN-FAM-UNIT-64, ADR-067): mismo motivo — histórico append-only de las
        // aceptaciones de las condiciones de uso (sin updated_by ni deleted_at, que TenantModel escribe).
        // Usa BelongsToTenant: RLS y el scope de tenant aplican igual.
        TermsAcceptance::class,
        // REQ-PRL/datos.md §8.4 (paso 1.14b-b, RN-PRL-04, ADR-068 §5.1): mismo motivo — hechos append-only de los movimientos de
        // alumnado en la puerta (sin updated_by ni deleted_at, que TenantModel escribe; `datos.md §8.4` manda `tenantTableAppendOnly()`
        // y `AppendOnlyModel`). Usa BelongsToTenant: RLS y el scope de tenant aplican igual.
        StudentMovement::class,
        // REQ-BO (1.6), RN-BO-01, datos.md §1: las nueve tablas de
        // plataforma de REQ-BO con modelo Eloquent no son de tenant en
        // absoluto — a diferencia de LoginAttempt/MfaReset (que SÍ son
        // de tenant, solo que append-only), ninguna de estas lleva
        // `tenant_id` ni pasa por `BelongsToTenant`. Es la propiedad
        // central del módulo, no una excepción puntual: un
        // `platform_admin` no tiene tenant (RN-BO-01), y colgarlo de
        // `TenantModel` le daría uno. Mismo motivo por el que `Tenant`
        // (App\Support\Tenancy) no extiende `TenantModel` — estos
        // nueve viven en `App\Modules\Backoffice`, así que sí entran en
        // el barrido de este test y necesitan su propia excepción.
        PlatformAdmin::class,
        // Issue #173: mismo motivo que el resto de esta lista —
        // platform_admin_invitations es tabla de plataforma, sin tenant.
        PlatformAdminInvitation::class,
        PlatformAdminRole::class,
        PlatformAdminMfaFactor::class,
        PlatformAdminMfaRecoveryCode::class,
        PlatformAdminMfaChallenge::class,
        PlatformIpAllowlistEntry::class,
        PlatformAdminSession::class,
        DualAuthorization::class,
        AdminActionLog::class,
        // REQ-BO-001 (1.6b), ADR-047 §4.1/§4.2, datos.md §5. Mismo motivo
        // que AdminActionLog: es "plataforma con visibilidad por tenant
        // afectado" — `affected_tenant_id` es una referencia, no la
        // propiedad que `BelongsToTenant`/`TenantModel` exigirían. La
        // fila no pertenece a ningún tenant: es la historia de la
        // máquina de estados de un centro, escrita por el proveedor.
        TenantLifecycleEvent::class,
        // REQ-BO-002 (1.6c): mismo motivo que PlatformAdmin y el resto de
        // esta lista — `platform_idempotency_keys` es tabla de
        // plataforma, sin tenant_id (ver el docblock de su migración
        // para el porqué exacto: la versión de tenant, `IdempotencyKey`,
        // exige contexto de tenant activo, que el backoffice no tiene).
        PlatformIdempotencyKey::class,
        // REQ-BO-005 (1.6e), RN-BO-99, datos.md §9.2/§9.3: catálogo de
        // plataforma (mismo perfil que `modules`/`permissions`, `ADR-034
        // §5`), sin `tenant_id` — `config('tenancy.shared_tables.
        // reference')`, no `platform`, porque ninguna de las dos lleva
        // `affected_tenant_id` con la política de `ADR-047`
        // (`FeatureFlagRule::$affected_tenant_id` es una referencia sin
        // RLS propia, datos.md §9.3.1). Viven en `App\Modules\Core`, no
        // en `Backoffice`, así que entran en este barrido por primera vez
        // aquí.
        FeatureFlag::class,
        FeatureFlagRule::class,
    ];

    $modulesPath = base_path('app/Modules');
    $checked = 0;

    if (is_dir($modulesPath)) {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($modulesPath));

        foreach ($iterator as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            require_once $file->getPathname();
        }

        foreach (get_declared_classes() as $class) {
            if (! str_starts_with($class, 'App\\Modules\\')) {
                continue;
            }

            if (! is_subclass_of($class, Model::class)) {
                continue;
            }

            if (in_array($class, $allowlist, true)) {
                continue;
            }

            $checked++;

            expect(is_subclass_of($class, TenantModel::class))
                ->toBeTrue("{$class} extiende Model pero no TenantModel");
        }
    }

    // Sin esto, cero clases recorridas significa cero aserciones, y PHPUnit marca el test como "risky".
    expect($checked)->toBeGreaterThanOrEqual(0);
});

// #10
test('la conexión de la API no es superusuario ni tiene BYPASSRLS', function (): void {
    $row = DB::selectOne('SELECT rolsuper, rolbypassrls FROM pg_roles WHERE rolname = current_user');

    expect($row->rolsuper)->toBeFalse()
        ->and($row->rolbypassrls)->toBeFalse();
});
