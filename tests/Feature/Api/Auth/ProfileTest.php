<?php

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

test('authenticated user can update their profile via API without losing email verification when email is unchanged', function () {
    Notification::fake();

    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken;

    $this->withToken($token)
        ->patchJson(route('api.auth.profile.update'), [
            'name' => 'Nuevo Nombre',
            'email' => $user->email,
        ])
        ->assertOk()
        ->assertJsonPath('user.name', 'Nuevo Nombre');

    expect($user->fresh()->email_verified_at)->not->toBeNull();
    Notification::assertNothingSent();
});

test('changing email via API resets email verification and sends verification notification', function () {
    Notification::fake();

    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken;

    $this->withToken($token)
        ->patchJson(route('api.auth.profile.update'), [
            'name' => $user->name,
            'email' => 'NEW-EMAIL@Example.com',
        ])
        ->assertOk()
        ->assertJsonPath('user.email', 'new-email@example.com')
        ->assertJsonPath('user.email_verified_at', null);

    expect($user->fresh()->email_verified_at)->toBeNull();
    Notification::assertSentTo($user->fresh(), VerifyEmail::class);
});

test('authenticated user can update password via API and revoke other tokens by default', function () {
    $user = User::factory()->create(['password' => 'current-secret']);
    $currentToken = $user->createToken('desktop');
    $otherToken = $user->createToken('old-phone');

    $this->withToken($currentToken->plainTextToken)
        ->putJson(route('api.auth.password.update'), [
            'current_password' => 'current-secret',
            'password' => 'new-secret-password',
            'password_confirmation' => 'new-secret-password',
        ])
        ->assertOk();

    expect(Hash::check('new-secret-password', $user->fresh()->password))->toBeTrue();
    $this->assertDatabaseHas('personal_access_tokens', ['id' => $currentToken->accessToken->id]);
    $this->assertDatabaseMissing('personal_access_tokens', ['id' => $otherToken->accessToken->id]);
});

test('password update can preserve other tokens when revoke_other_tokens is false', function () {
    $user = User::factory()->create(['password' => 'current-secret']);
    $currentToken = $user->createToken('desktop');
    $otherToken = $user->createToken('phone');

    $this->withToken($currentToken->plainTextToken)
        ->putJson(route('api.auth.password.update'), [
            'current_password' => 'current-secret',
            'password' => 'new-secret-password',
            'password_confirmation' => 'new-secret-password',
            'revoke_other_tokens' => false,
        ])
        ->assertOk();

    $this->assertDatabaseHas('personal_access_tokens', ['id' => $otherToken->accessToken->id]);
});

test('password update rejects wrong current password', function () {
    $user = User::factory()->create(['password' => 'current-secret']);
    $token = $user->createToken('desktop')->plainTextToken;

    $this->withToken($token)
        ->putJson(route('api.auth.password.update'), [
            'current_password' => 'wrong-secret',
            'password' => 'new-secret-password',
            'password_confirmation' => 'new-secret-password',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['current_password']);
});

test('authenticated user can delete their account via API and all tokens are removed', function () {
    $user = User::factory()->create(['password' => 'current-secret']);
    $currentToken = $user->createToken('desktop');
    $otherToken = $user->createToken('phone');

    $this->withToken($currentToken->plainTextToken)
        ->deleteJson(route('api.auth.profile.destroy'), [
            'password' => 'current-secret',
        ])
        ->assertOk();

    $this->assertDatabaseMissing('users', ['id' => $user->id]);
    $this->assertDatabaseMissing('personal_access_tokens', ['id' => $currentToken->accessToken->id]);
    $this->assertDatabaseMissing('personal_access_tokens', ['id' => $otherToken->accessToken->id]);
});

test('account deletion via API requires valid password', function () {
    $user = User::factory()->create(['password' => 'current-secret']);
    $token = $user->createToken('desktop')->plainTextToken;

    $this->withToken($token)
        ->deleteJson(route('api.auth.profile.destroy'), [
            'password' => 'wrong-secret',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['password']);

    $this->assertDatabaseHas('users', ['id' => $user->id]);
});
