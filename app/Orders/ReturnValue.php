<?php

namespace App\Orders;

/**
 * What a return of some units is worth to the customer.
 *
 * The coupon discount of the order is split among the items by their value (largest
 * remainder, so the parts add up to the discount to the cent), and each item is worth
 * its value minus its part. Units are priced on the running total of units returned
 * of that item, so returning 1 + 1 + 1 of three gives back exactly the item's value,
 * never a cent more or less, and all the returns of an order add up to its total.
 */
final class ReturnValue
{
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
            $exact = intdiv($item['subtotal'] * $discount, $subtotal);
            $shares[$id] = $exact;
            $remainders[$id] = ($item['subtotal'] * $discount) % $subtotal;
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

        $upTo = fn (int $returned): int => intdiv($net * $returned, $quantity);

        return $upTo($alreadyReturned + $units) - $upTo($alreadyReturned);
    }
}
