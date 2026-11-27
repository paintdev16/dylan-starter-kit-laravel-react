<?php

namespace App\Http\Resources\Api\Dining;

use App\Models\CashMovement;
use App\Models\Pensioner;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CashMovement */
class PaymentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'type' => $this->type,
            'pensioner_id' => $this->pensioner_id,
            'pensioner_code' => $this->pensioner_id === null ? null : Pensioner::codeFor($this->pensioner_id),
            'pensioner_name' => $this->pensioner_name,
            'operator_name' => $this->operator_name,
            'description' => $this->description,
            'amount_cents' => $this->amount_cents,
            'ticket_count' => $this->ticket_count,
            'ticket_unit_cents' => $this->ticket_unit_cents,
            'service_date' => $this->service_date,
            'recorded_at' => $this->recorded_at->toISOString(),
        ];
    }
}
