<?php

use App\Models\User;
use Illuminate\Support\Facades\Notification;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('unverified users can access web and API routes when verification is disabled', function () {
    config(['fortify.require_verified_email' => false]);
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertOk();
    $this->getJson('/api/auth/tokens')->assertOk();
    $this->get(route('verification.notice'))->assertNotFound();
    $this->postJson('/api/auth/email/verification-notification')->assertNotFound();
    expect($user->fresh()->email_verified_at)->toBeNull();
});

test('registration skips verification emails when verification is disabled', function () {
    config(['fortify.require_verified_email' => false]);
    Notification::fake();

    $this->post(route('register.store'), [
        'name' => 'Usuario de prueba',
        'email' => 'prueba@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertRedirect();

    Notification::assertNothingSent();
    $this->get(route('dashboard'))->assertOk();
});

test('unverified users must verify their email when verification is enabled', function () {
    config(['fortify.require_verified_email' => true]);
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get(route('dashboard'))
        ->assertRedirect(route('verification.notice'));
});
