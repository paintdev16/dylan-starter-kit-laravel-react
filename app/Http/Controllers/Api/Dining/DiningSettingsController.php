<?php

namespace App\Http\Controllers\Api\Dining;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\Dining\UpdateDiningSettingsRequest;
use App\Http\Resources\Api\Dining\DiningSettingsResource;
use App\Services\Dining\CashLedger;
use App\Services\Dining\DiningLedger;

class DiningSettingsController extends Controller
{
    public function show(DiningLedger $ledger): DiningSettingsResource
    {
        return new DiningSettingsResource($ledger->settings());
    }

    public function update(UpdateDiningSettingsRequest $request, CashLedger $cash): DiningSettingsResource
    {
        return new DiningSettingsResource($cash->updatePrices($request->operator(), $request->prices()));
    }
}
