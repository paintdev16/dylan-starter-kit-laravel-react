<?php

namespace App\Http\Requests\Api\Dining;

use App\Services\Dining\DiningAccess;

class PensionerIndexRequest extends DiningRequest
{
    public function authorize(): bool
    {
        return (! $this->has('fingerprint_enrolled') && $this->input('filter') !== 'enrolled')
            || DiningAccess::canViewFingerprint($this->operator());
    }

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
