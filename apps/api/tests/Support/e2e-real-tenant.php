<?php

/**
 * Prepara (y retira) un centro de pruebas para los tests e2e contra la API
 * real (`apps/web/e2e/core-roles.spec.ts`, CA-PERM-133, `E2E_REAL_API=1`).
 * No es un test ni código de aplicación: es soporte de pruebas, como
 * `tests/Concurrency/worker.php`.
 *
 * Uso (dentro del contenedor de la API, que es quien tiene la base):
 *   php tests/Support/e2e-real-tenant.php setup  [slug] [door [academico]]   # imprime una línea JSON
 *   php tests/Support/e2e-real-tenant.php teardown [slug]
 *   php tests/Support/e2e-real-tenant.php module [slug] <código> on|off   # activa o desactiva un módulo ya contratado (#597)
 *
 * Con `door` (1.14b-b, `REQ-PRL-004`, `apps/web/scripts/e2e-real-prl.sh`) el centro contrata además `fam_unit`, `alum` y `prl`
 * (`prl` depende de `fam_unit` y `alum`; `acad` ya se contrata en todo modo y `curso` es esencial) y deja dos usuarios sintéticos
 * activos con los roles predefinidos `conserjeria_pas` y `secretaria` (sin MFA) y una contraseña común, cuatro alumnos con faceta
 * `students` y fecha de nacimiento ficticia (11, 9, 5 y 11 años; el cuarto es del navegador de `1.14c-b`, `E2E-1c-2`) y una persona que NO es alumno (`OPEN-FAM-UNIT-52`).
 * El modo `door academico` añade además un alumno con faceta que nunca se añade a una unidad ni se matricula (`ADR-094` D7, E1/E2).
 * `door academico` deja también un usuario `direccion` para cerrar alertas de entrega (#811).
 * Con `door academico` (1.14c, `REQ-FAM-UNIT-005`, solo el guion de `prl`) deja además un curso académico **activo** que cubre hoy,
 * las etapas `primaria` e `infantil` con su curso y las matrículas (el primero, el segundo y el cuarto en primaria, el tercero en Infantil). Va aparte
 * porque un centro admite un solo curso activo y la suite `fam-unit` (`curso-secretaria-real`) activa el suyo en un centro `door`.
 *
 * Con `alum` (1.15-a, `REQ-ALUM`, `apps/web/scripts/e2e-real-alum.sh`) contrata `alum`, `fam_unit` y `asistencia` (1.13-a2, `REQ-ACAD-003`) y deja un tutor sintético con el rol `tutor_legal`.
 *
 * Con `inf` (1.18-a1, `REQ-INF-001`, `apps/web/scripts/e2e-real-inf.sh`) es el modo `alum` más `inf` contratado; la estructura de
 * Infantil la crea el *spec* por la API.
 *
 * Con `showcase` (landing, ADR-074 §4.4, `apps/web/scripts/landing-shots.sh`) crea el centro de escaparate de la landing: nombre visible
 * ficticio y legible (no la marca técnica de abajo), slug `demo` (el único origen que la CORS de desarrollo permite, `CORS_ALLOWED_ORIGINS`), `acad`, `fam_unit`, `prl` y `alum` contratados, el
 * administrador y tres docentes activos con nombres fijos e inventados y correos `@example.com`. El resto de datos los crea el *spec* por la API.
 * Su marca de seguridad NO es solo el nombre visible: `teardown` solo retira un centro de escaparate si coinciden las TRES cosas (slug `demo`,
 * nombre fijo de este fichero y el administrador de escaparate dentro de ese centro); un centro real con ese slug o con ese nombre no se toca.
 *
 * El slug por defecto es `demo`, el centro para el que está configurado el
 * entorno de desarrollo (`VITE_API_URL=http://demo.plataforma.test:8000`).
 *
 * Seguridad: solo datos sintéticos (`@example.com`, ADR-030, REQ-SEED-005).
 * Escribe y borra de verdad, así que exige a la vez: ejecución por CLI,
 * `E2E_ALLOW_DESTRUCTIVE=1` (lo pasa `apps/web/scripts/e2e-real-api.sh`),
 * entorno `local`/`testing` y base `plataforma`/`plataforma_test`. `teardown`
 * solo borra la fila de `tenants` de un centro que lleve la marca de abajo y,
 * además, contenga a su administrador e2e o ningún usuario (#620);
 * las filas del centro NO tienen cascada (31 tablas con `tenant_id`, sin
 * `ON DELETE CASCADE`) y el rol de plataforma no puede borrar de las tablas
 * de solo anexar: las purga `e2e-real-api.sh` con el superusuario del
 * contenedor de PostgreSQL de desarrollo, a partir del `tenant_id` que este
 * script devuelve. El `tenant_id` y el slug se validan antes de usarse.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}

use App\Models\ModuleSubscription;
use App\Models\Person;
use App\Models\Role;
use App\Models\User;
use App\Models\UserStatus;
use App\Modules\Acad\Application\CourseService;
use App\Modules\Acad\Application\EducationLevelService;
use App\Modules\Alum\Application\EnrollmentService;
use App\Modules\Alum\Application\StudentService;
use App\Modules\Auth\Domain\Models\UserMfaExemption;
use App\Modules\Auth\Domain\Models\UserMfaObligation;
use App\Modules\Core\Domain\TenantAdministrator;
use App\Modules\Core\Domain\TenantInitialSettings;
use App\Modules\Core\Domain\TenantProvisioner;
use App\Modules\Curso\Application\AcademicYearAdministration;
use App\Modules\Curso\Application\AcademicYearTransitions;
use App\Modules\Curso\Domain\AcademicYearStatus;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantStatus;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

const E2E_TENANT_MARK = 'Centro ficticio e2e (CA-PERM-133)';
const E2E_ADMIN_EMAIL = 'e2e-admin@example.com';
const E2E_TARGET_EMAIL = 'e2e-docente@example.com';
const E2E_CONSERJE_EMAIL = 'e2e-conserje@example.com';
const E2E_SECRETARIA_EMAIL = 'e2e-secretaria@example.com';
const E2E_TUTOR_EMAIL = 'e2e-tutor@example.com';
const E2E_DOCENTE2_EMAIL = 'e2e-docente2@example.com';
const E2E_DIRECCION_EMAIL = 'e2e-direccion@example.com';
/** Modos `alum`/`inf` (1.16-b, `REQ-CALIF-001`): cuenta propia con el rol `tutor_grupo`; el spec la hace tutora de su grupo. */
const E2E_TUTOR_GRUPO_EMAIL = 'e2e-tutor-grupo@example.com';
// REQ-CALIF (1.16-d1, CA-CALIF-085): cuenta con los roles `docente` y `tutor_grupo` a la vez.
const E2E_DOCENTE_TUTOR_EMAIL = 'e2e-docente-tutor@example.com';
/** Usuario del modo `core` obligado a MFA sin exención y con la gracia vencida (CA-E2ECI-33, OPEN-E2ECI-17). */
const E2E_MFA_EMAIL = 'e2e-mfa@example.com';

