<?php

namespace App\Enums;

enum StockMovementType: string
{
    case Allocate = 'allocate';
    case Deallocate = 'deallocate';
    case Reserve = 'reserve';
    case Release = 'release';
    case Dispatch = 'dispatch';
    case Return = 'return';
    case AdjustIn = 'adjust_in';
    case AdjustOut = 'adjust_out';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
