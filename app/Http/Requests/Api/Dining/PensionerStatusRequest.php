<?php

namespace App\Http\Requests\Api\Dining;

class PensionerStatusRequest extends DiningRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return ['active' => ['required', 'boolean']];
    }
}
