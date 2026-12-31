<?php

use App\Orders\ReturnValue;

/*
| The value of a return goes through products that may pass PHP_INT_MAX on a large order
| (value × discount, value × units). Worked out on a float they would be off by thousands
| of cents, or a TypeError; the expected values below come from exact integer arithmetic.
*/

it('multiplies and divides exactly past PHP_INT_MAX', function (int $a, int $b, int $c, int $quotient, int $remainder) {
    expect(ReturnValue::mulDiv($a, $b, $c))->toBe([$quotient, $remainder]);
})->with([
    'all at the ceiling' => [PHP_INT_MAX, PHP_INT_MAX - 1, PHP_INT_MAX, PHP_INT_MAX - 1, 0],
    'a small divisor' => [PHP_INT_MAX, 3, 7, 3952873730080618203, 0],
    'with a remainder' => [9000000000000000011, 3, 7, 3857142857142857147, 4],
    'powers of two' => [4611686018427387904, 4611686018427387904, PHP_INT_MAX, 2305843009213693952, 2305843009213693952],
    'the fast path' => [3037000499, 3037000499, 1000, 9223372030926249, 1],
]);

it('splits a coupon of an order near the ceiling to the cent', function () {
    $shares = ReturnValue::discountShares([
        1 => ['subtotal' => 6000000000000000001, 'quantity' => 1],
        2 => ['subtotal' => 3000000000000000003, 'quantity' => 1],
        3 => ['subtotal' => 7, 'quantity' => 1],
    ], 4000000000000000005);

    expect($shares)->toBe([1 => 2666666666666666667, 2 => 1333333333333333335, 3 => 3])
        ->and(array_sum($shares))->toBe(4000000000000000005);
});

it('prices units of a huge item on the running total, adding up to its value', function () {
    $net = 9000000000000000011;
    $units = array_map(fn (int $returned): int => ReturnValue::ofUnits($net, 7, $returned, 1), range(0, 6));

    expect($units)->toBe([1285714285714285715, ...array_fill(0, 6, 1285714285714285716)])
        ->and(array_sum($units))->toBe($net)
        ->and(ReturnValue::ofUnits($net, 7, 0, 7))->toBe($net);
});

it('refuses negative factors', function () {
    ReturnValue::mulDiv(-1, 2, 3);
})->throws(InvalidArgumentException::class);
