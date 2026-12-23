<?php

namespace App\Modules\Core\Http\Controllers;

use App\Models\User;
use App\Modules\Core\Domain\Models\NotificationDelivery;
use App\Modules\Core\Domain\UserDirectory;
use App\Modules\Core\Http\Requests\IndexNotificationDeliveriesRequest;
use App\Modules\Core\Http\Resources\NotificationDeliveryResource;
use App\Support\Api\ApiException;
use App\Support\Api\PagePaginatedResponse;
use App\Support\Audit\AuditRecorder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;

/**
 * REQ-CORE-007 (1.19a-2), `REQ-COM` `api.md §1.1`, `CA-COM-013`: traza de
 * entregas (`entrega_aviso.leer`). Sin cuerpo del aviso ni dirección completa
 * (`ADR-079 §4.9.3`). Solo el centro en curso (`INV-001`). Cada consulta deja
 * su fila `read` antes de devolver (`REQ-COM` `permisos.md §5`, `INV-003`).
 */
class NotificationDeliveriesController extends Controller
{
    public function __construct(
        private readonly UserDirectory $users,
        private readonly AuditRecorder $audit,
    ) {}

    public function index(IndexNotificationDeliveriesRequest $request): JsonResponse
    {
        $query = NotificationDelivery::query()->with('notification');

        foreach (['status', 'channel'] as $column) {
            if ($request->filled($column)) {
                $query->whereIn($column, explode(',', (string) $request->string($column)));
            }
        }

        if ($request->filled('type')) {
            $query->whereHas('notification', fn (Builder $q) => $q->where('type_code', (string) $request->string('type')));
        }

        if ($request->filled('origin')) {
            $query->whereHas('notification', fn (Builder $q) => $q->where('origin_key', (string) $request->string('origin')));
        }

        if ($request->filled('recipient')) {
            $userId = User::query()->withTrashed()->where('public_id', (string) $request->string('recipient'))->value('id');
            $query->whereHas('notification', fn (Builder $q) => $q->where('recipient_user_id', $userId ?? 0));
        }

        if ($request->filled('from')) {
            $query->where('created_at', '>=', Carbon::parse((string) $request->string('from'))->utc());
        }

        if ($request->filled('to')) {
            $to = (string) $request->string('to');
            $until = Carbon::parse($to)->utc();
            // Una fecha sin hora incluye el día entero.
            $query->where('created_at', '<=', strlen($to) === 10 ? $until->endOfDay() : $until);
        }

        $paginator = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($request->integer('per_page', 25));
        $this->attachRecipients($paginator->items());
        $this->recordReads($paginator->items());

        return PagePaginatedResponse::make($paginator, NotificationDeliveryResource::class);
    }

    public function show(string $publicId): JsonResponse
    {
        $delivery = NotificationDelivery::query()->with('notification')->where('public_id', $publicId)->first()
            ?? throw ApiException::notFound();
        $this->attachRecipients([$delivery]);
        $this->recordReads([$delivery]);

        return response()->json(['data' => (new NotificationDeliveryResource($delivery))->resolve()]);
    }

    /** @param array<array-key, mixed> $deliveries */
    private function attachRecipients(array $deliveries): void
    {
        $ids = [];

        foreach ($deliveries as $delivery) {
            /** @var NotificationDelivery $delivery */
            $ids[] = (int) $delivery->notification?->recipient_user_id;
        }

        $refs = $this->users->refsByIds($ids);

        foreach ($deliveries as $delivery) {
            /** @var NotificationDelivery $delivery */
            $delivery->setRelation('recipient', $refs[(int) $delivery->notification?->recipient_user_id] ?? null);
        }
    }

    /**
     * `NotificationDelivery` no tiene alias de auditoría: el sujeto de la lectura
     * es el destinatario, una fila por cada uno distinto de la página.
     *
     * @param  array<array-key, mixed>  $deliveries
     */
    private function recordReads(array $deliveries): void
    {
        $entries = [];
        $publicIds = [];

        foreach ($deliveries as $delivery) {
            /** @var NotificationDelivery $delivery */
            $userId = (int) $delivery->notification?->recipient_user_id;
            $entries[$userId] = ($entries[$userId] ?? 0) + 1;
            $publicIds[$userId] = $delivery->getRelation('recipient')?->publicId;
        }

        foreach ($entries as $userId => $count) {
            $this->audit->recordRead('user', $userId, $publicIds[$userId], ['purpose' => 'traza_avisos', 'entries' => $count]);
        }
    }
}
