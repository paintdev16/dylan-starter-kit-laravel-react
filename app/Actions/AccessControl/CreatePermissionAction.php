<?php

namespace App\Actions\AccessControl;

use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Permission;

class CreatePermissionAction
{
    /**
     * Create a new web guard permission.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data, bool $authorized = false): Permission
    {
        if (! $authorized) {
            Gate::authorize('create', Permission::class);
        }

        return Permission::query()->create([
            'name' => $data['name'],
            'display_name' => $data['display_name'] ?? null,
            'description' => $data['description'] ?? null,
            'guard_name' => 'web',
        ]);
    }
}
