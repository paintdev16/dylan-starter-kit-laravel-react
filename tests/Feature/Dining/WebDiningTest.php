<?php

use App\Models\CashSession;
use App\Models\DiningSetting;
use App\Models\Pensioner;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->seed(AccessControlSeeder::class);
});

test('attendance history pensioner lookup is paginated, includes inactive profiles and requires history access', function () {
    $viewer = User::factory()->create();
    $viewer->givePermissionTo('consumptions.view');
    $operator = User::factory()->create();
    $operator->givePermissionTo('attendance.register');

    foreach (range(1, 20) as $number) {
        Pensioner::query()->create(['full_name' => sprintf('Ficha %02d', $number)]);
    }
    $inactive = Pensioner::query()->create([
        'full_name' => 'Ficha 21',
        'active' => false,
        'dni' => '12345678',
    ]);

    $url = '/dining/attendances/history-pensioners';
    $this->actingAs($operator)->getJson($url)->assertForbidden();
    $this->actingAs($viewer)->getJson($url.'?q=Ficha')
        ->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('has_more', true);
    $this->getJson($url.'?q=Ficha&page=2')
        ->assertOk()
        ->assertJsonPath('data.0.id', $inactive->id)
        ->assertJsonPath('data.0.active', false)
        ->assertJsonMissingPath('data.0.dni')
        ->assertJsonPath('has_more', false);
    $this->getJson($url.'?q=12345678')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson($url.'?q='.Pensioner::codeFor($inactive->id))
        ->assertOk()->assertJsonPath('data.0.id', $inactive->id);
});

test('dining web routes enforce permissions for unprivileged, client, and cashier roles', function () {
    $unprivileged = User::factory()->create();

    $this->actingAs($unprivileged)->get(route('dining.pensioners.index'))->assertForbidden();
    $this->actingAs($unprivileged)->get(route('dining.attendances.index'))->assertForbidden();
    $this->actingAs($unprivileged)->get(route('dining.attendances.lookup'))->assertForbidden();
    $this->actingAs($unprivileged)->get(route('dining.cash.index'))->assertForbidden();
    $this->actingAs($unprivileged)->get(route('dining.reports.index'))->assertForbidden();
    $this->actingAs($unprivileged)->get(route('dining.settings.edit'))->assertForbidden();

    $client = User::factory()->create();
    $client->assignRole('client');

    $this->actingAs($client)
        ->get(route('dining.pensioners.index'))
        ->assertRedirect(route('login'));
    $this->assertGuest();

    $cashier = User::factory()->create();
    $cashier->assignRole('cajero');

    $this->actingAs($cashier)->get(route('dining.attendances.index'))->assertOk();
    $this->actingAs($cashier)->get(route('dining.cash.index'))->assertOk();
    $this->actingAs($cashier)->get(route('dining.reports.index'))->assertForbidden();
    $this->actingAs($cashier)->get(route('dining.settings.edit'))->assertForbidden();
});

