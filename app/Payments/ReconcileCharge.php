<?php

namespace App\Payments;

use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use Illuminate\Contracts\Container\Container;

/**
 * Asks the provider whether a charge the store still sees as open was paid.
 *
 * Webhooks can be lost for good: boleto-api gives up after about an hour of
 * failed deliveries. So nobody's paid order is cancelled for that, the charge
 * is checked before its order expires and when the provider refuses to cancel
 * it. What comes back goes through the same path as the webhook, and the
 * webhook arriving later finds the payment already settled.
 */
final class ReconcileCharge
{
    /**
     * The gateway is resolved only when there is a boleto to check: expiring
     * orders without a charge must not depend on the gateway's settings.
     */
    public function __construct(
        private readonly Container $container,
        private readonly HandlePaymentNotification $handler,
    ) {}

    /**
     * The payment the provider has for the charge, or null when it was not
     * paid (or it belongs to a driver that is no longer configured).
     *
     * @throws ChargeLookupRefused when the provider would not tell
     * @throws PaymentGatewayUnavailable when the provider could not be asked now
     */
    public function settlement(Payment $payment): ?PaymentNotification
    {
        if (! $payment->isBoleto()) {
            return null;
        }

        $gateway = $this->container->make(PaymentGateway::class);

        return $gateway instanceof BoletoApiGateway ? $gateway->settlement($payment) : null;
    }

    public function apply(Payment $payment, PaymentNotification $settlement): string
    {
        return $this->handler->handle(PaymentWebhookEvent::record($payment->gateway, $settlement));
    }
}
