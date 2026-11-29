<?php

namespace App\Payments;

use App\Enums\PaymentStatus;

/**
 * Provider-agnostic view of a verified webhook: which charge changed, to
 * which final status and for how much.
 */
final readonly class PaymentNotification
{
    /**
     * @param  array<string, mixed>  $payload  original body, kept for auditing
     */
    public function __construct(
        public string $eventId,
        public PaymentStatus $status,
        public string $reference,
        public int $amountCents,
        public array $payload = [],
    ) {}
}
