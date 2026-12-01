<?php

namespace App\Services\Dining;

use App\Models\User;

class DiningAccess
{
    public static function canViewFingerprint(User $user): bool
    {
        return self::allows($user, 'pensioners.view', 'pensioners.manage', 'biometrics.enroll', 'identification.use');
    }

    public static function allows(User $user, string ...$permissions): bool
    {
        if ($user->hasAnyRole(['super-admin', 'admin'])) {
            return true;
        }

        if ($permissions === []) {
            return false;
        }

        return $user->canAny($permissions);
    }
}
