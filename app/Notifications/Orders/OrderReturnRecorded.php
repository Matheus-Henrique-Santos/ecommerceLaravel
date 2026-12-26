<?php

namespace App\Notifications\Orders;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent to the customer when the store records that a delivered order came
 * back, saying whether the money they paid will be given back.
 */
final class OrderReturnRecorded extends OrderMailNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return $this->message(
            "Devolução do pedido {$this->order->number} registrada",
            'mail.orders.returned',
            [
                'refundDue' => $this->order->payment?->status->wasReceived() === true,
                'shopUrl' => route('site.shop'),
            ],
        );
    }
}
