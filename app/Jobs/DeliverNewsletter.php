<?php

namespace App\Jobs;

use App\Models\NewsletterIssue;
use App\Models\NewsletterSubscriber;
use App\Notifications\Site\NewsletterPublished;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Queues one e-mail per active subscriber. Running it again only reaches who is missing:
 * the delivery row and the queued e-mail are committed together.
 */
final class DeliverNewsletter implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 300;

    public function __construct(public NewsletterIssue $issue) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(): void
    {
        NewsletterSubscriber::query()
            ->active()
            ->where('subscribed_at', '<=', $this->issue->sent_at)
            ->whereNotExists(fn ($query) => $query->from('newsletter_deliveries')
                ->whereColumn('newsletter_deliveries.newsletter_subscriber_id', 'newsletter_subscribers.id')
                ->where('newsletter_deliveries.newsletter_issue_id', $this->issue->id))
            ->chunkById(200, function (Collection $subscribers): void {
                foreach ($subscribers as $subscriber) {
                    $this->deliverTo($subscriber);
                }
            });
    }

    private function deliverTo(NewsletterSubscriber $subscriber): void
    {
        DB::transaction(function () use ($subscriber): void {
            $reserved = DB::table('newsletter_deliveries')->insertOrIgnore([
                'newsletter_issue_id' => $this->issue->id,
                'newsletter_subscriber_id' => $subscriber->id,
                'created_at' => now(),
            ]);

            if ($reserved === 1) {
                Notification::route('mail', $subscriber->email)->notify(new NewsletterPublished($this->issue->subject, $this->issue->body, $subscriber));
            }
        });
    }
}
