<?php

namespace App\Orders;

use DomainException;

/** A return asks for units the customer does not have, or for none at all. */
final class InvalidReturn extends DomainException
{
    public static function nothing(): self
    {
        return new self('Escolha pelo menos uma unidade para devolver.');
    }

    public static function tooMany(string $product, int $left): self
    {
        return new self($left === 0
            ? "Todas as unidades de {$product} já foram devolvidas."
            : "Só restam {$left} unidade(s) de {$product} para devolver.");
    }
}
