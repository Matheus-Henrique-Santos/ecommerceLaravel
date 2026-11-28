<?php

namespace App\Orders;

use App\Models\Product;
use DomainException;

/**
 * Reasons an order cannot be placed. Messages are user facing.
 */
final class CheckoutException extends DomainException
{
    public static function emptyCart(): self
    {
        return new self('Seu carrinho está vazio.');
    }

    public static function unavailable(string $productName): self
    {
        return new self("O produto \"{$productName}\" não está mais disponível. Remova-o do carrinho para continuar.");
    }

    public static function insufficientStock(Product $product): self
    {
        return new self(match ($product->stock) {
            0 => "O produto \"{$product->name}\" esgotou. Remova-o do carrinho para continuar.",
            1 => "Só resta 1 unidade de \"{$product->name}\". Ajuste a quantidade no carrinho.",
            default => "Só restam {$product->stock} unidades de \"{$product->name}\". Ajuste a quantidade no carrinho.",
        });
    }

    public static function totalChanged(): self
    {
        return new self('O valor do pedido mudou desde que você abriu esta página. Confira o resumo e confirme novamente.');
    }
}
