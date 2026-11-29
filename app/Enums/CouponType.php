<?php

namespace App\Enums;

/**
 * How a coupon's `value` is interpreted: a whole percentage (1–100) of the
 * subtotal or a fixed amount in cents.
 */
enum CouponType: string
{
    case Percentage = 'percentage';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::Percentage => 'Percentual',
            self::Fixed => 'Valor fixo',
        };
    }
}
