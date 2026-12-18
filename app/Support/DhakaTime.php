<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * UTC storage / Asia/Dhaka display timezone helper.
 */
final class DhakaTime
{
    public static function timezone(): string
    {
        return (string) config('jhutledger.display_timezone', 'Asia/Dhaka');
    }

    public static function format(?CarbonInterface $dt, string $format = 'd M Y, h:i A'): string
    {
        if ($dt === null) {
            return '—';
        }

        return $dt->copy()->setTimezone(self::timezone())->format($format).' BDT';
    }

    public static function formatDate(?CarbonInterface $dt, string $format = 'd M Y'): string
    {
        if ($dt === null) {
            return '—';
        }

        return $dt->copy()->setTimezone(self::timezone())->format($format);
    }

    /**
     * Interpret a chosen date (Y-m-d) as end of Dhaka day (23:59:59 Asia/Dhaka) and store UTC.
     */
    public static function endOfDhakaDayUtc(string $dateString): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d H:i:s', trim($dateString).' 23:59:59', self::timezone())
            ->setTimezone('UTC');
    }

    public static function toDhakaDateInput(?CarbonInterface $dt): string
    {
        if ($dt === null) {
            return '';
        }

        return $dt->copy()->setTimezone(self::timezone())->format('Y-m-d');
    }

    /** @return array{?CarbonImmutable, ?CarbonImmutable} */
    public static function reportingBounds(array $filters): array
    {
        $from = isset($filters['date_from'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['date_from'], self::timezone())->utc()
            : null;
        $until = isset($filters['date_to'])
            ? CarbonImmutable::createFromFormat('!Y-m-d', $filters['date_to'], self::timezone())->addDay()->utc()
            : null;

        return [$from, $until];
    }
}
