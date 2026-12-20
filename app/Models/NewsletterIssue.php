<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A newsletter sent to everyone subscribed at that moment.
 *
 * @property int $id
 * @property string $subject
 * @property string $body Markdown
 * @property Carbon $sent_at
 */
class NewsletterIssue extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = ['subject', 'body', 'sent_by', 'sent_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sent_at' => 'datetime'];
    }

    /**
     * Who a copy was queued for.
     *
     * @return BelongsToMany<NewsletterSubscriber, $this>
     */
    public function recipients(): BelongsToMany
    {
        return $this->belongsToMany(NewsletterSubscriber::class, 'newsletter_deliveries');
    }
}
