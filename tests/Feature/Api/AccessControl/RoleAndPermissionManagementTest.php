<?php

use App\Models\User;
use Database\Seeders\AccessControlSeeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->seed(AccessControlSeeder::class);
});

test('roles and permissions API endpoints require authentication and manage.access permission', function () {
    $role = Role::findByName('client', 'web');
    $permission = Permission::findByName('users.view', 'web');

    $this->getJson(route('api.roles.index'))->assertUnauthorized();
    $this->getJson(route('api.roles.show', $role))->assertUnauthorized();
    $this->postJson(route('api.roles.store'), [])->assertUnauthorized();
    $this->putJson(route('api.roles.update', $role), [])->assertUnauthorized();
    $this->deleteJson(route('api.roles.destroy', $role))->assertUnauthorized();

    $this->getJson(route('api.permissions.index'))->assertUnauthorized();
    $this->getJson(route('api.permissions.show', $permission))->assertUnauthorized();
    $this->postJson(route('api.permissions.store'), [])->assertUnauthorized();
    $this->putJson(route('api.permissions.update', $permission), [])->assertUnauthorized();
    $this->deleteJson(route('api.permissions.destroy', $permission))->assertUnauthorized();

    $client = User::factory()->create();
    $client->assignRole('client');
    $token = $client->createToken('mobile')->plainTextToken;

    $this->withToken($token)->getJson(route('api.roles.index'))->assertForbidden();
    $this->withToken($token)->getJson(route('api.roles.show', $role))->assertForbidden();
    $this->withToken($token)->postJson(route('api.roles.store'), ['name' => 'editor', 'permissions' => []])->assertForbidden();
    $this->withToken($token)->putJson(route('api.roles.update', $role), ['name' => 'client', 'permissions' => []])->assertForbidden();
    $this->withToken($token)->deleteJson(route('api.roles.destroy', $role))->assertForbidden();

    $this->withToken($token)->getJson(route('api.permissions.index'))->assertForbidden();
    $this->withToken($token)->getJson(route('api.permissions.show', $permission))->assertForbidden();
    $this->withToken($token)->postJson(route('api.permissions.store'), ['name' => 'orders.view'])->assertForbidden();
    $this->withToken($token)->putJson(route('api.permissions.update', $permission), ['name' => 'users.view'])->assertForbidden();
    $this->withToken($token)->deleteJson(route('api.permissions.destroy', $permission))->assertForbidden();
});

test('super-admin can list, filter, paginate, view, create, update, and delete roles via API', function () {
    $super = User::factory()->create();
    $super->assignRole('super-admin');
    $token = $super->createToken('api')->plainTextToken;

    $usersView = Permission::findByName('users.view', 'web');
    $usersCreate = Permission::findByName('users.create', 'web');

    $this->withToken($token)
        ->getJson(route('api.roles.index'))
        ->assertOk()
        ->assertJsonStructure([
            'roles' => [['id', 'name', 'permissions', 'created_at', 'updated_at']],
            'permissions' => [['id', 'name', 'display_name', 'description']],
        ]);

    $this->withToken($token)
        ->getJson(route('api.roles.index', ['search' => 'cajero']))
        ->assertOk()
        ->assertJsonCount(1, 'roles')
        ->assertJsonPath('roles.0.name', 'cajero');

    $this->withToken($token)
        ->getJson(route('api.roles.index', ['per_page' => 2]))
        ->assertOk()
        ->assertJsonCount(2, 'roles')
        ->assertJsonPath('meta.per_page', 2);

    $createResponse = $this->withToken($token)
        ->postJson(route('api.roles.store'), [
            'name' => 'auditor',
            'permissions' => [$usersView->id],
        ]);

    $createResponse->assertCreated()
        ->assertJsonPath('role.name', 'auditor')
        ->assertJsonPath('role.permissions.0.id', $usersView->id);

    $role = Role::findByName('auditor', 'web');

    $this->withToken($token)
        ->getJson(route('api.roles.show', $role))
        ->assertOk()
        ->assertJsonPath('role.id', $role->id)
        ->assertJsonPath('role.permissions.0.name', 'users.view');

    $this->withToken($token)
        ->putJson(route('api.roles.update', $role), [
            'name' => 'supervisor',
            'permissions' => [$usersView->id, $usersCreate->id],
        ])
        ->assertOk()
        ->assertJsonPath('role.name', 'supervisor')
        ->assertJsonCount(2, 'role.permissions');

    expect($role->fresh()->hasPermissionTo('users.create', 'web'))->toBeTrue();

    $this->withToken($token)
        ->patchJson(route('api.roles.update', $role), [
            'name' => 'supervisor',
            'permissions' => [],
        ])
        ->assertOk()
        ->assertJsonCount(0, 'role.permissions');

    $this->withToken($token)
        ->deleteJson(route('api.roles.destroy', $role))
        ->assertOk();

    $this->assertDatabaseMissing('roles', ['id' => $role->id]);
});

