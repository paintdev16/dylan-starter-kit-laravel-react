<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** @property CarbonImmutable $recorded_at */
class Attendance extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'pensioner_id' => 'integer',
            'operator_id' => 'integer',
            'cash_session_id' => 'integer',
            'breakfasts' => 'integer',
            'lunches' => 'integer',
            'consumption_cents' => 'integer',
            'tickets_count' => 'integer',
            'ticket_unit_cents' => 'integer',
            'ticket_amount_cents' => 'integer',
            'balance_before_cents' => 'integer',
            'balance_after_cents' => 'integer',
            'recorded_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<AttendanceItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(AttendanceItem::class)->orderBy('id');
    }

    /** @return HasOne<CashMovement, $this> */
    public function ticketMovement(): HasOne
    {
        return $this->hasOne(CashMovement::class)->where('type', 'ticket_credit');
    }
}
