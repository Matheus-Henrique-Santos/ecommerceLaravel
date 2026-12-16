<?php

namespace App\Payments;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Opens the charge for a freshly placed order. Calling it again for the
 * same order returns the existing payment instead of charging twice.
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
     */
    public function handle(Order $order): Payment
    {
        $existing = $order->payment()->first();

        if ($existing !== null) {
            return $existing;
        }

        $charge = $this->gateway->createCharge($order);

        $payment = new Payment;
        $payment->forceFill([
            'order_id' => $order->id,
            'gateway' => $this->gateway->name(),
            'reference' => $charge->reference,
            'status' => $charge->status,
            'amount_cents' => $order->total_cents,
            'details' => $charge->details,
            'expires_at' => $charge->expiresAt,
        ]);

        try {
            $payment->save();
        } catch (UniqueConstraintViolationException) {
            // A concurrent attempt (double click on "Gerar boleto") stored it
            // first; the driver returned the same charge to both.
            return $order->payment()->firstOrFail();
        }

        return $payment;
    }
}
