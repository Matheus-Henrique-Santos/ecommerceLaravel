<?php

namespace App\Payments;

use App\Models\Order;
use Illuminate\Http\Request;

/**
 * Boundary between the store and a payment provider. Drivers translate the
 * provider's API into these operations, so orders, jobs and controllers
 * never depend on a specific provider.
 */
interface PaymentGateway
{
    /**
     * Identifier persisted with payments and webhook events (e.g. "fake").
     */
    public function name(): string;

    /**
     * Whether checkout must collect the payer's CPF/CNPJ (stored on the order
     * as customer_document) before a charge can be opened.
     */
    public function requiresPayerDocument(): bool;

    /**
     * Opens a charge for the order total on the provider. Calling it again
     * for the same order must not open a second charge on the provider.
     *
     * @throws PaymentGatewayUnavailable when the provider cannot open it now
     */
    public function createCharge(Order $order): Charge;

    /**
     * Authenticates an incoming webhook and normalizes its payload.
     *
     * @throws InvalidWebhookSignature when the request was not signed by the provider
     * @throws InvalidWebhookPayload when the signed payload is not a supported notification
     * @throws IgnoredWebhook when the signed notification does not change any payment
     */
    public function parseWebhook(Request $request): PaymentNotification;
}
