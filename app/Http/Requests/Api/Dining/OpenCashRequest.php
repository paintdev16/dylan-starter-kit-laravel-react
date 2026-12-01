<?php

namespace App\Http\Requests\Api\Dining;

class OpenCashRequest extends DiningRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'opening_cash_cents' => ['required', 'integer', 'between:0,1000000000000'],
        ];
    }
}
