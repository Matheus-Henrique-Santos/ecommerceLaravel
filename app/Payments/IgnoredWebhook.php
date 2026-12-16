<?php

namespace App\Payments;

use RuntimeException;

/**
 * A correctly signed notification that does not change any payment (e.g. a
 * boleto that became overdue). It is acknowledged so the provider stops
 * retrying, and nothing is stored.
 */
final class IgnoredWebhook extends RuntimeException
{
    public function __construct(public readonly string $type)
    {
        parent::__construct("Webhook event [{$type}] does not change payments.");
    }
}
