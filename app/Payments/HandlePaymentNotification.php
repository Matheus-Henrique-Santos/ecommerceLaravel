<?php

namespace App\Payments;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Events\OrderPaid;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\User;
use App\Notifications\Orders\RefundRequired;
use App\Orders\CancelOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Applies a recorded webhook to its payment and order.
 *
 * The event, the payment and the order are locked inside one transaction
 * and the event is marked as processed in the same commit, so a job that is
 * retried or delivered twice finds `processed_at` set and does nothing.
 * Every decision is stored in `outcome` for auditing.
 *
 * A payment approved after its order was cancelled (a boleto paid before the
 * bank processed its cancellation) is not ignored: the payment becomes
 * paid_after_cancellation and the admins are e-mailed to refund it.
 */
final class HandlePaymentNotification
{
    public function __construct(private readonly CancelOrder $cancelOrder) {}

    public function handle(PaymentWebhookEvent $event): string
    {
        return DB::transaction(function () use ($event): string {
            /** @var PaymentWebhookEvent $locked */
            $locked = PaymentWebhookEvent::query()->lockForUpdate()->findOrFail($event->id);

            if ($locked->isProcessed()) {
                return (string) $locked->outcome;
            }

            $payment = Payment::query()
                ->where('gateway', $locked->gateway)
                ->where('reference', $locked->payment_reference)
                ->lockForUpdate()
                ->first();

            $outcome = $payment === null
                ? 'ignored: unknown payment reference'
                : $this->apply($payment, $locked);

            $locked->markProcessed($outcome);

            return $outcome;
        });
    }

    private function apply(Payment $payment, PaymentWebhookEvent $event): string
    {
        if ($event->status === PaymentStatus::Approved && ! $payment->status->wasReceived()) {
            /** @var Order $order */
            $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);

            // A returned order was delivered, so its payment was already received: only a cancelled one gets here.
            if ($order->status === OrderStatus::Cancelled) {
                return $this->paidAfterCancellation($payment, $order, $event);
            }
        }

        if ($payment->status->isFinal()) {
            return "ignored: payment already {$payment->status->value}";
        }

        if ($event->status === PaymentStatus::Approved && $event->amount_cents !== $payment->amount_cents) {
            Log::warning('Payment webhook amount does not match the charge.', [
                'payment_id' => $payment->id,
                'expected_cents' => $payment->amount_cents,
                'received_cents' => $event->amount_cents,
            ]);

            return 'rejected: amount mismatch';
        }

        /** @var Order $order */
        $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);

        return $event->status === PaymentStatus::Approved
            ? $this->approve($payment, $order)
            : $this->refuse($payment, $order);
    }

    /**
     * The order's units are back in stock and may have been sold again, so the
     * order is not revived: the money is refunded instead. Whatever amount came
     * in (even less than the charge) has to go back to the customer.
     */
    private function paidAfterCancellation(Payment $payment, Order $order, PaymentWebhookEvent $event): string
    {
        $payment->forceFill(['status' => PaymentStatus::PaidAfterCancellation, 'paid_at' => now()])->save();

        Log::warning('Payment received for a cancelled order; refund required.', [
            'order' => $order->number,
            'payment_id' => $payment->id,
            'received_cents' => $event->amount_cents,
        ]);

        Notification::send(
            User::query()->where('role', Role::Admin)->get(),
            new RefundRequired($order, $event->amount_cents),
        );

        return 'paid after cancellation: refund required';
    }

    private function approve(Payment $payment, Order $order): string
    {
        $payment->forceFill(['status' => PaymentStatus::Approved, 'paid_at' => now()])->save();

        if (! $order->status->canTransitionTo(OrderStatus::Paid)) {
            Log::warning('Payment approved for an order that can no longer be paid; refund required.', [
                'order' => $order->number,
                'order_status' => $order->status->value,
            ]);

            return "approved: order {$order->status->value}, refund required";
        }

        $order->transitionTo(OrderStatus::Paid);

        OrderPaid::dispatch($order);

        return 'approved';
    }

    private function refuse(Payment $payment, Order $order): string
    {
        $payment->forceFill(['status' => PaymentStatus::Refused])->save();

        if ($order->status === OrderStatus::Pending) {
            $this->cancelOrder->handle($order);
        }

        return 'refused';
    }
}
