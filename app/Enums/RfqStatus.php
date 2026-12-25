<?php

namespace App\Enums;

enum RfqStatus: string
{
    case Open = 'open';
    case Converted = 'converted';
    case Cancelled = 'cancelled';
    case Expired = 'expired';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
