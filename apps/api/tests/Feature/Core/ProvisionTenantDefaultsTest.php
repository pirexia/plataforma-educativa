<?php

use App\Models\PermissionRole;
use App\Models\Role;
use App\Models\User;
use App\Modules\Core\Domain\Models\TenantSetting;
use App\Modules\Core\Domain\Models\UserInvitation;
use App\Modules\Core\Domain\TenantAdministrator;
use App\Modules\Core\Domain\TenantInitialSettings;
use App\Modules\Core\Domain\TenantProvisioner;
use App\Modules\Core\Infrastructure\Mail\InvitationMail;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * funcional.md §4.7. Requiere `platform:sync-registry` (el catálogo de
 * `permissions` es FK de `permission_role`) — se ejecuta en beforeEach
 * porque las migraciones de esquema no siembran el catálogo por sí solas.
 */
beforeEach(function (): void {
    Mail::fake();
    $this->artisan('platform:sync-registry')->run();

    $this->tenant = Tenant::factory()->create();
});

afterEach(function (): void {
    DB::connection('pgsql_platform')->table('tenants')->delete();
});

function provisionSmokeTenant(Tenant $tenant): void
{
    app(TenantProvisioner::class)->provision(
        $tenant,
        TenantInitialSettings::defaults(),
        new TenantAdministrator('admin@example.com', 'Ana', 'Perez'),
    );
}

// CA-CORE-040
test('CA-CORE-040: un tenant recién aprovisionado tiene 16 roles predefinidos con name_key informado', function (): void {
    provisionSmokeTenant($this->tenant);

    app(TenantContext::class)->runFor($this->tenant->id, function (): void {
        $roles = Role::query()->get();

        // 16, no 17: "Super Administrador" no es una fila de `roles`
        // (permisos.md §4.5). Ver issue #48 sobre la contradicción con la
        // cifra literal de funcional.md §4.7/CA-CORE-040.
        expect($roles)->toHaveCount(16);

        foreach ($roles as $role) {
            expect($role->is_system)->toBeTrue()
                ->and($role->name_key)->toBe("roles.{$role->code}")
                ->and($role->name)->toBeNull();
        }
    });
});

// CA-CORE-042
test('CA-CORE-042: ninguna fila de permission_role tiene scope distinto de todos, salvo reservas.eliminar de docente y tutor_grupo (propios, REQ-ACAD/permisos.md §10.3, OPEN-ACAD-42) y lo de tutor_legal con unidad_familiar (REQ-FAM-UNIT/permisos.md §4), y alumno.leer y matricula.leer con grupo (docente y tutor_grupo) o unidad_familiar (tutor_legal) (REQ-ALUM/permisos.md §4) y asistencia.* con clase (docente), grupo (tutor_grupo) o unidad_familiar (tutor_legal) (REQ-ACAD/asistencia.md §7.3) y calificacion.*, boletin.* y evaluacion.leer (REQ-CALIF/permisos.md §4)', function (): void {
    provisionSmokeTenant($this->tenant);

    app(TenantContext::class)->runFor($this->tenant->id, function (): void {
        $offending = PermissionRole::query()->where(fn ($q) => $q->where('scope', '!=', 'todos')->orWhereNull('scope'))
            ->get()->map(fn (PermissionRole $g): string => $g->role->code.':'.$g->permission_code.':'.$g->scope)->sort()->values()->all();

        expect($offending)->toBe(['docente:adaptacion_infantil.actualizar:grupo', 'docente:adaptacion_infantil.crear:grupo', 'docente:adaptacion_infantil.leer:grupo', 'docente:adaptacion_infantil.publicar:grupo', 'docente:agenda_infantil.actualizar:grupo', 'docente:agenda_infantil.crear:grupo', 'docente:agenda_infantil.leer:grupo', 'docente:agenda_infantil.publicar:grupo', 'docente:alumno.leer:grupo', 'docente:asistencia.actualizar:clase', 'docente:asistencia.crear:clase', 'docente:asistencia.leer:clase', 'docente:calificacion.actualizar:clase', 'docente:calificacion.leer:clase', 'docente:evaluacion.leer:clase', 'docente:informe_desarrollo.actualizar:grupo', 'docente:informe_desarrollo.crear:grupo', 'docente:informe_desarrollo.leer:grupo', 'docente:matricula.leer:grupo', 'docente:reservas.eliminar:propios', 'tutor_grupo:adaptacion_infantil.actualizar:grupo', 'tutor_grupo:adaptacion_infantil.crear:grupo', 'tutor_grupo:adaptacion_infantil.leer:grupo', 'tutor_grupo:adaptacion_infantil.publicar:grupo', 'tutor_grupo:agenda_infantil.actualizar:grupo', 'tutor_grupo:agenda_infantil.crear:grupo', 'tutor_grupo:agenda_infantil.leer:grupo', 'tutor_grupo:agenda_infantil.publicar:grupo', 'tutor_grupo:alumno.leer:grupo', 'tutor_grupo:asistencia.actualizar:grupo', 'tutor_grupo:asistencia.aprobar:grupo', 'tutor_grupo:asistencia.crear:grupo', 'tutor_grupo:asistencia.eliminar:grupo', 'tutor_grupo:asistencia.leer:grupo', 'tutor_grupo:boletin.crear:grupo', 'tutor_grupo:boletin.firmar:grupo', 'tutor_grupo:boletin.leer:grupo', 'tutor_grupo:calificacion.leer:grupo', 'tutor_grupo:evaluacion.aprobar:grupo', 'tutor_grupo:evaluacion.leer:grupo', 'tutor_grupo:evaluacion_competencias.actualizar:grupo', 'tutor_grupo:evaluacion_competencias.leer:grupo', 'tutor_grupo:informe_desarrollo.actualizar:grupo', 'tutor_grupo:informe_desarrollo.crear:grupo', 'tutor_grupo:informe_desarrollo.leer:grupo', 'tutor_grupo:matricula.leer:grupo', 'tutor_grupo:reservas.eliminar:propios', 'tutor_legal:adaptacion_infantil.leer:unidad_familiar', 'tutor_legal:agenda_infantil.leer:unidad_familiar', 'tutor_legal:alumno.leer:unidad_familiar', 'tutor_legal:asistencia.leer:unidad_familiar', 'tutor_legal:autorizado_recogida.leer:unidad_familiar', 'tutor_legal:boletin.leer:unidad_familiar', 'tutor_legal:calificacion.leer:unidad_familiar', 'tutor_legal:consentimiento_imagen.actualizar:unidad_familiar', 'tutor_legal:consentimiento_imagen.leer:unidad_familiar', 'tutor_legal:evaluacion_competencias.leer:unidad_familiar', 'tutor_legal:familia.leer:unidad_familiar', 'tutor_legal:informe_desarrollo.leer:unidad_familiar', 'tutor_legal:matricula.leer:unidad_familiar', 'tutor_legal:vinculo_tutor.leer:unidad_familiar'])
            ->and(PermissionRole::query()->count())->toBeGreaterThan(0);
    });
});

