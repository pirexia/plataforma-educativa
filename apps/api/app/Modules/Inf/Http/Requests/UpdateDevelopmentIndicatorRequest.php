<?php

namespace App\Modules\Inf\Http\Requests;

use App\Support\Api\ValidationErrorBag;

/** REQ-INF/api.md §3.1: `PATCH` de un indicador: solo `text` (por fusión) y `position`. */
class UpdateDevelopmentIndicatorRequest extends InfWriteRequest
{
    /** @return array{text?: mixed, position?: int} solo las claves presentes */
    public function payload(): array
    {
        $body = $this->body();
        $errors = new ValidationErrorBag;
        $changes = [];

        foreach (['academic_year', 'area', 'age_band'] as $field) {
            if (array_key_exists($field, $body)) {
                $errors->add($field, 'inf.validation.field_not_editable', 'inf.validation.field_not_editable');
            }
        }

        if (array_key_exists('text', $body)) {
            $changes['text'] = $body['text'];
        }

        if (array_key_exists('position', $body)) {
            $position = $body['position'];

            if (! is_int($position) || $position < 1 || $position > 2147483647) {
                $errors->add('position', 'inf.validation.position_invalid', 'inf.validation.position_invalid');
            } else {
                $changes['position'] = $position;
            }
        }

        if ($changes === [] && $errors->isEmpty()) {
            $errors->add('body', 'inf.validation.no_changes', 'inf.validation.no_changes');
        }

        $errors->throwIfAny();

        return $changes;
    }
}
