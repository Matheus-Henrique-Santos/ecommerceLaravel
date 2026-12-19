<?php

namespace App\Jobs;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Payments\BoletoApiGateway;
use App\Payments\ChargeCancellationRefused;
use App\Payments\PaymentGateway;
use App\Payments\ReconcileCharge;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cancels on boleto-api the boleto of an order that was cancelled or expired,
 * so it cannot be paid anymore.
 *
 * The service being down or failing (PaymentGatewayUnavailable) is retried
 * with backoff; any other refusal fails at once. When it gives up, the log
 * names the order so the boleto can be checked and cancelled by hand.
 *
 * A boleto that is not open anymore (409) may have been paid without the store
 * knowing: the service is asked, and a payment found there is flagged for
 * refund like one that arrives by webhook. Otherwise the payment only changes
 * when the boleto.canceled webhook arrives.
 */
class CancelBoletoCharge implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 120, 300, 900];

    public function __construct(public Payment $payment) {}

    public function handle(PaymentGateway $gateway, ReconcileCharge $charges): void
    {
        if (! $gateway instanceof BoletoApiGateway) {
            Log::warning('Boleto left open: the boleto-api driver is no longer configured.', [
                'payment_id' => $this->payment->id,
                'order_id' => $this->payment->order_id,
            ]);

            return;
        }

        if ($this->payment->fresh()?->status !== PaymentStatus::Pending) {
            return;
        }

        try {
            $cancelled = $gateway->cancel($this->payment);
        } catch (ChargeCancellationRefused $e) {
            $this->fail($e);

            return;
        }

        $settlement = $cancelled ? null : $charges->settlement($this->payment);

        if ($settlement !== null) {
            $charges->apply($this->payment, $settlement);
        }
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Could not close the boleto of a cancelled order; check on boleto-api whether it was paid, and cancel it by hand.', [
            'payment_id' => $this->payment->id,
            'order_id' => $this->payment->order_id,
            'reference' => $this->payment->reference,
            'error' => $e?->getMessage(),
        ]);
    }
}
