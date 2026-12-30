<?php

namespace App\Notifications\Orders;

use App\Models\Order;
use App\Models\OrderReturn;
use App\ValueObjects\Money;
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

    /** Still to give back for the units returned so far, as the order page shows it. */
    public int $refundDueCents = 0;

    public function __construct(Order $order, public ?OrderReturn $return = null)
    {
        parent::__construct($order);

        $this->partial = $order->status->acceptsReturn();
        $this->wholeAtOnce = ! $this->partial && $order->returns()->count() <= 1;
        $this->refundDueCents = $order->refundDue()->cents;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $received = $this->order->payment?->status->wasReceived() === true;
        $return = $this->return?->loadMissing('items.orderItem');

        return $this->message(
            "Devolução do pedido {$this->order->number} registrada",
            'mail.orders.returned',
            [
                'refundDue' => $received && ($this->wholeAtOnce || $this->refundDueCents > 0),
                'refund' => $received && ! $this->wholeAtOnce && $this->refundDueCents > 0 ? Money::fromCents($this->refundDueCents) : null,
                'returnedItems' => $return === null ? collect() : $return->items,
                'partial' => $this->partial,
                // The last units of an order returned in parts: "o restante", not "os itens".
                'rest' => ! $this->partial && ! $this->wholeAtOnce,
                'shopUrl' => route('site.shop'),
            ],
        );
    }
}
