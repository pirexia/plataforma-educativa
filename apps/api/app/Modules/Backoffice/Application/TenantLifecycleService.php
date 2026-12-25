<?php

namespace App\Modules\Backoffice\Application;

use App\Modules\Backoffice\Domain\AdminActionLogAction;
use App\Modules\Backoffice\Domain\BackofficeHostLabel;
use App\Modules\Backoffice\Domain\DualAuthorizationAction;
use App\Modules\Backoffice\Domain\DualAuthorizationStatus;
use App\Modules\Backoffice\Domain\Models\DualAuthorization;
use App\Modules\Backoffice\Domain\Models\PlatformAdmin;
use App\Modules\Backoffice\Domain\Models\TenantLifecycleEvent;
use App\Modules\Backoffice\Domain\PlatformCapabilityMap;
use App\Modules\Backoffice\Domain\TenantTransitionCapability;
use App\Modules\Backoffice\Infrastructure\Jobs\CloneTenant;
use App\Modules\Backoffice\Infrastructure\Jobs\ProvisionTenant;
use App\Modules\Backoffice\Infrastructure\Jobs\RevokeTenantSessions;
use App\Modules\Core\Domain\TenantAdministrator;
use App\Modules\Core\Domain\TenantInitialSettings;
use App\Support\Api\ApiException;
use App\Support\Tenancy\PlatformAccessPurpose;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantResolutionCache;
use App\Support\Tenancy\TenantStatus;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * REQ-BO-001. El ciclo de vida completo de un tenant: alta en dos fases
 * (funcional.md §5.3), las cinco transiciones de `RN-BO-12` (§5.4, §5.5),
 * clonación (§5.6) y cambio de `slug` (api.md §2.5). No aprovisiona ni
 * clona por sí mismo: se lo pide a `REQ-CORE` por `TenantProvisioner`
 * (`INV-007`, `ADR-048`) desde los trabajos en cola que este servicio
 * despacha.
 */
