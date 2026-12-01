<?php

namespace App\Http\Requests\Api\Dining;

use App\Services\Dining\DiningLedger;

class WriteSpecialDishRequest extends DiningRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->has('name') && is_string($this->input('name'))) {
            $this->merge(['name' => trim($this->input('name'))]);
        }
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? ['required'] : ['sometimes', 'required'];

        return [
            'name' => [...$required, 'string', 'min:2', 'max:120'],
            'price_cents' => [...$required, 'integer', 'min:1', 'max:'.DiningLedger::MAX_PRICE_CENTS],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}
