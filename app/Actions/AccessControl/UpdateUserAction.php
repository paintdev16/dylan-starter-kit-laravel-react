<?php

namespace App\Actions\AccessControl;

use App\Actions\Auth\RevokeUserSessionsAction;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Spatie\Permission\Models\Role;

class UpdateUserAction
{
    public function __construct(
        private RevokeUserSessionsAction $revokeUserSessions,
        private SuperAdminGuard $superAdminGuard,
    ) {}

    /**
     * Update an existing user's details and sync their roles.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(User $user, array $data, bool $authorized = false): User
    {
        if (! $authorized) {
            Gate::authorize('update', [$user, $data['roles'] ?? null]);
        }

        $roleIds = is_array($data['roles'] ?? null) ? $data['roles'] : [];
        $roles = Role::query()->where('guard_name', 'web')->whereIn('id', $roleIds)->get();
        $retainsSuperAdmin = $roles->contains('name', 'super-admin');

        return $this->superAdminGuard->transaction($user, $retainsSuperAdmin, function () use ($user, $data, $roles): User {
            $user->fill([
                'name' => $data['name'],
                'email' => $data['email'],
            ]);

            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }

            $user->save();

            $user->syncRoles($roles);
            $user->unsetRelation('roles');

            if (! $user->canSignIn()) {
                $this->revokeUserSessions->handle($user);
            }

            return $user;
        });
    }
}
