<?php

use App\Models\Attendance;
use App\Models\Pensioner;
use App\Services\Dining\PensionerDirectory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

test('pensioner history aggregates scoped entries by month in the database', function () {
    $pensioner = Pensioner::query()->create(['full_name' => 'Ficha histórica']);
    $other = Pensioner::query()->create(['full_name' => 'Otra ficha']);

    foreach ([
        [$pensioner, '2025-01-31', 350],
        [$pensioner, '2025-02-01', 700],
        [$pensioner, '2025-02-28', 350],
        [$pensioner, '2025-02-28', 250],
        [$pensioner, '2025-03-01', 0],
        [$other, '2025-02-28', 900],
    ] as [$record, $day, $cents]) {
        Attendance::query()->create([
            'idempotency_key' => (string) Str::uuid(),
            'request_hash' => str_repeat('a', 64),
            'pensioner_id' => $record->id,
            'pensioner_name' => $record->full_name,
            'operator_name' => 'Operador',
            'source' => 'manual_search',
            'breakfasts' => 1,
            'lunches' => 0,
            'consumption_cents' => $cents,
            'tickets_count' => 0,
            'ticket_unit_cents' => 0,
            'ticket_amount_cents' => 0,
            'balance_before_cents' => 0,
            'balance_after_cents' => 0,
            'service_date' => $day,
            'recorded_at' => now(),
        ]);
    }

    $directory = app(PensionerDirectory::class);
    $connection = DB::connection();
    $connection->enableQueryLog();

    try {
        $rows = $directory->monthly($directory->consumptions($pensioner), [
            'consumption_cents' => 'consumption_cents',
        ]);
        $queries = $connection->getQueryLog();
    } finally {
        $connection->disableQueryLog();
        $connection->flushQueryLog();
    }

    expect($rows)->toBe([
        ['month' => '2025-02', 'entries' => 3, 'consumption_cents' => 1300],
        ['month' => '2025-01', 'entries' => 1, 'consumption_cents' => 350],
    ]);

    expect($queries)->toHaveCount(1);
    expect($queries[0]['query'])->not->toContain('group by "service_date"');
});
