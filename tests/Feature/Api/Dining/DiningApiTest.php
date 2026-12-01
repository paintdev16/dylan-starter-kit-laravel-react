<?php

use App\Exceptions\DiningConflictException;
use App\Models\Attendance;
use App\Models\CashMovement;
use App\Models\Pensioner;
use App\Models\SpecialDish;
use App\Models\User;
use App\Services\Dining\DiningLedger;
use App\Services\Dining\RegisterAttendance;
use Carbon\CarbonImmutable;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(AccessControlSeeder::class);
});

function diningOperator(string ...$permissions): User
{
    $user = User::factory()->create();

    if ($permissions !== []) {
        $user->givePermissionTo(array_map(fn (string $permission) => Permission::findByName($permission, 'web'), $permissions));
    }

    return $user;
}

function diningAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole(Role::findByName('admin', 'web'));

    return $user;
}

/** @return array<string, mixed> */
function diningAttendance(Pensioner $pensioner, array $attributes = []): array
{
    return array_replace([
        'idempotency_key' => (string) Str::uuid(),
        'pensioner_id' => $pensioner->id,
        'source' => 'global_search',
        'items' => [['meal' => 'breakfast', 'menu_type' => 'economic', 'portions' => 1]],
        'tickets_count' => 0,
    ], $attributes);
}

test('dining routes require Sanctum and honor full access and cash read versus write', function () {
    $this->get('/api/pensioners')->assertUnauthorized();
    $this->get('/api/dashboard')->assertUnauthorized();
    $this->post('/api/attendances')->assertUnauthorized();

    $cashReader = diningOperator('cash.view');
    $this->withToken($cashReader->createToken('desktop')->plainTextToken)
        ->getJson('/api/cash')->assertOk()->assertJsonPath('data.active_session', null);
    $this->postJson('/api/cash/open', ['opening_cash_cents' => 100])->assertForbidden();
    $this->patchJson('/api/cash/ticket-value', ['ticket_value_cents' => 900])->assertForbidden();
    $this->getJson('/api/pensioners')->assertForbidden();

    $this->withoutToken();
    foreach (['super-admin', 'admin'] as $role) {
        $user = diningOperator();
        $user->assignRole(Role::findByName($role, 'web'));
        Sanctum::actingAs($user);
        $this->getJson('/api/pensioners')->assertOk();
        $this->getJson('/api/dining/settings')->assertOk();
    }

    Sanctum::actingAs(diningOperator('manage.access'));
    $this->postJson('/api/cash/open', ['opening_cash_cents' => 200])->assertForbidden();
    $this->getJson('/api/pensioners')->assertForbidden();
    $this->getJson('/api/dining/settings')->assertForbidden();

    Sanctum::actingAs(diningOperator('settings.manage'));
    $this->patchJson('/api/dining/settings', ['breakfast_price_cents' => 650])
        ->assertOk()->assertJsonPath('data.breakfast_price_cents', 650)->assertJsonPath('data.ticket_value_cents', 700);
    $this->getJson('/api/cash')->assertForbidden();
});

test('cashiers can search pensioners, register attendance and operate shifts with limited access', function () {
    $pensioner = Pensioner::query()->forceCreate([
        'full_name' => 'Persona identificada', 'phone' => '987654321', 'balance_cents' => -350,
    ]);
    $cashier = diningOperator();
    $cashier->assignRole(Role::findByName('cajero', 'web'));

    Sanctum::actingAs(diningOperator());
    $this->getJson('/api/identification/pensioners/'.$pensioner->id)->assertForbidden();

    Sanctum::actingAs($cashier);
    $this->getJson('/api/auth/me')->assertOk()
        ->assertJsonPath('user.roles.0', 'cajero')
        ->assertJsonCount(4, 'user.permissions');
    $this->getJson('/api/pensioners?purpose=attendance&q=identificada')->assertOk()
        ->assertJsonPath('data.0.id', $pensioner->id)->assertJsonMissingPath('data.0.phone');
    $this->getJson('/api/attendance/context?pensioner_id='.$pensioner->id)->assertOk()
        ->assertJsonPath('data.balance_cents', -350);
    $this->getJson('/api/dashboard')->assertOk();
    $this->getJson('/api/identification/pensioners/'.$pensioner->id)->assertOk()
        ->assertJsonPath('data.full_name', $pensioner->full_name)
        ->assertJsonPath('data.balance_cents', -350)->assertJsonMissingPath('data.phone');
    $this->getJson('/api/cash')->assertOk();
    $sessionId = $this->postJson('/api/cash/open', ['opening_cash_cents' => 200])->assertCreated()->json('data.id');
    $this->postJson('/api/attendances', diningAttendance($pensioner, [
        'items' => [], 'tickets_count' => 1,
    ]))->assertCreated()->assertJsonPath('data.tickets_count', 1);
    $this->postJson('/api/attendances', diningAttendance($pensioner, ['source' => 'biometric_match']))
        ->assertCreated();
    $count = ['cash_session_id' => $sessionId, 'counted_cash_cents' => 200, 'counted_tickets' => 1];
    $this->postJson('/api/cash/audit', $count)->assertCreated();
    $this->postJson('/api/cash/close', $count)->assertOk();

    $this->getJson('/api/pensioners?purpose=directory')->assertForbidden();
    $this->patchJson('/api/pensioners/'.$pensioner->id, ['full_name' => 'Modificado'])->assertForbidden();
    $this->patchJson('/api/pensioners/'.$pensioner->id.'/fingerprint', ['fingerprint_enrolled' => true])->assertForbidden();
    $this->getJson('/api/attendances')->assertForbidden();
    $this->getJson('/api/reports/period')->assertForbidden();
    $this->getJson('/api/dining/settings')->assertForbidden();
    $this->patchJson('/api/cash/ticket-value', ['ticket_value_cents' => 900])->assertForbidden();
});

