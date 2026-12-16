<?php

namespace App\Payments;

use App\Enums\PaymentStatus;
use Carbon\CarbonInterface;

final readonly class Charge
{
    /**
     * @param  array<string, mixed>|null  $details  what the customer needs to pay (e.g. the boleto's digitable line)
     * @param  CarbonInterface|null  $expiresAt  until when the charge can still be paid; the order is kept pending until then
     */
    public function __construct(
        public string $reference,
        public PaymentStatus $status = PaymentStatus::Pending,
        public ?array $details = null,
        public ?CarbonInterface $expiresAt = null,
    ) {}
}
