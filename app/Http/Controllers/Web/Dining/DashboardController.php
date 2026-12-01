<?php

namespace App\Http\Controllers\Web\Dining;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dining\PeriodRequest;
use App\Services\Dining\DiningAccess;
use App\Services\Dining\DiningLedger;
use App\Services\Dining\DiningReports;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function index(PeriodRequest $request, DiningReports $reports, DiningLedger $ledger): Response
    {
        [$from, $to] = $request->period();
        $user = $request->operator();

        $canViewConsumptions = DiningAccess::allows($user, 'consumptions.view', 'reports.view');
        $canViewTickets = DiningAccess::allows($user, 'payments.view', 'reports.view', 'cash.view', 'cash.manage');
        $totals = $canViewConsumptions || $canViewTickets ? $reports->attendanceTotals($from, $to) : [];

        $consumptions = $canViewConsumptions ? [
            'breakfasts' => $totals['breakfasts'],
            'lunches' => $totals['lunches'],
            'rations' => $totals['breakfasts'] + $totals['lunches'],
            'attendances' => $totals['attendances'],
        ] : null;

        $tickets = $canViewTickets ? [
            'tickets_count' => $totals['tickets_count'],
            'ticket_amount_cents' => $totals['ticket_amount_cents'],
        ] : null;

        $pensioners = DiningAccess::allows($user, 'pensioners.view', 'pensioners.manage')
            ? $reports->pensionerTotals()
            : null;

        $cash = null;
        if (DiningAccess::allows($user, 'cash.view', 'cash.manage')) {
            $session = $ledger->openSession();
            $cash = [
                'status' => $session === null ? 'closed' : 'open',
                'expected_cash_cents' => $session?->expected_cash_cents,
                'expected_tickets' => $session?->expected_tickets,
                'opened_by_name' => $session?->opened_by_name,
            ];
        }

        return Inertia::render('dashboard', [
            'from' => $from,
            'to' => $to,
            'consumptions' => $consumptions,
            'tickets' => $tickets,
            'pensioners' => $pensioners,
            'cash' => $cash,
        ]);
    }
}
