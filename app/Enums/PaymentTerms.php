<?php

namespace App\Enums;

enum PaymentTerms: string
{
    case FullAdvance = 'full_advance';
    case PartialAdvance = 'partial_advance';
    case OnDelivery = 'on_delivery';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
