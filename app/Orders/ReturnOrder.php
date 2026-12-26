<?php

namespace App\Orders;

use App\Enums\OrderStatus;
use App\Events\OrderReturned;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Records that the customer sent a delivered order back (gave up the purchase
 * within the seven days, or the store accepted it for a defect).
 *
 * The units go back to stock unless they came back damaged, the coupon use is
 * given back as in a cancellation, and the money that came in becomes a
 * refund pending, closed by App\Payments\RegisterRefund like a cancelled one.
 * The order row is locked first, so two clicks cannot restock twice.
 */
final class ReturnOrder
{
    public const MAX_REASON_LENGTH = 500;

    /**
     * `$expected` is the status the admin saw when deciding: an order changed
     * on another screen is not returned without them knowing.
     *
     * @throws InvalidOrderTransition
     */
    public function handle(Order $order, User $admin, string $reason, bool $restock, ?OrderStatus $expected = null): Order
    {
        return DB::transaction(function () use ($order, $admin, $reason, $restock, $expected): Order {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($expected !== null && $locked->status !== $expected) {
                throw InvalidOrderTransition::changed($locked->status);
            }

            $locked->forceFill([
                'returned_by' => $admin->id,
                'return_reason' => $reason,
                'return_restocked' => $restock,
            ]);
            $locked->transitionTo(OrderStatus::Returned);

            if ($restock) {
                $items = $locked->items()
                    ->whereNotNull('product_id')
                    ->orderBy('product_id')
                    ->get();

                foreach ($items as $item) {
                    Product::withTrashed()
                        ->whereKey($item->product_id)
                        ->increment('stock', $item->quantity);
                }
            }

            $locked->coupon?->releaseUse();

            OrderReturned::dispatch($locked);

            return $locked;
        });
    }
}
