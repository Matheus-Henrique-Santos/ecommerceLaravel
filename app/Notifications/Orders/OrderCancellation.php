<?php

namespace App\Notifications\Orders;

use App\Enums\PaymentStatus;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent to the customer when the order is cancelled, explaining whether it
 * was caused by a refused payment and, when it was already paid, that the
 * money will be given back.
 */
final class OrderCancellation extends OrderMailNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return $this->message(
            "Pedido {$this->order->number} cancelado",
            'mail.orders.cancelled',
            [
                'paymentRefused' => $this->order->payment?->status === PaymentStatus::Refused,
                'refundDue' => $this->order->payment?->status->wasReceived() ?? false,
                'shopUrl' => route('site.shop'),
            ],
        );
    }
}
