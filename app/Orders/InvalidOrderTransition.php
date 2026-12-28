<?php

namespace App\Orders;

use App\Enums\OrderStatus;
use DomainException;

final class InvalidOrderTransition extends DomainException
{
    public static function between(OrderStatus $from, OrderStatus $to): self
    {
        return new self("Um pedido \"{$from->label()}\" não pode passar para \"{$to->label()}\".");
    }

    public static function changed(OrderStatus $current): self
    {
        return new self("O pedido agora está \"{$current->label()}\".");
    }

    public static function returnedMeanwhile(): self
    {
        return new self('Outra devolução deste pedido foi registrada enquanto esta tela estava aberta.');
    }
}
