<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Pensioner extends Model
{
    public const MAX_ID = 4_294_967_295;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saving(function (Pensioner $pensioner): void {
            if ($pensioner->isDirty('full_name')) {
                $pensioner->search_name = self::normalizeName($pensioner->full_name);
            }
        });
    }

    public static function normalizeName(string $name): string
    {
        return strtr(mb_strtolower($name), [
            'á' => 'a', 'à' => 'a', 'ä' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u',
        ]);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'user_id' => 'integer',
            'active' => 'boolean',
            'fingerprint_enrolled' => 'boolean',
            'temporary_profile' => 'boolean',
            'balance_cents' => 'integer',
            'tickets_balance' => 'integer',
        ];
    }

    public static function codeFor(int $id): string
    {
        return 'P-'.$id;
    }
}