test('pensioners can be created without a user and filtered by status and normalized search fields', function () {
    Sanctum::actingAs(diningOperator('pensioners.manage', 'biometrics.enroll'));
    $payload = [
        'full_name' => 'María Núñez', 'dni' => '01234567', 'phone' => '987654321',
        'plan' => 'Mensual', 'notes' => 'Nota interna', 'temporary_profile' => true, 'balance_cents' => 500,
    ];
    $created = $this->postJson('/api/pensioners', $payload)->assertCreated()
        ->assertJsonPath('data.user_id', null)->assertJsonPath('data.temporary_profile', false)
        ->assertJsonPath('data.balance_cents', 0)
        ->assertJsonMissingPath('data.plan')->assertJsonMissingPath('data.notes');
    expect(Schema::hasColumn('pensioners', 'plan'))->toBeFalse()
        ->and(Schema::hasColumn('pensioners', 'notes'))->toBeFalse();
    $id = $created->json('data.id');
    $code = 'P-'.$id;
    expect($id)->toBeInt()->toBeGreaterThan(0)->toBeLessThanOrEqual(Pensioner::MAX_ID);
    $created->assertJsonPath('data.code', $code);

    $this->postJson('/api/pensioners', $payload)->assertUnprocessable()->assertJsonValidationErrors('dni');
    $account = User::factory()->create();
    $this->patchJson('/api/pensioners/'.$id, ['dni' => '01234567', 'user_id' => $account->id])->assertOk();
    $this->getJson('/api/pensioners/'.$id)->assertOk()
        ->assertJsonMissingPath('data.pensioner.plan')->assertJsonMissingPath('data.pensioner.notes');
    $this->postJson('/api/pensioners', ['full_name' => 'Otra persona', 'user_id' => $account->id])
        ->assertUnprocessable()->assertJsonValidationErrors('user_id');
    $this->postJson('/api/pensioners', ['full_name' => 'Rosa Díaz'])->assertCreated();
    $this->postJson('/api/pensioners', ['full_name' => 'Rosa Ruiz'])->assertCreated();

    foreach (['MARIA NÚÑEZ', '01234567', strtolower($code), '7654321'] as $query) {
        $this->getJson('/api/pensioners?'.http_build_query(['q' => $query, 'per_page' => 1]))
            ->assertOk()->assertJsonPath('data.0.id', $id)->assertJsonPath('meta.total', 1);
    }

    $this->patchJson('/api/pensioners/'.$id.'/fingerprint', ['fingerprint_enrolled' => true])->assertOk();
    $this->patchJson('/api/pensioners/'.$id.'/status', ['active' => false])->assertOk()->assertJsonPath('data.active', false);

    $this->getJson('/api/pensioners?filter=active')->assertOk()->assertJsonPath('meta.total', 2);
    $this->getJson('/api/pensioners?filter=inactive')->assertOk()->assertJsonPath('data.0.id', $id);
    $this->getJson('/api/pensioners?filter=enrolled')->assertOk()->assertJsonPath('meta.total', 1);
    $this->getJson('/api/pensioners?active=0&fingerprint_enrolled=1')->assertOk()->assertJsonPath('data.0.id', $id);
    $this->getJson('/api/pensioners/999999')->assertNotFound();
});

