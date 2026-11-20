<?php

namespace App\Billing;

/**
 * The price shown before a generation is submitted. Output and reference-image tokens are exact, but text tokens are
 * only known to within ±15% of ceil(characters / 4) and reasoning tokens vary within a range set by quality. So we show
 * a likely price (estimated text tokens, mid-range reasoning) and a maximum (the most it can possibly cost), and hold
 * the maximum from the user's balance until the real cost is known.
 *
 * resources/js/lib/estimate.ts mirrors this so the form updates as the user types; this class is the one that counts.
 */
final class Estimator
{
    /**
     * @param  array  $pricing  the body of GET /v1/pricing
     * @return array{likely: int, max: int, min: int, provider_likely: int, provider_max: int, tokens: array}
     */
    public static function estimate(array $pricing, string $prompt, string $size, string $quality, int $referenceImages): array
    {
        $t = $pricing['tokens'];
        $rates = $pricing['rates'];
        $text = (int) ceil(mb_strlen($prompt) / $t['characters_per_text_token']);
        $variance = (int) round($t['text_token_variance'] * 10_000); // 0.15 → 1500 basis points, so no float maths below
        $textMin = intdiv($text * (10_000 - $variance), 10_000);
        $textMax = intdiv($text * (10_000 + $variance) + 9_999, 10_000); // rounded up: 100 → 115
        $image = $referenceImages * $t['per_reference_image'];
        $output = $t['output'][$quality][$size];
        ['min' => $reasonMin, 'max' => $reasonMax] = $t['reasoning'][$quality];

        $usage = fn (int $text, int $reasoning) => ['input_text_tokens' => $text, 'input_image_tokens' => $image, 'output_tokens' => $output, 'reasoning_tokens' => $reasoning];
        $min = Cost::provider($usage($textMin, $reasonMin), $rates);
        $likely = Cost::provider($usage($text, intdiv($reasonMin + $reasonMax, 2)), $rates);
        $max = Cost::provider($usage($textMax, $reasonMax), $rates);

        return [
            'min' => Cost::charge($min), 'likely' => Cost::charge($likely), 'max' => Cost::charge($max),
            'provider_likely' => $likely, 'provider_max' => $max,
            'tokens' => ['text' => [$textMin, $textMax], 'image' => $image, 'output' => $output, 'reasoning' => [$reasonMin, $reasonMax]],
        ];
    }
}
