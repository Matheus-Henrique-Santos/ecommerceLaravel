<?php

namespace App\Notifications\Site;

use App\Models\NewsletterSubscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Symfony\Component\Mime\Email;

/**
 * Confirms a newsletter sign-up and carries the unsubscribe link.
 */
final class NewsletterWelcome extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public NewsletterSubscriber $subscriber)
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

    public function toMail(object $notifiable): MailMessage
    {
        $unsubscribeUrl = route('newsletter.unsubscribe', $this->subscriber->token);

        return (new MailMessage)
            ->subject('Inscrição na newsletter confirmada')
            ->markdown('mail.newsletter.welcome', [
                'shopUrl' => route('site.shop'),
                'unsubscribeUrl' => $unsubscribeUrl,
            ])
            ->withSymfonyMessage(function (Email $message) use ($unsubscribeUrl): void {
                $message->getHeaders()->addTextHeader('List-Unsubscribe', "<{$unsubscribeUrl}>");
            });
    }
}
