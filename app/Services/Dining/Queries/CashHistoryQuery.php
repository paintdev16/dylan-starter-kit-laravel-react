<?php

namespace App\Services\Dining\Queries;

use App\Enums\Dining\CashSessionStatus;
use App\Http\Requests\Api\Dining\CashIndexRequest;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Services\Dining\DiningLedger;
use App\Support\SqlLike;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class CashHistoryQuery
{
    /**
     * @return array{movements: Builder<CashMovement>, closedSessions: Builder<CashSession>}
     */
    public function forRequest(CashIndexRequest $request): array
    {
        $movements = CashMovement::query();
        $closedSessions = CashSession::query()
            ->where('status', CashSessionStatus::Closed->value)
            ->with('lastAudit')
            ->withCount('movements');

        foreach (['type', 'cash_session_id', 'pensioner_id'] as $filter) {
            if ($request->filled($filter)) {
                $movements->where($filter, $request->input($filter));
            }
        }

        if ($request->filled('cash_session_id')) {
            $closedSessions->whereKey($request->integer('cash_session_id'));
        }

        if ($request->filled('from')) {
            $from = $request->string('from')->value();
            $movements->where('service_date', '>=', $from);
            $closedSessions->where('closed_at', '>=', CarbonImmutable::parse($from, DiningLedger::TIMEZONE)->startOfDay()->utc());
        }

        if ($request->filled('to')) {
            $to = $request->string('to')->value();
            $movements->where('service_date', '<=', $to);
            $closedSessions->where('closed_at', '<', CarbonImmutable::parse($to, DiningLedger::TIMEZONE)->startOfDay()->addDay()->utc());
        }

        if ($request->filled('q')) {
            SqlLike::whereAnyContains($movements, ['code', 'pensioner_name', 'description'], $request->string('q')->value());
        }

        return [
            'movements' => $movements->orderByDesc('service_date')->orderByDesc('id'),
            'closedSessions' => $closedSessions->orderByDesc('id'),
        ];
    }
}