// Centro de escaparate de la landing (ADR-074 §4.4). Nombre visible ficticio; marca de seguridad = slug + nombre + administrador.
const SHOWCASE_SLUG = 'demo';
const SHOWCASE_NAME = 'Colegio Ejemplo Los Álamos (ficticio)';
const SHOWCASE_ADMIN_EMAIL = 'elena.marin@example.com';
/** Docentes de escaparate: correo, nombre, apellido 1, apellido 2 (inventados, `REQ-SEED-005`). */
const SHOWCASE_TEACHERS = [
    ['carmen.ibarra@example.com', 'Carmen', 'Ibarra', 'Solano'],
    ['javier.lorca@example.com', 'Javier', 'Lorca', 'Brea'],
    ['lucia.navarro@example.com', 'Lucía', 'Navarro', 'Peña'],
];

$mode = $argv[1] ?? '';
$slug = $argv[2] ?? 'demo';
$door = ($argv[3] ?? '') === 'door';
$academic = $door && ($argv[4] ?? '') === 'academico';
$inf = ($argv[3] ?? '') === 'inf';
$alum = $inf || ($argv[3] ?? '') === 'alum';
$showcase = ($argv[3] ?? '') === 'showcase';

if (! in_array($mode, ['setup', 'teardown', 'module'], true) || preg_match('/^[a-z0-9][a-z0-9-]{0,39}$/', $slug) !== 1) {
    fwrite(STDERR, "Uso: php tests/Support/e2e-real-tenant.php setup|teardown|module [slug] (slug: minúsculas, dígitos y guiones, hasta 40)\n");
    exit(2);
}

