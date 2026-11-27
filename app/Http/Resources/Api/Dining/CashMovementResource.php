<?php

namespace App\Http\Resources\Api\Dining;

use App\Models\CashMovement;
use Illuminate\Http\Request;

/** @mixin CashMovement */
class CashMovementResource extends PaymentResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'cash_session_id' => $this->cash_session_id,
            'attendance_id' => $this->attendance_id,
            'operator_id' => $this->operator_id,
            'consumption_cents' => $this->consumption_cents,
            'resulting_balance_cents' => $this->resulting_balance_cents,
        ];
    }
}