test('attendance access exposes active profiles with minimal data and no cash privileges', function () {
    $active = Pensioner::query()->forceCreate([
        'full_name' => 'Nombre Activo',
        'dni' => '12345678',
        'phone' => '987654321',
        'fingerprint_enrolled' => true,
        'balance_cents' => -350,
    ]);
    $inactive = Pensioner::query()->create(['full_name' => 'Nombre Inactivo', 'active' => false]);
    Sanctum::actingAs(diningOperator('attendance.register'));

    $this->getJson('/api/pensioners?q=Nombre')->assertOk()->assertJsonPath('meta.total', 1)
        ->assertJsonPath('data.0.id', $active->id)
        ->assertJsonPath('data.0.code', Pensioner::codeFor($active->id))
        ->assertJsonPath('data.0.full_name', $active->full_name)
        ->assertJsonPath('data.0.active', true)
        ->assertJsonMissingPath('data.0.dni')
        ->assertJsonMissingPath('data.0.fingerprint_enrolled')
        ->assertJsonMissingPath('data.0.phone')
        ->assertJsonMissingPath('data.0.balance_cents');
    $this->getJson('/api/pensioners?purpose=attendance&filter=inactive')->assertOk()->assertJsonCount(0, 'data');
    foreach (['filter=enrolled', 'fingerprint_enrolled=1', 'fingerprint_enrolled=0'] as $filter) {
        $this->getJson('/api/pensioners?purpose=attendance&'.$filter)->assertForbidden();
    }
    $this->getJson('/api/pensioners/'.$active->id)->assertForbidden();
    $this->getJson('/api/pensioners/999999')->assertForbidden();
    $this->getJson('/api/attendance/context?pensioner_id='.$inactive->id)->assertNotFound();
    $this->getJson('/api/attendance/context?pensioner_id='.$active->id)->assertOk()
        ->assertJsonPath('data.balance_cents', -350)->assertJsonPath('data.cash_open', false)
        ->assertJsonPath('data.breakfast_price_cents', 700)
        ->assertJsonMissingPath('data.pensioner.dni')
        ->assertJsonMissingPath('data.pensioner.fingerprint_enrolled')
        ->assertJsonMissingPath('data.pensioner.phone');
    $this->getJson('/api/cash')->assertForbidden();
    $this->getJson('/api/attendances')->assertForbidden();
    $this->getJson('/api/dashboard')->assertOk()->assertJsonMissingPath('data.cash');
    $this->postJson('/api/attendances', diningAttendance($active, ['source' => 'biometric_match']))->assertForbidden();

    Sanctum::actingAs(diningOperator('pensioners.search'));
    $this->getJson('/api/pensioners')->assertForbidden();
    $this->getJson('/api/pensioners?q=Nombre')->assertOk()->assertJsonPath('meta.total', 2)->assertJsonMissingPath('data.0.phone');
    $this->getJson('/api/pensioners?q=Nombre&filter=enrolled')->assertForbidden();
});

test('the web directory enforces biometric filter permissions', function () {
    $this->actingAs(diningOperator('pensioners.search'))
        ->get(route('dining.pensioners.index', ['q' => 'Nombre', 'filter' => 'enrolled']))
        ->assertForbidden();

    $this->actingAs(diningOperator('pensioners.view'))
        ->get(route('dining.pensioners.index', ['filter' => 'enrolled']))
        ->assertOk();
});

test('attendance confirms consumption, ticket credit and mixed orders with applied prices and signed balances', function () {
    $operator = diningAdmin();
    Sanctum::actingAs($operator);
    $pensioner = Pensioner::query()->create(['full_name' => 'Pensionista']);
    $id = $pensioner->id;
    $this->patchJson('/api/dining/settings', ['breakfast_price_cents' => 600, 'lunch_price_cents' => 710])->assertOk();

    $consumption = $this->postJson('/api/attendances', diningAttendance($pensioner, [
        'items' => [['meal' => 'breakfast', 'menu_type' => 'economic', 'portions' => 2, 'unit_price_cents' => 999]],
        'picked_up_by' => 'Persona registrada',
        'operator_id' => 123,
    ]))->assertCreated()->assertJsonPath('data.consumption_cents', 1200)
        ->assertJsonPath('data.cash_session_id', null)->assertJsonPath('data.balance_after_cents', -1200)
        ->assertJsonPath('data.items.0.unit_price_cents', 600)->assertJsonPath('data.operator_id', $operator->id);

    $this->postJson('/api/cash/open', ['opening_cash_cents' => 1000])->assertCreated();
    $credit = $this->postJson('/api/attendances', diningAttendance($pensioner, [
        'source' => 'manual_search', 'items' => [], 'tickets_count' => 2,
    ]))->assertCreated()->assertJsonPath('data.consumption_cents', 0)->assertJsonPath('data.ticket_amount_cents', 1400)
        ->assertJsonPath('data.balance_before_cents', -1200)->assertJsonPath('data.balance_after_cents', 200);

    $mixed = $this->postJson('/api/attendances', diningAttendance($pensioner, [
        'source' => 'biometric_match',
        'items' => [
            ['meal' => 'lunch', 'menu_type' => 'economic', 'portions' => 1],
            ['meal' => 'lunch', 'menu_type' => 'special', 'portions' => 1, 'unit_price_cents' => 900],
        ],
        'tickets_count' => 1, 'picked_up_by' => 'Persona escrita',
    ]))->assertCreated()->assertJsonPath('data.lunches', 2)->assertJsonPath('data.consumption_cents', 1610)
        ->assertJsonPath('data.balance_before_cents', 200)->assertJsonPath('data.balance_after_cents', -710)
        ->assertJsonPath('data.picked_up_by', 'Persona escrita');

    $receipt = $mixed->json('data.movement_code');
    $this->getJson('/api/cash/movements/'.$receipt)->assertOk()->assertJsonPath('data.code', $receipt)
        ->assertJsonPath('data.pensioner_code', 'P-'.$id)->assertJsonPath('data.pensioner_name', 'Pensionista')
        ->assertJsonPath('data.operator_name', $operator->name)->assertJsonPath('data.resulting_balance_cents', -710);
    $this->assertDatabaseHas('pensioners', ['id' => $id, 'balance_cents' => -710, 'tickets_balance' => 3]);
    $this->assertDatabaseCount('attendance_items', 3);
    expect(CashMovement::where('type', 'ticket_credit')->count())->toBe(2);
    expect([$consumption->json('data.source'), $credit->json('data.source'), $mixed->json('data.source')])
        ->toBe(['global_search', 'manual_search', 'biometric_match']);
});