if ($showcase && $slug !== SHOWCASE_SLUG) {
    fwrite(STDERR, 'e2e-real-tenant aborta: el modo showcase solo crea el slug «'.SHOWCASE_SLUG."».\n");
    exit(2);
}

if (getenv('E2E_ALLOW_DESTRUCTIVE') !== '1') {
    fwrite(STDERR, "e2e-real-tenant aborta: falta E2E_ALLOW_DESTRUCTIVE=1 (lo define apps/web/scripts/e2e-real-api.sh).\n");
    exit(2);
}

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Escribe y borra de verdad: solo contra una base de desarrollo o de test.
$database = DB::connection()->selectOne('select current_database() as name')->name;

// En `testing` se admiten además las bases por proceso de la suite en paralelo (`plataforma_test_N`, `tests/bootstrap.php`).
$isDisposable = in_array($database, ['plataforma', 'plataforma_test'], true)
    || ($app->environment() === 'testing' && preg_match('/^plataforma_test_[0-9]+$/', $database) === 1);

if (! in_array($app->environment(), ['local', 'testing'], true) || ! $isDisposable) {
    fwrite(STDERR, "e2e-real-tenant aborta: entorno «{$app->environment()}» y base «{$database}», se esperaba local/testing y plataforma/plataforma_test.\n");
    exit(2);
}

$platform = DB::connection('pgsql_platform');
$existing = $platform->table('tenants')->where('slug', $slug)->first();

if ($mode === 'teardown') {
    if ($existing === null) {
        echo json_encode(['outcome' => 'absent', 'slug' => $slug]), "\n";
        exit(0);
    }

    // Centro de escaparate: marca = slug + nombre fijo + su administrador dentro de ese mismo centro (el nombre visible solo no basta).
    $isShowcase = $slug === SHOWCASE_SLUG
        && $existing->name === SHOWCASE_NAME
        && $platform->table('users')->where('tenant_id', $existing->id)->where('email', SHOWCASE_ADMIN_EMAIL)->exists();

    // Centro e2e (#620): el nombre marca no basta. Además debe tener dentro al administrador e2e o no tener ningún usuario
    // (`setup` a medias).
    $isE2e = $existing->name === E2E_TENANT_MARK
        && ($platform->table('users')->where('tenant_id', $existing->id)->where('email', E2E_ADMIN_EMAIL)->exists()
            || ! $platform->table('users')->where('tenant_id', $existing->id)->exists());

    if (! $isE2e && ! $isShowcase) {
        fwrite(STDERR, "teardown aborta: el centro «{$slug}» no lo creó este script, no se toca.\n");
        exit(2);
    }

    $platform->table('tenants')->where('slug', $slug)->delete();
    Cache::forget("tenant-resolution:{$slug}");
    echo json_encode(['outcome' => 'removed', 'slug' => $slug, 'tenant_id' => (int) $existing->id]), "\n";
    exit(0);
}

if ($mode === 'module') {
    [$code, $state] = [$argv[3] ?? '', $argv[4] ?? ''];

    if (preg_match('/^[a-z_]{2,40}$/', $code) !== 1 || ! in_array($state, ['on', 'off'], true)
        || $existing === null || $existing->name !== E2E_TENANT_MARK
        || ! $platform->table('users')->where('tenant_id', $existing->id)->where('email', E2E_ADMIN_EMAIL)->exists()) {
        fwrite(STDERR, "module aborta: uso «module <slug> <código> on|off» sobre un centro creado por este script.\n");
        exit(2);
    }

    $changed = app(TenantContext::class)->runFor((int) $existing->id, function () use ($code, $state): int {
        $changed = ModuleSubscription::on('pgsql_platform')->where('module_code', $code)->update(['enabled' => $state === 'on']);
        Cache::forget("modules:{$code}:enabled");

        return $changed;
    });

    if ($changed !== 1) {
        fwrite(STDERR, "module aborta: el centro no tiene contratado «{$code}».\n");
        exit(2);
    }

    echo json_encode(['outcome' => 'module', 'code' => $code, 'enabled' => $state === 'on']), "\n";
    exit(0);
}

if ($existing !== null) {
    fwrite(STDERR, "setup aborta: ya existe un centro «{$slug}»; no se reutiliza ni se toca. Ejecuta teardown si lo creó este script.\n");
    exit(2);
}

