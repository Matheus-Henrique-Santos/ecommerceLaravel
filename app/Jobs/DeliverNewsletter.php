<?php

namespace App\Jobs;

use App\Models\NewsletterIssue;
use App\Models\NewsletterSubscriber;
use App\Notifications\Site\NewsletterPublished;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Queues one e-mail per active subscriber. Running it again only reaches who is missing:
 * the delivery row and the queued e-mail are committed together.
 */
final class DeliverNewsletter implements ShouldQueue
{
    use Queueable;

    /** Behind the orders, payments and password links of the default queue (see the worker in compose.yaml). */
    public const QUEUE = 'newsletter';

    /** Few enough to finish well before the queue gives the job to another worker (retry_after). */
    public const BATCH = 500;

    public int $tries = 5;

    public int $timeout = 60;

    public function __construct(public NewsletterIssue $issue)
    {
        $this->onQueue(self::QUEUE);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function handle(): void
    {
        $subscribers = NewsletterSubscriber::query()
            ->missing($this->issue)
            ->orderBy('id')
            ->limit(self::BATCH)
            ->get();

        foreach ($subscribers as $subscriber) {
            $this->deliverTo($subscriber);
        }

        if ($subscribers->count() === self::BATCH) {
            self::dispatch($this->issue);
        }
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
                Notification::route('mail', $subscriber->email)->notify(new NewsletterPublished($this->issue->subject, $this->issue->body, $subscriber, $this->issue->id));
            }
        });
    }
}
