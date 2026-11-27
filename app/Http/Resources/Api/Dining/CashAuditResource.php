<?php

namespace App\Http\Resources\Api\Dining;

use App\Models\CashAudit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CashAudit */
class CashAuditResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cash_session_id' => $this->cash_session_id,
            'operator_id' => $this->operator_id,
            'operator_name' => $this->operator_name,
            'audited_at' => $this->audited_at->toISOString(),
            'is_final' => $this->is_final,
            'expected_tickets' => $this->expected_tickets,
            'counted_tickets' => $this->counted_tickets,
            'ticket_diff' => $this->ticket_diff,
            'ticket_unit_cents' => $this->ticket_unit_cents,
            'expected_ticket_amount_cents' => $this->expected_ticket_amount_cents,
            'counted_ticket_amount_cents' => $this->counted_ticket_amount_cents,
            'ticket_amount_diff_cents' => $this->ticket_amount_diff_cents,
            'expected_cash_cents' => $this->expected_cash_cents,
            'counted_cash_cents' => $this->counted_cash_cents,
            'cash_diff_cents' => $this->cash_diff_cents,
        ];
    }
}
