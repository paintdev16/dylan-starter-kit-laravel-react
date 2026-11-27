<?php

namespace App\Http\Controllers\Api\Dining;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dining\CashIndexRequest;
use App\Http\Requests\Api\Dining\WriteCashRequest;
use App\Http\Resources\Api\Dining\CashAuditResource;
use App\Http\Resources\Api\Dining\CashMovementResource;
use App\Http\Resources\Api\Dining\CashSessionResource;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Services\Dining\CashLedger;
use App\Services\Dining\DiningLedger;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

class CashController extends Controller
{
    public function __construct(private DiningLedger $ledger, private CashLedger $cash) {}

    public function index(CashIndexRequest $request): JsonResponse
    {
        $active = $this->ledger->openSession()?->load('lastAudit')->loadCount('movements');
        $movements = CashMovement::query();
        $closed = CashSession::query()->where('status', 'closed')->with('lastAudit')->withCount('movements');

        foreach (['type', 'cash_session_id', 'pensioner_id'] as $filter) {
            if ($request->has($filter)) {
                $movements->where($filter, $request->input($filter));
            }
        }
        if ($request->has('cash_session_id')) {
            $closed->whereKey($request->integer('cash_session_id'));
        }

        if ($request->filled('from')) {
            $from = $request->string('from')->value();
            $movements->where('service_date', '>=', $from);
            $closed->where('closed_at', '>=', CarbonImmutable::parse($from, DiningLedger::TIMEZONE)->startOfDay()->utc());
        }
        if ($request->filled('to')) {
            $to = $request->string('to')->value();
            $movements->where('service_date', '<=', $to);
            $closed->where('closed_at', '<', CarbonImmutable::parse($to, DiningLedger::TIMEZONE)->startOfDay()->addDay()->utc());
        }

        if ($request->filled('q')) {
            $pattern = '%'.$request->string('q')->value().'%';
            $movements->where(fn (Builder $query) => $query->whereLike('code', $pattern)
                ->orWhereLike('pensioner_name', $pattern)->orWhereLike('description', $pattern));
        }

        return response()->json(['data' => [
            'active_session' => $active === null ? null : new CashSessionResource($active),
            'ticket_value_cents' => $this->ledger->settings()->ticket_value_cents,
            'movements' => CashMovementResource::collection(
                $movements->orderByDesc('service_date')->orderByDesc('id')->paginate($request->pageSize())->withQueryString(),
            )->response($request)->getData(true),
            'closed_sessions' => CashSessionResource::collection(
                $closed->orderByDesc('id')->paginate($request->pageSize(), pageName: 'closed_page')->withQueryString(),
            )->response($request)->getData(true),
        ]]);
    }

    public function ticketValue(WriteCashRequest $request): JsonResponse
    {
        $settings = $this->cash->updatePrices($request->operator(), ['ticket_value_cents' => $request->integer('ticket_value_cents')]);

        return response()->json(['data' => ['ticket_value_cents' => $settings->ticket_value_cents]]);
    }

    public function open(WriteCashRequest $request): JsonResponse
    {
        $session = $this->cash->open($request->operator(), $request->integer('opening_cash_cents'));

        return (new CashSessionResource($session))->response()->setStatusCode(201);
    }

    public function audit(WriteCashRequest $request): JsonResponse
    {
        [, $audit] = $this->cash->audit($request->operator(), $request->countedTickets(), $request->integer('counted_cash_cents'));

        return (new CashAuditResource($audit))->response()->setStatusCode(201);
    }

    public function close(WriteCashRequest $request): CashSessionResource
    {
        [$session] = $this->cash->audit(
            $request->operator(), $request->countedTickets(), $request->integer('counted_cash_cents'),
            close: true,
        );

        return new CashSessionResource($session);
    }

    public function movement(string $id): CashMovementResource
    {
        $movement = str_starts_with($id, 'MOV-')
            ? CashMovement::query()->where('code', $id)->firstOrFail()
            : CashMovement::query()->findOrFail($id);

        return new CashMovementResource($movement);
    }
}
