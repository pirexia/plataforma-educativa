<?php

namespace App\Modules\FamUnit\Application;

use App\Models\User;
use App\Modules\FamUnit\Domain\Models\AutonomousExitAuthorization;
use Illuminate\Database\Eloquent\Collection;

/**
 * REQ-PRL/funcional.md `RN-PRL-23` y `RN-PRL-24` (c) (`1.14d-a`): la única escritura de la retirada de una autorización de
 * salida autónoma. La usan la retirada explícita (`AutonomousExitAuthorizationService::withdraw`) y la **retirada automática**
 * que `GuardianLinkService` dispara, en su misma transacción, cuando un vínculo deja de valer para autorizar (revocación,
 * pérdida de la representación legal, baja del vínculo o baja del tutor): la restitución posterior del vínculo no revive la autorización antigua.
 * Sin dependencias de otros servicios, para que `GuardianLinkService` pueda usarla sin ciclo. El llamador abre la transacción.
 * La auditoría la hace el ciclo de vida del modelo (`INV-003`).
 */
final class AutonomousExitWithdrawal
{
    /** Motivos fijos (dato interno de la retirada automática, no un literal visible). */
    public const REASON_LINK_REVOKED = 'guardian_link_revoked';

    public const REASON_LEGAL_REPRESENTATION_LOST = 'guardian_legal_representation_lost';

    public const REASON_LINK_DELETED = 'guardian_link_deleted';

    public const REASON_GUARDIAN_DELETED = 'guardian_deleted';

    /**
     * Las autorizaciones **vivas** (no retiradas) cuyo vínculo es `$linkId`, bloqueadas `FOR UPDATE` por id ascendente. La
     * puerta bloquea autorización y después vínculo (`AutonomousExitEligibility::lockRows`): quien va a bloquear el vínculo
     * llama antes a este método para no invertir el orden.
     *
     * @return Collection<int, AutonomousExitAuthorization>
     */
    public function lockLiveOfLink(int $linkId): Collection
    {
        return AutonomousExitAuthorization::query()
            ->where('guardian_student_link_id', $linkId)
            ->whereNull('withdrawn_at')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /** Retira una autorización ya bloqueada; `409` si ya estaba retirada. */
    public function retire(AutonomousExitAuthorization $authorization, User $actor, ?string $notes): AutonomousExitAuthorization
    {
        if ($authorization->withdrawn_at !== null) {
            throw FamUnitErrors::conflict('status', 'fam_unit.autonomous_exit.invalid_transition');
        }

        $authorization->withdrawn_at = now();
        $authorization->withdrawn_by = $actor->id;
        $authorization->withdrawal_notes = $notes;
        $authorization->save();

        return $authorization;
    }

    /** Retira todas las vivas del vínculo (`$reason`: uno de los `REASON_*`). Devuelve cuántas. */
    public function retireLiveOfLink(int $linkId, User $actor, string $reason): int
    {
        $live = $this->lockLiveOfLink($linkId);

        foreach ($live as $authorization) {
            $this->retire($authorization, $actor, $reason);
        }

        return $live->count();
    }
}
