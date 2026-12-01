<?php

namespace App\Services\Dining;

use App\Enums\Dining\AttendanceSource;
use App\Enums\Dining\CashMovementType;
use App\Enums\Dining\MealType;
use App\Enums\Dining\MenuType;
use App\Exceptions\DiningConflictException;
use App\Models\Attendance;
use App\Models\DiningSetting;
use App\Models\Pensioner;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type Item array{meal: string, menu_type: string, portions: int, unit_price_cents: ?int, dish_name?: ?string}
 */
class RegisterAttendance
{
    public const EXTRA_SURCHARGE_THRESHOLD_PORTIONS = 2;

    public const EXTRA_SURCHARGE_UNIT_CENTS = 100;

    public function __construct(private DiningLedger $ledger) {}

    /**
     * @param  list<Item>  $items
     * @return array{Attendance, bool}
     */
    public function confirm(
        User $operator,
        string $key,
        int $pensionerId,
        string $source,
        array $items,
        int $tickets,
        ?string $pickup,
        int $extraSurchargeCents = 0,
    ): array {
        $normalizedItems = array_map(static fn (array $item): array => [
            'meal' => $item['meal'],
            'menu_type' => $item['menu_type'],
            'portions' => $item['portions'],
            'unit_price_cents' => $item['unit_price_cents'],
            'dish_name' => $item['dish_name'] ?? null,
        ], $items);

        $hash = hash('sha256', json_encode([$pensionerId, $source, $normalizedItems, $tickets, $pickup, $extraSurchargeCents], JSON_THROW_ON_ERROR));

        try {
            return $this->ledger->write(function (DiningSetting $settings) use ($operator, $key, $pensionerId, $source, $items, $tickets, $pickup, $extraSurchargeCents, $hash): array {
                $existing = Attendance::query()->where('idempotency_key', $key)->first();
                if ($existing !== null) {
                    return $this->resolveExisting($existing, $operator, $hash);
                }

                if ($source === AttendanceSource::BiometricMatch->value) {
                    abort_unless(DiningAccess::allows($operator, 'identification.use'), 403);
                }

                $pensioner = Pensioner::query()->lockForUpdate()->findOrFail($pensionerId);
                if (! $pensioner->active) {
                    throw ValidationException::withMessages(['pensioner_id' => 'El pensionista está inactivo.']);
                }
                if ($items === [] && $tickets === 0) {
                    throw ValidationException::withMessages(['items' => 'Agrega al menos un consumo o un ticket físico.']);
                }

                $totalPortions = array_sum(array_column($items, 'portions'));
                if ($extraSurchargeCents < 0 || ($extraSurchargeCents > 0 && ($totalPortions <= self::EXTRA_SURCHARGE_THRESHOLD_PORTIONS
                    || $extraSurchargeCents !== ($totalPortions - self::EXTRA_SURCHARGE_THRESHOLD_PORTIONS) * self::EXTRA_SURCHARGE_UNIT_CENTS))) {
                    throw ValidationException::withMessages([
                        'extra_surcharge_cents' => 'El recargo por cantidad debe ser de S/ 1.00 por cada ración a partir de la tercera.',
                    ]);
                }

                $session = $this->ledger->openSession();
                if ($tickets > 0 && $session === null) {
                    throw new DiningConflictException('Abre Caja antes de recibir tickets.', 'attendance');
                }

                $details = $this->priceItems($settings, $items);
                $itemsSubtotal = array_sum(array_column($details, 'subtotal_cents'));
                if ($itemsSubtotal > PHP_INT_MAX - $extraSurchargeCents) {
                    throw ValidationException::withMessages(['items' => 'El consumo excede el límite permitido.']);
                }
                $consumption = $itemsSubtotal + $extraSurchargeCents;
                $credit = $tickets * $settings->ticket_value_cents;
                $before = $pensioner->balance_cents;
                $delta = $credit - $consumption;
                if (($delta > 0 && $before > PHP_INT_MAX - $delta) || ($delta < 0 && $before < -PHP_INT_MAX - $delta)) {
                    throw ValidationException::withMessages(['items' => 'El saldo excede el límite permitido.']);
                }
                $balance = $before + $delta;
                if ($pensioner->tickets_balance + $tickets > DiningLedger::MAX_TICKETS
                    || ($session !== null && $session->expected_tickets + $tickets > DiningLedger::MAX_TICKETS)) {
                    throw ValidationException::withMessages(['tickets_count' => 'La cantidad acumulada de tickets excede el límite permitido.']);
                }

                $now = DiningLedger::now();
                $attendance = Attendance::query()->create([
                    'idempotency_key' => $key,
                    'request_hash' => $hash,
                    'pensioner_id' => $pensionerId,
                    'pensioner_name' => $pensioner->full_name,
                    'operator_id' => $operator->id,
                    'operator_name' => $operator->name,
                    'cash_session_id' => $session?->id,
                    'source' => $source,
                    'picked_up_by' => $items === [] ? null : $pickup,
                    'breakfasts' => $this->portions($details, MealType::Breakfast->value),
                    'lunches' => $this->portions($details, MealType::Lunch->value),
                    'consumption_cents' => $consumption,
                    'extra_surcharge_cents' => $extraSurchargeCents,
                    'tickets_count' => $tickets,
                    'ticket_unit_cents' => $settings->ticket_value_cents,
                    'ticket_amount_cents' => $credit,
                    'balance_before_cents' => $pensioner->balance_cents,
                    'balance_after_cents' => $balance,
                    'service_date' => $now->toDateString(),
                    'recorded_at' => $now->utc(),
                ]);
                $attendance->items()->createMany($details);
                $pensioner->forceFill([
                    'balance_cents' => $balance,
                    'tickets_balance' => $pensioner->tickets_balance + $tickets,
                ])->save();

                if ($session !== null && $tickets > 0) {
                    $session->incrementEach([
                        'expected_tickets' => $tickets,
                        'expected_ticket_amount_cents' => $credit,
                    ]);
                    $this->ledger->recordMovement(
                        $session, $operator, $now, CashMovementType::TicketCredit->value, 'Abono por tickets · '.$pensioner->full_name, $credit, $attendance,
                    );
                }

                $changed = [DiningVersions::PENSIONERS, DiningVersions::ATTENDANCES];
                if ($tickets > 0) {
                    $changed[] = DiningVersions::CASH;
                }
                DiningVersions::advance(...$changed);

                return [$attendance->load(['items', 'ticketMovement']), true];
            }, lockSettings: $tickets > 0);
        } catch (UniqueConstraintViolationException $exception) {
            $existing = Attendance::query()->where('idempotency_key', $key)->first();
            if ($existing === null) {
                throw $exception;
            }

            return $this->resolveExisting($existing, $operator, $hash);
        }
    }

