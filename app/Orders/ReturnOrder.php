<?php

namespace App\Orders;

use App\Enums\OrderStatus;
use App\Events\OrderReturned;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderReturn;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Records that the customer sent a delivered order back, all of it or some units
 * (gave up the purchase within the seven days, or the store accepted it for a defect).
 *
 * The units go back to stock unless they came back damaged (chosen per item), and their
 * value (ReturnValue: the coupon discount split among the items, to the cent) adds to
 * the refund pending, closed by App\Payments\RegisterRefund. Returning part of the units
 * leaves the order "returned in part", open to more returns; the return of the last units
 * makes it "returned", and only then the coupon use is given back, as in a cancellation.
 * The order row is locked first, so two clicks cannot restock twice.
 */
final class ReturnOrder
{
    public const MAX_REASON_LENGTH = 500;

    /**
     * Returns every unit still with the customer. `$expected` is the status the admin saw
     * when deciding: an order changed on another screen is not returned without them knowing.
     *
     * @throws InvalidOrderTransition
     */
    public function handle(Order $order, User $admin, string $reason, bool $restock, ?OrderStatus $expected = null): Order
    {
        return $this->items($order, $admin, $reason, null, $restock ? [] : null, $expected);
    }

    /**
     * Returns the units chosen per item id (`null`: every unit left). `$damaged` lists the
     * item ids whose units stay out of the stock (`null`: all of them). `$returnsSeen` is how
     * many returns the admin saw recorded: a return recorded on another screen meanwhile may
     * have been of the same units, so this one is refused instead of counting them twice.
     *
     * @param  array<int, int>|null  $quantities
     * @param  list<int>|null  $damaged
     *
     * @throws InvalidOrderTransition when the order is not delivered (or changed meanwhile)
     * @throws InvalidReturn when no unit is chosen or more than the customer has
     */
    public function items(Order $order, User $admin, string $reason, ?array $quantities, ?array $damaged = [], ?OrderStatus $expected = null, ?int $returnsSeen = null): Order
    {
        return DB::transaction(function () use ($order, $admin, $reason, $quantities, $damaged, $expected, $returnsSeen): Order {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($expected !== null && $locked->status !== $expected) {
                throw InvalidOrderTransition::changed($locked->status);
            }

            if ($returnsSeen !== null && $locked->returns()->count() !== $returnsSeen) {
                throw InvalidOrderTransition::returnedMeanwhile();
            }

            if (! $locked->status->acceptsReturn()) {
                throw InvalidOrderTransition::between($locked->status, OrderStatus::Returned);
            }

            $items = $locked->items()->orderBy('id')->get()->keyBy('id');
            $lines = $this->lines($items->all(), $quantities);
            $shares = ReturnValue::discountShares(
                $items->map(fn (OrderItem $item): array => ['subtotal' => $item->subtotal_cents, 'quantity' => $item->quantity])->all(),
                $locked->discount_cents,
            );

            $return = new OrderReturn;
            $return->forceFill(['order_id' => $locked->id, 'returned_by' => $admin->id, 'reason' => $reason, 'refund_cents' => 0])->save();
            $refund = 0;
            $restocked = [];

            foreach ($lines as $id => $units) {
                $item = $items[$id];
                $value = ReturnValue::ofUnits($item->subtotal_cents - $shares[$id], $item->quantity, $item->returned_quantity, $units);
                $restock = $damaged !== null && ! in_array($id, $damaged, true) && $item->product_id !== null;

                $return->items()->forceCreate([
                    'order_item_id' => $id,
                    'quantity' => $units,
                    'restocked' => $restock,
                    'refund_cents' => $value,
                ]);
                $item->forceFill(['returned_quantity' => $item->returned_quantity + $units])->save();
                $refund += $value;

                if ($restock) {
                    $restocked[$item->product_id] = ($restocked[$item->product_id] ?? 0) + $units;
                }
            }

            // Products in id order, like the checkout, so two returns never lock them crosswise.
            ksort($restocked);

            foreach ($restocked as $productId => $units) {
                Product::withTrashed()->whereKey($productId)->increment('stock', $units);
            }

            $return->forceFill(['refund_cents' => $refund])->save();
            $whole = $items->every(fn (OrderItem $item): bool => $item->returnableQuantity() === 0);

            $locked->forceFill([
                'returned_cents' => $locked->returned_cents + $refund,
                'returned_by' => $admin->id,
                'return_reason' => $reason,
                'return_restocked' => $locked->return_restocked === false ? false : $return->items()->where('restocked', false)->doesntExist(),
            ]);

            if ($whole) {
                $locked->transitionTo(OrderStatus::Returned);
                $locked->coupon?->releaseUse();
            } elseif ($locked->status === OrderStatus::Delivered) {
                $locked->transitionTo(OrderStatus::PartiallyReturned);
            } else {
                $locked->save();
            }

            OrderReturned::dispatch($locked, $return);

            return $locked;
        });
    }

    /**
     * The units to return per item id, checked against what the customer still has.
     *
     * @param  array<int, OrderItem>  $items
     * @param  array<int, int>|null  $quantities
     * @return array<int, int>
     */
    private function lines(array $items, ?array $quantities): array
    {
        $lines = [];

        foreach ($items as $id => $item) {
            $units = $quantities === null ? $item->returnableQuantity() : (int) ($quantities[$id] ?? 0);

            if ($units < 0 || $units > $item->returnableQuantity()) {
                throw InvalidReturn::tooMany($item->product_name, $item->returnableQuantity());
            }

            if ($units > 0) {
                $lines[$id] = $units;
            }
        }

        if ($quantities !== null && array_diff_key($quantities, $items) !== []) {
            throw new InvalidReturn('Um dos itens escolhidos não é deste pedido.');
        }

        if ($lines === []) {
            throw InvalidReturn::nothing();
        }

        return $lines;
    }
}
