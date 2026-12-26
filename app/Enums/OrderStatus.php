<?php

namespace App\Enums;

/**
 * Lifecycle of an order. Transitions are explicit so a status can never jump
 * backwards (e.g. a delivered order becoming pending again).
 */
enum OrderStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    /** Delivered and then sent back by the customer (withdrawal or defect). */
    case Returned = 'returned';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Aguardando pagamento',
            self::Paid => 'Pago',
            self::Shipped => 'Enviado',
            self::Delivered => 'Entregue',
            self::Cancelled => 'Cancelado',
            self::Returned => 'Devolvido',
        };
    }

    /**
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Pending => [self::Paid, self::Cancelled],
            self::Paid => [self::Shipped, self::Cancelled],
            self::Shipped => [self::Delivered],
            self::Delivered => [self::Returned],
            self::Cancelled, self::Returned => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedTransitions(), true);
    }

    public function isFinal(): bool
    {
        return $this->allowedTransitions() === [];
    }

    /**
     * The sale did not stand: the units are back with the store (or written
     * off) and any money that came in has to go back to the customer.
     */
    public function isUndone(): bool
    {
        return $this === self::Cancelled || $this === self::Returned;
    }

    /**
     * @return list<self>
     */
    public static function undone(): array
    {
        return [self::Cancelled, self::Returned];
    }
}
