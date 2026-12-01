<?php

namespace App\Http\Controllers\Web\Dining;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dining\UpdateDiningSettingsRequest;
use App\Services\Dining\CashLedger;
use App\Services\Dining\DiningLedger;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class DiningSettingsController extends Controller
{
    public function edit(DiningLedger $ledger): Response
    {
        $settings = $ledger->settings();

        return Inertia::render('dining/settings/index', [
            'settings' => [
                'ticket_value_cents' => $settings->ticket_value_cents,
                'breakfast_price_cents' => $settings->breakfast_price_cents,
                'lunch_price_cents' => $settings->lunch_price_cents,
            ],
        ]);
    }

    public function update(UpdateDiningSettingsRequest $request, CashLedger $cash): RedirectResponse
    {
        $cash->updatePrices($request->operator(), $request->prices());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tarifas del comedor actualizadas.']);

        return back();
    }
}
