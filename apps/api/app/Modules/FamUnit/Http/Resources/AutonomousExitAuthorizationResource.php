<?php

namespace App\Modules\FamUnit\Http\Resources;

use App\Modules\FamUnit\Application\AutonomousExitViewContext;
use App\Modules\FamUnit\Application\FamilyRefs;
use App\Modules\FamUnit\Domain\Models\AutonomousExitAuthorization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * REQ-PRL/api.md §8.9.1, `AutonomousExitAuthorization`. `status` es `vigente` o `retirada`: **no** dice si hoy puede salir.
 * Sin fecha de nacimiento ni etapa. Los nombres y claves públicas los precarga el controlador.
 *
 * @mixin AutonomousExitAuthorization
 */
class AutonomousExitAuthorizationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $refs = app(FamilyRefs::class);
        $authorizer = app(AutonomousExitViewContext::class)->authorizers[(int) $this->guardian_student_link_id] ?? null;
        $student = $refs->person((int) $this->student_person_id);
        $version = $this->termsVersion;

        return [
            'public_id' => $this->public_id,
            'student_person' => $student?->publicId,
            'student_display_name' => $student->displayName ?? '',
            'authorized_by' => $authorizer['guardian'] ?? null,
            'authorized_by_display_name' => $authorizer === null ? '' : ($refs->person($authorizer['person_id'])->displayName ?? ''),
            'terms_version' => $version === null ? null : [
                'public_id' => $version->public_id,
                'version' => (int) $version->version_number,
            ],
            'channel' => $this->channel,
            'valid_from' => $this->valid_from->toDateString(),
            'valid_until' => $this->valid_until?->toDateString(),
            'status' => $this->withdrawn_at === null ? 'vigente' : 'retirada',
            'recorded_by' => $refs->actorPublicId((int) $this->recorded_by),
            'recorded_by_display_name' => $refs->actorDisplayName((int) $this->recorded_by),
            'created_at' => $this->created_at,
            'withdrawn_at' => $this->withdrawn_at,
            'withdrawn_by' => $this->withdrawn_by === null ? null : $refs->actorPublicId((int) $this->withdrawn_by),
            'withdrawn_by_display_name' => $this->withdrawn_by === null ? null : $refs->actorDisplayName((int) $this->withdrawn_by),
            'withdrawal_notes' => $this->withdrawal_notes,
        ];
    }
}
