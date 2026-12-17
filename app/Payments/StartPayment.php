<?php

namespace App\Payments;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

/**
 * Opens the charge for a freshly placed order. Calling it again for the
 * same order returns the existing payment instead of charging twice.
 *
 * The order row stays locked while the provider is called. ExpirePendingOrders
 * and CancelOrder take the same lock, so an order that expired in the
 * meantime never gets a charge, and a double click on "Gerar boleto" waits
 * for the first request and gets its payment back. The lock lasts at most the
 * gateway timeout, and only this order's row is held.
 *
 * When the provider is unavailable PaymentGatewayUnavailable propagates and
 * no payment is stored: the order stays pending and the customer can try
 * again from the order page (drivers must make that retry safe).
 */
final class StartPayment
{
    public function __construct(private readonly PaymentGateway $gateway) {}

    /**
     * @throws PaymentGatewayUnavailable
     * @throws OrderNotPayable when the order is no longer waiting for payment
     */
    public function handle(Order $order): Payment
    {
        return DB::transaction(function () use ($order): Payment {
            /** @var Order $locked */
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);

            $existing = $locked->payment()->first();

            if ($existing !== null) {
                return $existing;
            }

            if ($locked->status !== OrderStatus::Pending) {
                throw new OrderNotPayable($locked);
            }

            $charge = $this->gateway->createCharge($locked);

            $payment = new Payment;
            $payment->forceFill([
                'order_id' => $locked->id,
                'gateway' => $this->gateway->name(),
                'reference' => $charge->reference,
                'status' => $charge->status,
                'amount_cents' => $locked->total_cents,
                'details' => $charge->details,
                'expires_at' => $charge->expiresAt,
            ])->save();

            return $payment;
        });
    }
}
