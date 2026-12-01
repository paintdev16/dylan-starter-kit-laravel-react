<?php

use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(AccessControlSeeder::class);
});

test('user management API endpoints require authentication and manage.access permission', function () {
    $target = User::factory()->create();

    $this->getJson(route('api.users.index'))->assertUnauthorized();
    $this->getJson(route('api.users.show', $target))->assertUnauthorized();
    $this->postJson(route('api.users.store'), [])->assertUnauthorized();
    $this->putJson(route('api.users.update', $target), [])->assertUnauthorized();
    $this->deleteJson(route('api.users.destroy', $target))->assertUnauthorized();

    $client = User::factory()->create();
    $client->assignRole('client');
    $clientToken = $client->createToken('mobile')->plainTextToken;

    $this->withToken($clientToken)->getJson(route('api.users.index'))->assertForbidden();
    $this->withToken($clientToken)->getJson(route('api.users.show', $target))->assertForbidden();
    $this->withToken($clientToken)->postJson(route('api.users.store'), [
        'name' => 'Nuevo',
        'email' => 'nuevo@example.com',
        'password' => 'password123',
        'roles' => [],
    ])->assertForbidden();
    $this->withToken($clientToken)->putJson(route('api.users.update', $target), [
        'name' => 'Modificado',
        'email' => $target->email,
        'roles' => [],
    ])->assertForbidden();
    $this->withToken($clientToken)->deleteJson(route('api.users.destroy', $target))->assertForbidden();
});

test('authorized user can list, filter, paginate, and view users via API', function () {
    $super = User::factory()->create(['name' => 'Zoe Super', 'email' => 'zoe@example.com']);
    $super->assignRole('super-admin');

    $ana = User::factory()->create(['name' => 'Ana Perez', 'email' => 'ana@example.com']);
    $ana->assignRole('admin');

    $carlos = User::factory()->create(['name' => 'Carlos Lopez', 'email' => 'carlos@example.com']);
    $carlos->assignRole('client');

    $token = $super->createToken('api')->plainTextToken;

    $this->withToken($token)
        ->getJson(route('api.users.index'))
        ->assertOk()
        ->assertJsonCount(3, 'users')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.per_page', 15)
        ->assertJsonPath('users.0.name', 'Ana Perez')
        ->assertJsonPath('users.0.roles.0.name', 'admin')
        ->assertJsonStructure([
            'users' => [['id', 'name', 'email', 'email_verified_at', 'roles', 'created_at', 'updated_at']],
            'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            'roles' => [['id', 'name']],
        ]);

    $this->withToken($token)
        ->getJson(route('api.users.index', ['search' => '%']))
        ->assertOk()
        ->assertJsonCount(0, 'users');

    $this->withToken($token)
        ->getJson(route('api.users.index', ['search' => 'carlos@']))
        ->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $carlos->id);

    $this->withToken($token)
        ->getJson(route('api.users.index', ['role' => 'admin']))
        ->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $ana->id);

    $clientRole = Role::findByName('client', 'web');

    $this->withToken($token)
        ->getJson(route('api.users.index', ['role' => (string) $clientRole->id]))
        ->assertOk()
        ->assertJsonCount(1, 'users')
        ->assertJsonPath('users.0.id', $carlos->id);

    $this->withToken($token)
        ->getJson(route('api.users.index', ['per_page' => 2]))
        ->assertOk()
        ->assertJsonCount(2, 'users')
        ->assertJsonPath('meta.total', 3)
        ->assertJsonPath('meta.per_page', 2)
        ->assertJsonPath('meta.last_page', 2);

    $this->withToken($token)
        ->getJson(route('api.users.show', $ana))
        ->assertOk()
        ->assertJsonPath('user.id', $ana->id)
        ->assertJsonPath('user.roles.0.name', 'admin');

    $this->withToken($token)
        ->getJson(route('api.users.show', ['user' => 999999]))
        ->assertNotFound();
});

