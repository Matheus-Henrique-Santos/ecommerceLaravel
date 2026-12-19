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

            $locked->forceFill(['tracking_code' => self::normalize($trackingCode)]);
            $locked->transitionTo(OrderStatus::Shipped);

            OrderShipped::dispatch($locked);

            return $locked;
        });
    }

    /**
     * Fixes or adds the code of an order already on its way. The customer sees
     * it on the order page; the e-mail is not sent again.
     *
     * @throws InvalidOrderTransition when the order is not on its way
     */
    public function correctTrackingCode(Order $order, ?string $trackingCode): Order
    {
        return DB::transaction(function () use ($order, $trackingCode): Order {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($locked->status !== OrderStatus::Shipped) {
                throw InvalidOrderTransition::changed($locked->status);
            }

            $locked->forceFill(['tracking_code' => self::normalize($trackingCode)])->save();

            return $locked;
        });
    }

    private static function normalize(?string $trackingCode): ?string
    {
        $trackingCode = trim((string) $trackingCode);

        return $trackingCode === '' ? null : $trackingCode;
    }
}
