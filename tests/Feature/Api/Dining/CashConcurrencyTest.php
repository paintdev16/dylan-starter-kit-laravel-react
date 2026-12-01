<?php

use App\Models\CashSession;
use App\Models\Pensioner;
use App\Models\User;
use App\Services\Dining\CashLedger;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\Process;

test('concurrent cash operations are serialized across independent database connections', function (bool $closeVsCredit) {
    $path = tempnam(storage_path('framework/testing'), 'dining-');
    $originalConnection = DB::getDefaultConnection();
    $workers = [];
    config(['database.connections.dining_concurrency' => [
        ...config('database.connections.sqlite'),
        'database' => $path,
        'url' => null,
        'busy_timeout' => 5000,
    ]]);
    DB::setDefaultConnection('dining_concurrency');
    $connection = DB::connection();

    try {
        expect(Artisan::call('migrate', ['--database' => 'dining_concurrency', '--force' => true]))->toBe(0);
        $this->seed(AccessControlSeeder::class);
        $user = User::factory()->create()->assignRole(Role::findByName('admin', 'web'));
        $otherOperator = User::factory()->create()->assignRole(Role::findByName('admin', 'web'));
        $tokens = [$user->createToken('concurrent-desktop')->plainTextToken, $otherOperator->createToken('concurrent-desktop')->plainTextToken];
        $pensioner = Pensioner::query()->create(['full_name' => 'Ficha concurrente']);

        $session = $closeVsCredit ? app(CashLedger::class)->open($user, 500) : null;

        $requests = $closeVsCredit ? [
            ['/api/cash/close', ['cash_session_id' => $session->id, 'counted_cash_cents' => 500]],
            ['/api/attendances', [
                'idempotency_key' => (string) Str::uuid(), 'pensioner_id' => $pensioner->id,
                'source' => 'manual_search', 'items' => [], 'tickets_count' => 2,
            ]],
        ] : [
            ['/api/cash/open', ['opening_cash_cents' => 1000]],
            ['/api/cash/open', ['opening_cash_cents' => 2000]],
        ];

        $code = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();
            config([
                'database.default' => 'sqlite',
                'database.connections.sqlite.database' => $argv[1],
                'database.connections.sqlite.url' => null,
                'database.connections.sqlite.busy_timeout' => 5000,
            ]);
            $request = Illuminate\Http\Request::create($argv[2], 'POST', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$argv[4],
            ], $argv[3]);
            echo "ready\n";
            flush();
            $response = $app->handle($request);
            echo json_encode([$response->getStatusCode(), json_decode($response->getContent(), true)], JSON_THROW_ON_ERROR);
            PHP;

        $connection->beginTransaction();
        $connection->table('dining_settings')->where('id', 1)->update(['id' => DB::raw('id')]);
        foreach ($requests as $index => [$uri, $payload]) {
            $worker = new Process([PHP_BINARY, '-r', $code, $path, $uri, json_encode($payload, JSON_THROW_ON_ERROR), $tokens[$index]], base_path());
            $worker->setTimeout(15);
            $workers[] = $worker;
            $worker->start();
        }
        foreach ($workers as $worker) {
            expect($worker->waitUntil(fn (string $type, string $data) => $type === Process::OUT && str_contains($data, "ready\n")))->toBeTrue();
        }
        $connection->commit();

        $results = array_map(function (Process $worker): array {
            $worker->wait();
            expect($worker->isSuccessful())->toBeTrue($worker->getErrorOutput());

            return json_decode(explode("ready\n", $worker->getOutput(), 2)[1], true, flags: JSON_THROW_ON_ERROR);
        }, $workers);

        if (! $closeVsCredit) {
            $statuses = array_column($results, 0);
            sort($statuses);
            expect($statuses)->toBe([201, 409]);
            $this->assertDatabaseCount('cash_sessions', 1, 'dining_concurrency');
            $this->assertDatabaseCount('cash_movements', 1, 'dining_concurrency');

            return;
        }

        [[$closeStatus, $closeResponse], [$creditStatus]] = $results;
        expect($closeStatus)->toBe(200)->and($creditStatus)->toBeIn([201, 409]);
        $tickets = $creditStatus === 201 ? 2 : 0;
        expect($closeResponse['data']['last_audit']['counted_tickets'])->toBe($tickets)
            ->and(CashSession::query()->sole()->expected_tickets)->toBe($tickets)
            ->and($pensioner->refresh()->balance_cents)->toBe($tickets * 700);
        $this->assertDatabaseCount('attendances', $tickets > 0 ? 1 : 0, 'dining_concurrency');
    } finally {
        if ($connection->transactionLevel() > 0) {
            $connection->rollBack();
        }
        foreach ($workers as $worker) {
            $worker->stop();
        }
        DB::purge('dining_concurrency');
        DB::setDefaultConnection($originalConnection);
        unlink($path);
    }
})->with([
    'two operators open cash' => false,
    'cash closes while an attendance credits tickets' => true,
]);

