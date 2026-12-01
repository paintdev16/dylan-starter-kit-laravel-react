<?php

namespace App\Http\Resources\Api\Dining;

use App\Models\Pensioner;
use Illuminate\Http\Request;

/** @mixin Pensioner */
class PensionerResource extends PensionerSummaryResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'dni' => $this->dni,
            'fingerprint_enrolled' => $this->fingerprint_enrolled,
            'user_id' => $this->user_id,
            'phone' => $this->phone,
            'temporary_profile' => $this->temporary_profile,
            'balance_cents' => $this->balance_cents,
            'tickets_balance' => $this->tickets_balance,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
