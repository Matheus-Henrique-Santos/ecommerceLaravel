<?php

use App\ValueObjects\Money;

it('formats cents as Brazilian Real', function (int $cents, string $expected) {
    expect(Money::fromCents($cents)->format())->toBe($expected)
        ->and((string) Money::fromCents($cents))->toBe($expected);
})->with([
    'zero' => [0, 'R$ 0,00'],
    'cents only' => [5, 'R$ 0,05'],
    'with thousands' => [129_990, 'R$ 1.299,90'],
    'millions' => [123_456_789, 'R$ 1.234.567,89'],
]);

it('adds and multiplies without losing precision', function () {
    $price = Money::fromCents(1_990);

    expect($price->multiply(3)->cents)->toBe(5_970)
        ->and($price->add(Money::fromCents(10))->cents)->toBe(2_000)
        ->and($price->multiply(0)->isZero())->toBeTrue();
});

it('is immutable', function () {
    $price = Money::fromCents(1_000);
    $price->add(Money::fromCents(500));
    $price->multiply(2);

    expect($price->cents)->toBe(1_000);
});

it('compares by value', function () {
    expect(Money::fromCents(100)->equals(Money::fromCents(100)))->toBeTrue()
        ->and(Money::fromCents(100)->equals(Money::fromCents(101)))->toBeFalse()
        ->and(Money::zero()->equals(Money::fromCents(0)))->toBeTrue();
});

it('rejects negative amounts', function () {
    Money::fromCents(-1);
})->throws(InvalidArgumentException::class);

it('rejects negative factors', function () {
    Money::fromCents(100)->multiply(-2);
})->throws(InvalidArgumentException::class);

it('subtracts amounts and refuses to go below zero', function () {
    expect(Money::fromCents(5_000)->subtract(Money::fromCents(1_250))->cents)->toBe(3_750)
        ->and(Money::fromCents(500)->subtract(Money::fromCents(500))->isZero())->toBeTrue();

    Money::fromCents(100)->subtract(Money::fromCents(101));
})->throws(InvalidArgumentException::class);

it('takes a percentage rounding down to the cent', function (int $cents, int $percent, int $expected) {
    expect(Money::fromCents($cents)->percentage($percent)->cents)->toBe($expected);
})->with([
    'exact' => [10_000, 10, 1_000],
    'rounds down' => [999, 15, 149],
    'zero percent' => [5_000, 0, 0],
    'whole amount' => [5_000, 100, 5_000],
]);

it('rejects percentages outside 0..100', function (int $percent) {
    Money::fromCents(1_000)->percentage($percent);
})->with([-1, 101])->throws(InvalidArgumentException::class);

it('compares amounts', function () {
    $small = Money::fromCents(100);
    $large = Money::fromCents(200);

    expect($small->isLessThan($large))->toBeTrue()
        ->and($large->isLessThan($small))->toBeFalse()
        ->and($small->isLessThan($small))->toBeFalse()
        ->and($large->min($small))->toBe($small)
        ->and($small->min($large))->toBe($small);
});

it('serializes to cents and formatted value for the API', function () {
    $money = Money::fromCents(129_990);

    expect($money->toArray())->toBe(['cents' => 129_990, 'formatted' => 'R$ 1.299,90'])
        ->and(json_encode($money))->toBe('{"cents":129990,"formatted":"R$ 1.299,90"}');
});
