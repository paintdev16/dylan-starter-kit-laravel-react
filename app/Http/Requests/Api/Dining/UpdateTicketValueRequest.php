<?php

namespace App\Http\Requests\Api\Dining;

use App\Services\Dining\DiningLedger;

class UpdateTicketValueRequest extends DiningRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'ticket_value_cents' => ['required', 'integer', 'min:1', 'max:'.DiningLedger::MAX_PRICE_CENTS],
        ];
    }
}
