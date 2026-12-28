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
    /** More units are still with the customer (read now: the e-mail is rendered later, in a worker). */
    public bool $partial;

    /** The whole order came back in this one return: the money to give back is all that was paid. */
    public bool $wholeAtOnce;

    public function __construct(Order $order, public ?OrderReturn $return = null)
    {
        parent::__construct($order);

        $this->partial = $order->status->acceptsReturn();
        $this->wholeAtOnce = ! $this->partial && $order->returns()->count() <= 1;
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
                'refund' => $received && $return !== null && ! $this->wholeAtOnce ? $return->refund() : null,
                'returnedItems' => $return === null ? collect() : $return->items,
                'partial' => $this->partial,
                'shopUrl' => route('site.shop'),
            ],
        );
    }
}