test('super-admin can operate full dining workflow from web pages', function () {
    $super = User::factory()->create();
    $super->assignRole('super-admin');

    $this->actingAs($super)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->has('consumptions')
            ->has('tickets')
            ->has('pensioners')
            ->where('cash.status', 'closed'));

    $this->actingAs($super)
        ->patch(route('dining.settings.update'), [
            'ticket_value_cents' => 1200,
            'breakfast_price_cents' => 500,
            'lunch_price_cents' => 1000,
        ])
        ->assertRedirect();

    $settings = DiningSetting::query()->findOrFail(1);
    expect($settings->ticket_value_cents)->toBe(1200);
    expect($settings->breakfast_price_cents)->toBe(500);
    expect($settings->lunch_price_cents)->toBe(1000);

    $this->actingAs($super)
        ->post(route('dining.pensioners.store'), [
            'full_name' => 'Rosa Quispe',
            'dni' => '12345678',
            'phone' => '987654321',
        ])
        ->assertRedirect();

    $pensioner = Pensioner::query()->where('dni', '12345678')->firstOrFail();
    $inactivePensioner = Pensioner::query()->create(['full_name' => 'Pedro Inactivo', 'active' => false]);

    $this->actingAs($super)
        ->getJson(route('dining.attendances.lookup', ['q' => 'Rosa']))
        ->assertOk()
        ->assertJsonCount(1, 'pensioners')
        ->assertJsonPath('pensioners.0.id', $pensioner->id)
        ->assertJsonPath('context.ticket_value_cents', 1200);

    $this->actingAs($super)
        ->getJson(route('dining.attendances.lookup', ['q' => 'Pedro']))
        ->assertOk()
        ->assertJsonCount(0, 'pensioners');

    $this->actingAs($super)
        ->getJson(route('dining.attendances.lookup', ['q' => 'Pedro', 'include_inactive' => 1]))
        ->assertOk()
        ->assertJsonCount(1, 'pensioners')
        ->assertJsonPath('pensioners.0.id', $inactivePensioner->id);

    $this->actingAs($super)
        ->patch(route('dining.pensioners.fingerprint', $pensioner), [
            'fingerprint_enrolled' => true,
        ])
        ->assertRedirect();
    expect($pensioner->fresh()->fingerprint_enrolled)->toBeTrue();

    $this->actingAs($super)
        ->post(route('dining.cash.open'), [
            'opening_cash_cents' => 5000,
        ])
        ->assertRedirect();

    $openSession = CashSession::query()->where('status', 'open')->firstOrFail();

    $this->actingAs($super)
        ->post(route('dining.attendances.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'pensioner_id' => $pensioner->id,
            'source' => 'biometric_match',
            'tickets_count' => 2,
            'items' => [
                [
                    'meal' => 'lunch',
                    'menu_type' => 'economic',
                    'portions' => 1,
                    'unit_price_cents' => null,
                ],
            ],
        ])
        ->assertRedirect();

    expect($pensioner->fresh()->balance_cents)->toBe(1400);

    $this->actingAs($super)
        ->get(route('dining.pensioners.show', $pensioner))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dining/pensioners/show')
            ->where('pensioner.id', $pensioner->id)
            ->has('consumptions.data', 1)
            ->has('payments.data', 1));

    $this->actingAs($super)
        ->get(route('dining.reports.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dining/reports/index')
            ->where('totals.lunches', 1)
            ->where('totals.tickets_count', 2));

    $this->actingAs($super)
        ->post(route('dining.cash.audit'), [
            'cash_session_id' => $openSession->id,
            'counted_cash_cents' => 5000,
            'counted_tickets' => 2,
        ])
        ->assertRedirect();

    $this->actingAs($super)
        ->post(route('dining.cash.close'), [
            'cash_session_id' => $openSession->id,
            'counted_cash_cents' => 5000,
            'counted_tickets' => 2,
        ])
        ->assertRedirect();

    expect(CashSession::query()->where('status', 'open')->exists())->toBeFalse();
});

test('web attendance and cash return validation errors on 409 conflicts', function () {
    $super = User::factory()->create();
    $super->assignRole('super-admin');

    $pensioner = Pensioner::query()->create(['full_name' => 'Luis Torres']);

    $this->actingAs($super)
        ->from(route('dining.attendances.index'))
        ->post(route('dining.attendances.store'), [
            'idempotency_key' => (string) Str::uuid(),
            'pensioner_id' => $pensioner->id,
            'source' => 'manual_search',
            'tickets_count' => 1,
            'items' => [],
        ])
        ->assertRedirect(route('dining.attendances.index'))
        ->assertSessionHasErrors('attendance');

    $this->actingAs($super)
        ->from(route('dining.cash.index'))
        ->post(route('dining.cash.close'), [
            'cash_session_id' => 999,
            'counted_cash_cents' => 0,
            'counted_tickets' => 0,
        ])
        ->assertRedirect(route('dining.cash.index'))
        ->assertSessionHasErrors('cash');
});

