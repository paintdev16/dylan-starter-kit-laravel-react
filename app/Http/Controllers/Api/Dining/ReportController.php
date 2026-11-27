<?php

namespace App\Http\Controllers\Api\Dining;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dining\PeriodRequest;
use App\Services\Dining\DiningAccess;
use App\Services\Dining\DiningLedger;
use App\Services\Dining\DiningReports;
use Illuminate\Http\JsonResponse;

class ReportController extends Controller
{
    public function period(PeriodRequest $request, DiningReports $reports): JsonResponse
    {
        [$from, $to] = $request->period();

        return response()->json(['data' => [
            'from' => $from,
            'to' => $to,
            ...$reports->period($from, $to),
        ]]);
    }

    public function dashboard(PeriodRequest $request, DiningReports $reports, DiningLedger $ledger): JsonResponse
    {
        [$from, $to] = $request->period();
        $user = $request->operator();
        $data = ['from' => $from, 'to' => $to];

        $canViewConsumptions = DiningAccess::allows($user, 'consumptions.view', 'reports.view');
        $canViewTickets = DiningAccess::allows($user, 'payments.view', 'reports.view', 'cash.view', 'cash.manage');
        $totals = $canViewConsumptions || $canViewTickets ? $reports->attendanceTotals($from, $to) : [];

        if ($canViewConsumptions) {
            $data['consumptions'] = [
                'breakfasts' => $totals['breakfasts'],
                'lunches' => $totals['lunches'],
                'rations' => $totals['breakfasts'] + $totals['lunches'],
                'attendances' => $totals['attendances'],
            ];
        }

        if ($canViewTickets) {
            $data['tickets'] = [
                'tickets_count' => $totals['tickets_count'],
                'ticket_amount_cents' => $totals['ticket_amount_cents'],
            ];
        }

        if (DiningAccess::allows($user, 'pensioners.view', 'pensioners.manage')) {
            $data['pensioners'] = $reports->pensionerTotals();
        }

        if (DiningAccess::allows($user, 'cash.view', 'cash.manage')) {
            $session = $ledger->openSession();
            $data['cash'] = [
                'status' => $session === null ? 'closed' : 'open',
                'expected_cash_cents' => $session?->expected_cash_cents,
            ];
        }

        return response()->json(['data' => $data]);
    }
}
