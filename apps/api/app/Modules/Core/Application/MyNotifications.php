<?php

namespace App\Modules\Core\Application;

use App\Models\User;
use App\Modules\Core\Domain\Models\Notification;
use App\Modules\Core\Domain\NotificationTypeCatalog;
use App\Modules\Core\Domain\NotificationTypeDescriptor;
use App\Support\Api\ApiException;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * REQ-CORE-007 (1.19a-1), `REQ-COM` `api.md §1.1`: avisos del propio usuario.
 * Autoservicio por identidad: **toda** consulta parte de `visible()`, que filtra
 * por el destinatario (el centro lo filtra `TenantScope`, `INV-001`). Los
 * caducados (`RN-COM-14`) no existen para el usuario, y tampoco los de un tipo
 * que ya no declara ningún módulo (no habría texto que componer). Sin auditoría
 * (`funcional.md §12.8`).
 */
final class MyNotifications
{
    public function __construct(
        private readonly NotificationTypeCatalog $types,
        private readonly CursorCodec $cursorCodec,
        private readonly TenantContext $tenant,
    ) {}

    /**
     * Orden `(created_at DESC, id DESC)`, por cursor (`ADR-038 §4`).
     *
     * @return array{notifications: Collection<int, Notification>, next_cursor: ?string, has_more: bool}
     */
    public function page(User $user, bool $unreadOnly, ?string $cursor, int $limit): array
    {
        $fingerprint = $this->cursorCodec->fingerprint(['recipient' => $user->id, 'unread' => $unreadOnly]);
        $query = $this->visible($user);

        if ($unreadOnly) {
            $query->whereNull('read_at');
        }

        if ($cursor !== null) {
            [$createdAt, $id] = $this->cursorCodec->decode($cursor, $fingerprint, $this->tenant->tenantId());

            $query->where(function (Builder $q) use ($createdAt, $id): void {
                $q->where('created_at', '<', $createdAt)
                    ->orWhere(function (Builder $q2) use ($createdAt, $id): void {
                        $q2->where('created_at', '=', $createdAt)->where('id', '<', $id);
                    });
            });
        }

        $rows = $query->orderByDesc('created_at')->orderByDesc('id')->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $rows = $rows->take($limit);
        $last = $rows->last();

        return [
            'notifications' => $rows,
            'next_cursor' => $hasMore && $last !== null
                ? $this->cursorCodec->encode($last->created_at->toJSON(), $last->id, $fingerprint, $this->tenant->tenantId())
                : null,
            'has_more' => $hasMore,
        ];
    }

    public function unreadCount(User $user): int
    {
        return $this->visible($user)->whereNull('read_at')->count();
    }

    /**
     * Idempotente: un aviso ya leído conserva su `read_at`. De otro usuario,
     * de otro centro, caducado o inexistente: el mismo `404` (`CA-COM-007`).
     */
    public function markRead(User $user, string $publicId): Notification
    {
        $notification = $this->visible($user)->where('public_id', $publicId)->first();

        if ($notification === null) {
            throw ApiException::notFound();
        }

        if ($notification->read_at === null) {
            $notification->read_at = now();
            $notification->save();
        }

        return $notification;
    }

    /** @return int avisos que estaban sin leer y quedan leídos */
    public function markAllRead(User $user): int
    {
        return $this->visible($user)
            ->whereNull('read_at')
            ->update(['read_at' => now(), 'updated_by' => $user->id]);
    }

    /** @return Builder<Notification> */
    private function visible(User $user): Builder
    {
        return Notification::query()
            ->where('recipient_user_id', $user->id)
            ->whereIn('type_code', array_map(static fn (NotificationTypeDescriptor $type): string => $type->code, $this->types->all()))
            ->where(function (Builder $q): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }
}
