<?php

namespace App\Notifications\Orders;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Alerts the store administrators that a new order came in.
 */
final class NewOrderReceived extends OrderMailNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return $this->message(
            "Novo pedido {$this->order->number} — {$this->order->total()->format()}",
            'mail.orders.admin-new-order',
            ['url' => route('admin.orders.show', $this->order)],
        );
    }
}
