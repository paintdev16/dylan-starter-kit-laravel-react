<?php

namespace App\Http\Resources\Api\Dining;

use App\Models\AttendanceItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AttendanceItem */
class AttendanceItemResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'meal' => $this->meal,
            'menu_type' => $this->menu_type,
            'dish_name' => $this->dish_name,
            'portions' => $this->portions,
            'unit_price_cents' => $this->unit_price_cents,
            'subtotal_cents' => $this->subtotal_cents,
        ];
    }
}
