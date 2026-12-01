<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RevokeUserSessionsAction
{
    /**
     * Revoke Sanctum tokens, database sessions, and optionally rotate the remember token.
     */
    public function handle(
        User $user,
        ?int $exceptTokenId = null,
        ?string $exceptSessionId = null,
        bool $rotateRememberToken = true,
    ): void {
        $tokensQuery = $user->tokens();

        if ($exceptTokenId !== null) {
            $tokensQuery->whereKeyNot($exceptTokenId);
        }

        $tokensQuery->delete();

        if ($rotateRememberToken && $user->exists) {
            $user->forceFill([
                'remember_token' => Str::random(60),
            ])->saveQuietly();
        }

        if (config('session.driver') === 'database') {
            $connection = config('session.connection');
            $table = config('session.table');

            $sessionsQuery = DB::connection(is_string($connection) ? $connection : null)
                ->table(is_string($table) && $table !== '' ? $table : 'sessions')
                ->where('user_id', $user->getKey());

            if ($exceptSessionId !== null && $exceptSessionId !== '') {
                $sessionsQuery->where('id', '!=', $exceptSessionId);
            }

            $sessionsQuery->delete();
        }
    }
}