test('failed confirmation with a closed register or invalid details leaves no partial data', function () {
    Sanctum::actingAs(diningAdmin());
    $pensioner = Pensioner::query()->forceCreate(['full_name' => 'Pensionista', 'balance_cents' => 350]);
    $request = diningAttendance($pensioner, ['tickets_count' => 3]);

    $this->postJson('/api/attendances', $request)->assertConflict();
    $this->postJson('/api/attendances', diningAttendance($pensioner, ['items' => []]))
        ->assertUnprocessable()->assertJsonValidationErrors('items');
    $this->postJson('/api/attendances', diningAttendance($pensioner, [
        'items' => [['meal' => 'lunch', 'menu_type' => 'special', 'portions' => 1]],
    ]))->assertUnprocessable()->assertJsonValidationErrors('items.0.unit_price_cents');
    $this->postJson('/api/attendances', diningAttendance($pensioner, [
        'items' => [['meal' => 'lunch', 'menu_type' => 'special', 'portions' => 1, 'unit_price_cents' => 0]],
    ]))->assertUnprocessable()->assertJsonValidationErrors('items.0.unit_price_cents');

    $pensioner->update(['active' => false]);
    $this->postJson('/api/attendances', diningAttendance($pensioner))->assertUnprocessable()->assertJsonValidationErrors('pensioner_id');
    $this->assertDatabaseCount('attendances', 0);
    $this->assertDatabaseCount('attendance_items', 0);
    $this->assertDatabaseCount('cash_movements', 0);
    expect($pensioner->refresh()->balance_cents)->toBe(350)->and($pensioner->tickets_balance)->toBe(0);
});

test('an idempotency key returns the original snapshot only to its operator and rejects changes', function () {
    $operator = diningAdmin();
    Sanctum::actingAs($operator);
    $pensioner = Pensioner::query()->create(['full_name' => 'Nombre original']);
    $sessionId = $this->postJson('/api/cash/open', ['opening_cash_cents' => 0])->assertCreated()->json('data.id');
    $payload = diningAttendance($pensioner, ['tickets_count' => 1]);
    $original = $this->postJson('/api/attendances', $payload)->assertCreated()->json('data');
    $pensioner->update(['full_name' => 'Nombre cambiado', 'active' => false]);
    $this->patchJson('/api/cash/ticket-value', ['ticket_value_cents' => 900])->assertOk();
    $this->postJson('/api/cash/close', ['cash_session_id' => $sessionId, 'counted_cash_cents' => 0])->assertOk();

    $this->postJson('/api/attendances', $payload)->assertOk()->assertExactJson(['data' => $original]);
    $this->getJson('/api/attendances/by-key/'.strtoupper($payload['idempotency_key']))
        ->assertOk()->assertExactJson(['data' => $original]);
    $this->postJson('/api/attendances', [...$payload, 'tickets_count' => 2])->assertConflict();
    $this->getJson('/api/attendances/by-key/invalid')->assertUnprocessable()->assertJsonValidationErrors('key');

    Sanctum::actingAs(diningOperator('attendance.register'));
    $this->postJson('/api/attendances', $payload)->assertConflict();
    $this->getJson('/api/attendances/by-key/'.$payload['idempotency_key'])->assertNotFound();
    $this->assertDatabaseCount('attendances', 1);
    expect(CashMovement::where('type', 'ticket_credit')->count())->toBe(1);
});

test('pensioner histories and monthly amounts use independent consumption and payment permissions', function () {
    Sanctum::actingAs(diningAdmin());
    $pensioner = Pensioner::query()->create(['full_name' => 'Pensionista']);
    $this->postJson('/api/cash/open', ['opening_cash_cents' => 0])->assertCreated();
    $this->postJson('/api/attendances', diningAttendance($pensioner, ['tickets_count' => 2]))->assertCreated();
    $path = '/api/pensioners/'.$pensioner->id.'?per_page=1';

    Sanctum::actingAs(diningOperator('pensioners.view', 'consumptions.view'));
    $this->getJson($path)->assertOk()->assertJsonPath('data.consumptions.meta.total', 1)
        ->assertJsonPath('data.monthly.consumptions.0.consumption_cents', 700)
        ->assertJsonMissingPath('data.consumptions.data.0.tickets_count')
        ->assertJsonMissingPath('data.payments')->assertJsonMissingPath('data.monthly.payments');
    $this->getJson('/api/attendances')->assertOk()->assertJsonMissingPath('data.0.ticket_amount_cents');

    Sanctum::actingAs(diningOperator('pensioners.view', 'payments.view'));
    $this->getJson($path)->assertOk()->assertJsonPath('data.payments.meta.total', 1)
        ->assertJsonPath('data.monthly.payments.0.amount_cents', 1400)
        ->assertJsonMissingPath('data.payments.data.0.consumption_cents')
        ->assertJsonMissingPath('data.consumptions')->assertJsonMissingPath('data.monthly.consumptions');
    $this->getJson('/api/attendances')->assertOk()->assertJsonPath('data.0.tickets_count', 2)
        ->assertJsonMissingPath('data.0.items');
    $this->getJson('/api/cash')->assertForbidden();

    Sanctum::actingAs(diningOperator('pensioners.view', 'cash.view'));
    $this->getJson($path)->assertOk()->assertJsonMissingPath('data.payments')->assertJsonMissingPath('data.consumptions');
});

