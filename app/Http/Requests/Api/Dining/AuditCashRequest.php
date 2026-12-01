<?php

namespace App\Http\Requests\Api\Dining;

use App\Services\Dining\DiningLedger;

class AuditCashRequest extends DiningRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'cash_session_id' => ['required', 'integer', 'min:1'],
            'counted_tickets' => ['nullable', 'integer', 'between:0,'.DiningLedger::MAX_TICKETS],
            'counted_cash_cents' => ['required', 'integer', 'between:0,1000000000000'],
        ];
    }

    public function cashSessionId(): int
    {
        return $this->integer('cash_session_id');
    }

    public function countedTickets(): ?int
    {
        return $this->filled('counted_tickets') ? $this->integer('counted_tickets') : null;
    }
}
