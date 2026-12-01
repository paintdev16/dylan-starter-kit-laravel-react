<?php

namespace App\Http\Controllers\Web\Dining;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dining\PeriodRequest;
use App\Services\Dining\DiningLedger;
use App\Services\Dining\DiningReports;
use Inertia\Inertia;
use Inertia\Response;

class ReportController extends Controller
{
    public function index(PeriodRequest $request, DiningReports $reports): Response
    {
        [$from, $to] = $request->period();
        $now = DiningLedger::now();

        $period = $reports->period($from, $to);

        return Inertia::render('dining/reports/index', [
            'from' => $from,
            'to' => $to,
            'businessToday' => $now->toDateString(),
            'lastSevenDaysFrom' => $now->subDays(6)->toDateString(),
            'totals' => $period['totals'],
            'daily' => $period['daily'],
        ]);
    }
}
