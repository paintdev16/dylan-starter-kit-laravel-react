<?php

namespace App\Http\Requests\Api\Dining;

use App\Models\Pensioner;

class CashIndexRequest extends DiningRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            ...$this->paginationRules(),
            ...$this->dateRules(),
            'closed_page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'type' => ['sometimes', 'in:opening,closing,ticket_credit,cash_payment'],
            'cash_session_id' => ['sometimes', 'integer', 'min:1'],
            'pensioner_id' => ['sometimes', 'integer', 'min:1', 'max:'.Pensioner::MAX_ID],
            'q' => ['nullable', 'string', 'max:120'],
        ];
    }
}
