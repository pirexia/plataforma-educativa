<?php

namespace App\Modules\FamUnit\Http\Requests;

use App\Modules\FamUnit\Domain\Models\AutonomousExitAuthorization;
use App\Support\Api\ValidationErrorBag;

/**
 * REQ-PRL/api.md §8.9.1, `POST /autonomous-exit-authorizations`: solo la **forma** del cuerpo. `student_person`,
 * `authorized_by` y `terms_version` son `public_id` obligatorios; `channel`, obligatorio y de su vocabulario; `valid_from`
 * (por defecto hoy) y `valid_until`, fechas civiles opcionales. Las reglas de negocio son del servicio (`INV-010`).
 */
class StoreAutonomousExitAuthorizationRequest extends FamUnitRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * @return array{student_person: string, authorized_by: string, terms_version: string, channel: string, valid_from: ?string, valid_until: ?string}
     */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;

        $studentPerson = self::requiredReference($body, 'student_person', $errors);
        $authorizedBy = self::requiredReference($body, 'authorized_by', $errors);
        $termsVersion = self::requiredReference($body, 'terms_version', $errors);

        $channel = $body['channel'] ?? null;

        if ($channel === null || $channel === '') {
            $errors->add('channel', 'fam_unit.validation.required', 'fam_unit.validation.required');
        } else {
            self::optionalEnum($body, 'channel', AutonomousExitAuthorization::CHANNELS, 'fam_unit.validation.channel_invalid', $errors);
        }

        foreach (['valid_from', 'valid_until'] as $field) {
            if (($body[$field] ?? null) !== null && ! StorePickupAuthorizationRequest::isCivilDate($body[$field])) {
                $errors->add($field, 'fam_unit.validation.date_invalid', 'fam_unit.validation.date_invalid');
            }
        }

        $errors->throwIfAny();

        return [
            'student_person' => (string) $studentPerson,
            'authorized_by' => (string) $authorizedBy,
            'terms_version' => (string) $termsVersion,
            'channel' => (string) $channel,
            'valid_from' => $body['valid_from'] ?? null,
            'valid_until' => $body['valid_until'] ?? null,
        ];
    }
}
