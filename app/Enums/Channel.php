<?php

namespace App\Enums;

enum Channel: string
{
    case B2b = 'b2b';
    case B2c = 'b2c';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
