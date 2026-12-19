<?php

namespace App\Notifications\Orders;

use Illuminate\Notifications\Messages\MailMessage;

/**
 * Sent to the customer once the gateway approves the payment.
 */
final class PaymentConfirmed extends OrderMailNotification
{
    public function toMail(object $notifiable): MailMessage
    {
        return $this->message(
            ($this->order->total()->isZero() ? 'Pedido confirmado' : 'Pagamento confirmado')." — pedido {$this->order->number}",
            'mail.orders.paid',
            ['url' => route('orders.show', $this->order)],
        );
    }
}
