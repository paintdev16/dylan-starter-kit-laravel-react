<?php

namespace App\Http\Requests\Api\Dining;

class PensionerIndexRequest extends DiningRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            ...$this->paginationRules(),
            'q' => ['nullable', 'string', 'max:120'],
            'filter' => ['sometimes', 'in:all,active,inactive,enrolled'],
            'purpose' => ['sometimes', 'in:directory,attendance'],
            'active' => ['sometimes', 'boolean'],
            'fingerprint_enrolled' => ['sometimes', 'boolean'],
        ];
    }
}
