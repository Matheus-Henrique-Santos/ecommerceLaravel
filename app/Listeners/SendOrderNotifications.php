<?php

namespace App\Listeners;

use App\Enums\Role;
use App\Events\OrderCancelled;
use App\Events\OrderPaid;
use App\Events\OrderPlaced;
use App\Events\OrderReturned;
use App\Events\OrderShipped;
use App\Models\User;
use App\Notifications\Orders\NewOrderReceived;
use App\Notifications\Orders\OrderCancellation;
use App\Notifications\Orders\OrderConfirmation;
use App\Notifications\Orders\OrderReturnRecorded;
use App\Notifications\Orders\OrderSent;
use App\Notifications\Orders\PaymentConfirmed;
use Illuminate\Support\Facades\Notification;

/**
 * Maps order lifecycle events to the e-mails customers and admins receive.
 *
 * The listener itself is synchronous and cheap: it only queues the
 * notifications, which do the actual rendering and delivery in a worker.
 */
final class SendOrderNotifications
{
    public function handleOrderPlaced(OrderPlaced $event): void
    {
        $order = $event->order;

        $order->user->notify(new OrderConfirmation($order));

        Notification::send(
            User::query()->where('role', Role::Admin)->get(),
            new NewOrderReceived($order),
        );
    }

    public function handleOrderPaid(OrderPaid $event): void
    {
        $event->order->user->notify(new PaymentConfirmed($event->order));
    }

    public function handleOrderShipped(OrderShipped $event): void
    {
        $event->order->user->notify(new OrderSent($event->order));
    }

    public function handleOrderCancelled(OrderCancelled $event): void
    {
        $event->order->user->notify(new OrderCancellation($event->order));
    }

    public function handleOrderReturned(OrderReturned $event): void
    {
        $event->order->user->notify(new OrderReturnRecorded($event->order, $event->return));
    }
}
