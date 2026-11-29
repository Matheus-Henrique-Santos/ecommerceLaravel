<?php

namespace App\Payments;

use App\Enums\PaymentStatus;

final readonly class Charge
{
    public function __construct(
        public string $reference,
        public PaymentStatus $status = PaymentStatus::Pending,
    ) {}
}
