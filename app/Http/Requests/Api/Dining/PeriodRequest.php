<?php

namespace App\Http\Requests\Api\Dining;

use App\Services\Dining\DiningLedger;
use App\Services\Dining\DiningReports;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Validation\Validator;

class PeriodRequest extends DiningRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return $this->dateRules($this->routeIs('api.reports.period'));
    }

    /** @return array<int, Closure(Validator): void> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->hasAny(['from', 'to'])) {
                    return;
                }

                [$from, $to] = $this->period();
                $start = CarbonImmutable::parse($from, DiningLedger::TIMEZONE);
                $end = CarbonImmutable::parse($to, DiningLedger::TIMEZONE);

                if ($end->gt($start->addDays(DiningReports::MAX_PERIOD_DAYS - 1))) {
                    $validator->errors()->add(
                        'to',
                        'El rango de fechas no puede superar los '.DiningReports::MAX_PERIOD_DAYS.' días.',
                    );
                }
            },
        ];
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
