<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable|null $closed_at
 */
#[Fillable([
    'open_slot',
    'status',
    'opened_by',
    'opened_by_name',
    'opened_at',
    'closed_by',
    'closed_by_name',
    'closed_at',
    'opening_cash_cents',
    'cash_inflow_cents',
    'expected_cash_cents',
    'expected_tickets',
    'expected_ticket_amount_cents',
])]
class CashSession extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'opened_by' => 'integer',
            'closed_by' => 'integer',
            'opened_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'opening_cash_cents' => 'integer',
            'cash_inflow_cents' => 'integer',
            'expected_cash_cents' => 'integer',
            'expected_tickets' => 'integer',
            'expected_ticket_amount_cents' => 'integer',
        ];
    }

    /** @return HasOne<CashAudit, $this> */
    public function lastAudit(): HasOne
    {
        return $this->hasOne(CashAudit::class)->latestOfMany();
    }

    /** @return HasMany<CashMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    /** @return HasMany<CashAudit, $this> */
    public function audits(): HasMany
    {
        return $this->hasMany(CashAudit::class);
    }

    /** @return BelongsTo<User, $this> */
    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /** @return BelongsTo<User, $this> */
    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
