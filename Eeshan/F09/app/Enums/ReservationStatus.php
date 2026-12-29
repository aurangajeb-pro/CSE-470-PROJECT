<?php

namespace App\Enums;

enum ReservationStatus: string
{
    case Reserved = 'reserved';
    case Consumed = 'consumed';
    case Released = 'released';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
