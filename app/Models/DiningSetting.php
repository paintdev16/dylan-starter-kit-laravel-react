<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'ticket_value_cents',
    'breakfast_price_cents',
    'lunch_price_cents',
    'updated_by',
])]
class DiningSetting extends Model
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'ticket_value_cents' => 'integer',
            'breakfast_price_cents' => 'integer',
            'lunch_price_cents' => 'integer',
            'updated_by' => 'integer',
        ];
    }
}
