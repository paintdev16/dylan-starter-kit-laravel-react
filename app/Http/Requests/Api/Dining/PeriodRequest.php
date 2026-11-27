<?php

namespace App\Http\Requests\Api\Dining;

use App\Services\Dining\DiningLedger;

class PeriodRequest extends DiningRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return $this->dateRules($this->routeIs('api.reports.period'));
    }

    /** @return array{string, string} */
    public function period(): array
    {
        $today = DiningLedger::now()->toDateString();
        $from = $this->string('from', $this->string('to', $today)->value())->value();
        $to = $this->string('to', $from)->value();

        return [$from, $to];
    }
}
