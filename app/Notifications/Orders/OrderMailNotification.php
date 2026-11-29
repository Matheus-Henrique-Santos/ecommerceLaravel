<?php

namespace App\Notifications\Orders;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Base for the e-mails sent along an order's lifecycle.
 *
 * Every message goes through the queue so checkout and webhook requests
 * never wait on SMTP, is only queued after the current transaction commits
 * and is retried with backoff when the mail server is unavailable.
 */
abstract class OrderMailNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public Order $order)
    {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120];
    }

    abstract public function toMail(object $notifiable): MailMessage;

    /**
     * Shared message with the order summary (items, totals and address).
     *
     * @param  array<string, mixed>  $data
     */
    protected function message(string $subject, string $view, array $data = []): MailMessage
    {
        $order = $this->order->loadMissing('items');

        return (new MailMessage)
            ->subject($subject)
            ->markdown($view, ['order' => $order, ...$data]);
    }
}
