<?php

namespace App\Enums\Dining;

enum MenuType: string
{
    case Economic = 'economic';
    case Special = 'special';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