Artisan::call('platform:sync-registry');

$adminEmail = $showcase ? SHOWCASE_ADMIN_EMAIL : E2E_ADMIN_EMAIL;

// REQ-SEED RN-SEED-08/-09: todo centro de este guion (todos sus modos) nace marcado como sintético, en el propio INSERT
// (después es inmutable). `is_synthetic` no es `$fillable`: se escribe con `forceCreate`.
$tenant = Tenant::query()->forceCreate([
    'slug' => $slug, 'name' => $showcase ? SHOWCASE_NAME : E2E_TENANT_MARK, 'status' => TenantStatus::Activo, 'is_synthetic' => true,
]);
Cache::forget("tenant-resolution:{$slug}");

app(TenantProvisioner::class)->provision(
    $tenant,
    TenantInitialSettings::defaults(),
    $showcase ? new TenantAdministrator($adminEmail, 'Elena', 'Marín') : new TenantAdministrator($adminEmail, 'Ana', 'Pérez'),
);

$password = 'E2e-'.Str::random(20);
$staffPassword = 'E2e-'.Str::random(20);

$students = [];
$nonStudent = null;
$soloStudent = null;
$tutorUser = null;
$tutorGroupUser = null;
$teacherTutorUser = null;
$alumUsers = [];

app(TenantContext::class)->runFor($tenant->id, function () use ($password, $door, $academic, $alum, $inf, $showcase, $adminEmail, $staffPassword, &$students, &$nonStudent, &$soloStudent, &$tutorUser, &$tutorGroupUser, &$teacherTutorUser, &$alumUsers): void {
    // El administrador aprovisionado queda invitado (sin contraseña) y su rol
    // obliga a MFA: se activa con contraseña conocida y una excepción de MFA
    // viva (REQ-AUTH-003) para que el login real no pida inscribir un factor.
    $admin = User::query()->where('email', $adminEmail)->firstOrFail();
    $admin->forceFill(['password' => $password, 'status' => UserStatus::Activo, 'email_verified_at' => now()])->save();

    UserMfaExemption::create([
        'user_id' => $admin->id,
        'reason' => 'Test e2e CA-PERM-133 con datos sintéticos.',
        'expires_at' => now()->addDays(7),
        'granted_by' => $admin->id,
    ]);

    // REQ-ACAD (1.11-b), CA-ACAD-053: `acad` es un módulo no esencial; el centro de pruebas lo
    // contrata (la suscripción solo la escribe la plataforma). El administrador ya trae sus
    // permisos de `estructura_academica` de `tenant:provision-defaults`.
    ModuleSubscription::on('pgsql_platform')->create([
        'module_code' => 'acad', 'enabled' => true, 'enabled_at' => now(), 'reason' => 'Test e2e CA-ACAD-053 con datos sintéticos.',
    ]);
    Cache::forget('modules:acad:enabled');

    // Escaparate de la landing (ADR-074 §4.4): `acad` ya está contratado más arriba; aquí `fam_unit`, `prl` y `alum`, y tres docentes activos de datos fijos. Las
    // altas de usuario por API quedan «pendientes» y la asignación docente exige un docente activo, igual que en el modo normal. Se
    // fijan TODOS los campos visibles de la persona (la fábrica los inventa al azar) y la contraseña es aleatoria y no se devuelve.
    if ($showcase) {
        $admin->person?->forceFill(['locale' => 'en'])->save();

        foreach (['fam_unit', 'prl', 'alum'] as $module) {
            ModuleSubscription::on('pgsql_platform')->create([
                'module_code' => $module, 'enabled' => true, 'enabled_at' => now(), 'reason' => 'Escaparate de la landing con datos sintéticos.',
            ]);
            Cache::forget("modules:{$module}:enabled");
        }

        foreach (SHOWCASE_TEACHERS as [$email, $given, $family1, $family2]) {
            User::factory()->for(Person::factory()->create([
                'given_name' => $given, 'family_name_1' => $family1, 'family_name_2' => $family2, 'contact_email' => $email, 'locale' => 'en',
            ]))->create(['email' => $email, 'password' => 'Esc-'.Str::random(24), 'status' => UserStatus::Activo, 'email_verified_at' => now()]);
        }

        return;
    }

    // Usuario al que el test asigna el rol «Revisión propia».
    User::factory()->for(Person::factory()->create(['given_name' => 'Daniel', 'family_name_1' => 'Docente']))->create([
        'email' => E2E_TARGET_EMAIL,
        'status' => UserStatus::Activo,
    ]);

    // REQ-ACAD (1.12-c), CA-ACAD-135: segundo profesor sintético para el e2e de horarios.
    User::factory()->for(Person::factory()->create(['given_name' => 'Marta', 'family_name_1' => 'Docente']))->create([
        'email' => E2E_DOCENTE2_EMAIL,
        'status' => UserStatus::Activo,
    ]);

    // REQ-ALUM (1.15-a): `alum` y `fam_unit` contratados y un tutor sintético activo con el rol predefinido `tutor_legal`
    // (`alumno.leer` con ámbito `unidad_familiar`) y contraseña conocida; el alumnado y los vínculos los crea el test por la API.
    if ($alum) {
        foreach (['alum', 'fam_unit', 'asistencia', 'calif', ...($inf ? ['inf'] : [])] as $module) {
            ModuleSubscription::on('pgsql_platform')->create([
                'module_code' => $module, 'enabled' => true, 'enabled_at' => now(), 'reason' => 'Test e2e de alumnado con datos sintéticos.',
            ]);
            Cache::forget("modules:{$module}:enabled");
        }

        $tutorUser = User::factory()->for(Person::factory()->create(['given_name' => 'Tomás', 'family_name_1' => 'Tutor', 'family_name_2' => 'Ficticio']))->create([
            'email' => E2E_TUTOR_EMAIL,
            'password' => $staffPassword,
            'status' => UserStatus::Activo,
            'email_verified_at' => now(),
        ]);
        $tutorUser->roles()->attach(Role::where('code', 'tutor_legal')->firstOrFail()->id);

        // REQ-ALUM (1.15-d T3, CA-ALUM-072): personal con los roles predefinidos y contraseña conocida para el e2e de navegador. Los dos
        // docentes ya existen sin rol: ambos reciben `docente` (con `alumno.leer`/`matricula.leer` de ámbito `grupo`); el test asigna a
        // uno solo a un grupo. `direccion` aporta un segundo usuario con `matricula.aprobar`, distinto del solicitante.
        foreach ([[E2E_TARGET_EMAIL, 'docente'], [E2E_DOCENTE2_EMAIL, 'docente']] as [$email, $roleCode]) {
            $teacher = User::query()->where('email', $email)->firstOrFail();
            $teacher->forceFill(['password' => $staffPassword, 'email_verified_at' => now()])->save();
            $teacher->roles()->attach(Role::where('code', $roleCode)->firstOrFail()->id);
            $alumUsers[$email] = $teacher->public_id;
        }

        $tutorGroupUser = User::factory()->for(Person::factory()->create(['given_name' => 'Teresa', 'family_name_1' => 'Tutora', 'family_name_2' => 'Ficticia']))->create([
            'email' => E2E_TUTOR_GRUPO_EMAIL,
            'password' => $staffPassword,
            'status' => UserStatus::Activo,
            'email_verified_at' => now(),
        ]);
        $tutorGroupUser->roles()->attach(Role::where('code', 'tutor_grupo')->firstOrFail()->id);

        $teacherTutorUser = User::factory()->for(Person::factory()->create(['given_name' => 'Dora', 'family_name_1' => 'Docente', 'family_name_2' => 'Tutora']))->create([
            'email' => E2E_DOCENTE_TUTOR_EMAIL,
            'password' => $staffPassword,
            'status' => UserStatus::Activo,
            'email_verified_at' => now(),
        ]);
        foreach (['docente', 'tutor_grupo'] as $roleCode) {
            $teacherTutorUser->roles()->attach(Role::where('code', $roleCode)->firstOrFail()->id);
        }

        foreach ([[E2E_SECRETARIA_EMAIL, 'Sara', 'Secretaria', 'secretaria'], [E2E_DIRECCION_EMAIL, 'Diana', 'Direccion', 'direccion']] as [$email, $given, $family, $roleCode]) {
            $staff = User::factory()->for(Person::factory()->create(['given_name' => $given, 'family_name_1' => $family]))->create([
                'email' => $email,
                'password' => $staffPassword,
                'status' => UserStatus::Activo,
                'email_verified_at' => now(),
            ]);
            $staff->roles()->attach(Role::where('code', $roleCode)->firstOrFail()->id);
        }

        return;
    }

    // E2E-CI-d3 (CA-E2ECI-33, OPEN-E2ECI-17): solo el modo `core`. Usuario sintético con el rol `administrador_centro` (`mfa_required`),
    // SIN fila en `user_mfa_exemptions` y con la obligación ya vencida (la gracia por defecto es de 7 días y en gracia no hay muro,
    // `MfaEnrollmentWall::isEnforced()`): se materializa la fila de `user_mfa_obligations` con fechas pasadas, igual que
    // `MfaObligationTest` (CA-AUTH-129), sin tocar `mfa_grace_period_days` del centro ni al administrador (que conserva su exención).
    if (! $door) {
        $mfaUser = User::factory()->for(Person::factory()->create(['given_name' => 'Mónica', 'family_name_1' => 'Mfa', 'family_name_2' => 'Ficticia']))->create([
            'email' => E2E_MFA_EMAIL,
            'password' => $staffPassword,
            'status' => UserStatus::Activo,
            'email_verified_at' => now(),
        ]);
        $mfaUser->roles()->attach(Role::where('code', 'administrador_centro')->firstOrFail()->id);
        UserMfaObligation::create([
            'user_id' => $mfaUser->id,
            'obligated_since' => now()->subDays(10),
            'grace_deadline_at' => now()->subDay(),
            'trigger' => 'rol_asignado',
        ]);

        return;
    }

    // REQ-PRL (1.14b-b; 1.14c): la puerta necesita `fam_unit`, `alum` (`RN-PRL-30`, `ADR-092`) y `prl` contratados y personal con
    // los roles predefinidos.
    foreach (['fam_unit', 'alum', 'prl'] as $module) {
        ModuleSubscription::on('pgsql_platform')->create([
            'module_code' => $module, 'enabled' => true, 'enabled_at' => now(), 'reason' => 'Test e2e de la puerta con datos sintéticos.',
        ]);
        Cache::forget("modules:{$module}:enabled");
    }

    foreach ([[E2E_CONSERJE_EMAIL, 'Carmen', 'Conserje', 'conserjeria_pas'], [E2E_SECRETARIA_EMAIL, 'Sara', 'Secretaria', 'secretaria']] as [$email, $given, $family, $roleCode]) {
        $user = User::factory()->for(Person::factory()->create(['given_name' => $given, 'family_name_1' => $family]))->create([
            'email' => $email,
            'password' => $staffPassword,
            'status' => UserStatus::Activo,
            'email_verified_at' => now(),
        ]);
        $user->roles()->attach(Role::where('code', $roleCode)->firstOrFail()->id);
    }

    // Alumnado sintético de nombre explícitamente ficticio (`REQ-SEED-005`), sin documento, que el test añade a una unidad familiar
    // por la API: 11, 9 y 5 años (por encima y por debajo de una regla de 10, y de Infantil). Más una persona que no es alumno.
    $records = [];

    foreach ([['Lucía', 'Ficticia', 11], ['Mateo', 'Ficticio', 9], ['Irene', 'Ficticia', 5], ['Hugo', 'Ficticio', 11]] as [$given, $family, $age]) {
        $record = app(StudentService::class)->create([
            'given_name' => $given, 'family_name_1' => $family, 'family_name_2' => 'Alumno', 'document_type' => null, 'document_number' => null,
            'birth_date' => now()->subYears($age)->subMonths(2)->toDateString(), 'locale' => null,
        ], null);
        $records[] = $record;
        $students[] = Person::query()->findOrFail($record->person_id)->public_id;
    }

    $nonStudent = Person::factory()->create(['given_name' => 'Noelia', 'family_name_1' => 'Ficticia', 'family_name_2' => 'Visitante'])->public_id;

    if (! $academic) {
        return;
    }

    // Issue #811 (guion de `prl`): `direccion` abre, registra la llamada y cierra alertas de entrega (`REQ-PRL/permisos.md §8.4`).
    $principal = User::factory()->for(Person::factory()->create(['given_name' => 'Diana', 'family_name_1' => 'Direccion']))->create([
        'email' => E2E_DIRECCION_EMAIL,
        'password' => $staffPassword,
        'status' => UserStatus::Activo,
        'email_verified_at' => now(),
    ]);
    $principal->roles()->attach(Role::where('code', 'direccion')->firstOrFail()->id);

    // 1.14c (`RN-PRL-24` d): curso académico activo que cubre hoy (septiembre a agosto), una etapa y un curso por tramo y matrícula.
    Auth::setUser($admin);
    $startYear = now()->month >= 9 ? now()->year : now()->year - 1;
    $year = app(AcademicYearAdministration::class)->create([
        'code' => $startYear.'-'.($startYear + 1), 'starts_on' => "{$startYear}-09-01", 'ends_on' => ($startYear + 1).'-08-31',
    ]);
    app(AcademicYearTransitions::class)->transition($year->public_id, AcademicYearStatus::Activo);

    foreach ([['primaria', 'PRI', [$records[0], $records[1], $records[3]]], ['infantil', 'INF', [$records[2]]]] as [$stage, $code, $enrolled]) {
        $level = app(EducationLevelService::class)->create([
            'academic_year' => $year->public_id, 'code' => $code, 'name_translations' => ['es-ES' => 'Etapa ficticia '.$code], 'stage' => $stage, 'regime' => 'concertado',
        ], $admin);
        $course = app(CourseService::class)->create([
            'education_level' => $level->public_id, 'code' => '1'.$code, 'name_translations' => ['es-ES' => 'Curso ficticio '.$code],
        ], $admin);

        foreach ($enrolled as $record) {
            app(EnrollmentService::class)->create($admin, [
                'student' => $record->public_id, 'academic_year' => $year->public_id, 'course' => $course->public_id, 'enrolled_on' => "{$startYear}-09-01",
            ]);
        }
    }

    // `ADR-094` D7 (E1, E2), `REQ-PRL-004` `RN-PRL-30`: alumno con faceta viva que nunca entra en una unidad familiar ni tiene
    // vínculos; nombre ficticio único (`REQ-SEED-005`). Solo aquí (guion de `prl`), para no alterar los listados de otras suites.
    $solo = app(StudentService::class)->create([
        'given_name' => 'Zoe', 'family_name_1' => 'Ficticia', 'family_name_2' => 'Sinunidad', 'document_type' => null, 'document_number' => null,
        'birth_date' => now()->subYears(10)->subMonths(2)->toDateString(), 'locale' => null,
    ], null);
    $soloStudent = Person::query()->findOrFail($solo->person_id)->public_id;
});

