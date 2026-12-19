<?php

namespace App\Notifications\Orders;

use App\Models\Order;
use App\ValueObjects\Money;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells the store administrators that a cancelled order was paid anyway
 * (e.g. a boleto paid before the bank processed its cancellation), so the
 * money has to be refunded to the customer by hand.
 */
final class RefundRequired extends OrderMailNotification
{
    public function __construct(Order $order, public int $receivedCents)
    {
        parent::__construct($order);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return $this->message(
            "Reembolso necessário: pedido {$this->order->number} pago após o cancelamento",
            'mail.orders.admin-refund-required',
            [
                'received' => Money::fromCents($this->receivedCents),
                'reference' => $this->order->payment?->reference,
                'url' => route('admin.orders.show', $this->order),
            ],
        );
    }
}
