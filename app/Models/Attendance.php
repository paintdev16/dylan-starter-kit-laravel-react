<?php

namespace App\Models;

use App\Enums\Dining\CashMovementType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** @property CarbonImmutable $recorded_at */
#[Fillable([
    'idempotency_key',
    'request_hash',
    'pensioner_id',
    'pensioner_name',
    'operator_id',
    'operator_name',
    'cash_session_id',
    'source',
    'picked_up_by',
    'breakfasts',
    'lunches',
    'consumption_cents',
    'extra_surcharge_cents',
    'tickets_count',
    'ticket_unit_cents',
    'ticket_amount_cents',
    'balance_before_cents',
    'balance_after_cents',
    'service_date',
    'recorded_at',
])]
class Attendance extends Model
{
    public $timestamps = false;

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
            'extra_surcharge_cents' => 'integer',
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
        return $this->hasOne(CashMovement::class)->where('type', CashMovementType::TicketCredit->value);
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

    /** @return BelongsTo<CashSession, $this> */
    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }
}
