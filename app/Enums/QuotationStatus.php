<?php

namespace App\Enums;

enum QuotationStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Superseded = 'superseded';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    case Converted = 'converted';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