test('concurrent attendance retries with the same idempotency key create one attendance and apply effects once', function () {
    $path = tempnam(storage_path('framework/testing'), 'dining-idem-');
    $originalConnection = DB::getDefaultConnection();
    $workers = [];
    config(['database.connections.dining_idem_concurrency' => [
        ...config('database.connections.sqlite'),
        'database' => $path,
        'url' => null,
        'busy_timeout' => 5000,
    ]]);
    DB::setDefaultConnection('dining_idem_concurrency');
    $connection = DB::connection();

    try {
        expect(Artisan::call('migrate', ['--database' => 'dining_idem_concurrency', '--force' => true]))->toBe(0);
        $this->seed(AccessControlSeeder::class);
        $operator = User::factory()->create()->assignRole(Role::findByName('admin', 'web'));
        $token = $operator->createToken('concurrent-retry')->plainTextToken;
        $pensioner = Pensioner::query()->create(['full_name' => 'Pensionista Reintento']);

        $payload = [
            'idempotency_key' => (string) Str::uuid(),
            'pensioner_id' => $pensioner->id,
            'source' => 'manual_search',
            'items' => [['meal' => 'lunch', 'menu_type' => 'economic', 'portions' => 1]],
            'tickets_count' => 0,
        ];

        $code = <<<'PHP'
            require 'vendor/autoload.php';
            $app = require 'bootstrap/app.php';
            $app->make(Illuminate\Contracts\Http\Kernel::class)->bootstrap();
            config([
                'database.default' => 'sqlite',
                'database.connections.sqlite.database' => $argv[1],
                'database.connections.sqlite.url' => null,
                'database.connections.sqlite.busy_timeout' => 5000,
            ]);
            $request = Illuminate\Http\Request::create('/api/attendances', 'POST', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$argv[3],
            ], $argv[2]);
            echo "ready\n";
            flush();
            $response = $app->handle($request);
            echo json_encode([$response->getStatusCode(), json_decode($response->getContent(), true)], JSON_THROW_ON_ERROR);
            PHP;

        $connection->beginTransaction();
        $connection->table('pensioners')->where('id', $pensioner->id)->update(['id' => DB::raw('id')]);
        for ($i = 0; $i < 2; $i++) {
            $worker = new Process([PHP_BINARY, '-r', $code, $path, json_encode($payload, JSON_THROW_ON_ERROR), $token], base_path());
            $worker->setTimeout(15);
            $workers[] = $worker;
            $worker->start();
        }
        foreach ($workers as $worker) {
            expect($worker->waitUntil(fn (string $type, string $data) => $type === Process::OUT && str_contains($data, "ready\n")))->toBeTrue();
        }
        $connection->commit();

        $results = array_map(function (Process $worker): array {
            $worker->wait();
            expect($worker->isSuccessful())->toBeTrue($worker->getErrorOutput());

            return json_decode(explode("ready\n", $worker->getOutput(), 2)[1], true, flags: JSON_THROW_ON_ERROR);
        }, $workers);

        $statuses = array_column($results, 0);
        sort($statuses);
        expect($statuses)->toBe([200, 201])
            ->and($results[0][1]['data']['id'])->toBe($results[1][1]['data']['id'])
            ->and($pensioner->refresh()->balance_cents)->toBe(-700);
        $this->assertDatabaseCount('attendances', 1, 'dining_idem_concurrency');
    } finally {
        if ($connection->transactionLevel() > 0) {
            $connection->rollBack();
        }
        foreach ($workers as $worker) {
            $worker->stop();
        }
        DB::purge('dining_idem_concurrency');
        DB::setDefaultConnection($originalConnection);
        unlink($path);
    }
});
