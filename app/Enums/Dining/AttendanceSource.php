<?php

namespace App\Enums\Dining;

enum AttendanceSource: string
{
    case GlobalSearch = 'global_search';
    case ManualSearch = 'manual_search';
    case BiometricMatch = 'biometric_match';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
