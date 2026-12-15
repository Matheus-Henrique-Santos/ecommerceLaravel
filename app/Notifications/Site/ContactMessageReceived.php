<?php

namespace App\Notifications\Site;

use App\Enums\ContactSubject;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Message sent through the contact page, delivered to the store administrators.
 */
final class ContactMessageReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(
        public string $name,
        public string $email,
        public ContactSubject $subject,
        public string $body,
        public ?string $orderNumber = null,
    ) {}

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

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("[Contato] {$this->subject->label()} — {$this->name}")
            ->replyTo($this->email, $this->name)
            ->markdown('mail.contact.message', [
                'name' => $this->name,
                'email' => $this->email,
                'topic' => $this->subject->label(),
                'orderNumber' => $this->orderNumber,
                'body' => $this->body,
            ]);
    }
}