echo json_encode([
    'outcome' => 'created',
    'slug' => $slug,
    'tenant_id' => $tenant->id,
    'admin_email' => $adminEmail,
    'admin_password' => $password,
    ...($showcase ? ['teachers' => array_map(static fn (array $t): string => $t[0], SHOWCASE_TEACHERS)] : ['target_email' => E2E_TARGET_EMAIL, 'target_name' => 'Daniel Docente']),
    ...($alum ? ['staff_password' => $staffPassword, 'tutor_email' => E2E_TUTOR_EMAIL, 'tutor_user' => $tutorUser?->public_id,
        'tutor_grupo_email' => E2E_TUTOR_GRUPO_EMAIL, 'tutor_grupo_user' => $tutorGroupUser?->public_id,
        'docente_tutor_email' => E2E_DOCENTE_TUTOR_EMAIL, 'docente_tutor_user' => $teacherTutorUser?->public_id,
        'secretaria_email' => E2E_SECRETARIA_EMAIL, 'direccion_email' => E2E_DIRECCION_EMAIL,
        'docente_email' => E2E_TARGET_EMAIL, 'docente_user' => $alumUsers[E2E_TARGET_EMAIL] ?? null,
        'docente2_email' => E2E_DOCENTE2_EMAIL, 'docente2_user' => $alumUsers[E2E_DOCENTE2_EMAIL] ?? null] : []),
    ...(! $showcase && ! $alum && ! $door ? ['mfa_email' => E2E_MFA_EMAIL, 'mfa_password' => $staffPassword] : []),
    ...($door ? ['staff_password' => $staffPassword, 'conserje_email' => E2E_CONSERJE_EMAIL, 'secretaria_email' => E2E_SECRETARIA_EMAIL, 'student_1' => $students[0], 'student_2' => $students[1], 'student_3' => $students[2], 'student_4' => $students[3], 'non_student' => $nonStudent] : []),
    ...($academic ? ['student_solo' => $soloStudent, 'direccion_email' => E2E_DIRECCION_EMAIL] : []),
]), "\n";
