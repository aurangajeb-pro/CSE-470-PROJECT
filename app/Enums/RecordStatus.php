<?php

namespace App\Enums;

enum RecordStatus: string
{
    case Active = 'active';
    case Archived = 'archived';

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
