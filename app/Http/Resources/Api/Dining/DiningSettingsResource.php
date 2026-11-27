<?php

namespace App\Http\Resources\Api\Dining;

use App\Models\DiningSetting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin DiningSetting */
class DiningSettingsResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'ticket_value_cents' => $this->ticket_value_cents,
            'breakfast_price_cents' => $this->breakfast_price_cents,
            'lunch_price_cents' => $this->lunch_price_cents,
            'updated_by' => $this->updated_by,
        ];
    }
}
