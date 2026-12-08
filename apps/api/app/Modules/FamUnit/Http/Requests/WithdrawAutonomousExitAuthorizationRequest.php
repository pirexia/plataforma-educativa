<?php

namespace App\Modules\FamUnit\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/**
 * REQ-PRL/api.md §8.9.1, `POST …/withdrawal`: `notes` opcional, texto de hasta 500 caracteres.
 */
class WithdrawAutonomousExitAuthorizationRequest extends FamUnitRequest
{
    public const NOTES_MAX_LENGTH = 500;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [];
    }

    public function notes(): ?string
    {
        $notes = $this->body()['notes'] ?? null;

        if ($notes === null) {
            return null;
        }

        if (! is_string($notes)) {
            self::invalid('notes', 'fam_unit.validation.text_invalid');
        }

        if (mb_strlen($notes) > self::NOTES_MAX_LENGTH) {
            $errors = new ValidationErrorBag;
            $errors->add('notes', 'fam_unit.validation.text_too_long', 'fam_unit.validation.text_too_long', ['max' => self::NOTES_MAX_LENGTH]);
            $errors->throwIfAny();
        }

        $notes = trim($notes);

        return $notes === '' ? null : $notes;
    }
}
