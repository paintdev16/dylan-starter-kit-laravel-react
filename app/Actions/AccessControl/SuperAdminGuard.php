<?php

namespace App\Actions\AccessControl;

use App\Models\User;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class SuperAdminGuard
{
    public const MESSAGE = 'El sistema debe conservar al menos un superadministrador.';

    /**
     * Execute an operation that may delete a user or revoke their super-admin role
     * under a shared transaction lock on the super-admin role row.
     *
     * @template T
     *
     * @param  Closure(): T  $operation
     * @return T
     */
    public function transaction(User $target, bool $retainsSuperAdmin, Closure $operation): mixed
    {
        return DB::transaction(function () use ($target, $retainsSuperAdmin, $operation) {
            if (! $retainsSuperAdmin) {
                $superAdminRole = $this->lockSuperAdminRole();

                if ($superAdminRole !== null && $this->isLastSuperAdmin($target, $superAdminRole)) {
                    throw new AuthorizationException(self::MESSAGE);
                }
            }

            return $operation();
        }, attempts: 5);
    }

    private function lockSuperAdminRole(): ?Role
    {
        $rolesTable = (string) (config('permission.table_names.roles') ?: 'roles');

        // SQLite ignores FOR UPDATE. Acquire the write lock before reading super-admin assignments.
        if (DB::connection()->getDriverName() === 'sqlite') {
            DB::table($rolesTable)
                ->where('guard_name', 'web')
                ->where('name', 'super-admin')
                ->update(['id' => DB::raw('id')]);
        }

        return Role::query()
            ->where('guard_name', 'web')
            ->where('name', 'super-admin')
            ->lockForUpdate()
            ->first();
    }

    private function isLastSuperAdmin(User $target, Role $superAdminRole): bool
    {
        $pivotTable = (string) (config('permission.table_names.model_has_roles') ?: 'model_has_roles');
        $roleKey = (string) (config('permission.column_names.role_pivot_key') ?: 'role_id');
        $modelKey = (string) (config('permission.column_names.model_morph_key') ?: 'model_id');
        $morphClass = $target->getMorphClass();

        $targetHasRole = DB::table($pivotTable)
            ->where($roleKey, $superAdminRole->getKey())
            ->where('model_type', $morphClass)
            ->where($modelKey, $target->getKey())
            ->exists();

        if (! $targetHasRole) {
            return false;
        }

        return ! DB::table($pivotTable)
            ->where($roleKey, $superAdminRole->getKey())
            ->where('model_type', $morphClass)
            ->where($modelKey, '!=', $target->getKey())
            ->exists();
    }
}
