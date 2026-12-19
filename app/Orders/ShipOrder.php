<?php

namespace App\Orders;

use App\Enums\OrderStatus;
use App\Events\OrderShipped;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Marks a paid order as handed to the carrier and tells the customer.
 *
 * The order row is locked first, like in CancelOrder, so an order cancelled
 * by someone else in the meantime is never shipped, nor the other way round.
 */
final class ShipOrder
{
    /**
     * @throws InvalidOrderTransition
     */
    public function handle(Order $order, ?string $trackingCode = null): Order
    {
        return DB::transaction(function () use ($order, $trackingCode): Order {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            $trackingCode = trim((string) $trackingCode);

            $locked->forceFill(['tracking_code' => $trackingCode === '' ? null : $trackingCode]);
            $locked->transitionTo(OrderStatus::Shipped);

            OrderShipped::dispatch($locked);

            return $locked;
        });
    }
}
