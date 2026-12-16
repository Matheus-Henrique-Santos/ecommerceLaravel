<?php

namespace App\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Cancels orders that stayed unpaid past the deadline, returning their units
 * and coupon use through CancelOrder.
 *
 * Each order is re-read under a row lock and skipped unless it is still
 * pending: a payment approved between the query and the cancellation wins,
 * and a paid order is never cancelled here. The payment itself stays
 * pending, so a late approval is still recorded and flagged for refund by
 * HandlePaymentNotification instead of being silently ignored.
 *
 * An order whose charge can still be paid (payments.expires_at in the
 * future, e.g. a boleto until its due date plus the grace days) is kept
 * pending past the usual deadline.
 */
final class ExpirePendingOrders
{
    public function __construct(private readonly CancelOrder $cancelOrder) {}

    /**
     * @return list<string> numbers of the orders that were cancelled
     */
    public function handle(CarbonInterface $placedBefore, int $limit = 200): array
    {
        $ids = Order::query()
            ->where('status', OrderStatus::Pending)
            ->where('placed_at', '<', $placedBefore)
            ->whereDoesntHave('payment', fn ($payment) => $payment->where('expires_at', '>', now()))
            ->orderBy('placed_at')
            ->limit($limit)
            ->pluck('id');

        $expired = [];

        foreach ($ids as $id) {
            $number = DB::transaction(function () use ($id, $placedBefore): ?string {
                $order = Order::query()->lockForUpdate()->find($id);

                if ($order === null || $order->status !== OrderStatus::Pending || ! $order->placed_at->lt($placedBefore)) {
                    return null;
                }

                $expiresAt = $order->payment()->value('expires_at');

                if ($expiresAt !== null && now()->lt($expiresAt)) {
                    return null;
                }

                $this->cancelOrder->handle($order);

                return $order->number;
            });

            if ($number !== null) {
                $expired[] = $number;
            }
        }

        return $expired;
    }
}
