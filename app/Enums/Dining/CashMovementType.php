<?php

namespace App\Enums\Dining;

enum CashMovementType: string
{
    case Opening = 'opening';
    case Closing = 'closing';
    case TicketCredit = 'ticket_credit';
    case CashPayment = 'cash_payment';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