test('authenticated user can create and revoke Sanctum API tokens from web profile', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('settings.tokens.store'), ['name' => 'Tablet Caja'])
        ->assertRedirect(route('profile.edit'))
        ->assertSessionHas('new_api_token.name', 'Tablet Caja');

    $token = $user->tokens()->firstOrFail();

    $this->actingAs($user)
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/profile')
            ->has('apiTokens', 1)
            ->where('apiTokens.0.name', 'Tablet Caja'));

    $this->actingAs($user)
        ->delete(route('settings.tokens.destroy', $token->id))
        ->assertRedirect(route('profile.edit'));

    expect($user->tokens()->count())->toBe(0);

    $user->createToken('Device A');
    $user->createToken('Device B');

    $this->actingAs($user)
        ->delete(route('settings.tokens.destroy-all'))
        ->assertRedirect(route('profile.edit'));

    expect($user->tokens()->count())->toBe(0);
});

test('stale web cash audit and close requests cannot affect a newly opened session', function () {
    $super = User::factory()->create();
    $super->assignRole('super-admin');

    $this->actingAs($super)
        ->post(route('dining.cash.open'), ['opening_cash_cents' => 1000])
        ->assertRedirect();
    $firstSession = CashSession::query()->where('status', 'open')->firstOrFail();

    $this->actingAs($super)
        ->post(route('dining.cash.close'), [
            'cash_session_id' => $firstSession->id,
            'counted_cash_cents' => 1000,
            'counted_tickets' => 0,
        ])
        ->assertRedirect();

    $this->actingAs($super)
        ->post(route('dining.cash.open'), ['opening_cash_cents' => 2500])
        ->assertRedirect();
    $secondSession = CashSession::query()->where('status', 'open')->firstOrFail();

    $this->actingAs($super)
        ->from(route('dining.cash.index'))
        ->post(route('dining.cash.audit'), [
            'cash_session_id' => $firstSession->id,
            'counted_cash_cents' => 1000,
            'counted_tickets' => 0,
        ])
        ->assertRedirect(route('dining.cash.index'))
        ->assertSessionHasErrors('cash');

    $this->actingAs($super)
        ->from(route('dining.cash.index'))
        ->post(route('dining.cash.close'), [
            'cash_session_id' => $firstSession->id,
            'counted_cash_cents' => 1000,
            'counted_tickets' => 0,
        ])
        ->assertRedirect(route('dining.cash.index'))
        ->assertSessionHasErrors('cash');

    $secondSession->refresh();
    expect($secondSession->status)->toBe('open');
    expect($secondSession->audits()->count())->toBe(0);
});

test('web attendance lookup restricts DNI, fingerprint status and inactive profiles for attendance-only operators', function () {
    $attendanceOnly = User::factory()->create();
    $attendanceOnly->givePermissionTo('attendance.register');

    $active = Pensioner::query()->forceCreate([
        'full_name' => 'Ana Activa',
        'dni' => '87654321',
        'fingerprint_enrolled' => true,
        'balance_cents' => 700,
        'active' => true,
    ]);
    Pensioner::query()->forceCreate([
        'full_name' => 'Ana Inactiva',
        'dni' => '11112222',
        'fingerprint_enrolled' => true,
        'balance_cents' => 500,
        'active' => false,
    ]);

    $this->actingAs($attendanceOnly)
        ->getJson(route('dining.attendances.lookup', ['q' => 'Ana', 'include_inactive' => 1]))
        ->assertOk()
        ->assertJsonCount(1, 'pensioners')
        ->assertJsonPath('pensioners.0.id', $active->id)
        ->assertJsonPath('pensioners.0.code', Pensioner::codeFor($active->id))
        ->assertJsonPath('pensioners.0.full_name', 'Ana Activa')
        ->assertJsonPath('pensioners.0.balance_cents', 700)
        ->assertJsonMissingPath('pensioners.0.dni')
        ->assertJsonMissingPath('pensioners.0.fingerprint_enrolled');
});

test('web reports provide server-computed America/Lima business dates near midnight UTC', function () {
    $super = User::factory()->create();
    $super->assignRole('super-admin');

    // 2026-11-26 02:30:00 UTC equivale a 2026-11-25 21:30:00 en America/Lima
    $this->travelTo(CarbonImmutable::parse('2026-11-26 02:30:00 UTC'));

    $this->actingAs($super)
        ->get(route('dining.reports.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('dining/reports/index')
            ->where('from', '2026-11-25')
            ->where('to', '2026-11-25')
            ->where('businessToday', '2026-11-25')
            ->where('lastSevenDaysFrom', '2026-11-19'));
});
