<?php

namespace App\Modules\Backoffice\Http\Requests;

use App\Http\Requests\ApiFormRequest;

/** api.md §2.1, `POST /auth/session/mfa`. */
class StorePlatformSessionMfaRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'code' => ['required_without:recovery_code', 'prohibits:recovery_code', 'string'],
            'recovery_code' => ['required_without:code', 'prohibits:code', 'string'],
        ];
    }
}
