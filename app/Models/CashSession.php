<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property CarbonImmutable $opened_at
 * @property CarbonImmutable|null $closed_at
 */
class CashSession extends Model
{
    public $timestamps = false;

    protected $guarded = [];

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
}
