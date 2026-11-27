<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiningSetting extends Model
{
    protected $guarded = [];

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
