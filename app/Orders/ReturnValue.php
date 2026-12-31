<?php

namespace App\Orders;

use InvalidArgumentException;
use OverflowException;

/**
 * What a return of some units is worth to the customer.
 *
 * The coupon discount of the order is split among the items by their value (largest
 * remainder, so the parts add up to the discount to the cent), and each item is worth
 * its value minus its part. Units are priced on the running total of units returned
 * of that item, so returning 1 + 1 + 1 of three gives back exactly the item's value,
 * never a cent more or less, and all the returns of an order add up to its total.
 *
 * The products in between (value × discount, value × units) are worked out exactly even
 * past PHP_INT_MAX, so a large order is never priced on a float.
 */
final class ReturnValue
{
    /** ⌊√PHP_INT_MAX⌋: two factors up to this multiply without overflow. */
    private const SAFE_FACTOR = 3037000499;

    /**
     * @param  array<int, array{subtotal: int, quantity: int}>  $items  by item id, in the order's currency cents
     * @return array<int, int> the discount of each item, adding up to $discount
     */
    public static function discountShares(array $items, int $discount): array
    {
        $subtotal = array_sum(array_column($items, 'subtotal'));

        if ($subtotal <= 0 || $discount <= 0) {
            return array_map(fn (): int => 0, $items);
        }

        $discount = min($discount, $subtotal);
        $shares = [];
        $remainders = [];

        foreach ($items as $id => $item) {
            [$shares[$id], $remainders[$id]] = self::mulDiv($item['subtotal'], $discount, $subtotal);
        }

        // The cents lost by rounding down go to the largest remainders (first item on a tie).
        $left = $discount - array_sum($shares);
        arsort($remainders, SORT_NUMERIC);

        foreach (array_keys($remainders) as $id) {
            if ($left === 0) {
                break;
            }

            $shares[$id]++;
            $left--;
        }

        return $shares;
    }

    /**
     * The value of `$units` more units of an item of which `$alreadyReturned` came back before.
     *
     * @param  int  $net  the item's value minus its discount share
     */
    public static function ofUnits(int $net, int $quantity, int $alreadyReturned, int $units): int
    {
        if ($quantity <= 0 || $units <= 0) {
            return 0;
        }

        $upTo = fn (int $returned): int => self::mulDiv($net, $returned, $quantity)[0];

        return $upTo($alreadyReturned + $units) - $upTo($alreadyReturned);
    }

    /**
     * ⌊$a × $b ÷ $c⌋ and the remainder, for non-negative $a and $b and positive $c, when the
     * quotient fits in an int (here $b ≤ $c always: a share of the discount, a part of the units).
     *
     * @return array{0: int, 1: int}
     */
    public static function mulDiv(int $a, int $b, int $c): array
    {
        if ($a < 0 || $b < 0 || $c <= 0) {
            throw new InvalidArgumentException('mulDiv takes non-negative factors and a positive divisor.');
        }

        // Most orders: the product fits.
        if ($a <= self::SAFE_FACTOR && $b <= self::SAFE_FACTOR) {
            $product = $a * $b;

            return [intdiv($product, $c), $product % $c];
        }

        // The product in six 21-bit limbs, most significant first: limbs of the factors
        // multiply below 2^42, and their sums with the carry stay far below PHP_INT_MAX.
        $mask = (1 << 21) - 1;
        $x = [$a & $mask, ($a >> 21) & $mask, $a >> 42];
        $y = [$b & $mask, ($b >> 21) & $mask, $b >> 42];
        $limbs = [];
        $carry = 0;

        for ($k = 0; $k < 6; $k++) {
            $sum = $carry;

            for ($i = max(0, $k - 2); $i <= min(2, $k); $i++) {
                $sum += $x[$i] * $y[$k - $i];
            }

            $limbs[] = $sum & $mask;
            $carry = $sum >> 21;
        }

        $limbs = array_reverse($limbs);

        // Then divided one bit at a time; the remainder stays below $c and is never doubled past PHP_INT_MAX.
        $quotient = 0;
        $remainder = 0;

        foreach ($limbs as $limb) {
            for ($bit = 20; $bit >= 0; $bit--) {
                $next = ($limb >> $bit) & 1;
                // 2 × remainder + bit ≥ $c, asked without doubling past PHP_INT_MAX.
                $gap = $c - $remainder - $next;
                $over = $remainder >= $gap;
                $remainder = $over ? $remainder - $gap : 2 * $remainder + $next;

                if ($quotient > (PHP_INT_MAX >> 1)) {
                    throw new OverflowException('The quotient does not fit in an int.');
                }

                $quotient = ($quotient << 1) | ($over ? 1 : 0);
            }
        }

        return [$quotient, $remainder];
    }
}
