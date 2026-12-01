<?php

use App\Actions\AccessControl\DeleteUserAction;
use App\Actions\AccessControl\UpdateUserAction;
use App\Models\User;
use App\Services\Dining\DiningAccess;
use App\Services\Dining\DiningReports;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Symfony\Component\Process\Process;

beforeEach(function () {
    $this->seed(AccessControlSeeder::class);
});

test('non-super-admin with manage.access cannot escalate privileges by assigning admin or unpossessed roles', function () {
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $otherAdmin = User::factory()->create();
    $otherAdmin->assignRole('admin');

    $target = User::factory()->create();

    $adminRole = Role::findByName('admin', 'web');
    $cashierRole = Role::findByName('cajero', 'web');
    $clientRole = Role::findByName('client', 'web');

    $delegatedRole = Role::query()->create(['name' => 'access-helper', 'guard_name' => 'web']);
    $delegatedRole->givePermissionTo(Permission::findByName('manage.access', 'web'));

    $token = $admin->createToken('admin-api')->plainTextToken;

    $this->withToken($token)
        ->postJson(route('api.users.store'), [
            'name' => 'Escalado Admin',
            'email' => 'escalado.admin@example.com',
            'password' => 'password123',
            'roles' => [$adminRole->id],
        ])
        ->assertForbidden();

    $this->withToken($token)
        ->postJson(route('api.users.store'), [
            'name' => 'Escalado Cajero',
            'email' => 'escalado.cajero@example.com',
            'password' => 'password123',
            'roles' => [$cashierRole->id],
        ])
        ->assertForbidden();

    $this->withToken($token)
        ->putJson(route('api.users.update', $target), [
            'name' => $target->name,
            'email' => $target->email,
            'roles' => [$cashierRole->id],
        ])
        ->assertForbidden();

    $this->withToken($token)
        ->putJson(route('api.users.update', $otherAdmin), [
            'name' => 'Otro Admin Editado',
            'email' => $otherAdmin->email,
            'roles' => [$clientRole->id],
        ])
        ->assertForbidden();

    $this->withToken($token)
        ->deleteJson(route('api.users.destroy', $otherAdmin))
        ->assertForbidden();

    $this->withToken($token)
        ->putJson(route('api.users.update', $target), [
            'name' => $target->name,
            'email' => $target->email,
            'roles' => [$delegatedRole->id],
        ])
        ->assertOk()
        ->assertJsonPath('user.roles.0.name', 'access-helper');
});

test('reserved system permissions cannot be renamed or deleted while metadata updates remain allowed', function () {
    $super = User::factory()->create();
    $super->assignRole('super-admin');
    $token = $super->createToken('super-api')->plainTextToken;

    $cashManage = Permission::findByName('cash.manage', 'web');

    $this->withToken($token)
        ->putJson(route('api.permissions.update', $cashManage), [
            'name' => 'cash.hijacked',
        ])
        ->assertForbidden();

    $this->withToken($token)
        ->deleteJson(route('api.permissions.destroy', $cashManage))
        ->assertForbidden();

    $this->withToken($token)
        ->putJson(route('api.permissions.update', $cashManage), [
            'name' => 'cash.manage',
            'display_name' => 'Administrar caja',
            'description' => 'Descripción actualizada.',
        ])
        ->assertOk()
        ->assertJsonPath('permission.display_name', 'Administrar caja');

    $this->actingAs($super)
        ->delete('/access-control/permissions/'.$cashManage->id)
        ->assertForbidden();
});

test('manage.access permission alone does not grant dining module access', function () {
    $accessManager = User::factory()->create();
    $accessManager->givePermissionTo(Permission::findByName('manage.access', 'web'));

    expect(DiningAccess::allows($accessManager, 'cash.operate'))->toBeFalse();
    expect(DiningAccess::allows($accessManager, 'pensioners.view'))->toBeFalse();
    expect(DiningAccess::allows($accessManager))->toBeFalse();

    $this->actingAs($accessManager)
        ->get(route('dining.cash.index'))
        ->assertForbidden();

    $token = $accessManager->createToken('access-manager')->plainTextToken;

    $this->withToken($token)
        ->postJson('/api/cash/open', ['opening_cash_cents' => 1000])
        ->assertForbidden();

    $this->withToken($token)
        ->getJson('/api/dining/settings')
        ->assertForbidden();
});

test('dining reports enforce the maximum allowed date range across API, web, and service', function () {
    $super = User::factory()->create();
    $super->assignRole('super-admin');
    $token = $super->createToken('reports-api')->plainTextToken;

    $this->withToken($token)
        ->getJson('/api/reports/period?from=2025-01-01&to=2026-01-02')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to');

    $this->withToken($token)
        ->getJson('/api/dashboard?from=2025-01-01&to=2026-01-02')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to');

    $this->withToken($token)
        ->getJson('/api/reports/period?from=2025-01-01&to=2026-01-01')
        ->assertOk()
        ->assertJsonCount(DiningReports::MAX_PERIOD_DAYS, 'data.daily');

    $this->actingAs($super)
        ->from(route('dining.reports.index'))
        ->get(route('dining.reports.index', ['from' => '2020-01-01', 'to' => '2026-01-01']))
        ->assertRedirect(route('dining.reports.index'))
        ->assertSessionHasErrors('to');

    $this->actingAs($super)
        ->get(route('dining.reports.index', ['from' => '2020-01-01']))
        ->assertOk();

    expect(fn () => app(DiningReports::class)->period('2020-01-01', '2026-01-01'))
        ->toThrow(InvalidArgumentException::class);
});

