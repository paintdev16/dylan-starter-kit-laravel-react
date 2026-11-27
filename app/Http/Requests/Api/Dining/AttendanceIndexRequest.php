<?php

namespace App\Http\Requests\Api\Dining;

use App\Models\Pensioner;

class AttendanceIndexRequest extends DiningRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            ...$this->paginationRules(),
            ...$this->dateRules(),
            'pensioner_id' => ['sometimes', 'integer', 'min:1', 'max:'.Pensioner::MAX_ID],
            'source' => ['sometimes', 'in:global_search,manual_search,biometric_match'],
        ];
    }
}
