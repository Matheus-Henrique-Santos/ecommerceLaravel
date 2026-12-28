<?php

namespace App\Notifications\Orders;

use App\Models\Order;
use App\Models\OrderReturn;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent to the customer when the store records that a delivered order came back, all of it
 * or some units (listed), saying whether money will be given back and how much.
 */
final class OrderReturnRecorded extends OrderMailNotification
{
    public function __construct(Order $order, public ?OrderReturn $return = null)
    {
        parent::__construct($order);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $received = $this->order->payment?->status->wasReceived() === true;
        $return = $this->return?->loadMissing('items.orderItem');

        return $this->message(
            "Devolução do pedido {$this->order->number} registrada",
            'mail.orders.returned',
            [
                'refundDue' => $received,
                'refund' => $received && $return !== null ? $return->refund() : null,
                'returnedItems' => $return === null ? collect() : $return->items,
                'partial' => $this->order->status->acceptsReturn(),
                'shopUrl' => route('site.shop'),
            ],
        );
    }
}