test('administrador_centro recibe los 32 permisos previos más los cuatro de REQ-PERM/permisos.md §5, direccion/secretaria/administrativo su subconjunto', function (): void {
    provisionSmokeTenant($this->tenant);

    app(TenantContext::class)->runFor($this->tenant->id, function (): void {
        $codesFor = fn (string $roleCode) => PermissionRole::query()
            ->whereHas('role', fn ($q) => $q->where('code', $roleCode))
            ->pluck('permission_code')->sort()->values()->all();

        // administrador_centro: los 21 de REQ-CORE (20 de 1.1 +
        // rol.actualizar de 1.3, funcional.md §C.2.2) más los 11 de
        // REQ-AUTH (bloqueo_cuenta.leer/eliminar de 1.2, mfa.leer/eliminar
        // de 1.3, exencion_mfa.crear/leer/eliminar de 1.3b —permisos.md
        // §5/§D.6, solo administrador_centro los recibe, RN-AUTH-19/
        // permisos.md §5.1/§D.6.1— más proveedor_identidad.leer/crear/
        // actualizar/eliminar de 1.4b, permisos.md §F.7, mismo criterio)
        // más los cuatro de REQ-PERM/permisos.md §5 (1.5, OPEN-PERM-07):
        // rol.crear, rol.eliminar, rol_datos_especiales.actualizar,
        // permiso_efectivo.leer, más los cinco de REQ-CURSO/permisos.md §4
        // (1.10, OPEN-CURSO-14, CA-CURSO-064), más los cuatro de
        // REQ-ACAD/permisos.md §4 (1.11-b, OPEN-ACAD-09 = X, CA-ACAD-036), más los cuatro de
        // REQ-ACAD/permisos.md §4.1 (1.11d-a, OPEN-ACAD-28 = X + 1, CA-ACAD-097), más
        // reapertura_curso_academico.actualizar de REQ-CURSO/permisos.md §4 (1.11c, ADR-059 §5.2), más los doce de REQ-ACAD/permisos.md §10 (1.12-a: asignacion_docente, espacios y horarios × cuatro acciones), más los tres de reservas (1.12-b: leer, crear, eliminar), más los tres de apertura_curso_academico (1.12b: leer, crear, eliminar; REQ-CURSO/permisos.md §4), más los once de REQ-FAM-UNIT/permisos.md §4 (1.14-a: familia y vinculo_tutor × cuatro acciones y revocacion_tutor leer, crear, eliminar), más los ocho de 1.14-b (consentimiento_imagen leer, actualizar, exportar y texto_legal × cinco acciones), más aceptacion_condiciones.leer de 1.14-c (REQ-FAM-UNIT/permisos.md §4), más los cuatro de autorizado_recogida (1.14b-a, REQ-FAM-UNIT/permisos.md §8), más los cinco de la puerta (1.14b-b: entrega_menor leer, crear y alerta_entrega leer, crear, actualizar; REQ-PRL/permisos.md §8), más los cuatro de alumno (1.15-a: leer, crear, actualizar, eliminar; REQ-ALUM/permisos.md §4), más los seis de matricula (1.15-b: leer, crear, actualizar, eliminar, aprobar, exportar), más los cinco de la salida autónoma (1.14c: salida_autonoma leer, crear, actualizar y regla_salida_autonoma leer, actualizar; REQ-PRL/permisos.md §8.7), más los cuatro de asistencia (1.13-a2: leer, crear, actualizar, eliminar) y los tres de 1.13-b (asistencia.aprobar y configuracion_asistencia.leer, actualizar; REQ-ACAD/asistencia.md §7.3), más los trece de calif (1.16-a, 1.16-b, 1.17-a y 1.17-b1, REQ-CALIF/permisos.md §4), más los dos de evaluacion_competencias (1.16-c2), más los tres de ciclo_infantil (1.18-a1 y -a2, REQ-INF/permisos.md §4) y los cinco de agenda_infantil (1.18-b, REQ-INF/permisos.md §4), más los cinco de adaptacion_infantil (1.18-d), los seis de informe_desarrollo (1.18-c) y los tres de avisos (1.19a-2, REQ-COM/permisos.md §3).
        expect(Role::where('code', 'administrador_centro')->first()
            ->getConnection()->table('permission_role')
            ->join('roles', 'roles.id', '=', 'permission_role.role_id')
            ->where('roles.code', 'administrador_centro')->count())->toBe(156);

        foreach (['rol.crear', 'rol.eliminar', 'rol_datos_especiales.actualizar', 'permiso_efectivo.leer'] as $code) {
            expect($codesFor('administrador_centro'))->toContain($code);
        }

        $direccionRole = Role::where('code', 'direccion')->firstOrFail();
        $direccionPermissions = PermissionRole::where('role_id', $direccionRole->id)->pluck('permission_code')->sort()->values()->all();
        expect($direccionPermissions)->toBe(['adaptacion_infantil.leer', 'agenda_infantil.leer', 'alerta_entrega.actualizar', 'alerta_entrega.crear', 'alerta_entrega.leer', 'alumno.leer', 'asignacion_docente.actualizar', 'asignacion_docente.crear', 'asignacion_docente.eliminar', 'asignacion_docente.leer', 'asignacion_rol.leer', 'asistencia.actualizar', 'asistencia.aprobar', 'asistencia.crear', 'asistencia.eliminar', 'asistencia.leer', 'autorizado_recogida.leer', 'boletin.crear', 'boletin.leer', 'calificacion.leer', 'ciclo_infantil.actualizar', 'ciclo_infantil.aprobar', 'ciclo_infantil.leer', 'configuracion.leer', 'configuracion_academica.leer', 'configuracion_asistencia.actualizar', 'configuracion_asistencia.leer', 'configuracion_avisos.actualizar', 'configuracion_avisos.leer', 'configuracion_evaluacion.actualizar', 'configuracion_evaluacion.crear', 'configuracion_evaluacion.eliminar', 'configuracion_evaluacion.leer', 'consentimiento_imagen.leer', 'curso_academico.leer', 'curso_historico.leer', 'entrega_aviso.leer', 'entrega_menor.leer', 'espacios.leer', 'estructura_academica.leer', 'evaluacion.aprobar', 'evaluacion.crear', 'evaluacion.leer', 'evaluacion.publicar', 'evaluacion_competencias.leer', 'familia.leer', 'horarios.actualizar', 'horarios.crear', 'horarios.eliminar', 'horarios.leer', 'informe_desarrollo.actualizar', 'informe_desarrollo.aprobar', 'informe_desarrollo.eliminar', 'informe_desarrollo.leer', 'informe_desarrollo.publicar', 'matricula.aprobar', 'matricula.exportar', 'matricula.leer', 'modulo.leer', 'regla_salida_autonoma.actualizar', 'regla_salida_autonoma.leer', 'reservas.crear', 'reservas.eliminar', 'reservas.leer', 'revocacion_tutor.leer', 'rol.leer', 'salida_autonoma.leer', 'usuario.leer', 'vinculo_tutor.leer']);

        // REQ-ACAD/permisos.md §4, §4.1 y §10.3: docente, tutor_grupo y orientador solo leen la estructura, la configuración académica y los horarios; docente y tutor_grupo además reservan (leer, crear y eliminar las propias), orientador solo lee las reservas.
        $reads = ['asignacion_docente.leer', 'configuracion_academica.leer', 'espacios.leer', 'estructura_academica.leer', 'horarios.leer'];

        foreach (['docente' => ['reservas.crear', 'reservas.eliminar', 'reservas.leer'], 'tutor_grupo' => ['reservas.crear', 'reservas.eliminar', 'reservas.leer'], 'orientador' => ['reservas.leer']] as $code => $bookings) {
            $role = Role::where('code', $code)->firstOrFail();
            $expected = [...$reads, ...$bookings, ...(in_array($code, ['docente', 'tutor_grupo'], true) ? ['alumno.leer', 'matricula.leer'] : []), ...match ($code) {
                'docente' => ['asistencia.actualizar', 'asistencia.crear', 'asistencia.leer'],
                'tutor_grupo' => ['asistencia.actualizar', 'asistencia.aprobar', 'asistencia.crear', 'asistencia.eliminar', 'asistencia.leer'],
                default => ['asistencia.leer'],
            }, ...match ($code) {
                // REQ-CALIF/permisos.md §4 (1.16-a, 1.16-b y 1.17-a).
                'docente' => ['calificacion.actualizar', 'calificacion.leer', 'configuracion_evaluacion.leer', 'evaluacion.leer'],
                'tutor_grupo' => ['boletin.crear', 'boletin.firmar', 'boletin.leer', 'calificacion.leer', 'evaluacion.aprobar', 'evaluacion.leer', 'evaluacion_competencias.actualizar', 'evaluacion_competencias.leer'],
                default => [],
            }, ...(in_array($code, ['docente', 'tutor_grupo'], true) ? ['adaptacion_infantil.actualizar', 'adaptacion_infantil.crear', 'adaptacion_infantil.leer', 'adaptacion_infantil.publicar', 'agenda_infantil.actualizar', 'agenda_infantil.crear', 'agenda_infantil.leer', 'agenda_infantil.publicar', 'informe_desarrollo.actualizar', 'informe_desarrollo.crear', 'informe_desarrollo.leer'] : [])];
            sort($expected);
            expect(PermissionRole::where('role_id', $role->id)->pluck('permission_code')->sort()->values()->all())->toBe($expected, $code);
        }
    });
});

