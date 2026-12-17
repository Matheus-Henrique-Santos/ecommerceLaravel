<?php

namespace App\Listeners;

use App\Enums\PaymentStatus;
use App\Events\OrderCancelled;
use App\Jobs\CancelBoletoCharge;

/**
 * An order that was cancelled (by the customer, an admin or because it
 * expired) must not leave a payable boleto behind: its units are back in
 * stock. A boleto refused by the bank already arrives cancelled, so only
 * pending ones are sent to boleto-api.
 */
final class CancelOpenBoleto
{
    public function handle(OrderCancelled $event): void
    {
        $payment = $event->order->payment()->first();

        if ($payment !== null && $payment->isBoleto() && $payment->status === PaymentStatus::Pending) {
            CancelBoletoCharge::dispatch($payment);
        }
    }
}
