<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** @property CarbonImmutable $audited_at */
#[Fillable([
    'cash_session_id',
    'operator_id',
    'operator_name',
    'audited_at',
    'is_final',
    'expected_tickets',
    'counted_tickets',
    'expected_ticket_amount_cents',
    'counted_ticket_amount_cents',
    'ticket_unit_cents',
    'expected_cash_cents',
    'counted_cash_cents',
    'ticket_diff',
    'ticket_amount_diff_cents',
    'cash_diff_cents',
])]
class CashAudit extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cash_session_id' => 'integer',
            'operator_id' => 'integer',
            'audited_at' => 'immutable_datetime',
            'is_final' => 'boolean',
            'expected_tickets' => 'integer',
            'counted_tickets' => 'integer',
            'expected_ticket_amount_cents' => 'integer',
            'counted_ticket_amount_cents' => 'integer',
            'ticket_unit_cents' => 'integer',
            'expected_cash_cents' => 'integer',
            'counted_cash_cents' => 'integer',
            'ticket_diff' => 'integer',
            'ticket_amount_diff_cents' => 'integer',
            'cash_diff_cents' => 'integer',
        ];
    }

    /** @return BelongsTo<CashSession, $this> */
    public function cashSession(): BelongsTo
    {
        return $this->belongsTo(CashSession::class);
    }

    /** @return BelongsTo<User, $this> */
    public function operator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operator_id');
    }
}