final class TenantLifecycleService
{
    public function __construct(
        private readonly AdminActionLogRecorder $recorder,
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * funcional.md §5.3.3: fase 1, síncrona, dentro de la petición. Valida,
     * inserta la fila en `en_alta`, escribe su transición y su auditoría,
     * invalida la caché de resolución y encola la fase 2
     * (`ProvisionTenant`). Envuelta en `runAsPlatform(BackofficeEscritura,
     * …)`, tal como exige la especificación para esta operación concreta.
     *
     * El despacho de `ProvisionTenant` ocurre DESPUÉS de que
     * `runAsPlatform()` retorne, no dentro de su `afterCommit()` (issue
     * #196): `TenantContext` es un singleton de duración de proceso que no
     * limpia `platformMode` al entrar/salir de `runFor()` — con
     * `QUEUE_CONNECTION=sync` (tests, y cualquier entorno que fuerce
     * ejecución síncrona) el `handle()` del job heredaría
     * `platformMode=true` de este método y `TenantModel::getConnectionName()`
     * resolvería a `pgsql_platform` en vez de `pgsql` sin que ningún límite
     * de proceso lo evite. Despachar fuera del bloque lo garantiza siempre,
     * no solo cuando hay un *worker* real de por medio. Semántica
     * equivalente a la anterior: `DB::transaction()` no retorna sin haber
     * comprometido, así que `runAsPlatform()` no retorna aquí sin que la
     * fila del tenant ya esté comprometida.
     */
    public function create(
        string $name,
        string $slug,
        string $reason,
        TenantInitialSettings $settings,
        TenantAdministrator $administrator,
        PlatformAdmin $actor,
    ): Tenant {
        $this->guardSlugAvailable($slug);
        $this->guardSlugNotReserved($slug);

        $tenant = $this->tenantContext->runAsPlatform(
            PlatformAccessPurpose::BackofficeEscritura,
            function () use ($name, $slug, $reason, $actor): Tenant {
                return DB::connection('pgsql_platform')->transaction(function () use ($name, $slug, $reason, $actor): Tenant {
                    $tenant = Tenant::create([
                        'slug' => $slug,
                        'name' => $name,
                        'status' => TenantStatus::EnAlta,
                    ]);

                    TenantLifecycleEvent::create([
                        'affected_tenant_id' => $tenant->id,
                        'from_status' => null,
                        'to_status' => TenantStatus::EnAlta,
                        'reason' => $reason,
                        'occurred_at' => now(),
                        'performed_by' => $actor->id,
                    ]);

                    $this->recorder->record(
                        action: AdminActionLogAction::TenantCreado,
                        subjectType: 'tenant',
                        subjectId: $tenant->id,
                        subjectPublicId: $tenant->public_id,
                        affectedTenantId: $tenant->id,
                        reason: $reason,
                    );

                    DB::connection('pgsql_platform')->afterCommit(function () use ($tenant): void {
                        TenantResolutionCache::forget($tenant->slug);
                    });

                    return $tenant;
                });
            },
        );

        // Sentencia suelta, no valor de retorno (mismo aviso que runFor(),
        // TenantContext.php): el despacho real ocurre en el __destruct()
        // de PendingDispatch, y para entonces platformMode ya está
        // restaurado por el finally() de runAsPlatform() de arriba.
        ProvisionTenant::dispatch($tenant->public_id, $settings, $administrator);

        return $tenant;
    }

    /**
     * api.md §2.4.2: el único camino para cambiar de estado. Resuelve la
     * capacidad exacta con `TenantTransitionCapability` (que también
     * rechaza, con `409`, cualquier arista fuera de `RN-BO-12`) y
     * bifurca hacia la ejecución simple o hacia la solicitud de doble
     * autorización cuando el destino es `eliminado`.
     */
    public function transition(
        Tenant $tenant,
        TenantStatus $to,
        string $reason,
        ?string $suspensionMessage,
        ?string $confirmationName,
        PlatformAdmin $actor,
    ): TenantTransitionResult {
        $from = $tenant->status;

        $required = TenantTransitionCapability::requiredFor($from, $to);

        if (! PlatformCapabilityMap::grants($actor->roles(), $required)) {
            throw ApiException::forbidden();
        }

        if ($to === TenantStatus::Eliminado) {
            return TenantTransitionResult::pendingAuthorization(
                $this->requestDeletion($tenant, $reason, $confirmationName, $actor),
            );
        }

        return TenantTransitionResult::simple(
            $this->executeSimpleTransition($tenant, $from, $to, $reason, $suspensionMessage, $actor),
        );
    }

    /**
     * api.md §2.4, `PATCH /tenants/{public_id}`. Nombre y
     * `suspension_message` — el `slug` va aparte (§2.5). No es una
     * transición: no toca `tenant_lifecycle_events`.
     *
     * @param  array{name?: string, suspension_message?: ?string}  $attributes
     */
    public function update(Tenant $tenant, array $attributes): Tenant
    {
        $this->guardNotDeleted($tenant);

        return DB::connection('pgsql_platform')->transaction(function () use ($tenant, $attributes): Tenant {
            $before = $tenant->only(array_keys($attributes));

            $tenant->forceFill($attributes)->save();

            $changes = [];
            foreach ($attributes as $key => $newValue) {
                $changes[$key] = [$before[$key] ?? null, $newValue];
            }

            $this->recorder->record(
                action: AdminActionLogAction::TenantActualizado,
                subjectType: 'tenant',
                subjectId: $tenant->id,
                subjectPublicId: $tenant->public_id,
                affectedTenantId: $tenant->id,
                changes: $changes,
            );

            return $tenant;
        });
    }

    /**
     * api.md §2.5. Ruta propia, no un campo de `PATCH`: cambia el nombre
     * DNS del centro. Invalida las **dos** claves de caché, la vieja y
     * la nueva (`RN-BO-51`).
     */
    public function changeSlug(Tenant $tenant, string $newSlug, string $reason): Tenant
    {
        $this->guardNotDeleted($tenant);
        $this->guardSlugAvailable($newSlug);
        $this->guardSlugNotReserved($newSlug);

        $oldSlug = $tenant->slug;

        return DB::connection('pgsql_platform')->transaction(function () use ($tenant, $newSlug, $oldSlug, $reason): Tenant {
            $tenant->forceFill(['slug' => $newSlug])->save();

            $this->recorder->record(
                action: AdminActionLogAction::TenantSlugCambiado,
                subjectType: 'tenant',
                subjectId: $tenant->id,
                subjectPublicId: $tenant->public_id,
                affectedTenantId: $tenant->id,
                reason: $reason,
                changes: ['slug' => [$oldSlug, $newSlug]],
            );

            DB::connection('pgsql_platform')->afterCommit(function () use ($oldSlug, $newSlug): void {
                TenantResolutionCache::forget($oldSlug);
                TenantResolutionCache::forget($newSlug);
            });

            return $tenant;
        });
    }

    /**
     * funcional.md §5.6.3, §5.6.4, `RN-BO-59`. Fase 1 de la clonación:
     * misma forma que el alta (crea el destino en `en_alta`, escribe su
     * transición y su auditoría propia `tenant.clonado`) y encola la
     * fase 2 (`CloneTenant`).
     *
     * `CloneTenant::dispatch()` ocurre DESPUÉS de que `runAsPlatform()`
     * retorne, mismo motivo y misma garantía que en `create()` (issue
     * #196): con `platformMode` todavía activo al despachar,
     * `ProvisionTenantDefaults::provisionFromTemplate()` — que su propio
     * docblock declara que "nunca" corre en modo plataforma — heredaría
     * ese modo bajo `QUEUE_CONNECTION=sync` y sus lecturas del tenant
     * origen resolverían a la conexión `pgsql_platform` en vez de `pgsql`,
     * una sesión de PostgreSQL distinta de la que contiene los datos del
     * origen todavía sin comprometer en el arnés de tests (`ADR-033 §5`,
     * `$connectionsToTransact = ['pgsql']`). Aquí es aún más importante
     * que en `create()`: `provisionFromTemplate()` sí necesita leer datos
     * ya existentes del tenant origen, no solo escribir datos nuevos.
     */
    public function clone(
        Tenant $source,
        string $name,
        string $slug,
        string $reason,
        TenantAdministrator $administrator,
        PlatformAdmin $actor,
    ): Tenant {
        if (in_array($source->status, [TenantStatus::Eliminado, TenantStatus::EnAlta], true)) {
            throw BoValidationError::forField('source', 'bo.tenant.clone_source_invalid');
        }

        $this->guardSlugAvailable($slug);
        $this->guardSlugNotReserved($slug);

        $target = $this->tenantContext->runAsPlatform(
            PlatformAccessPurpose::BackofficeEscritura,
            function () use ($source, $name, $slug, $reason, $actor): Tenant {
                return DB::connection('pgsql_platform')->transaction(function () use ($source, $name, $slug, $reason, $actor): Tenant {
                    $target = Tenant::create([
                        'slug' => $slug,
                        'name' => $name,
                        'status' => TenantStatus::EnAlta,
                    ]);

                    TenantLifecycleEvent::create([
                        'affected_tenant_id' => $target->id,
                        'from_status' => null,
                        'to_status' => TenantStatus::EnAlta,
                        'reason' => $reason,
                        'occurred_at' => now(),
                        'performed_by' => $actor->id,
                    ]);

                    $this->recorder->record(
                        action: AdminActionLogAction::TenantClonado,
                        subjectType: 'tenant',
                        subjectId: $target->id,
                        subjectPublicId: $target->public_id,
                        affectedTenantId: $target->id,
                        reason: $reason,
                        context: ['source_tenant_public_id' => $source->public_id],
                    );

                    DB::connection('pgsql_platform')->afterCommit(function () use ($target): void {
                        TenantResolutionCache::forget($target->slug);
                    });

                    return $target;
                });
            },
        );

        // Sentencia suelta, no valor de retorno (mismo aviso que en
        // create() y que runFor(), TenantContext.php): platformMode ya
        // está restaurado por el finally() de runAsPlatform() de arriba
        // cuando el __destruct() de PendingDispatch dispare el envío real.
        CloneTenant::dispatch($source->public_id, $target->public_id, $administrator);

        return $target;
    }

    private function currentClosingEvent(int $tenantId): ?string
    {
        return TenantLifecycleEvent::query()
            ->where('affected_tenant_id', $tenantId)
            ->where('to_status', TenantStatus::EnBaja->value)
            ->orderByDesc('id')
            ->value('public_id');
    }

    /**
     * `RN-BO-18`, §5.5.2 (los cuatro cerrojos): la confirmación por
     * nombre exacto (literal, `RN-BO-57`) y la creación de la solicitud
     * `pendiente`. La reautenticación y la capacidad ya se comprobaron
     * antes de llegar aquí.
     */
    private function requestDeletion(Tenant $tenant, string $reason, ?string $confirmationName, PlatformAdmin $actor): DualAuthorization
    {
        if ($confirmationName === null || $confirmationName !== $tenant->name) {
            throw BoValidationError::forField('confirmation_name', 'bo.tenant.name_mismatch');
        }

        // Issue #974: la solicitud queda atada a la baja que la motivó.
        $closing = $this->currentClosingEvent($tenant->id);
        $payload = ['tenant_public_id' => $tenant->public_id] + ($closing === null ? [] : ['closing_event' => $closing]);
        $fingerprint = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return DB::connection('pgsql_platform')->transaction(function () use ($tenant, $reason, $payload, $fingerprint, $actor): DualAuthorization {
            try {
                $authorization = DualAuthorization::create([
                    'action' => DualAuthorizationAction::TenantEliminar,
                    'payload' => $payload,
                    'payload_fingerprint' => $fingerprint,
                    'reason' => $reason,
                    'requested_by' => $actor->id,
                    'requested_at' => now(),
                    'expires_at' => now()->addMinutes((int) config('backoffice.dual_authorization_ttl_minutes')),
                    'status' => DualAuthorizationStatus::Pendiente,
                ]);
            } catch (QueryException) {
                // Índice único parcial (action, payload_fingerprint) WHERE
                // status = 'pendiente': ya hay una solicitud viva idéntica.
                throw ApiException::conflict('bo.dual_auth.already_resolved');
            }

            $this->recorder->record(
                action: AdminActionLogAction::AutorizacionSolicitada,
                subjectType: 'dual_authorization',
                subjectId: $authorization->id,
                subjectPublicId: $authorization->public_id,
                affectedTenantId: $tenant->id,
                reason: $reason,
            );

            return $authorization;
        });
    }

    /**
     * §5.5.2, `RN-BO-56`. Se invoca desde `DualAuthorizationService`
     * cuando se aprueba una solicitud de `tenant.eliminar`, dentro de la
     * transacción que esa clase ya abre. Si el tenant ha dejado de estar
     * en condiciones (`RN-BO-20`: "si los parámetros hubieran dejado de
     * ser válidos, falla y queda fallida"), lanza y no ejecuta nada.
     */
    public function executeApprovedDeletion(DualAuthorization $authorization): void
    {
        // lockForUpdate() (hallazgo Alta de la revisión de fix/REQ-BO-001-
        // condiciones-de-carrera, mismo defecto que #207 pero en el camino
        // real de ejecución de la eliminación): sin esto, un rescate
        // (en_baja → activo, que sí relee bajo bloqueo desde el arreglo
        // de #207) podía colarse entre esta lectura y el forceFill()/save()
        // de más abajo, ejecutando la eliminación sobre un tenant que un
        // instante antes había sido rescatado. Ya corre dentro de la
        // transacción de DualAuthorizationService::execute().
        $tenantPublicId = $authorization->payload['tenant_public_id'] ?? null;
        $tenant = $tenantPublicId !== null ? Tenant::query()->lockForUpdate()->where('public_id', $tenantPublicId)->first() : null;

        if ($tenant === null || $tenant->status !== TenantStatus::EnBaja) {
            throw new RuntimeException(
                'El tenant ya no está en condiciones de ser eliminado: los parámetros congelados de la '.
                'solicitud ya no son válidos (RN-BO-20).'
            );
        }

        // Issue #974: un rescate seguido de otra baja deja sin efecto la solicitud antigua (`RN-BO-20`).
        $closing = $authorization->payload['closing_event'] ?? null;

        if ($closing !== null && $closing !== $this->currentClosingEvent($tenant->id)) {
            throw new RuntimeException('El tenant ha vuelto a darse de baja después de la solicitud (RN-BO-20).');
        }

        $tenant->forceFill(['status' => TenantStatus::Eliminado])->save();
        $tenant->delete();

        TenantLifecycleEvent::create([
            'affected_tenant_id' => $tenant->id,
            'from_status' => TenantStatus::EnBaja,
            'to_status' => TenantStatus::Eliminado,
            'reason' => $authorization->reason,
            'occurred_at' => now(),
            'performed_by' => $authorization->approved_by,
            'dual_authorization_id' => $authorization->id,
        ]);

        $this->recorder->record(
            action: AdminActionLogAction::TenantEliminado,
            subjectType: 'tenant',
            subjectId: $tenant->id,
            subjectPublicId: $tenant->public_id,
            affectedTenantId: $tenant->id,
            reason: $authorization->reason,
            context: ['dual_authorization_id' => $authorization->public_id],
        );

        DB::connection('pgsql_platform')->afterCommit(function () use ($tenant): void {
            TenantResolutionCache::forget($tenant->slug);
            RevokeTenantSessions::dispatch($tenant->id);
        });
    }

    /**
     * funcional.md §5.4, §5.5. Suspender/reactivar y dar de baja/rescatar
     * — las cuatro transiciones que no exigen doble autorización
     * (`RN-BO-62`). `RN-BO-58`: volver a `activo` limpia lo que puso la
     * transición que se deshace.
     */
    private function executeSimpleTransition(
        Tenant $tenant,
        TenantStatus $from,
        TenantStatus $to,
        string $reason,
        ?string $suspensionMessage,
        PlatformAdmin $actor,
    ): Tenant {
        return DB::connection('pgsql_platform')->transaction(function () use ($tenant, $from, $to, $reason, $suspensionMessage, $actor): Tenant {
            // lockForUpdate() + comprobación de estado (issue #207): sin
            // esto, dos peticiones de transición concurrentes sobre el
            // mismo tenant calculan su arista permitida en transition()
            // —fuera de esta transacción— a partir del mismo estado de
            // partida obsoleto, y cada una guarda por su cuenta: gana la
            // que comprometa en último lugar, dejando
            // tenant_lifecycle_events con una transición que en realidad
            // no partió del estado que dice partir.
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->id);

            if ($tenant->status !== $from) {
                throw ApiException::conflict('bo.tenant.invalid_transition');
            }

            $attributes = ['status' => $to];
            $graceEndsAt = null;

            if ($to === TenantStatus::Suspendido) {
                $attributes['suspended_at'] = now();
                $attributes['suspension_message'] = $suspensionMessage;
            } elseif ($from === TenantStatus::Suspendido && $to === TenantStatus::Activo) {
                $attributes['suspended_at'] = null;
                $attributes['suspension_message'] = null;
            } elseif ($to === TenantStatus::EnBaja) {
                $graceEndsAt = now()->addDays(90);
                $attributes['grace_period_ends_at'] = $graceEndsAt;
            } elseif ($from === TenantStatus::EnBaja && $to === TenantStatus::Activo) {
                $attributes['grace_period_ends_at'] = null;
                $attributes['grace_period_expired_at'] = null;
            }

            $tenant->forceFill($attributes)->save();

            TenantLifecycleEvent::create([
                'affected_tenant_id' => $tenant->id,
                'from_status' => $from,
                'to_status' => $to,
                'reason' => $reason,
                'occurred_at' => now(),
                'performed_by' => $actor->id,
                'grace_period_ends_at' => $graceEndsAt,
            ]);

            $this->recorder->record(
                action: $this->actionFor($from, $to),
                subjectType: 'tenant',
                subjectId: $tenant->id,
                subjectPublicId: $tenant->public_id,
                affectedTenantId: $tenant->id,
                reason: $reason,
            );

            DB::connection('pgsql_platform')->afterCommit(fn () => TenantResolutionCache::forget($tenant->slug));

            return $tenant;
        });
    }

    private function actionFor(TenantStatus $from, TenantStatus $to): AdminActionLogAction
    {
        return match (true) {
            $to === TenantStatus::Suspendido => AdminActionLogAction::TenantSuspendido,
            $from === TenantStatus::Suspendido && $to === TenantStatus::Activo => AdminActionLogAction::TenantReactivado,
            $to === TenantStatus::EnBaja => AdminActionLogAction::TenantBajaIniciada,
            $from === TenantStatus::EnBaja && $to === TenantStatus::Activo => AdminActionLogAction::TenantRescatado,
            default => throw new RuntimeException("Transición sin acción de auditoría: {$from->value} -> {$to->value}."),
        };
    }

    /** Issue #202: un centro `eliminado` ya no cambia de nombre, mensaje ni slug. */
    private function guardNotDeleted(Tenant $tenant): void
    {
        if ($tenant->status === TenantStatus::Eliminado) {
            throw BoValidationError::forField('status', 'bo.tenant.deleted_is_immutable');
        }
    }

    private function guardSlugAvailable(string $slug): void
    {
        if (Tenant::query()->where('slug', $slug)->exists()) {
            throw BoValidationError::forField('slug', 'bo.tenant.slug_taken');
        }
    }

    private function guardSlugNotReserved(string $slug): void
    {
        if (BackofficeHostLabel::matches($slug)) {
            throw BoValidationError::forField('slug', 'bo.tenant.slug_reserved');
        }
    }
}
