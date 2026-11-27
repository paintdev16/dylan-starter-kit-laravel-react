<?php

namespace App\Http\Requests\Api\Dining;

class FingerprintStatusRequest extends DiningRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['fingerprint_enrolled' => ['required', 'boolean']];
    }
}
