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
 * up in refunded_cents, and each is kept apart in payment_refunds (amount, admin, date); the
 * payment is "Reembolsado" once the whole sale is undone.
 *
 * The store does not move the money: boletos are refunded by bank transfer,
 * outside the payment provider. This only closes the pending refund.
 */
final class RegisterRefund
{
    /**
     * $seen is what the admin's screen showed (cents refunded so far, returns recorded): a refund
     * or a return recorded after that changed the amount due, and the same R$ 100,00 confirmed
     * on a screen drawn before another admin refunded it would be given back twice.
     *
     * @param  array{refunded_cents: int, returns: int}|null  $seen
     *
     * @throws RefundNotDue when nothing was received, the order is still valid, it was already refunded or it changed after $seen
     */
    public function handle(Order $order, User $admin, Money $amount, ?array $seen = null): Payment
    {
        return DB::transaction(function () use ($order, $admin, $amount, $seen): Payment {
            // Same order of locks as HandlePaymentNotification: payment, then order.
            $payment = Payment::query()->where('order_id', $order->id)->lockForUpdate()->first();

            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($payment === null || ! $locked->setRelation('payment', $payment)->isRefundPending()) {
                throw new RefundNotDue;
            }

            // Returns take the same order lock, so neither can be recorded between this check and the save.
            if ($seen !== null && ($seen['refunded_cents'] !== (int) $payment->refunded_cents || $seen['returns'] !== $locked->returns()->count())) {
                throw RefundNotDue::changedMeanwhile();
            }

            $payment->forceFill([
                'status' => $locked->status->isUndone() ? PaymentStatus::Refunded : $payment->status,
                'refunded_at' => now(),
                'refunded_cents' => (int) $payment->refunded_cents + $amount->cents,
                'refunded_by' => $admin->id,
            ])->save();

            $payment->refunds()->forceCreate([
                'refunded_cents' => $amount->cents,
                'refunded_by' => $admin->id,
                'created_at' => $payment->refunded_at,
            ]);

            return $payment;
        });
    }
}
