<?php

namespace App\Http\Controllers\Api\Dining;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dining\AuditCashRequest;
use App\Http\Requests\Api\Dining\CashIndexRequest;
use App\Http\Requests\Api\Dining\OpenCashRequest;
use App\Http\Requests\Api\Dining\UpdateTicketValueRequest;
use App\Http\Resources\Api\Dining\CashAuditResource;
use App\Http\Resources\Api\Dining\CashMovementResource;
use App\Http\Resources\Api\Dining\CashSessionResource;
use App\Models\CashMovement;
use App\Services\Dining\CashLedger;
use App\Services\Dining\DiningLedger;
use App\Services\Dining\Queries\CashHistoryQuery;
use Illuminate\Http\JsonResponse;

class CashController extends Controller
{
    public function __construct(private DiningLedger $ledger, private CashLedger $cash) {}

    public function index(CashIndexRequest $request, CashHistoryQuery $history): JsonResponse
    {
        $active = $this->ledger->openSession()?->load('lastAudit')->loadCount('movements');
        ['movements' => $movements, 'closedSessions' => $closed] = $history->forRequest($request);

        return response()->json(['data' => [
            'active_session' => $active === null ? null : new CashSessionResource($active),
            'ticket_value_cents' => $this->ledger->settings()->ticket_value_cents,
            'movements' => CashMovementResource::collection(
                $movements->paginate($request->pageSize())->withQueryString(),
            )->response($request)->getData(true),
            'closed_sessions' => CashSessionResource::collection(
                $closed->paginate($request->pageSize(), pageName: 'closed_page')->withQueryString(),
            )->response($request)->getData(true),
        ]]);
    }

    public function ticketValue(UpdateTicketValueRequest $request): JsonResponse
    {
        $settings = $this->cash->updatePrices($request->operator(), ['ticket_value_cents' => $request->integer('ticket_value_cents')]);

        return response()->json(['data' => ['ticket_value_cents' => $settings->ticket_value_cents]]);
    }

    public function open(OpenCashRequest $request): JsonResponse
    {
        $session = $this->cash->open($request->operator(), $request->integer('opening_cash_cents'));

        return (new CashSessionResource($session))->response()->setStatusCode(201);
    }

    public function audit(AuditCashRequest $request): JsonResponse
    {
        [, $audit] = $this->cash->audit(
            $request->operator(),
            $request->cashSessionId(),
            $request->countedTickets(),
            $request->integer('counted_cash_cents'),
        );

        return (new CashAuditResource($audit))->response()->setStatusCode(201);
    }

    public function close(AuditCashRequest $request): CashSessionResource
    {
        [$session] = $this->cash->audit(
            $request->operator(),
            $request->cashSessionId(),
            $request->countedTickets(),
            $request->integer('counted_cash_cents'),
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
