<?php

namespace Database\Seeders;

use App\Support\AccessControlCatalog;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AccessControlSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $legacyPermission = Permission::where('name', 'manage access')->where('guard_name', 'web')->first();
        if ($legacyPermission && ! Permission::where('name', 'manage.access')->where('guard_name', 'web')->exists()) {
            $legacyPermission->update(['name' => 'manage.access']);
        }

        $permission = Permission::query()->firstOrCreate([
            'name' => AccessControlCatalog::MANAGE_ACCESS_PERMISSION,
            'guard_name' => 'web',
        ]);
        if (! $permission->getAttribute('display_name')) {
            $permission->update([
                'display_name' => 'Administrar accesos',
            ]);
        }

        if (! $permission->getAttribute('description')) {
            $permission->update([
                'description' => 'Permite administrar usuarios, roles y permisos.',
            ]);
        }
        $legacy = Role::where('name', 'administrador')->where('guard_name', 'web')->first();
        if ($legacy && ! Role::where('name', 'super-admin')->where('guard_name', 'web')->exists()) {
            $legacy->update(['name' => 'super-admin']);
        }

        Role::findOrCreate('super-admin', 'web')->givePermissionTo($permission);
        Role::findOrCreate('admin', 'web')->givePermissionTo($permission);
        Role::findOrCreate('client', 'web');

        foreach (AccessControlCatalog::PERMISSIONS as $name => [$label, $description]) {
            $entry = Permission::query()->firstOrCreate([
                'name' => $name,
                'guard_name' => 'web',
            ]);
            $entry->update([
                'display_name' => $entry->getAttribute('display_name') ?: $label,
                'description' => $entry->getAttribute('description') ?: $description,
            ]);
        }

        $cashier = Role::findOrCreate('cajero', 'web');
        $cashier->givePermissionTo(['identification.use', 'cash.view', 'cash.operate', 'attendance.register']);
    }
}