test('super-admin can create, update, and delete users via API and deletion revokes target tokens', function () {
    $super = User::factory()->create();
    $super->assignRole('super-admin');
    $token = $super->createToken('api')->plainTextToken;

    $adminRole = Role::findByName('admin', 'web');
    $clientRole = Role::findByName('client', 'web');

    $createResponse = $this->withToken($token)
        ->postJson(route('api.users.store'), [
            'name' => 'Maria Gomez',
            'email' => 'maria@example.com',
            'password' => 'password123',
            'roles' => [$clientRole->id],
        ]);

    $createResponse->assertCreated()
        ->assertJsonPath('user.name', 'Maria Gomez')
        ->assertJsonPath('user.email', 'maria@example.com')
        ->assertJsonPath('user.roles.0.id', $clientRole->id);

    $createdUser = User::query()->where('email', 'maria@example.com')->firstOrFail();
    expect(Hash::check('password123', $createdUser->password))->toBeTrue();
    expect($createdUser->hasRole('client'))->toBeTrue();

    $createdUser->forceFill(['email_verified_at' => now()])->save();
    $targetToken = $createdUser->createToken('target-mobile');

    $this->withToken($token)
        ->putJson(route('api.users.update', $createdUser), [
            'name' => 'Maria Actualizada',
            'email' => 'maria.nueva@example.com',
            'roles' => [$adminRole->id],
        ])
        ->assertOk()
        ->assertJsonPath('user.name', 'Maria Actualizada')
        ->assertJsonPath('user.email', 'maria.nueva@example.com')
        ->assertJsonPath('user.email_verified_at', null)
        ->assertJsonPath('user.roles.0.id', $adminRole->id);

    expect($createdUser->fresh()->hasRole('admin'))->toBeTrue();
    expect($createdUser->fresh()->email_verified_at)->toBeNull();

    $this->withToken($token)
        ->patchJson(route('api.users.update', $createdUser), [
            'name' => 'Maria Patch',
            'email' => 'maria.nueva@example.com',
            'roles' => [],
        ])
        ->assertOk()
        ->assertJsonPath('user.name', 'Maria Patch')
        ->assertJsonCount(0, 'user.roles');

    $this->withToken($token)
        ->deleteJson(route('api.users.destroy', $createdUser))
        ->assertOk();

    $this->assertDatabaseMissing('users', ['id' => $createdUser->id]);
    $this->assertDatabaseMissing('personal_access_tokens', ['id' => $targetToken->accessToken->id]);
});

test('user management API validates payloads and enforces UserPolicy restrictions', function () {
    $super = User::factory()->create();
    $super->assignRole('super-admin');

    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $superRole = Role::findByName('super-admin', 'web');
    $clientRole = Role::findByName('client', 'web');

    $superToken = $super->createToken('super-api')->plainTextToken;
    $adminToken = $admin->createToken('admin-api')->plainTextToken;

    $this->withToken($superToken)
        ->postJson(route('api.users.store'), [
            'name' => '',
            'email' => 'not-an-email',
            'password' => '',
            'roles' => [],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name', 'email', 'password']);

    $this->withToken($superToken)
        ->deleteJson(route('api.users.destroy', $super))
        ->assertForbidden()
        ->assertJsonPath('message', 'El sistema debe conservar al menos un superadministrador.');

    $this->withToken($superToken)
        ->putJson(route('api.users.update', $super), [
            'name' => $super->name,
            'email' => $super->email,
            'roles' => [$clientRole->id],
        ])
        ->assertForbidden()
        ->assertJsonPath('message', 'El sistema debe conservar al menos un superadministrador.');

    app('auth')->forgetGuards();

    $this->withToken($adminToken)
        ->postJson(route('api.users.store'), [
            'name' => 'Escalada',
            'email' => 'escalada@example.com',
            'password' => 'password123',
            'roles' => [$superRole->id],
        ])
        ->assertForbidden();

    $this->withToken($adminToken)
        ->putJson(route('api.users.update', $super), [
            'name' => $super->name,
            'email' => $super->email,
            'roles' => [],
        ])
        ->assertForbidden();

    $this->withToken($adminToken)
        ->deleteJson(route('api.users.destroy', $super))
        ->assertForbidden();

    $this->withToken($adminToken)
        ->deleteJson(route('api.users.destroy', $admin))
        ->assertForbidden()
        ->assertJsonPath('message', 'No puedes eliminar tu propia cuenta aquí.');

    $this->withToken($adminToken)
        ->postJson(route('api.users.store'), [
            'name' => 'Cliente Valido',
            'email' => 'cliente.valido@example.com',
            'password' => 'password123',
            'roles' => [$clientRole->id],
        ])
        ->assertCreated()
        ->assertJsonPath('user.roles.0.name', 'client');
});
