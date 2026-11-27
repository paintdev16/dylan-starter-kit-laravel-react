<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/** @property CarbonImmutable $audited_at */
class CashAudit extends Model
{
    public $timestamps = false;

    protected $guarded = [];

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
}
