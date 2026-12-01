<?php

namespace App\Actions\AccessControl;

use App\Actions\Auth\RevokeUserSessionsAction;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

class DeleteUserAction
{
    public function __construct(
        private RevokeUserSessionsAction $revokeUserSessions,
        private SuperAdminGuard $superAdminGuard,
    ) {}

    /**
     * Authorize, revoke API tokens and sessions, and delete the target user.
     */
    public function handle(User $user): void
    {
        Gate::authorize('delete', $user);

        $this->superAdminGuard->transaction($user, retainsSuperAdmin: false, operation: function () use ($user): void {
            $this->revokeUserSessions->handle($user, rotateRememberToken: false);
            $user->delete();
        });
    }
}
