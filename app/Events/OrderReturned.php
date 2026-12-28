<?php

namespace App\Events;

use App\Models\Order;
use App\Models\OrderReturn;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Raised when a delivered order is sent back by the customer, all of it or some units
 * (`$return` says which).
 *
 * Dispatched only after the surrounding transaction commits, so listeners
 * never react to a change that was rolled back.
 */
final class OrderReturned implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public Order $order, public ?OrderReturn $return = null) {}
}
