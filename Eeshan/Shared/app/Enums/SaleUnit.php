<?php

namespace App\Enums;

enum SaleUnit: string
{
    case Kg = 'kg';
    case Bundle = 'bundle';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
