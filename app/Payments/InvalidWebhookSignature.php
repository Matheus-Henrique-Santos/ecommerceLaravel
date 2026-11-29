<?php

namespace App\Payments;

use RuntimeException;

final class InvalidWebhookSignature extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Invalid webhook signature.');
    }
}
