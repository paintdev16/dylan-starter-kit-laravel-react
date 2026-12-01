<?php

namespace App\Http\Requests\Api\Dining;

class AttendanceLookupRequest extends DiningRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:120'],
            'include_inactive' => ['sometimes', 'boolean'],
        ];
    }
}
