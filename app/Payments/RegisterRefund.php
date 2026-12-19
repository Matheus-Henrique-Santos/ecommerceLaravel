<?php

namespace App\Payments;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/**
 * Records that the money of a cancelled order was given back to the customer.
 *
 * The store does not move the money: boletos are refunded by bank transfer,
 * outside the payment provider. This only closes the pending refund.
 */
final class RegisterRefund
{
    /**
     * @throws RefundNotDue when nothing was received, the order is still valid or it was already refunded
     */
    public function handle(Order $order): Payment
    {
        return DB::transaction(function () use ($order): Payment {
            // Same order of locks as HandlePaymentNotification: payment, then order.
            $payment = Payment::query()->where('order_id', $order->id)->lockForUpdate()->first();

            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($payment === null || ! $locked->setRelation('payment', $payment)->isRefundPending()) {
                throw new RefundNotDue;
            }

            $payment->forceFill(['status' => PaymentStatus::Refunded, 'refunded_at' => now()])->save();

            return $payment;
        });
    }
}
