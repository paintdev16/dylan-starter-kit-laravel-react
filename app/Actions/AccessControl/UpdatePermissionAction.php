<?php

namespace App\Actions\AccessControl;

use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;

class UpdatePermissionAction
{
    /**
     * Update an existing permission.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(Permission $permission, array $data, bool $authorized = false): Permission
    {
        if (! $authorized) {
            Gate::authorize('update', [$permission, $data['name'] ?? null]);
        }

        $permission->update($data);

        return $permission->fresh() ?? $permission;
    }
}
