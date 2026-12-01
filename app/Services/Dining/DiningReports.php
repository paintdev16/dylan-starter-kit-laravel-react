<?php

namespace App\Services\Dining;

use App\Models\Attendance;
use App\Models\AttendanceItem;
use App\Models\Pensioner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class DiningReports
{
    public const MAX_PERIOD_DAYS = 366;

    private const ATTENDANCE_TOTALS = [
        'breakfasts' => 'SUM(breakfasts)',
        'lunches' => 'SUM(lunches)',
        'attendances' => 'COUNT(*)',
        'third_party_pickups' => 'SUM(CASE WHEN picked_up_by IS NOT NULL THEN 1 ELSE 0 END)',
        'tickets_count' => 'SUM(tickets_count)',
        'ticket_amount_cents' => 'SUM(ticket_amount_cents)',
        'consumption_cents' => 'SUM(consumption_cents)',
    ];

    private const LUNCH_TOTALS = [
        'economic_lunches' => "SUM(CASE WHEN menu_type = 'economic' THEN portions ELSE 0 END)",
        'special_lunches' => "SUM(CASE WHEN menu_type = 'special' THEN portions ELSE 0 END)",
    ];

    /** @return array{totals: array<string, int>, daily: list<array<string, int|string>>} */
    public function period(string $from, string $to): array
    {
        $start = CarbonImmutable::parse($from, DiningLedger::TIMEZONE);
        $end = CarbonImmutable::parse($to, DiningLedger::TIMEZONE);

        if ($end->lt($start) || $end->gt($start->addDays(self::MAX_PERIOD_DAYS - 1))) {
            throw new InvalidArgumentException(
                'El rango de fechas debe estar comprendido entre 1 y '.self::MAX_PERIOD_DAYS.' días.',
            );
        }

        $attendanceDays = $this->aggregate(
            $this->attendances($from, $to)->select('service_date')->groupBy('service_date'),
            self::ATTENDANCE_TOTALS,
        );

        $lunchDays = $this->aggregate(
            AttendanceItem::query()->toBase()->join('attendances', 'attendance_items.attendance_id', '=', 'attendances.id')
                ->where('meal', 'lunch')->whereBetween('service_date', [$from, $to])
                ->select('service_date')->groupBy('service_date'),
            self::LUNCH_TOTALS,
        );

        $records = DB::query()->fromSub($attendanceDays, 'attendance_days')
            ->leftJoinSub($lunchDays, 'lunch_days', 'attendance_days.service_date', '=', 'lunch_days.service_date')
            ->select('attendance_days.*', 'lunch_days.economic_lunches', 'lunch_days.special_lunches')
            ->get()->keyBy('service_date');

        $days = [];
        $metrics = self::ATTENDANCE_TOTALS + self::LUNCH_TOTALS;
        $totals = array_fill_keys(array_keys($metrics), 0);
        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            $day = $date->toDateString();
            $values = $this->metrics($records->get($day), $metrics);
            $days[] = ['date' => $day, ...$values];
            foreach ($values as $metric => $value) {
                $totals[$metric] += $value;
            }
        }

        return ['totals' => $totals, 'daily' => $days];
    }

    /** @return array<string, int> */
    public function attendanceTotals(string $from, string $to): array
    {
        return $this->metrics($this->aggregate($this->attendances($from, $to), self::ATTENDANCE_TOTALS)->first(), self::ATTENDANCE_TOTALS);
    }

    /** @return array<string, int> */
    public function pensionerTotals(): array
    {
        $metrics = [
            'registered' => 'COUNT(*)',
            'active' => 'SUM(CASE WHEN active IS TRUE THEN 1 ELSE 0 END)',
            'fingerprint_enrolled' => 'SUM(CASE WHEN fingerprint_enrolled IS TRUE THEN 1 ELSE 0 END)',
            'credit_balance_cents' => 'SUM(CASE WHEN balance_cents > 0 THEN balance_cents ELSE 0 END)',
            'pending_debt_cents' => 'SUM(CASE WHEN balance_cents < 0 THEN -balance_cents ELSE 0 END)',
        ];

        return $this->metrics($this->aggregate(Pensioner::query()->toBase(), $metrics)->first(), $metrics);
    }

    private function attendances(string $from, string $to): Builder
    {
        return Attendance::query()->toBase()->whereBetween('service_date', [$from, $to]);
    }

    /** @param array<literal-string, literal-string> $metrics */
    private function aggregate(Builder $query, array $metrics): Builder
    {
        foreach ($metrics as $key => $expression) {
            $query->selectRaw('COALESCE('.$expression.', 0) AS '.$key);
        }

        return $query;
    }

    /**
     * @param  array<string, string>  $columns
     * @return array<string, int>
     */
    private function metrics(?object $row, array $columns): array
    {
        $result = [];
        foreach ($columns as $key => $_) {
            $result[$key] = (int) ($row->{$key} ?? 0);
        }

        return $result;
    }
}
