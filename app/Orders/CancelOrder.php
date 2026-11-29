<?php

namespace App\Orders;

use App\Enums\OrderStatus;
use App\Events\OrderCancelled;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Cancels an order, returns its units to stock and gives the coupon use
 * back, so a cancelled purchase does not count towards coupon limits.
 *
 * The order row is locked first, so two simultaneous cancellations cannot
 * both pass the status check and restock twice.
 */
final class CancelOrder
{
    /**
     * @throws InvalidOrderTransition
     */
    public function handle(Order $order): Order
    {
        return DB::transaction(function () use ($order): Order {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            $locked->transitionTo(OrderStatus::Cancelled);

            $items = $locked->items()
                ->whereNotNull('product_id')
                ->orderBy('product_id')
                ->get();

            foreach ($items as $item) {
                Product::withTrashed()
                    ->whereKey($item->product_id)
                    ->increment('stock', $item->quantity);
            }

            $locked->coupon?->releaseUse();

            OrderCancelled::dispatch($locked);

            return $locked;
        });
    }
}
