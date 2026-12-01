<?php

namespace App\Http\Resources\Api\Dining;

use App\Models\CashSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CashSession */
class CashSessionResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'opened_by' => $this->opened_by,
            'opened_by_name' => $this->opened_by_name,
            'opened_at' => $this->opened_at->toISOString(),
            'closed_by' => $this->closed_by,
            'closed_by_name' => $this->closed_by_name,
            'closed_at' => $this->closed_at?->toISOString(),
            'opening_cash_cents' => $this->opening_cash_cents,
            'cash_inflow_cents' => $this->cash_inflow_cents,
            'expected_cash_cents' => $this->expected_cash_cents,
            'expected_tickets' => $this->expected_tickets,
            'expected_ticket_amount_cents' => $this->expected_ticket_amount_cents,
            'movement_count' => $this->whenCounted('movements'),
            'last_audit' => $this->whenLoaded('lastAudit', fn (): ?CashAuditResource => $this->lastAudit === null ? null : new CashAuditResource($this->lastAudit)),
        ];
    }
}
