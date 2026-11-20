<?php

use App\Billing\Cost;
use App\Billing\Estimator;
use App\Support\Nano;

test('nanodollars round-trip exact decimal strings', function () {
    expect(Nano::fromDecimal('0.046125000'))->toBe(46_125_000)
        ->and(Nano::fromDecimal('12.50'))->toBe(12_500_000_000)
        ->and(Nano::toDecimal(373_875_000))->toBe('0.373875000')
        ->and(Nano::toDecimal(-5))->toBe('-0.000000005')
        ->and(fn () => Nano::fromDecimal('0.0000000001'))->toThrow(InvalidArgumentException::class);
});

test('provider cost matches the docs, to the nanodollar', function () {
    // the succeeded example in the docs: 12 text, 765 image, 6450 output, 3184 reasoning tokens
    $usage = ['input_text_tokens' => 12, 'input_image_tokens' => 765, 'output_tokens' => 6450, 'reasoning_tokens' => 3184];
    // 12×5 + 765×10 + 6450×40 + 3184×12.5 = 60 + 7650 + 258000 + 39800 = 305510 µ$ per 1M → $0.305510
    expect(Cost::provider($usage, pricing()['rates']))->toBe(305_510_000);
    // the usage endpoint example: 41 text, 3300 output, 2950 reasoning = $0.169080000 across 3 generations
    expect(Cost::provider(['input_text_tokens' => 41, 'output_tokens' => 3300, 'reasoning_tokens' => 2950], pricing()['rates']))->toBe(Nano::fromDecimal('0.169080000'));
});

test('the user pays cost plus 25%, rounded up to the nanodollar', function () {
    expect(Cost::charge(305_510_000))->toBe(381_887_500)
        ->and(Cost::charge(1))->toBe(2)       // 1.25 → 2: a fraction is never lost on our side
        ->and(Cost::charge(4))->toBe(5)
        ->and(Cost::charge(0))->toBe(0);
});

test('the estimate matches the docs worked example for the maximum', function () {
    $e = Estimator::estimate(pricing(), str_repeat('a', 400), '1536x1024', 'high', 2);
    expect($e['provider_max'])->toBe(Nano::fromDecimal('0.373875000'))   // 115 text, 1530 image, 6450 output, 8000 reasoning
        ->and($e['max'])->toBe(Cost::charge(373_875_000))
        ->and($e['tokens']['text'])->toBe([85, 115])
        ->and($e['min'])->toBeLessThan($e['likely'])->and($e['likely'])->toBeLessThan($e['max']);
});

test('text token bounds use integer maths, so no float drift', function () {
    // 80 chars → 20 tokens; 20 × 1.15 = 23 exactly (a float multiply gives 23.000000000000004 and ceil would say 24)
    expect(Estimator::estimate(pricing(), str_repeat('é', 80), '1024x1024', 'low', 0)['tokens']['text'])->toBe([17, 23]);
});
