<?php

namespace App\Modules\Core\Infrastructure;

use App\Models\AuditLog;
use App\Models\User;
use App\Modules\Core\Domain\ExportRequestService;
use App\Modules\Core\Domain\Models\DataExport;
use App\Modules\Core\Infrastructure\Jobs\GenerateAuditLogExport;
use App\Modules\Core\Infrastructure\Jobs\GenerateUserExport;
use App\Support\Api\ApiException;
use App\Support\Audit\AuditRecorder;
use App\Support\Authorization\PermissionResolver;
use App\Support\Authorization\ScopedQuery;
use App\Support\Tenancy\Tenant;
use App\Support\Tenancy\TenantContext;
use LogicException;

/**
 * funcional.md §4.6, §7. Despacha el generador de `audit_logs` o
 * de `users`; los de otros módulos los despacha su controlador. Un `kind`
 * nuevo tiene que añadir su rama al `match`, sin tocar la interfaz.
 *
 * REQ-PERM/funcional.md §6.3, `RN-PERM-15` (1.5): la exportación se acota
 * con la misma restricción que el listado. Aquí solo se acota el
 * **recuento** contra el límite de filas (`assertWithinRowLimit`) — la
 * acotación real del artefacto ocurre dentro del trabajo en cola
 * (`GenerateAuditLogExport`), que vuelve a resolver el ámbito al arrancar,
 * con su propio contexto de tenant (operacion.md §5.1): un trabajo en cola
 * no tiene sesión, así que la acotación no puede vivir solo aquí.
 */
final class EloquentExportRequestService implements ExportRequestService
{
    public function __construct(
        private readonly PermissionResolver $permissions,
        private readonly ScopedQuery $scopedQuery,
    ) {}

    public function request(string $kind, string $format, array $filters, User $requestedBy): DataExport
    {
        // Issue #269: un `kind` sin generador se rechaza antes de crear nada;
        // una fila `pendiente` que ningún trabajo va a mover no sirve. `null`:
        // el trabajo es de otro módulo y lo despacha quien llama (INV-007).
        $job = match ($kind) {
            'audit_logs' => GenerateAuditLogExport::class,
            'users' => GenerateUserExport::class,
            'alum_enrollments', 'image_consents' => null,
            default => throw new LogicException("Tipo de exportación sin generador: {$kind}"),
        };

        if ($kind === 'audit_logs') {
            $this->assertWithinRowLimit($filters, $requestedBy);
        }

        if ($kind === 'users') {
            $this->assertUsersWithinRowLimit($filters, $requestedBy);
        }

        $export = DataExport::create([
            'kind' => $kind,
            'format' => $format,
            'filters' => $filters,
            'status' => 'pendiente',
            'requested_by' => $requestedBy->id,
            'expires_at' => now()->addDays((int) config('core.export_retention_days')),
        ]);

        // funcional.md §4.6 paso 4: la propia solicitud se audita con
        // event 'exported' — además del 'created' automático de
        // RecordsAuditTrail (ADR-035 §4), no en su lugar: el vocabulario
        // de `event` ya contempla ambos y no hay motivo para perder el
        // rastro genérico de creación por tener el específico de negocio.
        app(AuditRecorder::class)->record($export, 'exported');

        $tenant = Tenant::query()->find(app(TenantContext::class)->tenantId());

        if ($job !== null) {
            $job::dispatch($export->id, $tenant->public_id ?? '');
        }

        return $export;
    }

    /**
     * RNF-LIM-004: mismo filtrado que el trabajo — el tope cuenta lo que se
     * exporta (RN-CORE-85, `CORE_EXPORT_MAX_ROWS`).
     *
     * @param  array<string, mixed>  $filters
     */
    private function assertUsersWithinRowLimit(array $filters, User $requestedBy): void
    {
        $query = UserListFilter::apply(User::query(), $filters);

        $decision = $this->permissions->decide($requestedBy, 'usuario.exportar');
        $this->scopedQuery->constrain($query, 'usuario', $decision, $requestedBy);

        if ($query->count() > (int) config('core.export_max_rows')) {
            throw ApiException::validation([
                'filters' => [[
                    'code' => 'core.validation.export_range_too_large',
                    'message' => __('core.validation.export_range_too_large'),
                    'params' => ['max_rows' => (int) config('core.export_max_rows')],
                ]],
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    private function assertWithinRowLimit(array $filters, User $requestedBy): void
    {
        // Mismo filtrado que el trabajo (issue #267): el tope cuenta lo que se exporta.
        $query = AuditLogFilter::apply(AuditLog::query(), $filters);

        $decision = $this->permissions->decide($requestedBy, 'auditoria.exportar');
        $this->scopedQuery->constrain($query, 'auditoria', $decision, $requestedBy);

        if ($query->count() > (int) config('core.export_max_rows')) {
            throw ApiException::validation([
                'filters' => [[
                    'code' => 'core.validation.export_range_too_large',
                    'message' => __('core.validation.export_range_too_large'),
                    'params' => ['max_rows' => (int) config('core.export_max_rows')],
                ]],
            ]);
        }
    }
}
