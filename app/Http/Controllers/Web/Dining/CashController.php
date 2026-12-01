<?php

namespace App\Http\Controllers\Web\Dining;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dining\AuditCashRequest;
use App\Http\Requests\Api\Dining\CashIndexRequest;
use App\Http\Requests\Api\Dining\OpenCashRequest;
use App\Http\Requests\Api\Dining\UpdateTicketValueRequest;
use App\Http\Resources\Api\Dining\CashMovementResource;
use App\Http\Resources\Api\Dining\CashSessionResource;
use App\Services\Dining\CashLedger;
use App\Services\Dining\DiningLedger;
use App\Services\Dining\Queries\CashHistoryQuery;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CashController extends Controller
{
    public function __construct(private DiningLedger $ledger, private CashLedger $cash) {}

    public function index(CashIndexRequest $request, CashHistoryQuery $history): Response
    {
        $active = $this->ledger->openSession()?->load('lastAudit')->loadCount('movements');
        ['movements' => $movements, 'closedSessions' => $closed] = $history->forRequest($request);

        return Inertia::render('dining/cash/index', [
            'activeSession' => $active === null ? null : (new CashSessionResource($active))->resolve($request),
            'ticketValueCents' => $this->ledger->settings()->ticket_value_cents,
            'movements' => CashMovementResource::collection(
                $movements->paginate($request->integer('per_page', 15))->withQueryString(),
            )->response($request)->getData(true),
            'closedSessions' => CashSessionResource::collection(
                $closed->paginate(10, pageName: 'closed_page')->withQueryString(),
            )->response($request)->getData(true),
            'filters' => [
                'q' => $request->string('q')->value(),
                'type' => $request->string('type')->value(),
                'cash_session_id' => $request->string('cash_session_id')->value(),
                'from' => $request->string('from')->value(),
                'to' => $request->string('to')->value(),
            ],
        ]);
    }

    public function open(OpenCashRequest $request): RedirectResponse
    {
        $this->cash->open($request->operator(), $request->integer('opening_cash_cents'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Turno de Caja abierto correctamente.']);

        return back();
    }

    public function audit(AuditCashRequest $request): RedirectResponse
    {
        $this->cash->audit(
            $request->operator(),
            $request->cashSessionId(),
            $request->countedTickets(),
            $request->integer('counted_cash_cents'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Balance de Caja registrado.']);

        return back();
    }

    public function close(AuditCashRequest $request): RedirectResponse
    {
        $this->cash->audit(
            $request->operator(),
            $request->cashSessionId(),
            $request->countedTickets(),
            $request->integer('counted_cash_cents'),
            close: true,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Turno de Caja cerrado correctamente.']);

        return back();
    }

    public function ticketValue(UpdateTicketValueRequest $request): RedirectResponse
    {
        $this->cash->updatePrices($request->operator(), [
            'ticket_value_cents' => $request->integer('ticket_value_cents'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Valor del ticket actualizado.']);

        return back();
    }
}
