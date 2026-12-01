<?php

namespace App\Support;

final class AccessControlCatalog
{
    public const MANAGE_ACCESS_PERMISSION = 'manage.access';

    /**
     * Built-in catalog permissions keyed by slug => [display_name, description].
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const PERMISSIONS = [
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
        'cash.view' => ['Ver Caja', 'Permite consultar turnos, balances y movimientos de Caja.'],
        'cash.operate' => ['Operar turnos de Caja', 'Permite abrir, realizar balances y cerrar turnos de Caja.'],
        'cash.manage' => ['Operar Caja', 'Permite abrir, realizar balances, cerrar y actualizar el valor del ticket.'],
        'payments.view' => ['Ver abonos', 'Permite consultar el historial de abonos de una ficha.'],
        'reports.view' => ['Ver reportes', 'Permite consultar métricas del periodo.'],
        'settings.manage' => ['Configurar comedor', 'Permite consultar y actualizar las tarifas del comedor.'],
    ];

    /**
     * Determine whether the given permission slug belongs to the reserved system catalog.
     */
    public static function isReservedPermission(string $name): bool
    {
        return $name === self::MANAGE_ACCESS_PERMISSION
            || array_key_exists($name, self::PERMISSIONS);
    }
}
