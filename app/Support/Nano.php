<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Money as whole nanodollars (1 USD = 1,000,000,000). Pixelforge reports exact decimal strings with up to nine
 * decimal places ("0.046125000"), so every amount fits in an integer and no arithmetic ever rounds or drifts.
 */
final class Nano
{
    public const PER_DOLLAR = 1_000_000_000;

    /** "12.50" or "0.046125000" → 12500000000 / 46125000. Refuses anything that isn't an exact decimal. */
    public static function fromDecimal(string $amount): int
    {
        if (! preg_match('/^(-)?(\d+)(?:\.(\d{1,9}))?$/', trim($amount), $m)) {
            throw new InvalidArgumentException("Not an exact dollar amount: {$amount}");
        }
        $nano = (int) $m[2] * self::PER_DOLLAR + (int) str_pad($m[3] ?? '', 9, '0');

        return ($m[1] ?? '') === '-' ? -$nano : $nano;
    }

    /** 46125000 → "0.046125000", the same format Pixelforge uses. */
    public static function toDecimal(int $nano): string
    {
        $sign = $nano < 0 ? '-' : '';
        $abs = abs($nano);

        return $sign.intdiv($abs, self::PER_DOLLAR).'.'.str_pad((string) ($abs % self::PER_DOLLAR), 9, '0', STR_PAD_LEFT);
    }

    /** Whole dollars → nanodollars (for credit packs). */
    public static function dollars(int $dollars): int
    {
        return $dollars * self::PER_DOLLAR;
    }
}
