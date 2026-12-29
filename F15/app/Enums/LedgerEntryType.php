<?php

namespace App\Enums;

enum LedgerEntryType: string
{
    case Charge = 'charge';
    case Payment = 'payment';
    case Credit = 'credit';
    case Refund = 'refund';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