test('roles API enforces RolePolicy restrictions and validation rules', function () {
    $super = User::factory()->create();
    $super->assignRole('super-admin');
    $admin = User::factory()->create();
    $admin->assignRole('admin');

    $superRole = Role::findByName('super-admin', 'web');
    $adminRole = Role::findByName('admin', 'web');
    $clientRole = Role::findByName('client', 'web');
    $manageAccess = Permission::findByName('manage.access', 'web');
    $usersDelete = Permission::findByName('users.delete', 'web');

    $superToken = $super->createToken('super-api')->plainTextToken;
    $adminToken = $admin->createToken('admin-api')->plainTextToken;

    $this->withToken($superToken)
        ->postJson(route('api.roles.store'), [
            'name' => '',
            'permissions' => [],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);

    $this->withToken($superToken)
        ->putJson(route('api.roles.update', $superRole), [
            'name' => 'super-admin',
            'permissions' => [],
        ])
        ->assertForbidden();

    $this->withToken($superToken)
        ->putJson(route('api.roles.update', $clientRole), [
            'name' => 'renamed-client',
            'permissions' => [],
        ])
        ->assertForbidden();

    $this->withToken($superToken)
        ->deleteJson(route('api.roles.destroy', $adminRole))
        ->assertForbidden();

    $this->withToken($superToken)
        ->deleteJson(route('api.roles.destroy', $clientRole))
        ->assertForbidden();

    app('auth')->forgetGuards();

    $this->withToken($adminToken)
        ->putJson(route('api.roles.update', $adminRole), [
            'name' => 'admin',
            'permissions' => [$manageAccess->id],
        ])
        ->assertForbidden()
        ->assertJsonPath('message', 'No puedes modificar un rol que tienes asignado.');

    $this->withToken($adminToken)
        ->postJson(route('api.roles.store'), [
            'name' => 'escalated-role',
            'permissions' => [$usersDelete->id],
        ])
        ->assertForbidden();

    $this->withToken($adminToken)
        ->postJson(route('api.roles.store'), [
            'name' => 'access-assistant',
            'permissions' => [$manageAccess->id],
        ])
        ->assertCreated()
        ->assertJsonPath('role.permissions.0.name', 'manage.access');
});

test('super-admin can list, filter, paginate, view, create, update, and delete permissions via API', function () {
    $super = User::factory()->create();
    $super->assignRole('super-admin');
    $token = $super->createToken('api')->plainTextToken;

    $this->withToken($token)
        ->getJson(route('api.permissions.index'))
        ->assertOk()
        ->assertJsonStructure([
            'permissions' => [['id', 'name', 'display_name', 'description', 'created_at', 'updated_at']],
        ]);

    $this->withToken($token)
        ->getJson(route('api.permissions.index', ['search' => 'Ver usuarios']))
        ->assertOk()
        ->assertJsonCount(1, 'permissions')
        ->assertJsonPath('permissions.0.name', 'users.view');

    $this->withToken($token)
        ->getJson(route('api.permissions.index', ['per_page' => 5]))
        ->assertOk()
        ->assertJsonCount(5, 'permissions')
        ->assertJsonPath('meta.per_page', 5);

    $createResponse = $this->withToken($token)
        ->postJson(route('api.permissions.store'), [
            'name' => 'orders.export',
            'display_name' => 'Exportar pedidos',
            'description' => 'Permite descargar reportes de pedidos.',
        ]);

    $createResponse->assertCreated()
        ->assertJsonPath('permission.name', 'orders.export')
        ->assertJsonPath('permission.display_name', 'Exportar pedidos')
        ->assertJsonPath('permission.description', 'Permite descargar reportes de pedidos.');

    $permission = Permission::findByName('orders.export', 'web');

    $this->withToken($token)
        ->getJson(route('api.permissions.show', $permission))
        ->assertOk()
        ->assertJsonPath('permission.id', $permission->id);

    $this->withToken($token)
        ->putJson(route('api.permissions.update', $permission), [
            'name' => 'orders.download',
            'display_name' => 'Descargar pedidos',
            'description' => 'Permite exportar pedidos en CSV.',
        ])
        ->assertOk()
        ->assertJsonPath('permission.name', 'orders.download')
        ->assertJsonPath('permission.display_name', 'Descargar pedidos');

    $this->withToken($token)
        ->patchJson(route('api.permissions.update', $permission), [
            'name' => 'orders.download',
            'description' => 'Descripción actualizada.',
        ])
        ->assertOk()
        ->assertJsonPath('permission.description', 'Descripción actualizada.');

    $this->withToken($token)
        ->deleteJson(route('api.permissions.destroy', $permission))
        ->assertOk();

    $this->assertDatabaseMissing('permissions', ['id' => $permission->id]);
});

test('permissions API protects manage.access from rename or deletion and validates payloads', function () {
    $super = User::factory()->create();
    $super->assignRole('super-admin');
    $token = $super->createToken('api')->plainTextToken;

    $manageAccess = Permission::findByName('manage.access', 'web');

    $this->withToken($token)
        ->postJson(route('api.permissions.store'), [
            'name' => 'manage.access',
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['name']);

    $this->withToken($token)
        ->putJson(route('api.permissions.update', $manageAccess), [
            'name' => 'manage.access',
            'display_name' => 'Administrar accesos',
            'description' => 'Descripción actualizada de acceso.',
        ])
        ->assertOk()
        ->assertJsonPath('permission.description', 'Descripción actualizada de acceso.');

    $this->withToken($token)
        ->putJson(route('api.permissions.update', $manageAccess), [
            'name' => 'renamed.access',
        ])
        ->assertForbidden();

    $this->withToken($token)
        ->deleteJson(route('api.permissions.destroy', $manageAccess))
        ->assertForbidden();

    $this->withToken($token)
        ->getJson(route('api.permissions.show', ['permission' => 999999]))
        ->assertNotFound();
});
