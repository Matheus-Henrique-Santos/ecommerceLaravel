<?php

namespace App\Newsletter;

use App\Calendar\BusinessDays;
use App\Jobs\DeliverNewsletter;
use App\Models\NewsletterIssue;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Registers an issue and queues its delivery. The footer promises at most one a week,
 * so that is a rule here and not a habit of whoever writes.
 */
final class SendNewsletter
{
    public const DAYS_BETWEEN_ISSUES = 7;

    /**
     * @throws NewsletterNotDue
     */
    public function __invoke(string $subject, string $body, User $author): NewsletterIssue
    {
        // Two clicks, or two admins, at the same time: the second one finds the first issue.
        return Cache::lock('newsletter-send', 10)->block(5, function () use ($subject, $body, $author): NewsletterIssue {
            $refusal = $this->refusal();

            if ($refusal !== null) {
                throw new NewsletterNotDue($refusal);
            }

            // Together: an issue that counts for the week always has its delivery queued.
            return DB::transaction(function () use ($subject, $body, $author): NewsletterIssue {
                $issue = NewsletterIssue::query()->create([
                    'subject' => $subject,
                    'body' => $body,
                    'sent_by' => $author->id,
                    'sent_at' => now(),
                ]);

                DeliverNewsletter::dispatch($issue);

                return $issue;
            });
        });
    }

    /** Why an issue cannot go out now, for the screen to say it before anyone writes one. */
    public function refusal(): ?string
    {
        $next = $this->nextAllowedAt();

        return match (true) {
            $next?->isFuture() === true => 'O rodapé da loja promete no máximo uma newsletter por semana. A próxima pode sair a partir de '
                .$next->timezone(BusinessDays::TIMEZONE)->format('d/m/Y \à\s H:i').'.',
            NewsletterSubscriber::query()->active()->doesntExist() => 'Ninguém está inscrito na newsletter ainda.',
            default => null,
        };
    }

    private function nextAllowedAt(): ?Carbon
    {
        $last = NewsletterIssue::query()->latest('sent_at')->first();

        return $last?->sent_at->copy()->addDays(self::DAYS_BETWEEN_ISSUES);
    }
}
