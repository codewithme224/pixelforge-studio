<?php

namespace App\Billing;

use App\Support\Nano;

/**
 * Turning Pixelforge token usage into money. Pixelforge never returns a price, so this is the one place we work it out:
 * tokens × the generation's rates (US dollars per 1M tokens), then our markup on top.
 */
final class Cost
{
    public const TOKEN_TYPES = ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'];

    /**
     * What Pixelforge charges for this usage, in nanodollars.
     *
     * @param  array<string, int>  $usage  token counts keyed like TOKEN_TYPES
     * @param  array<string, string>  $rates  dollars per 1M tokens as exact decimal strings ("12.50")
     */
    public static function provider(array $usage, array $rates): int
    {
        // Σ tokens × (nanodollars per 1M tokens), then ÷ 1M. With rates of up to three decimal places this division is
        // always exact (12.50 USD/1M = 12,500 nano per token). If Pixelforge ever published a finer rate, the remainder
        // is rounded half up to the nearest nanodollar, the precision Pixelforge itself reports costs in.
        $perMillion = 0;
        foreach (self::TOKEN_TYPES as $type) {
            $perMillion += (int) ($usage[$type] ?? 0) * Nano::fromDecimal((string) ($rates[$type] ?? '0'));
        }

        return intdiv($perMillion + 500_000, 1_000_000);
    }

    /**
     * What the user pays: the provider cost plus our markup, rounded UP to the nearest nanodollar so a fraction of a
     * nanodollar is never lost on our side (at most $0.000000001 per generation in the user's disfavour).
     */
    public static function charge(int $providerNano, ?int $markupPercent = null): int
    {
        $markup = $markupPercent ?? (int) config('services.pixelforge.markup_percent', 25);

        return intdiv($providerNano * (100 + $markup) + 99, 100);
    }
}
