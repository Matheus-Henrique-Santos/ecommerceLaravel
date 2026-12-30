<?php

namespace App\Payments;

use DomainException;

final class RefundNotDue extends DomainException
{
    public function __construct(string $message = 'Este pedido não tem valor a devolver.')
    {
        parent::__construct($message);
    }

    /** A refund or a return was recorded after the screen showed the amount due. */
    public static function changedMeanwhile(): self
    {
        return new self('O valor a devolver mudou enquanto esta tela estava aberta: outro reembolso ou devolução foi registrado.');
    }
}