test('web password reset, web password update, and web profile deletion revoke Sanctum tokens and database sessions', function () {
    Notification::fake();
    config(['session.driver' => 'database']);

    $user = User::factory()->create(['remember_token' => 'initial-remember-token']);
    $apiToken = $user->createToken('desktop');

    DB::table('sessions')->insert([
        'id' => 'stale-session-reset',
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'test-agent',
        'payload' => 'a:0:{}',
        'last_activity' => time(),
    ]);

    $this->post(route('password.email'), ['email' => $user->email]);

    $resetToken = null;
    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$resetToken): bool {
        $resetToken = $notification->token;

        return true;
    });

    $this->post(route('password.update'), [
        'token' => $resetToken,
        'email' => $user->email,
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertRedirect(route('login'));

    $this->assertDatabaseMissing('personal_access_tokens', ['id' => $apiToken->accessToken->id]);
    $this->assertDatabaseMissing('sessions', ['id' => 'stale-session-reset']);
    expect($user->fresh()->remember_token)->not->toBe('initial-remember-token');

    $user->forceFill(['password' => 'current-pass-123'])->save();
    $secondToken = $user->createToken('tablet');
    DB::table('sessions')->insert([
        'id' => 'other-browser-session',
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'other-browser',
        'payload' => 'a:0:{}',
        'last_activity' => time(),
    ]);

    $this->actingAs($user)
        ->from(route('profile.edit'))
        ->put(route('user-password.update'), [
            'current_password' => 'current-pass-123',
            'password' => 'updated-pass-456',
            'password_confirmation' => 'updated-pass-456',
        ])
        ->assertRedirect(route('profile.edit'));

    $this->assertDatabaseMissing('personal_access_tokens', ['id' => $secondToken->accessToken->id]);
    $this->assertDatabaseMissing('sessions', ['id' => 'other-browser-session']);

    $thirdToken = $user->createToken('mobile');
    DB::table('sessions')->insert([
        'id' => 'session-before-delete',
        'user_id' => $user->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'mobile-browser',
        'payload' => 'a:0:{}',
        'last_activity' => time(),
    ]);

    $this->actingAs($user)
        ->delete(route('profile.destroy'), ['password' => 'updated-pass-456'])
        ->assertRedirect(route('home'));

    $this->assertDatabaseMissing('users', ['id' => $user->id]);
    $this->assertDatabaseMissing('personal_access_tokens', ['id' => $thirdToken->accessToken->id]);
    $this->assertDatabaseMissing('sessions', ['id' => 'session-before-delete']);
});

test('assigning the client role revokes tokens and sessions and middleware blocks disabled sign-in accounts', function () {
    config(['session.driver' => 'database']);

    $super = User::factory()->create();
    $super->assignRole('super-admin');

    $operator = User::factory()->create(['remember_token' => 'operator-remember']);
    $operator->assignRole('cajero');
    $operatorToken = $operator->createToken('pos-tablet');

    DB::table('sessions')->insert([
        'id' => 'operator-web-session',
        'user_id' => $operator->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'desktop',
        'payload' => 'a:0:{}',
        'last_activity' => time(),
    ]);

    $clientRole = Role::findByName('client', 'web');

    $this->actingAs($super);
    app(UpdateUserAction::class)->handle($operator, [
        'name' => $operator->name,
        'email' => $operator->email,
        'roles' => [$clientRole->id],
    ]);

    $this->assertDatabaseMissing('personal_access_tokens', ['id' => $operatorToken->accessToken->id]);
    $this->assertDatabaseMissing('sessions', ['id' => 'operator-web-session']);
    expect($operator->fresh()->remember_token)->not->toBe('operator-remember');

    $manualToken = $operator->createToken('lingering-token')->plainTextToken;
    app('auth')->forgetGuards();

    $this->withToken($manualToken)
        ->getJson(route('api.auth.me'))
        ->assertForbidden();

    $this->withToken($manualToken)
        ->getJson('/api/dashboard')
        ->assertForbidden();

    $this->withoutToken();
    app('auth')->forgetGuards();

    $this->actingAs($operator, 'web')
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));
    $this->assertGuest('web');
});

