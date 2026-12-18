<?php

namespace App\Enums;

enum RoleName: string
{
    case Supplier = 'supplier';
    case BulkBuyer = 'bulk_buyer';
    case SmallLotBuyer = 'small_lot_buyer';
    case Admin = 'admin';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function selfAssignable(): array
    {
        return [
            self::Supplier->value,
            self::BulkBuyer->value,
            self::SmallLotBuyer->value,
        ];
    }
}