    /** @return array{Attendance, bool} */
    private function resolveExisting(Attendance $existing, User $operator, string $hash): array
    {
        if ($existing->operator_id !== $operator->id || ! hash_equals($existing->request_hash, $hash)) {
            throw new DiningConflictException('La clave de idempotencia ya pertenece a otra solicitud.', 'attendance');
        }

        return [$existing->load(['items', 'ticketMovement']), false];
    }

    /**
     * @param  list<Item>  $items
     * @return list<array{meal: string, menu_type: string, dish_name: ?string, portions: int, unit_price_cents: int, subtotal_cents: int}>
     */
    private function priceItems(DiningSetting $settings, array $items): array
    {
        $details = [];
        foreach ($items as $item) {
            $price = $item['menu_type'] === MenuType::Special->value
                ? $item['unit_price_cents']
                : ($item['meal'] === MealType::Breakfast->value ? $settings->breakfast_price_cents : $settings->lunch_price_cents);
            if ($price === null || $price < 1 || $price > DiningLedger::MAX_PRICE_CENTS) {
                throw ValidationException::withMessages(['items' => 'El precio unitario del consumo no es válido.']);
            }

            $details[] = [
                'meal' => $item['meal'],
                'menu_type' => $item['menu_type'],
                'dish_name' => $item['menu_type'] === MenuType::Special->value ? ($item['dish_name'] ?? null) : null,
                'portions' => $item['portions'],
                'unit_price_cents' => $price,
                'subtotal_cents' => $item['portions'] * $price,
            ];
        }

        return $details;
    }

    /** @param list<array{meal: string, portions: int}> $details */
    private function portions(array $details, string $meal): int
    {
        return array_sum(array_column(array_filter($details, fn (array $detail): bool => $detail['meal'] === $meal), 'portions'));
    }
}
