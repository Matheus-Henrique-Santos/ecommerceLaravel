<?php

namespace App\Payments;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\ValueObjects\Money;
use Illuminate\Support\Facades\DB;

/**
 * Records that the money of a cancelled or returned order, or of the units returned of an
 * order returned in part, was given back to the customer. Refunds of partial returns add
 * up in refunded_cents; the payment is "Reembolsado" once the whole sale is undone.
 *
 * The store does not move the money: boletos are refunded by bank transfer,
 * outside the payment provider. This only closes the pending refund.
 */
final class RegisterRefund
{
    /**
     * @throws RefundNotDue when nothing was received, the order is still valid or it was already refunded
     */
    public function handle(Order $order, User $admin, Money $amount): Payment
    {
        return DB::transaction(function () use ($order, $admin, $amount): Payment {
            // Same order of locks as HandlePaymentNotification: payment, then order.
            $payment = Payment::query()->where('order_id', $order->id)->lockForUpdate()->first();

            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($payment === null || ! $locked->setRelation('payment', $payment)->isRefundPending()) {
                throw new RefundNotDue;
            }

            $payment->forceFill([
                'status' => $locked->status->isUndone() ? PaymentStatus::Refunded : $payment->status,
                'refunded_at' => now(),
                'refunded_cents' => (int) $payment->refunded_cents + $amount->cents,
                'refunded_by' => $admin->id,
            ])->save();

            return $payment;
        });
    }
}
