<?php

namespace App\Payments;

use RuntimeException;

final class InvalidWebhookPayload extends RuntimeException
{
    public static function malformed(): self
    {
        return new self('Malformed webhook payload.');
    }

    public static function unsupportedType(string $type): self
    {
        return new self("Unsupported webhook event type [{$type}].");
    }
}
