<?php

namespace App\Enums\Dining;

enum MealType: string
{
    case Breakfast = 'breakfast';
    case Lunch = 'lunch';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
