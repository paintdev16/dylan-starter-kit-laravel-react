<?php

namespace App\Services\Dining;

use App\Models\CashAudit;
use App\Models\CashSession;
use App\Models\DiningSetting;
use App\Models\User;

class CashLedger
{
    public function __construct(private DiningLedger $ledger) {}

    public function open(User $operator, int $cash): CashSession
    {
        return $this->ledger->write(function () use ($operator, $cash): CashSession {
            abort_if($this->ledger->openSession() !== null, 409, 'Ya hay un turno de Caja abierto.');

            $now = DiningLedger::now();
            $session = CashSession::query()->create([
                'open_slot' => 0,
                'status' => 'open',
                'opened_by' => $operator->id,
                'opened_by_name' => $operator->name,
                'opened_at' => $now->utc(),
                'opening_cash_cents' => $cash,
                'expected_cash_cents' => $cash,
            ]);
            $this->ledger->recordMovement($session, $operator, $now, 'opening', 'Apertura de caja · Turno #'.$session->id, $cash);

            DiningVersions::advance(DiningVersions::CASH);

            return $session->refresh()->load('lastAudit')->loadCount('movements');
        });
    }

    /** @return array{CashSession, CashAudit} */
    public function audit(User $operator, ?int $countedTickets, int $countedCash, bool $close = false): array
    {
        return $this->ledger->write(function (DiningSetting $settings) use ($operator, $countedTickets, $countedCash, $close): array {
            $session = $this->ledger->openSession();
            abort_if($session === null, 409, 'La Caja está cerrada.');

            $now = DiningLedger::now();
            $count = $countedTickets ?? $session->expected_tickets;
            $countedAmount = $count * $settings->ticket_value_cents;
            $audit = CashAudit::query()->create([
                'cash_session_id' => $session->id,
                'operator_id' => $operator->id,
                'operator_name' => $operator->name,
                'audited_at' => $now->utc(),
                'is_final' => $close,
                'expected_tickets' => $session->expected_tickets,
                'counted_tickets' => $count,
                'expected_ticket_amount_cents' => $session->expected_ticket_amount_cents,
                'counted_ticket_amount_cents' => $countedAmount,
                'ticket_unit_cents' => $settings->ticket_value_cents,
                'expected_cash_cents' => $session->expected_cash_cents,
                'counted_cash_cents' => $countedCash,
                'ticket_diff' => $count - $session->expected_tickets,
                'ticket_amount_diff_cents' => $countedAmount - $session->expected_ticket_amount_cents,
                'cash_diff_cents' => $countedCash - $session->expected_cash_cents,
            ]);

            if ($close) {
                $session->update([
                    'open_slot' => $session->id,
                    'status' => 'closed',
                    'closed_by' => $operator->id,
                    'closed_by_name' => $operator->name,
                    'closed_at' => $now->utc(),
                ]);
                $this->ledger->recordMovement(
                    $session, $operator, $now, 'closing', 'Cierre y arqueo de caja · Turno #'.$session->id, $session->expected_cash_cents,
                );
            }

            DiningVersions::advance(DiningVersions::CASH);

            return [$session->setRelation('lastAudit', $audit)->loadCount('movements'), $audit];
        });
    }

    /** @param array{ticket_value_cents?: int, breakfast_price_cents?: int, lunch_price_cents?: int} $prices */
    public function updatePrices(User $operator, array $prices): DiningSetting
    {
        return $this->ledger->write(function (DiningSetting $settings) use ($operator, $prices): DiningSetting {
            $settings->update([...$prices, 'updated_by' => $operator->id]);
            if ($settings->wasChanged('ticket_value_cents')) {
                DiningVersions::advance(DiningVersions::CASH);
            }

            return $settings;
        });
    }
}
