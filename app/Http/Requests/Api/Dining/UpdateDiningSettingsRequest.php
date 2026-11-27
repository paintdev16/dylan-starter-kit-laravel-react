<?php

namespace App\Http\Requests\Api\Dining;

use App\Services\Dining\DiningLedger;

class UpdateDiningSettingsRequest extends DiningRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        $price = ['integer', 'min:1', 'max:'.DiningLedger::MAX_PRICE_CENTS];

        return [
            'ticket_value_cents' => ['required_without_all:breakfast_price_cents,lunch_price_cents', ...$price],
            'breakfast_price_cents' => ['required_without_all:ticket_value_cents,lunch_price_cents', ...$price],
            'lunch_price_cents' => ['required_without_all:ticket_value_cents,breakfast_price_cents', ...$price],
        ];
    }

    /** @return array{ticket_value_cents?: int, breakfast_price_cents?: int, lunch_price_cents?: int} */
    public function prices(): array
    {
        return array_map(intval(...), $this->validated());
    }
}
