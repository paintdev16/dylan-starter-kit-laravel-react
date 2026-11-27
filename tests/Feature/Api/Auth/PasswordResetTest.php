<?php

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

test('forgot password sends reset notification and returns Spanish message', function () {
    app()->setLocale('es');
    Notification::fake();

    $user = User::factory()->create();

    $this->postJson(route('api.auth.password.email'), [
        'email' => strtoupper($user->email),
    ])
        ->assertOk()
        ->assertJsonPath('message', 'Te enviamos el enlace para restablecer tu contraseña.');

    Notification::assertSentTo($user, ResetPassword::class);
});

test('forgot password returns validation error for unknown email', function () {
    Notification::fake();

    $this->postJson(route('api.auth.password.email'), [
        'email' => 'missing@example.com',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});

test('password can be reset via API and revokes all active tokens', function () {
    Notification::fake();
    Event::fake([PasswordReset::class]);

    $user = User::factory()->create();
    $existingToken = $user->createToken('mobile');

    $this->postJson(route('api.auth.password.email'), [
        'email' => $user->email,
    ])->assertOk();

    $resetToken = null;

    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use (&$resetToken): bool {
        $resetToken = $notification->token;

        return true;
    });

    $this->postJson(route('api.auth.password.reset'), [
        'token' => $resetToken,
        'email' => $user->email,
        'password' => 'new-secure-password',
        'password_confirmation' => 'new-secure-password',
    ])->assertOk();

    Event::assertDispatched(PasswordReset::class);

    expect(Hash::check('new-secure-password', $user->fresh()->password))->toBeTrue();
    $this->assertDatabaseMissing('personal_access_tokens', [
        'id' => $existingToken->accessToken->id,
    ]);
});

test('password reset fails with an invalid token', function () {
    $user = User::factory()->create();

    $this->postJson(route('api.auth.password.reset'), [
        'token' => 'invalid-token',
        'email' => $user->email,
        'password' => 'new-secure-password',
        'password_confirmation' => 'new-secure-password',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['email']);
});
