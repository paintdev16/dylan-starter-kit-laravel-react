<?php

namespace App\Http\Resources\Api\Dining;

use App\Models\Pensioner;
use App\Models\User;
use App\Services\Dining\DiningAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Pensioner */
class PensionerSummaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $operator = $request->user();
        $canViewDni = $operator instanceof User
            && DiningAccess::allows($operator, 'pensioners.view', 'pensioners.manage', 'pensioners.update', 'pensioners.search');
        $canViewFingerprint = $operator instanceof User
            && DiningAccess::canViewFingerprint($operator);

        return [
            'id' => $this->id,
            'code' => Pensioner::codeFor($this->id),
            'full_name' => $this->full_name,
            ...($canViewDni ? ['dni' => $this->dni] : []),
            'active' => $this->active,
            ...($canViewFingerprint ? ['fingerprint_enrolled' => $this->fingerprint_enrolled] : []),
        ];
    }
}
