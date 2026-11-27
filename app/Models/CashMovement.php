<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/** @property CarbonImmutable $recorded_at */
class CashMovement extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cash_session_id' => 'integer',
            'attendance_id' => 'integer',
            'pensioner_id' => 'integer',
            'operator_id' => 'integer',
            'amount_cents' => 'integer',
            'ticket_count' => 'integer',
            'ticket_unit_cents' => 'integer',
            'consumption_cents' => 'integer',
            'resulting_balance_cents' => 'integer',
            'recorded_at' => 'immutable_datetime',
        ];
    }
}
