<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonImmutable $recorded_at */
#[Fillable([
    'code',
    'cash_session_id',
    'attendance_id',
    'pensioner_id',
    'pensioner_name',
    'operator_id',
    'operator_name',
    'type',
    'description',
    'amount_cents',
    'ticket_count',
    'ticket_unit_cents',
    'consumption_cents',
    'resulting_balance_cents',
    'service_date',
    'recorded_at',
])]
class CashMovement extends Model
{
    public $timestamps = false;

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

    /** @return BelongsTo<CashSession, $this> */
    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    /** @return BelongsTo<Attendance, $this> */
    public function attendance(): BelongsTo
    {
        return $this->belongsTo(Attendance::class);
    }

    /** @return BelongsTo<Pensioner, $this> */
    public function pensioner(): BelongsTo
    {
        return $this->belongsTo(Pensioner::class);
    }

    /** @return BelongsTo<User, $this> */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }
}
