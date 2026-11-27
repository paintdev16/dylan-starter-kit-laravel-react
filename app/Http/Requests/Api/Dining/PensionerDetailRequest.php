<?php

namespace App\Http\Requests\Api\Dining;

class PensionerDetailRequest extends DiningRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
            'consumptions_page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'payments_page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ];
    }
}
