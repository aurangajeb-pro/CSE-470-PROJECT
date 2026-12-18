<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Decimal-safe fixed-point arithmetic helper (no binary floating point).
 */
final class Decimal
{
    public const MONEY_SCALE = 2;
    public const QTY_SCALE = 3;
    private const INTERNAL_SCALE = 8;

    public static function normalize(string|int|float $value, int $scale = self::MONEY_SCALE): string
    {
        $str = trim((string) $value);
        if ($str === '' || ! preg_match('/^-?\d+(?:\.\d+)?$/', $str)) {
            throw new InvalidArgumentException("Invalid decimal value: {$str}");
        }

        return self::roundHalfUp($str, $scale);
    }

    public static function money(string|int|float $value): string
    {
        return self::normalize($value, self::MONEY_SCALE);
    }

    public static function qty(string|int|float $value): string
    {
        return self::normalize($value, self::QTY_SCALE);
    }

    public static function add(string|int|float $a, string|int|float $b, int $scale = self::MONEY_SCALE): string
    {
        $res = bcadd(self::normalize($a, self::INTERNAL_SCALE), self::normalize($b, self::INTERNAL_SCALE), self::INTERNAL_SCALE);

        return self::roundHalfUp($res, $scale);
    }

    public static function sub(string|int|float $a, string|int|float $b, int $scale = self::MONEY_SCALE): string
    {
        $res = bcsub(self::normalize($a, self::INTERNAL_SCALE), self::normalize($b, self::INTERNAL_SCALE), self::INTERNAL_SCALE);

        return self::roundHalfUp($res, $scale);
    }

    public static function mul(string|int|float $a, string|int|float $b, int $scale = self::MONEY_SCALE): string
    {
        $res = bcmul(self::normalize($a, self::INTERNAL_SCALE), self::normalize($b, self::INTERNAL_SCALE), self::INTERNAL_SCALE);

        return self::roundHalfUp($res, $scale);
    }

    public static function div(string|int|float $a, string|int|float $b, int $scale = self::MONEY_SCALE): string
    {
        $divisor = self::normalize($b, self::INTERNAL_SCALE);
        if (bccomp($divisor, '0', self::INTERNAL_SCALE) === 0) {
            throw new InvalidArgumentException('Division by zero in decimal calculation.');
        }

        $res = bcdiv(self::normalize($a, self::INTERNAL_SCALE), $divisor, self::INTERNAL_SCALE);

        return self::roundHalfUp($res, $scale);
    }

    public static function floorDiv(string|int|float $a, string|int|float $b): int
    {
        $divisor = self::normalize($b, self::INTERNAL_SCALE);
        if (bccomp($divisor, '0', self::INTERNAL_SCALE) <= 0) {
            throw new InvalidArgumentException('Divisor must be positive.');
        }

        $quotient = bcdiv(self::normalize($a, self::INTERNAL_SCALE), $divisor, 0);

        return (int) $quotient;
    }

    public static function comp(string|int|float $a, string|int|float $b, int $scale = self::INTERNAL_SCALE): int
    {
        return bccomp(self::normalize($a, $scale), self::normalize($b, $scale), $scale);
    }

    public static function isZero(string|int|float $a, int $scale = self::INTERNAL_SCALE): bool
    {
        return self::comp($a, '0', $scale) === 0;
    }

    public static function isPositive(string|int|float $a, int $scale = self::INTERNAL_SCALE): bool
    {
        return self::comp($a, '0', $scale) > 0;
    }

    public static function isNonNegative(string|int|float $a, int $scale = self::INTERNAL_SCALE): bool
    {
        return self::comp($a, '0', $scale) >= 0;
    }

    public static function isWholeNumber(string|int|float $a): bool
    {
        return preg_match('/^-?\d+(?:\.0+)?$/D', trim((string) $a)) === 1;
    }

    public static function roundHalfUp(string $value, int $scale): string
    {
        $negative = str_starts_with($value, '-');
        $abs = ltrim($value, '-');

        if (! str_contains($abs, '.')) {
            $abs .= '.0';
        }

        [$intPart, $fracPart] = explode('.', $abs, 2);
        $padded = str_pad($fracPart, $scale + 1, '0');
        $kept = substr($padded, 0, $scale);
        $nextDigit = (int) $padded[$scale];

        $truncated = $scale === 0 ? $intPart : "{$intPart}.{$kept}";

        if ($nextDigit >= 5) {
            $increment = $scale === 0 ? '1' : '0.'.str_repeat('0', $scale - 1).'1';
            $truncated = bcadd($truncated, $increment, $scale);
        }

        if ($negative && bccomp($truncated, '0', $scale) !== 0) {
            return '-'.$truncated;
        }

        return $truncated;
    }
}
