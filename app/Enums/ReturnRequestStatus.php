<?php

namespace App\Enums;

enum ReturnRequestStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Received = 'received';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
