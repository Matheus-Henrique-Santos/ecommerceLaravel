<?php

namespace App\Payments;

use App\Models\Order;
use Illuminate\Http\Request;

/**
 * Boundary between the store and a payment provider. Drivers translate the
 * provider's API into these two operations, so orders, jobs and controllers
 * never depend on a specific provider.
 */
interface PaymentGateway
{
    /**
     * Identifier persisted with payments and webhook events (e.g. "fake").
     */
    public function name(): string;

    /**
     * Opens a charge for the order total on the provider.
     */
    public function createCharge(Order $order): Charge;

    /**
     * Authenticates an incoming webhook and normalizes its payload.
     *
     * @throws InvalidWebhookSignature when the request was not signed by the provider
     * @throws InvalidWebhookPayload when the signed payload is not a supported notification
     */
    public function parseWebhook(Request $request): PaymentNotification;
}
