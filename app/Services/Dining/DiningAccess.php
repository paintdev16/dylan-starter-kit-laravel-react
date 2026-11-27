<?php

namespace App\Services\Dining;

use App\Models\User;

class DiningAccess
{
    public static function allows(User $user, string ...$permissions): bool
    {
        return $user->hasAnyRole(['super-admin', 'admin']) || $user->canAny(['manage.access', ...$permissions]);
    }
}
