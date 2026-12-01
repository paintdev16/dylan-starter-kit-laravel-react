<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

test('users can register via API and receive a working Sanctum bearer token', function () {
    Notification::fake();

    $response = $this->postJson(route('api.auth.register'), [
        'name' => 'Dylan Mendoza',
        'email' => '  DYLAN@Example.com ',
        'password' => 'password123',
        'password_confirmation' => 'password123',
        'device_name' => 'postman',
    ]);

    $response->assertCreated()
        ->assertJsonStructure([
            'message',
            'user' => ['id', 'name', 'email', 'email_verified_at', 'roles', 'permissions', 'created_at', 'updated_at'],
            'token',
            'token_type',
        ])
        ->assertJsonPath('user.email', 'dylan@example.com')
        ->assertJsonPath('token_type', 'Bearer');

    $user = User::query()->where('email', 'dylan@example.com')->firstOrFail();

    Notification::assertSentTo($user, VerifyEmail::class);
    $this->assertDatabaseHas('personal_access_tokens', [
        'tokenable_id' => $user->id,
        'tokenable_type' => User::class,
        'name' => 'postman',
    ]);

    $token = $response->json('token');

    expect($token)->toContain('|'.config('sanctum.token_prefix'));
    expect(config('sanctum.expiration'))->toBeInt()->toBeGreaterThan(0);

    $this->withToken($token)
        ->getJson(route('api.auth.me'))
        ->assertOk()
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('user.email', 'dylan@example.com');

    $this->withToken($token)
        ->getJson(route('api.user'))
        ->assertOk()
        ->assertJsonPath('user.id', $user->id);
});

test('registration rejects duplicate email and unconfirmed password', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->postJson(route('api.auth.register'), [
        'name' => 'Usuario',
        'email' => 'taken@example.com',
        'password' => 'password123',
        'password_confirmation' => 'different123',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email', 'password']);
});

test('users can login via API and receive roles and permissions', function () {
    $permission = Permission::query()->create(['name' => 'manage.access', 'guard_name' => 'web']);
    $role = Role::query()->create(['name' => 'admin', 'guard_name' => 'web']);
    $role->givePermissionTo($permission);

    $user = User::factory()->create([
        'email' => 'admin@example.com',
        'password' => 'secret123',
    ]);
    $user->assignRole($role);

    $response = $this->postJson(route('api.auth.login'), [
        'email' => 'ADMIN@example.com',
        'password' => 'secret123',
        'device_name' => 'mobile-app',
    ]);

    $response->assertOk()
        ->assertJsonPath('token_type', 'Bearer')
        ->assertJsonPath('user.email', 'admin@example.com')
        ->assertJsonPath('user.roles', ['admin'])
        ->assertJsonPath('user.permissions', ['manage.access']);

    $this->assertDatabaseHas('personal_access_tokens', [
        'tokenable_id' => $user->id,
        'name' => 'mobile-app',
    ]);
});

test('login fails with invalid credentials and returns Spanish message', function () {
    app()->setLocale('es');
    $user = User::factory()->create(['password' => 'secret123']);

    $this->postJson(route('api.auth.login'), [
        'email' => $user->email,
        'password' => 'incorrecta',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors([
            'email' => 'Las credenciales proporcionadas no coinciden con nuestros registros.',
        ]);
});

test('users with the client role cannot receive an API token by signing in', function () {
    app()->setLocale('es');
    $user = User::factory()->create();
    $user->assignRole(Role::findOrCreate('client', 'web'));

    $this->postJson(route('api.auth.login'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors(['email' => __('auth.failed')]);

    $this->postJson(route('api.auth.login'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertUnprocessable()
        ->assertJsonValidationErrors([
            'email' => 'El inicio de sesión, por ahora esta deshabilitado para cuentas de clientes.',
        ]);

    expect($user->tokens()->exists())->toBeFalse();
});

test('login is rate limited after five failed attempts and clears after success', function () {
    $user = User::factory()->create(['password' => 'secret123']);

    for ($i = 0; $i < 5; $i++) {
        $this->postJson(route('api.auth.login'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertUnprocessable();
    }

    $this->postJson(route('api.auth.login'), [
        'email' => $user->email,
        'password' => 'secret123',
    ])
        ->assertTooManyRequests()
        ->assertHeader('Retry-After');
});

test('unauthenticated requests to protected API endpoints return 401 JSON', function () {
    $this->get(route('api.auth.me'))->assertUnauthorized();
    $this->get(route('api.user'))->assertUnauthorized();
    $this->post(route('api.auth.logout'))->assertUnauthorized();
});

test('logout revokes only the current token', function () {
    $user = User::factory()->create();
    $firstToken = $user->createToken('iphone');
    $secondToken = $user->createToken('laptop');

    $this->withToken($firstToken->plainTextToken)
        ->postJson(route('api.auth.logout'))
        ->assertOk();

    $this->assertDatabaseMissing('personal_access_tokens', [
        'id' => $firstToken->accessToken->id,
    ]);
    $this->assertDatabaseHas('personal_access_tokens', [
        'id' => $secondToken->accessToken->id,
    ]);

    app('auth')->forgetGuards();

    $this->withToken($firstToken->plainTextToken)
        ->getJson(route('api.auth.me'))
        ->assertUnauthorized();

    $this->withToken($secondToken->plainTextToken)
        ->getJson(route('api.auth.me'))
        ->assertOk();
});

test('logout all revokes every token for the authenticated user', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $tokenA = $user->createToken('iphone');
    $user->createToken('laptop');
    $otherToken = $otherUser->createToken('other-device');

    $this->withToken($tokenA->plainTextToken)
        ->postJson(route('api.auth.logout-all'))
        ->assertOk();

    expect($user->tokens()->count())->toBe(0);
    $this->assertDatabaseHas('personal_access_tokens', [
        'id' => $otherToken->accessToken->id,
    ]);
});