test('cash audits distinguish automatic, null and explicit zero counts and preserve applied prices after tariff changes', function () {
    Sanctum::actingAs(diningAdmin());
    $pensioner = Pensioner::query()->create(['full_name' => 'Pensionista']);
    $sessionId = $this->postJson('/api/cash/open', ['opening_cash_cents' => 1000])->assertCreated()->json('data.id');
    $this->postJson('/api/cash/open', ['opening_cash_cents' => 1000])->assertConflict();
    $first = $this->postJson('/api/attendances', diningAttendance($pensioner, ['items' => [], 'tickets_count' => 2]))
        ->assertCreated()->assertJsonPath('data.ticket_unit_cents', 700);
    $this->patchJson('/api/cash/ticket-value', ['ticket_value_cents' => 900])->assertOk();
    $this->postJson('/api/attendances', diningAttendance($pensioner, ['items' => [], 'tickets_count' => 1]))
        ->assertCreated()->assertJsonPath('data.ticket_unit_cents', 900);

    foreach ([[], ['counted_tickets' => null]] as $input) {
        $this->postJson('/api/cash/audit', [...$input, 'cash_session_id' => $sessionId, 'counted_cash_cents' => 990])->assertCreated()
            ->assertJsonPath('data.expected_tickets', 3)->assertJsonPath('data.counted_tickets', 3)
            ->assertJsonPath('data.ticket_diff', 0)->assertJsonPath('data.expected_ticket_amount_cents', 2300)
            ->assertJsonPath('data.counted_ticket_amount_cents', 2700)->assertJsonPath('data.ticket_amount_diff_cents', 400)
            ->assertJsonPath('data.cash_diff_cents', -10);
    }
    $this->postJson('/api/cash/audit', ['cash_session_id' => $sessionId, 'counted_tickets' => 0, 'counted_cash_cents' => 1000])->assertCreated()
        ->assertJsonPath('data.counted_tickets', 0)->assertJsonPath('data.ticket_diff', -3);

    $this->getJson('/api/cash/movements/'.$first->json('data.movement_code'))->assertOk()
        ->assertJsonPath('data.ticket_unit_cents', 700)->assertJsonPath('data.amount_cents', 1400);

    $this->postJson('/api/cash/close', ['cash_session_id' => $sessionId, 'counted_cash_cents' => 1000])->assertOk()
        ->assertJsonPath('data.status', 'closed')->assertJsonPath('data.last_audit.is_final', true)
        ->assertJsonPath('data.last_audit.counted_tickets', 3)->assertJsonMissingPath('data.notes');
    $this->postJson('/api/cash/close', ['cash_session_id' => $sessionId, 'counted_cash_cents' => 1000])->assertConflict();
    $this->getJson('/api/cash?type=ticket_credit&per_page=1')->assertOk()
        ->assertJsonPath('data.active_session', null)->assertJsonPath('data.movements.meta.total', 2)
        ->assertJsonMissingPath('data.closed_sessions.data.0.notes')->assertJsonPath('data.closed_sessions.meta.total', 1);
    expect(Schema::hasColumn('cash_sessions', 'notes'))->toBeFalse();
    $secondSessionId = $this->postJson('/api/cash/open', ['opening_cash_cents' => 500])->assertCreated()->json('data.id');
    expect($secondSessionId)->not->toBe($sessionId);

    // Solicitud atrasada con el ID del turno anterior no debe afectar al turno nuevo
    $this->postJson('/api/cash/audit', ['cash_session_id' => $sessionId, 'counted_cash_cents' => 1000])->assertConflict();
    $this->postJson('/api/cash/close', ['cash_session_id' => $sessionId, 'counted_cash_cents' => 1000])->assertConflict();
    $this->getJson('/api/cash')->assertOk()
        ->assertJsonPath('data.active_session.id', $secondSessionId)
        ->assertJsonPath('data.active_session.status', 'open')
        ->assertJsonPath('data.active_session.last_audit', null);
});

