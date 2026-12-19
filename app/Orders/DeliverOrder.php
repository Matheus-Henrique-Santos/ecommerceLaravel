<?php

namespace App\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Records that the customer received the order. The date matters: the seven
 * days to give up the purchase count from it.
 */
final class DeliverOrder
{
    /**
     * @throws InvalidOrderTransition
     */
    public function handle(Order $order): Order
    {
        return DB::transaction(function () use ($order): Order {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            $locked->transitionTo(OrderStatus::Delivered);

            return $locked;
        });
    }
}
