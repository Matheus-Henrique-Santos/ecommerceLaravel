<?php

namespace App\Notifications\Orders;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent to the customer as soon as the order is placed.
 */
final class OrderConfirmation extends OrderMailNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return $this->message(
            "Recebemos seu pedido {$this->order->number}",
            'mail.orders.placed',
            ['url' => route('orders.show', $this->order)],
        );
    }
}
