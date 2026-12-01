<?php

namespace App\Actions\AccessControl;

use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;

class DeletePermissionAction
{
    /**
     * Delete an existing permission.
     */
    public function handle(Permission $permission, bool $authorized = false): void
    {
        if (! $authorized) {
            Gate::authorize('delete', $permission);
        }

        $permission->delete();
    }
}
