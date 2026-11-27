<?php

namespace Database\Seeders;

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
            'name' => 'manage.access',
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

        $catalog = [
            'users.view' => ['Ver usuarios', 'Permite consultar los usuarios registrados.'],
            'users.create' => ['Crear usuarios', 'Permite registrar nuevos usuarios.'],
            'users.update' => ['Editar usuarios', 'Permite modificar los datos de los usuarios.'],
            'users.delete' => ['Eliminar usuarios', 'Permite eliminar usuarios.'],
            'roles.view' => ['Ver roles', 'Permite consultar los roles del sistema.'],
            'roles.create' => ['Crear roles', 'Permite registrar nuevos roles.'],
            'permissions.view' => ['Ver permisos', 'Permite consultar los permisos disponibles.'],
            'pensioners.view' => ['Ver pensionistas', 'Permite consultar el padrón y las fichas.'],
            'pensioners.search' => ['Buscar pensionistas', 'Permite buscar pensionistas por datos identificativos.'],
            'pensioners.create' => ['Crear pensionistas', 'Permite registrar fichas de pensionistas.'],
            'pensioners.update' => ['Editar pensionistas', 'Permite actualizar fichas y su estado.'],
            'pensioners.manage' => ['Administrar pensionistas', 'Permite consultar, buscar, crear y editar fichas.'],
            'biometrics.enroll' => ['Registrar huella', 'Permite actualizar el estado de enrolamiento.'],
            'identification.use' => ['Usar identificación biométrica', 'Permite registrar atenciones identificadas por huella.'],
            'attendance.register' => ['Registrar atenciones', 'Permite buscar pensionistas activos y confirmar atenciones.'],
            'consumptions.view' => ['Ver consumos', 'Permite consultar el historial de consumos.'],
            'cash.view' => ['Ver Caja', 'Permite consultar turnos, arqueos y movimientos de Caja.'],
            'cash.operate' => ['Operar turnos de Caja', 'Permite abrir, arquear y cerrar turnos de Caja.'],
            'cash.manage' => ['Operar Caja', 'Permite abrir, arquear, cerrar y actualizar el valor del ticket.'],
            'payments.view' => ['Ver abonos', 'Permite consultar el historial de abonos de una ficha.'],
            'reports.view' => ['Ver reportes', 'Permite consultar métricas del periodo.'],
            'settings.manage' => ['Configurar comedor', 'Permite consultar y actualizar las tarifas del comedor.'],
        ];

        foreach ($catalog as $name => [$label, $description]) {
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