test('report totals use the inclusive Lima calendar and dashboard metrics honor their own permissions', function () {
    Sanctum::actingAs(diningAdmin());
    $pensioner = Pensioner::query()->create(['full_name' => 'Pensionista', 'fingerprint_enrolled' => true]);
    Pensioner::query()->forceCreate(['full_name' => 'Segundo', 'active' => false, 'balance_cents' => 150]);

    $this->travelTo(CarbonImmutable::parse('2026-11-26 02:00:00 UTC'));
    $this->postJson('/api/cash/open', ['opening_cash_cents' => 500])->assertCreated();
    $this->postJson('/api/attendances', diningAttendance($pensioner, [
        'items' => [
            ['meal' => 'breakfast', 'menu_type' => 'economic', 'portions' => 2],
            ['meal' => 'lunch', 'menu_type' => 'economic', 'portions' => 1],
            ['meal' => 'lunch', 'menu_type' => 'special', 'portions' => 3, 'unit_price_cents' => 900],
        ],
        'tickets_count' => 1, 'picked_up_by' => 'Recojo tercero',
    ]))->assertCreated()->assertJsonPath('data.service_date', '2026-11-25');

    $this->travelTo(CarbonImmutable::parse('2026-11-27 15:00:00 UTC'));
    $this->postJson('/api/attendances', diningAttendance($pensioner))->assertCreated();

    $period = '?from=2026-11-25&to=2026-11-27';
    $this->getJson('/api/reports/period'.$period)->assertOk()->assertJsonCount(3, 'data.daily')
        ->assertJsonPath('data.totals.breakfasts', 3)->assertJsonPath('data.totals.economic_lunches', 1)
        ->assertJsonPath('data.totals.special_lunches', 3)->assertJsonPath('data.totals.third_party_pickups', 1)
        ->assertJsonPath('data.totals.ticket_amount_cents', 700)->assertJsonPath('data.totals.attendances', 2)
        ->assertJsonPath('data.daily.1', [
            'date' => '2026-11-26', 'breakfasts' => 0, 'lunches' => 0, 'attendances' => 0, 'third_party_pickups' => 0,
            'tickets_count' => 0, 'ticket_amount_cents' => 0, 'consumption_cents' => 0, 'economic_lunches' => 0, 'special_lunches' => 0,
        ]);
    $this->getJson('/api/reports/period?from=2026-11-27&to=2026-11-25')->assertUnprocessable()->assertJsonValidationErrors('to');

    $this->getJson('/api/dashboard'.$period)->assertOk()->assertJsonPath('data.consumptions.rations', 7)
        ->assertJsonPath('data.pensioners.registered', 2)->assertJsonPath('data.pensioners.active', 1)
        ->assertJsonPath('data.pensioners.fingerprint_enrolled', 1)->assertJsonPath('data.pensioners.credit_balance_cents', 150)
        ->assertJsonPath('data.pensioners.pending_debt_cents', 4800)->assertJsonPath('data.cash.expected_cash_cents', 500);

    Sanctum::actingAs(diningOperator('reports.view'));
    $this->getJson('/api/dashboard'.$period)->assertOk()->assertJsonPath('data.tickets.ticket_amount_cents', 700)
        ->assertJsonMissingPath('data.cash')->assertJsonMissingPath('data.pensioners');
    expect(Attendance::count())->toBe(2);
});

test('dining versions expose authorized data and advance only for committed changes', function () {
    $this->getJson('/api/sync/versions')->assertUnauthorized();

    Sanctum::actingAs(diningOperator('cash.view'));
    $limited = $this->getJson('/api/sync/versions')->assertOk()
        ->assertJsonPath('data.pensioners', null)
        ->assertJsonPath('data.attendances', null)
        ->assertJsonPath('data.reports', null)
        ->assertJsonPath('data.cash', 0)
        ->json('data');

    Sanctum::actingAs(diningAdmin());
    $versions = fn () => $this->getJson('/api/sync/versions')->assertOk()->json('data');
    $initial = $versions();
    expect($versions())->toBe($initial);

    $id = $this->postJson('/api/pensioners', ['full_name' => 'Pensionista de pruebas'])
        ->assertCreated()->json('data.id');
    $created = $versions();
    expect($created)->toMatchArray([
        'pensioners' => $initial['pensioners'] + 1,
        'attendances' => $initial['attendances'],
        'cash' => $initial['cash'],
        'reports' => $initial['reports'],
    ]);
    expect($created['dashboard'])->not->toBe($initial['dashboard']);
    $this->patchJson('/api/pensioners/'.$id.'/status', ['active' => true])->assertOk();
    expect($versions())->toBe($created);

    $pensioner = Pensioner::query()->findOrFail($id);
    $request = diningAttendance($pensioner, ['tickets_count' => 1]);
    $this->postJson('/api/attendances', $request)->assertConflict();
    expect($versions())->toBe($created);
    $this->postJson('/api/cash/open', ['opening_cash_cents' => 1000])->assertCreated();
    $opened = $versions();
    expect($opened['cash'])->toBe($created['cash'] + 1);
    expect($opened['reports'])->toBe($created['reports']);

    $this->postJson('/api/attendances', $request)->assertCreated();
    $served = $versions();
    expect($served)->toMatchArray([
        'pensioners' => $opened['pensioners'] + 1,
        'attendances' => $opened['attendances'] + 1,
        'cash' => $opened['cash'] + 1,
        'reports' => $opened['reports'] + 1,
    ]);
    $this->postJson('/api/attendances', $request)->assertOk();
    expect($versions())->toBe($served);
    expect($served['cash'])->toBeGreaterThan($limited['cash']);
});

