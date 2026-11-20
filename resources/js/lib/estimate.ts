// Mirrors App\Billing\Estimator so the price updates as the user types. The server recomputes it on submit and that's
// the figure that's held and stored; this is only for display. All maths is in integers (nanodollars, basis points).

export type Pricing = {
    rates: Record<TokenType, string>;
    tokens: {
        characters_per_text_token: number;
        text_token_variance: number;
        per_reference_image: number;
        output: Record<string, Record<string, number>>;
        reasoning: Record<string, { min: number; max: number }>;
    };
};

export type TokenType = 'input_text_tokens' | 'input_image_tokens' | 'output_tokens' | 'reasoning_tokens';

export type Estimate = {
    min: number;
    likely: number;
    max: number;
    tokens: { text: [number, number]; image: number; output: number; reasoning: [number, number] };
};

const MARKUP_PERCENT = 25;

/** "12.50" dollars → 12_500_000_000 nanodollars, without going through a float. */
function nano(decimal: string): number {
    const [whole, fraction = ''] = decimal.split('.');

    return Number(whole) * 1e9 + Number(fraction.padEnd(9, '0').slice(0, 9));
}

function providerCost(tokens: Record<TokenType, number>, rates: Pricing['rates']): number {
    let perMillion = 0;

    for (const type of Object.keys(tokens) as TokenType[]) {
        perMillion += tokens[type] * nano(rates[type]);
    }

    return Math.floor((perMillion + 500_000) / 1_000_000);
}

function charge(provider: number): number {
    return Math.floor((provider * (100 + MARKUP_PERCENT) + 99) / 100);
}

export function estimate(pricing: Pricing, prompt: string, size: string, quality: string, referenceImages: number): Estimate {
    const t = pricing.tokens;
    const text = Math.ceil([...prompt].length / t.characters_per_text_token); // code points, like PHP's mb_strlen
    const variance = Math.round(t.text_token_variance * 10_000);
    const textMin = Math.floor((text * (10_000 - variance)) / 10_000);
    const textMax = Math.floor((text * (10_000 + variance) + 9_999) / 10_000);
    const image = referenceImages * t.per_reference_image;
    const output = t.output[quality][size];
    const { min: reasonMin, max: reasonMax } = t.reasoning[quality];
    const usage = (textTokens: number, reasoning: number) => ({
        input_text_tokens: textTokens,
        input_image_tokens: image,
        output_tokens: output,
        reasoning_tokens: reasoning,
    });

    return {
        min: charge(providerCost(usage(textMin, reasonMin), pricing.rates)),
        likely: charge(providerCost(usage(text, Math.floor((reasonMin + reasonMax) / 2)), pricing.rates)),
        max: charge(providerCost(usage(textMax, reasonMax), pricing.rates)),
        tokens: { text: [textMin, textMax], image, output, reasoning: [reasonMin, reasonMax] },
    };
}
