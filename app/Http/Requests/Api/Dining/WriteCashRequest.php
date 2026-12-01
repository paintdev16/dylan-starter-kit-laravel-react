<?php

namespace App\Http\Requests\Api\Dining;

use App\Services\Dining\DiningLedger;

class WriteCashRequest extends DiningRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return match (true) {
            $this->routeIs('api.cash.open', 'dining.cash.open') => [
                'opening_cash_cents' => ['required', 'integer', 'between:0,1000000000000'],
            ],
            $this->routeIs('api.cash.ticket-value', 'dining.cash.ticket-value') => [
                'ticket_value_cents' => ['required', 'integer', 'min:1', 'max:'.DiningLedger::MAX_PRICE_CENTS],
            ],
            default => [
                'counted_tickets' => ['nullable', 'integer', 'between:0,4294967295'],
                'counted_cash_cents' => ['required', 'integer', 'between:0,1000000000000'],
            ],
        };
    }

    public function countedTickets(): ?int
    {
        return $this->filled('counted_tickets') ? $this->integer('counted_tickets') : null;
    }
}
