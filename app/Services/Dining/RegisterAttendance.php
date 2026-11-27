<?php

namespace App\Services\Dining;

use App\Models\Attendance;
use App\Models\DiningSetting;
use App\Models\Pensioner;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * @phpstan-type Item array{meal: string, menu_type: string, portions: int, unit_price_cents: ?int}
 */
class RegisterAttendance
{
    public function __construct(private DiningLedger $ledger) {}

    /**
     * @param  list<Item>  $items
     * @return array{Attendance, bool}
     */
    public function confirm(User $operator, string $key, int $pensionerId, string $source, array $items, int $tickets, ?string $pickup): array
    {
        $hash = hash('sha256', json_encode([$pensionerId, $source, $items, $tickets, $pickup], JSON_THROW_ON_ERROR));

        return $this->ledger->write(function (DiningSetting $settings) use ($operator, $key, $pensionerId, $source, $items, $tickets, $pickup, $hash): array {
            $existing = Attendance::query()->where('idempotency_key', $key)->first();
            if ($existing !== null) {
                abort_unless(
                    $existing->operator_id === $operator->id && hash_equals($existing->request_hash, $hash),
                    409,
                    'La clave de idempotencia ya pertenece a otra solicitud.',
                );

                return [$existing->load(['items', 'ticketMovement']), false];
            }

            if ($source === 'biometric_match') {
                abort_unless(DiningAccess::allows($operator, 'identification.use'), 403);
            }

            $pensioner = Pensioner::query()->lockForUpdate()->findOrFail($pensionerId);
            if (! $pensioner->active) {
                throw ValidationException::withMessages(['pensioner_id' => 'El pensionista está inactivo.']);
            }
            if ($items === [] && $tickets === 0) {
                throw ValidationException::withMessages(['items' => 'Agrega al menos un consumo o un ticket físico.']);
            }

            $session = $this->ledger->openSession();
            if ($tickets > 0 && $session === null) {
                abort(409, 'Abre Caja antes de recibir tickets.');
            }

            $details = $this->priceItems($settings, $items);
            $consumption = array_sum(array_column($details, 'subtotal_cents'));
            $credit = $tickets * $settings->ticket_value_cents;
            $before = $pensioner->balance_cents;
            $delta = $credit - $consumption;
            if (($delta > 0 && $before > PHP_INT_MAX - $delta) || ($delta < 0 && $before < -PHP_INT_MAX - $delta)) {
                throw ValidationException::withMessages(['items' => 'El saldo excede el límite permitido.']);
            }
            $balance = $before + $delta;
            if ($pensioner->tickets_balance + $tickets > Pensioner::MAX_ID
                || ($session !== null && $session->expected_tickets + $tickets > Pensioner::MAX_ID)) {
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
                'breakfasts' => $this->portions($details, 'breakfast'),
                'lunches' => $this->portions($details, 'lunch'),
                'consumption_cents' => $consumption,
                'tickets_count' => $tickets,
                'ticket_unit_cents' => $settings->ticket_value_cents,
                'ticket_amount_cents' => $credit,
                'balance_before_cents' => $pensioner->balance_cents,
                'balance_after_cents' => $balance,
                'service_date' => $now->toDateString(),
                'recorded_at' => $now->utc(),
            ]);
            $attendance->items()->createMany($details);
            $pensioner->update([
                'balance_cents' => $balance,
                'tickets_balance' => $pensioner->tickets_balance + $tickets,
            ]);

            if ($session !== null && $tickets > 0) {
                $session->incrementEach([
                    'expected_tickets' => $tickets,
                    'expected_ticket_amount_cents' => $credit,
                ]);
                $this->ledger->recordMovement(
                    $session, $operator, $now, 'ticket_credit', 'Abono por tickets · '.$pensioner->full_name, $credit, $attendance,
                );
            }

            $changed = [DiningVersions::PENSIONERS, DiningVersions::ATTENDANCES];
            if ($tickets > 0) {
                $changed[] = DiningVersions::CASH;
            }
            DiningVersions::advance(...$changed);

            return [$attendance->load(['items', 'ticketMovement']), true];
        });
    }

    /**
     * @param  list<Item>  $items
     * @return list<array{meal: string, menu_type: string, portions: int, unit_price_cents: int, subtotal_cents: int}>
     */
    private function priceItems(DiningSetting $settings, array $items): array
    {
        $details = [];
        foreach ($items as $item) {
            $price = $item['menu_type'] === 'special'
                ? $item['unit_price_cents']
                : ($item['meal'] === 'breakfast' ? $settings->breakfast_price_cents : $settings->lunch_price_cents);
            if ($price === null || $price < 1 || $price > DiningLedger::MAX_PRICE_CENTS) {
                throw ValidationException::withMessages(['items' => 'El precio unitario del consumo no es válido.']);
            }

            $details[] = [
                ...$item,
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
