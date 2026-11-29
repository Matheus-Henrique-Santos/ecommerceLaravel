<?php

namespace App\Payments;

use App\Models\Order;
use App\Models\Payment;

/**
 * Opens the charge for a freshly placed order. Calling it again for the
 * same order returns the existing payment instead of charging twice.
 */
final class StartPayment
{
    public function __construct(private readonly PaymentGateway $gateway) {}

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
        ])->save();

        return $payment;
    }
}