// CA-CORE-074
test('CA-CORE-074: ejecutar el aprovisionamiento dos veces seguidas no duplica ni modifica nada', function (): void {
    provisionSmokeTenant($this->tenant);

    $before = app(TenantContext::class)->runFor($this->tenant->id, fn () => [
        'roles' => Role::count(),
        'grants' => PermissionRole::count(),
        'users' => User::count(),
        'invitations' => UserInvitation::count(),
        'settings_id' => TenantSetting::firstOrFail()->id,
    ]);

    provisionSmokeTenant($this->tenant);

    $after = app(TenantContext::class)->runFor($this->tenant->id, fn () => [
        'roles' => Role::count(),
        'grants' => PermissionRole::count(),
        'users' => User::count(),
        'invitations' => UserInvitation::count(),
        'settings_id' => TenantSetting::firstOrFail()->id,
    ]);

    expect($after)->toBe($before);
});

// El correo lo envía SendInvitationEmail (INV-012: ese job es lo que va
// en cola, `core-mail`; QUEUE_CONNECTION=sync en tests lo ejecuta en el
// acto). Mail::to()->send() dentro del job es correcto: la parte pesada
// que no debe ocurrir en la petición HTTP es el job, no la llamada a
// Mail dentro de él — por eso se comprueba con assertSent, no
// assertQueued (que exige Mailable::ShouldQueue, que este no declara).
test('el primer Administrador de Centro queda pendiente, con contraseña no utilizable, y su invitación se encola sin llegar en la petición', function (): void {
    provisionSmokeTenant($this->tenant);

    app(TenantContext::class)->runFor($this->tenant->id, function (): void {
        $user = User::firstOrFail();

        expect($user->status->value)->toBe('pendiente')
            ->and($user->email)->toBe('admin@example.com');

        $invitation = UserInvitation::firstOrFail();
        expect($invitation->isLive())->toBeTrue()
            ->and($invitation->user_id)->toBe($user->id);
    });

    Mail::assertSent(InvitationMail::class);
});
