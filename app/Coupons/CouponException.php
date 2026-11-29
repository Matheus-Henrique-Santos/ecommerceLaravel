<?php

namespace App\Coupons;

use App\ValueObjects\Money;
use DomainException;

/**
 * Reasons a coupon cannot be used. Messages are user facing.
 */
final class CouponException extends DomainException
{
    public static function notFound(): self
    {
        return new self('Cupom inválido.');
    }

    public static function notStarted(): self
    {
        return new self('Este cupom ainda não está válido.');
    }

    public static function expired(): self
    {
        return new self('Este cupom expirou.');
    }

    public static function exhausted(): self
    {
        return new self('Este cupom atingiu o limite de usos.');
    }

    public static function alreadyUsed(): self
    {
        return new self('Você já usou este cupom em outro pedido.');
    }

    public static function belowMinimum(Money $minimum): self
    {
        return new self("Este cupom vale para compras a partir de {$minimum->format()}.");
    }
}
