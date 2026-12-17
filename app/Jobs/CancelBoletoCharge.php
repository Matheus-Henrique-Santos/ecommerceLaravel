<?php

namespace App\Jobs;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Payments\BoletoApiGateway;
use App\Payments\ChargeCancellationRefused;
use App\Payments\PaymentGateway;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cancels on boleto-api the boleto of an order that was cancelled or expired,
 * so it cannot be paid anymore.
 *
 * The service being down or failing (PaymentGatewayUnavailable) is retried
 * with backoff; a boleto already cancelled or paid (409) counts as done; any
 * other refusal fails at once. When it gives up, the log names the order so
 * the boleto can be cancelled by hand. The payment itself only changes when
 * the boleto.canceled (or a late boleto.paid) webhook arrives.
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

    public function handle(PaymentGateway $gateway): void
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
            $gateway->cancel($this->payment);
        } catch (ChargeCancellationRefused $e) {
            $this->fail($e);
        }
    }

    public function failed(?Throwable $e): void
    {
        Log::error('Could not cancel the boleto of a cancelled order; cancel it on boleto-api by hand.', [
            'payment_id' => $this->payment->id,
            'order_id' => $this->payment->order_id,
            'reference' => $this->payment->reference,
            'error' => $e?->getMessage(),
        ]);
    }
}
