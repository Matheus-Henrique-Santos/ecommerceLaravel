<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Refused = 'refused';
    /** Paid after its order was cancelled: the money came in and must be refunded by hand. */
    case PaidAfterCancellation = 'paid_after_cancellation';
    /** The order was cancelled or returned and the money went back to the customer. */
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Aguardando confirmação',
            self::Approved => 'Aprovado',
            self::Refused => 'Recusado',
            self::PaidAfterCancellation => 'Pago após o cancelamento — será reembolsado',
            self::Refunded => 'Reembolsado',
        };
    }

    public function isFinal(): bool
    {
        return $this !== self::Pending;
    }

    /**
     * The customer's money came in, even if it was given back later.
     */
    public function wasReceived(): bool
    {
        return in_array($this, [self::Approved, self::PaidAfterCancellation, self::Refunded], true);
    }
}