test('unverified users are blocked from business and admin API routes while auth essentials remain accessible', function () {
    $unverifiedAdmin = User::factory()->unverified()->create();
    $unverifiedAdmin->assignRole('super-admin');
    $token = $unverifiedAdmin->createToken('unverified-device')->plainTextToken;

    $this->withToken($token)->getJson(route('api.auth.me'))->assertOk();
    $this->withToken($token)->getJson(route('api.user'))->assertOk();

    $this->withToken($token)->getJson(route('api.users.index'))->assertForbidden();
    $this->withToken($token)->getJson(route('api.roles.index'))->assertForbidden();
    $this->withToken($token)->getJson(route('api.permissions.index'))->assertForbidden();
    $this->withToken($token)->getJson('/api/pensioners')->assertForbidden();
    $this->withToken($token)->getJson('/api/dashboard')->assertForbidden();
    $this->withToken($token)->getJson(route('api.auth.tokens.index'))->assertForbidden();
    $this->withToken($token)->putJson(route('api.auth.password.update'), [
        'current_password' => 'password',
        'password' => 'new-password-123',
        'password_confirmation' => 'new-password-123',
    ])->assertForbidden();
    $this->withToken($token)->deleteJson(route('api.auth.profile.destroy'), [
        'password' => 'password',
    ])->assertForbidden();
});

test('API logout ends a stateful web session when no bearer token is present', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'web')
        ->postJson(route('api.auth.logout'))
        ->assertOk();

    $this->assertGuest('web');
});

test('super-admin guard revalidates inside transaction across delete, role update, web profile and api profile flows', function () {
    $superA = User::factory()->create(['password' => 'secret-pass-123']);
    $superA->assignRole('super-admin');

    $superB = User::factory()->create(['password' => 'secret-pass-123']);
    $superB->assignRole('super-admin');

    $clientRole = Role::findByName('client', 'web');

    // 1. Cuando se elimina superB, superA pasa a ser el último y UpdateUserAction con authorized=true (simulando race tras Gate) debe bloquearse
    $this->actingAs($superA);
    app(DeleteUserAction::class)->handle($superB);

    expect(fn () => app(UpdateUserAction::class)->handle($superA, [
        'name' => $superA->name,
        'email' => $superA->email,
        'roles' => [$clientRole->id],
    ], authorized: true))->toThrow(AuthorizationException::class);

    expect($superA->fresh()->hasRole('super-admin'))->toBeTrue();

    // 2. Web profile destroy no desloguea ni elimina al último super-admin
    $this->actingAs($superA)
        ->from(route('profile.edit'))
        ->delete(route('profile.destroy'), ['password' => 'secret-pass-123'])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHasErrors('password');

    $this->assertAuthenticatedAs($superA);
    $this->assertDatabaseHas('users', ['id' => $superA->id]);

    // 3. API profile destroy devuelve 403 y conserva al último super-admin
    $token = $superA->createToken('super-token')->plainTextToken;
    $this->withToken($token)
        ->deleteJson(route('api.auth.profile.destroy'), ['password' => 'secret-pass-123'])
        ->assertForbidden();

    $this->assertDatabaseHas('users', ['id' => $superA->id]);
});

test('concurrent super-admin removals on distinct accounts preserve at least one super-admin', function () {
    $path = tempnam(storage_path('framework/testing'), 'superadmin-lock-');
    $originalConnection = DB::getDefaultConnection();
    $workers = [];
    config(['database.connections.superadmin_concurrency' => [
        ...config('database.connections.sqlite'),
        'database' => $path,
        'url' => null,
        'busy_timeout' => 5000,
    ]]);
    DB::setDefaultConnection('superadmin_concurrency');
    $connection = DB::connection();

    try {
        expect(Artisan::call('migrate', ['--database' => 'superadmin_concurrency', '--force' => true]))->toBe(0);
        $this->seed(AccessControlSeeder::class);

        $superA = User::factory()->create(['password' => 'secret-pass-123']);
        $superA->assignRole('super-admin');
        $superB = User::factory()->create(['password' => 'secret-pass-123']);
        $superB->assignRole('super-admin');

        $tokenA = $superA->createToken('concurrent-a')->plainTextToken;
        $tokenB = $superB->createToken('concurrent-b')->plainTextToken;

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
            $request = Illuminate\Http\Request::create('/api/auth/profile', 'DELETE', [], [], [], [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_ACCEPT' => 'application/json',
                'HTTP_AUTHORIZATION' => 'Bearer '.$argv[2],
            ], json_encode(['password' => 'secret-pass-123'], JSON_THROW_ON_ERROR));
            echo "ready\n";
            flush();
            $response = $app->handle($request);
            echo json_encode([$response->getStatusCode(), json_decode($response->getContent(), true)], JSON_THROW_ON_ERROR);
            PHP;

        $connection->beginTransaction();
        $connection->table('roles')->where('name', 'super-admin')->update(['id' => DB::raw('id')]);
        foreach ([$tokenA, $tokenB] as $token) {
            $worker = new Process([PHP_BINARY, '-r', $code, $path, $token], base_path());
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
        expect($statuses)->toBe([200, 403])
            ->and(User::role('super-admin', 'web')->count())->toBe(1);
    } finally {
        if ($connection->transactionLevel() > 0) {
            $connection->rollBack();
        }
        foreach ($workers as $worker) {
            $worker->stop();
        }
        DB::purge('superadmin_concurrency');
        DB::setDefaultConnection($originalConnection);
        unlink($path);
    }
});
