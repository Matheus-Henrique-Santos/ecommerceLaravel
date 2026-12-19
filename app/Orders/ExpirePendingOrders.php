<?php

namespace App\Orders;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Payments\BoletoApiGateway;
use App\Payments\ChargeLookupRefused;
use App\Payments\PaymentGatewayUnavailable;
use App\Payments\ReconcileCharge;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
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
 * Without a clear answer from the provider, the order waits.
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
        // Orders without a boleto first: they do not depend on the provider, so a
        // slow or failing one never holds their stock.
        $ids = $this->due($placedBefore)->whereDoesntHave('payment', $this->openBoleto(...))->limit($limit)->pluck('id')
            ->concat($this->due($placedBefore)->whereHas('payment', $this->openBoleto(...))->limit($limit)->pluck('id'));

        $expired = [];

        foreach ($ids as $id) {
            // Outside the transaction, so no row stays locked during the call.
            try {
                if (! $this->isUnpaid($id)) {
                    continue;
                }
            } catch (ChargeLookupRefused $e) {
                Log::error('Unpaid order not cancelled: check on the provider whether its charge was paid, then cancel it by hand.', [
                    'order_id' => $id,
                    'error' => $e->getMessage(),
                ]);

                continue;
            } catch (PaymentGatewayUnavailable) {
                // Only boletos are left in the list: they wait for the next run.
                Log::warning('Orders paid by boleto kept for now: the provider did not answer.', ['order_id' => $id]);

                break;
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
     * @return Builder<Order>
     */
    private function due(CarbonInterface $placedBefore): Builder
    {
        return Order::query()
            ->where('status', OrderStatus::Pending)
            ->where('placed_at', '<', $placedBefore)
            ->whereDoesntHave('payment', fn ($payment) => $payment->where('expires_at', '>', now()))
            ->orderBy('placed_at');
    }

    /**
     * @param  Builder<Payment>  $payment
     */
    private function openBoleto(Builder $payment): void
    {
        $payment->where('gateway', BoletoApiGateway::NAME)->where('status', PaymentStatus::Pending);
    }

    /**
     * Paid in full: the order is paid now and stays. Paid for less: it is
     * cancelled like the others, and CancelBoletoCharge asks for the refund.
     *
     * @throws PaymentGatewayUnavailable when the provider did not say
     */
    private function isUnpaid(int $orderId): bool
    {
        $payment = Payment::query()->where('order_id', $orderId)->where('status', PaymentStatus::Pending)->first();

        if ($payment === null) {
            return true;
        }

        $settlement = $this->charges->settlement($payment);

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
