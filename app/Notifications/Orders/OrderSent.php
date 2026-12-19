<?php

namespace App\Notifications\Orders;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent to the customer when the order is handed to the carrier.
 */
final class OrderSent extends OrderMailNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return $this->message(
            "Pedido {$this->order->number} enviado",
            'mail.orders.shipped',
            ['url' => route('orders.show', $this->order)],
        );
    }
}
