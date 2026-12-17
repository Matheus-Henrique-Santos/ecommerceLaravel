<?php

namespace App\Payments;

use App\Models\Order;
use RuntimeException;

/**
 * The order stopped waiting for payment (it expired or was cancelled) before
 * its charge could be opened, so no charge is opened for it.
 */
final class OrderNotPayable extends RuntimeException
{
    public function __construct(public readonly Order $order)
    {
        parent::__construct("Order {$order->number} is {$order->status->value} and cannot be charged.");
    }
}
