<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * E-mail address that opted in to the store newsletter.
 *
 * Only the address is kept (no name, no tracking). Unsubscribing keeps the
 * row with `unsubscribed_at` set, so the address is not mailed again until
 * its owner subscribes once more.
 *
 * @property string $email
 * @property string $token
 * @property Carbon $subscribed_at
 * @property Carbon|null $unsubscribed_at
 */
class NewsletterSubscriber extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'email',
        'subscribed_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'token',
    ];

    protected static function booted(): void
    {
        static::creating(function (NewsletterSubscriber $subscriber): void {
            $subscriber->token = Str::random(48);
        });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subscribed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<NewsletterSubscriber>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('unsubscribed_at');
    }

    /**
     * Who should get the issue and has no copy queued: a send in progress, or the e-mails
     * given up on.
     *
     * @param  Builder<NewsletterSubscriber>  $query
     */
    public function scopeMissing(Builder $query, NewsletterIssue $issue): void
    {
        $query->whereNull('unsubscribed_at')
            ->where('subscribed_at', '<=', $issue->sent_at)
            ->whereNotExists(fn ($deliveries) => $deliveries->from('newsletter_deliveries')
                ->whereColumn('newsletter_deliveries.newsletter_subscriber_id', 'newsletter_subscribers.id')
                ->where('newsletter_deliveries.newsletter_issue_id', $issue->id));
    }

    public function isActive(): bool
    {
        return $this->unsubscribed_at === null;
    }
}