test('concurrent idempotency key collision recovers saved attendance after rollback without duplicating side effects', function () {
    $operator = diningAdmin();
    $otherOperator = diningOperator('attendance.register');
    Sanctum::actingAs($operator);

    $pensioner = Pensioner::query()->create(['full_name' => 'Pensionista Concurrente']);
    $this->postJson('/api/cash/open', ['opening_cash_cents' => 1000])->assertCreated();

    $key = strtolower((string) Str::uuid());
    $items = [['meal' => 'lunch', 'menu_type' => 'economic', 'portions' => 1, 'unit_price_cents' => null]];
    $payload = diningAttendance($pensioner, [
        'idempotency_key' => $key,
        'items' => [['meal' => 'lunch', 'menu_type' => 'economic', 'portions' => 1]],
        'tickets_count' => 2,
    ]);

    $original = $this->postJson('/api/attendances', $payload)->assertCreated()->json('data');
    $expectedBalance = $pensioner->fresh()->balance_cents;
    $expectedTickets = $pensioner->fresh()->tickets_balance;

    // Simula la transacción perdedora revertida por UniqueConstraintViolationException en la clave de idempotencia
    $collidingLedger = new class extends DiningLedger
    {
        public function write(Closure $operation, bool $lockSettings = true): mixed
        {
            throw new UniqueConstraintViolationException(
                'sqlite',
                'insert into "attendances" ...',
                [],
                new PDOException('UNIQUE constraint failed: attendances.idempotency_key', 23000),
            );
        }
    };

    $register = new RegisterAttendance($collidingLedger);

    // 1. Reintento con mismo operador y mismo contenido tras rollback recupera el registro guardado
    [$recovered, $created] = $register->confirm(
        $operator,
        $key,
        $pensioner->id,
        'global_search',
        $items,
        2,
        null,
    );

    expect($created)->toBeFalse()
        ->and($recovered->id)->toBe($original['id'])
        ->and($pensioner->fresh()->balance_cents)->toBe($expectedBalance)
        ->and($pensioner->fresh()->tickets_balance)->toBe($expectedTickets)
        ->and(Attendance::query()->count())->toBe(1)
        ->and(CashMovement::query()->where('type', 'ticket_credit')->count())->toBe(1);

    // 2. Reintento con distinto contenido lanza DiningConflictException (409)
    expect(fn () => $register->confirm(
        $operator,
        $key,
        $pensioner->id,
        'global_search',
        $items,
        3,
        null,
    ))->toThrow(DiningConflictException::class);

    // 3. Reintento con otro operador lanza DiningConflictException (409)
    expect(fn () => $register->confirm(
        $otherOperator,
        $key,
        $pensioner->id,
        'global_search',
        $items,
        2,
        null,
    ))->toThrow(DiningConflictException::class);
});

