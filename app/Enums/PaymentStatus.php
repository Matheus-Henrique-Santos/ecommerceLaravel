<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Refused = 'refused';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Aguardando confirmação',
            self::Approved => 'Aprovado',
            self::Refused => 'Recusado',
        };
    }

    public function isFinal(): bool
    {
        return $this !== self::Pending;
    }
}
