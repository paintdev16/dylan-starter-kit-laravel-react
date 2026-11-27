<?php

namespace App\Actions\AccessControl;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class DeleteUserAction
{
    /**
     * Authorize, revoke API tokens, and delete the target user.
     */
    public function handle(User $user): void
    {
        Gate::authorize('delete', $user);

        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->delete();
        });
    }
}