test('attendance supports extra quantity surcharge, validates rules, and protects idempotency key hash', function () {
    $operator = diningAdmin();
    Sanctum::actingAs($operator);

    $pensioner = Pensioner::query()->forceCreate([
        'full_name' => 'Pensionista Recargo',
        'balance_cents' => 5000,
    ]);
    $this->postJson('/api/cash/open', ['opening_cash_cents' => 1000])->assertCreated();

    // 1. 4 raciones (2 económicos x 700 + 2 especiales x 950 = 3300) + recargo 200 = 3500; 1 ticket (700) => saldo 5000 + 700 - 3500 = 2200
    $surchargeKey = (string) Str::uuid();
    $withSurchargePayload = diningAttendance($pensioner, [
        'idempotency_key' => $surchargeKey,
        'items' => [
            ['meal' => 'lunch', 'menu_type' => 'economic', 'portions' => 2],
            ['meal' => 'lunch', 'menu_type' => 'special', 'portions' => 2, 'unit_price_cents' => 950, 'dish_name' => 'Lomo saltado'],
        ],
        'extra_surcharge_cents' => 200,
        'tickets_count' => 1,
    ]);

    $created = $this->postJson('/api/attendances', $withSurchargePayload)
        ->assertCreated()
        ->assertJsonPath('data.extra_surcharge_cents', 200)
        ->assertJsonPath('data.consumption_cents', 3500)
        ->assertJsonPath('data.balance_before_cents', 5000)
        ->assertJsonPath('data.balance_after_cents', 2200)
        ->assertJsonPath('data.items.0.dish_name', null)
        ->assertJsonPath('data.items.1.dish_name', 'Lomo saltado');

    expect($pensioner->fresh()->balance_cents)->toBe(2200);
    $movement = CashMovement::query()->where('code', $created->json('data.movement_code'))->firstOrFail();
    expect($movement->consumption_cents)->toBe(3500);

    // 4. Reenviar misma idempotency_key cambiando extra_surcharge_cents devuelve 409 Conflict
    $this->postJson('/api/attendances', [...$withSurchargePayload, 'extra_surcharge_cents' => 0])
        ->assertConflict();

    // Reenviar exactamente igual devuelve 200 idempotente
    $this->postJson('/api/attendances', $withSurchargePayload)
        ->assertOk()
        ->assertJsonPath('data.id', $created->json('data.id'));

    // 2. 4 raciones con extra_surcharge_cents = 0 (cajero desactivó recargo manualmente)
    $this->postJson('/api/attendances', diningAttendance($pensioner, [
        'items' => [
            ['meal' => 'lunch', 'menu_type' => 'economic', 'portions' => 4],
        ],
        'extra_surcharge_cents' => 0,
        'tickets_count' => 0,
    ]))->assertCreated()
        ->assertJsonPath('data.extra_surcharge_cents', 0)
        ->assertJsonPath('data.consumption_cents', 2800)
        ->assertJsonPath('data.balance_after_cents', -600);

    expect($pensioner->fresh()->balance_cents)->toBe(-600);

    // 3. Validaciones 422: recargo > 0 con <= 2 raciones o monto distinto a (totalPortions - 2) * 100
    $this->postJson('/api/attendances', diningAttendance($pensioner, [
        'items' => [['meal' => 'lunch', 'menu_type' => 'economic', 'portions' => 2]],
        'extra_surcharge_cents' => 100,
    ]))->assertUnprocessable()->assertJsonValidationErrors('extra_surcharge_cents');

    $this->postJson('/api/attendances', diningAttendance($pensioner, [
        'items' => [['meal' => 'lunch', 'menu_type' => 'economic', 'portions' => 4]],
        'extra_surcharge_cents' => 100,
    ]))->assertUnprocessable()->assertJsonValidationErrors('extra_surcharge_cents');

    $this->postJson('/api/attendances', diningAttendance($pensioner, [
        'items' => [['meal' => 'lunch', 'menu_type' => 'economic', 'portions' => 4]],
        'extra_surcharge_cents' => 300,
    ]))->assertUnprocessable()->assertJsonValidationErrors('extra_surcharge_cents');
});

test('special dishes CRUD honors dining permissions and active dishes appear in attendance context', function () {
    $pensioner = Pensioner::query()->create(['full_name' => 'Pensionista Contexto']);
    $settingsManager = diningOperator('settings.manage');
    $attendanceOperator = diningOperator('attendance.register');

    Sanctum::actingAs(diningOperator('cash.view'));
    $this->getJson('/api/special-dishes')->assertForbidden();
    $this->postJson('/api/special-dishes', ['name' => 'Seco', 'price_cents' => 1200])->assertForbidden();

    Sanctum::actingAs($settingsManager);
    $lomo = $this->postJson('/api/special-dishes', [
        'name' => 'Lomo saltado',
        'price_cents' => 1500,
    ])->assertCreated()
        ->assertJsonPath('data.name', 'Lomo saltado')
        ->assertJsonPath('data.price_cents', 1500)
        ->assertJsonPath('data.active', true)
        ->json('data');

    $ceviche = $this->postJson('/api/special-dishes', [
        'name' => 'Ceviche',
        'price_cents' => 1800,
        'active' => false,
    ])->assertCreated()
        ->assertJsonPath('data.active', false)
        ->json('data');

    $this->getJson('/api/special-dishes')
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $this->patchJson('/api/special-dishes/'.$lomo['id'], [
        'price_cents' => 1600,
    ])->assertOk()
        ->assertJsonPath('data.price_cents', 1600)
        ->assertJsonPath('data.name', 'Lomo saltado');

    // Operador de asistencia solo ve platos activos y no puede crear/editar/eliminar
    Sanctum::actingAs($attendanceOperator);
    $this->getJson('/api/special-dishes')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $lomo['id']);

    $this->postJson('/api/special-dishes', ['name' => 'Otro', 'price_cents' => 1000])->assertForbidden();
    $this->patchJson('/api/special-dishes/'.$lomo['id'], ['price_cents' => 1000])->assertForbidden();
    $this->deleteJson('/api/special-dishes/'.$lomo['id'])->assertForbidden();

    // GET /api/attendance/context expone únicamente los platos especiales activos (id, name, price_cents)
    $this->getJson('/api/attendance/context?pensioner_id='.$pensioner->id)
        ->assertOk()
        ->assertJsonCount(1, 'data.special_dishes')
        ->assertJsonPath('data.special_dishes.0', [
            'id' => $lomo['id'],
            'name' => 'Lomo saltado',
            'price_cents' => 1600,
        ]);

    Sanctum::actingAs($settingsManager);
    $this->deleteJson('/api/special-dishes/'.$ceviche['id'])->assertNoContent();
    expect(SpecialDish::query()->count())->toBe(1);
});
