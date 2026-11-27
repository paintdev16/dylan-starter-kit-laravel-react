<?php

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

test('unverified user can request a verification notification via API', function () {
    Notification::fake();

    $user = User::factory()->unverified()->create();
    $token = $user->createToken('mobile')->plainTextToken;

    $this->withToken($token)
        ->postJson(route('api.auth.verification.send'))
        ->assertOk();

    Notification::assertSentTo($user, VerifyEmail::class);
});

test('verified user does not receive another verification notification', function () {
    Notification::fake();

    $user = User::factory()->create();
    $token = $user->createToken('mobile')->plainTextToken;

    $this->withToken($token)
        ->postJson(route('api.auth.verification.send'))
        ->assertOk();

    Notification::assertNothingSent();
});

test('email can be verified via signed API URL', function () {
    Event::fake([Verified::class]);

    $user = User::factory()->unverified()->create();
    $token = $user->createToken('mobile')->plainTextToken;

    $verificationUrl = URL::temporarySignedRoute(
        'api.auth.verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    $this->withToken($token)
        ->getJson($verificationUrl)
        ->assertOk()
        ->assertJsonPath('user.id', $user->id);

    Event::assertDispatched(Verified::class);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
});

test('email is not verified with invalid hash or wrong authenticated user', function () {
    $user = User::factory()->unverified()->create();
    $otherUser = User::factory()->unverified()->create();

    $invalidHashUrl = URL::temporarySignedRoute(
        'api.auth.verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1('wrong@example.com')],
    );

    $this->withToken($user->createToken('mobile')->plainTextToken)
        ->getJson($invalidHashUrl)
        ->assertForbidden();

    $validUrlForUser = URL::temporarySignedRoute(
        'api.auth.verification.verify',
        now()->addMinutes(60),
        ['id' => $user->id, 'hash' => sha1($user->email)],
    );

    app('auth')->forgetGuards();

    $this->withToken($otherUser->createToken('mobile')->plainTextToken)
        ->getJson($validUrlForUser)
        ->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});
