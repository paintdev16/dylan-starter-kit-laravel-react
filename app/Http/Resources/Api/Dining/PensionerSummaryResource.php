<?php

namespace App\Http\Resources\Api\Dining;

use App\Models\Pensioner;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Pensioner */
class PensionerSummaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => Pensioner::codeFor($this->id),
            'full_name' => $this->full_name,
            'dni' => $this->dni,
            'active' => $this->active,
            'fingerprint_enrolled' => $this->fingerprint_enrolled,
        ];
    }
}
