<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'user_id',
    'dni',
    'full_name',
    'phone',
    'active',
    'fingerprint_enrolled',
    'temporary_profile',
])]
class Pensioner extends Model
{
    public const MAX_ID = 4_294_967_295;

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

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Attendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /** @return HasMany<CashMovement, $this> */
    public function cashMovements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }
}
