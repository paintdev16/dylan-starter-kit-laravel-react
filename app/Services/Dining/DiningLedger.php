<?php

namespace App\Services\Dining;

use App\Models\Attendance;
use App\Models\CashMovement;
use App\Models\CashSession;
use App\Models\DiningSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DiningLedger
{
    public const TIMEZONE = 'America/Lima';

    public const MAX_PRICE_CENTS = 100_000_000;

    public const MAX_QUANTITY = 1_000_000;

    public const MAX_TICKETS = 4_294_967_295;

    public static function now(): CarbonImmutable
    {
        return Date::now(self::TIMEZONE)->toImmutable();
    }

    public function settings(): DiningSetting
    {
        return DiningSetting::query()->findOrFail(1);
    }

    public function openSession(): ?CashSession
    {
        return CashSession::query()->where('open_slot', 0)->first();
    }

    /**
     * @template T
     *
     * @param  Closure(DiningSetting): T  $operation
     * @return T
     */
    public function write(Closure $operation, bool $lockSettings = true): mixed
    {
        return DB::transaction(function () use ($operation, $lockSettings) {
            if ($lockSettings) {
                // SQLite ignores FOR UPDATE. Acquire the write lock before reading the ledger.
                if (DB::connection()->getDriverName() === 'sqlite') {
                    DB::table('dining_settings')->where('id', 1)->update(['id' => DB::raw('id')]);
                }

                $settings = DiningSetting::query()->lockForUpdate()->findOrFail(1);
            } else {
                $settings = DiningSetting::query()->findOrFail(1);
            }

            return $operation($settings);
        }, attempts: 5);
    }

    public function recordMovement(
        CashSession $session,
        User $operator,
        CarbonImmutable $now,
        string $type,
        string $description,
        int $amount,
        ?Attendance $attendance = null,
    ): CashMovement {
        $movement = CashMovement::query()->create([
            'code' => (string) Str::uuid(),
            'cash_session_id' => $session->id,
            'attendance_id' => $attendance?->id,
            'pensioner_id' => $attendance?->pensioner_id,
            'pensioner_name' => $attendance?->pensioner_name,
            'operator_id' => $operator->id,
            'operator_name' => $operator->name,
            'type' => $type,
            'description' => $description,
            'amount_cents' => $amount,
            'ticket_count' => $attendance?->tickets_count,
            'ticket_unit_cents' => $attendance?->ticket_unit_cents,
            'consumption_cents' => $attendance?->consumption_cents,
            'resulting_balance_cents' => $attendance?->balance_after_cents,
            'service_date' => $now->toDateString(),
            'recorded_at' => $now->utc(),
        ]);
        $movement->update(['code' => 'MOV-'.$movement->id]);

        return $movement;
    }
}
