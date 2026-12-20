<?php

namespace App\Notifications\Site;

use App\Jobs\DeliverNewsletter;
use App\Models\NewsletterSubscriber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * An issue of the newsletter. Without a subscriber it is the copy an admin sends to
 * themselves before the real thing, which has nothing to unsubscribe from.
 */
final class NewsletterPublished extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public function __construct(
        public string $subject,
        public string $body,
        public ?NewsletterSubscriber $subscriber = null,
        public ?int $issueId = null,
    ) {
        if ($subscriber !== null) {
            $this->onQueue(DeliverNewsletter::QUEUE);
        }
    }

    /** Out of attempts: the copy stops counting as delivered, and the panel offers to continue. */
    public function failed(?Throwable $exception): void
    {
        DB::table('newsletter_deliveries')
            ->where('newsletter_issue_id', $this->issueId)
            ->where('newsletter_subscriber_id', $this->subscriber?->id)
            ->delete();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /** Who unsubscribed while the e-mail waited in the queue does not get it. */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        return $this->subscriber === null || $this->subscriber->fresh()?->isActive() === true;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        // About four hours: a mail server that is down does not cost the week's newsletter.
        return [60, 300, 900, 3600, 10800];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $unsubscribeUrl = $this->subscriber === null ? null : route('newsletter.unsubscribe', $this->subscriber->token);

        $message = (new MailMessage)
            ->subject($this->subscriber === null ? "[Teste] {$this->subject}" : $this->subject)
            ->markdown('mail.newsletter.issue', [
                'body' => $this->body,
                'shopUrl' => route('site.shop'),
                'unsubscribeUrl' => $unsubscribeUrl,
            ]);

        return $unsubscribeUrl === null ? $message : $message->withSymfonyMessage(function (Email $email) use ($unsubscribeUrl): void {
            $email->getHeaders()->addTextHeader('List-Unsubscribe', "<{$unsubscribeUrl}>");
        });
    }
}
