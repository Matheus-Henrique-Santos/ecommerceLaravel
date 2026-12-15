<?php

namespace App\Enums;

/**
 * Topics offered by the contact form; the label is what the store team sees
 * in the e-mail subject.
 */
enum ContactSubject: string
{
    case Product = 'product';
    case Order = 'order';
    case Returns = 'returns';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Product => 'Dúvida sobre um produto',
            self::Order => 'Meu pedido',
            self::Returns => 'Trocas e devoluções',
            self::Other => 'Outro assunto',
        };
    }
}
