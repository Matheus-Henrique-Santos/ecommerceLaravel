<?php

namespace App\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Payments\PaymentGatewayUnavailable;
use App\Payments\ReconcileCharge;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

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
 * pending past the usual deadline. After that, the provider is asked whether
 * it was paid before the order is cancelled: the webhook may have been lost.
 * While the provider does not answer, the order waits for the next run.
 */
final class ExpirePendingOrders
{
    public function __construct(
        private readonly CancelOrder $cancelOrder,
        private readonly ReconcileCharge $charges,
    ) {}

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
            // Outside the transaction, so no row stays locked during the call.
            if (! $this->isUnpaid($id)) {
                continue;
            }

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

    /**
     * Paid in full: the order is paid now and stays. Paid for less: it is
     * cancelled like the others, and CancelBoletoCharge asks for the refund.
     */
    private function isUnpaid(int $orderId): bool
    {
        $payment = Payment::query()->where('order_id', $orderId)->where('status', PaymentStatus::Pending)->first();

        if ($payment === null) {
            return true;
        }

        try {
            $settlement = $this->charges->settlement($payment);
        } catch (PaymentGatewayUnavailable) {
            Log::warning('Unpaid order kept for now: the provider could not confirm whether its charge was paid.', [
                'order_id' => $orderId,
                'payment_id' => $payment->id,
            ]);

            return false;
        }

        if ($settlement === null || $settlement->amountCents < $payment->amount_cents) {
            return true;
        }

        Log::warning('Payment found on the provider without its webhook.', [
            'order_id' => $orderId,
            'payment_id' => $payment->id,
        ]);

        $this->charges->apply($payment, $settlement);

        return false;
    }
}
