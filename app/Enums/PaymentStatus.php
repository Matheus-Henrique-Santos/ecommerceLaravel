<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Refused = 'refused';
    /** Paid after its order was cancelled: the money came in and must be refunded by hand. */
    case PaidAfterCancellation = 'paid_after_cancellation';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Aguardando confirmação',
            self::Approved => 'Aprovado',
            self::Refused => 'Recusado',
            self::PaidAfterCancellation => 'Pago após o cancelamento — será reembolsado',
        };
    }

    public function isFinal(): bool
    {
        return $this !== self::Pending;
    }
}
