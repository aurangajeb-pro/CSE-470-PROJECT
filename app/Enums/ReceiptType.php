<?php

namespace App\Enums;

enum ReceiptType: string
{
    case Payment = 'payment';
    case Refund = 'refund';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
