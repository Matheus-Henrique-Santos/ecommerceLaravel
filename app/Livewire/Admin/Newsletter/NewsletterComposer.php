<?php

namespace App\Livewire\Admin\Newsletter;

use App\Jobs\DeliverNewsletter;
use App\Livewire\Concerns\ShowsFeedback;
use App\Models\NewsletterIssue;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Newsletter\NewsletterNotDue;
use App\Newsletter\SendNewsletter;
use App\Notifications\Site\NewsletterPublished;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Writes an issue of the newsletter, sends a copy to who is writing and then to every
 * subscriber. Every action checks the permission again.
 */
class NewsletterComposer extends Component
{
    use ShowsFeedback;

    public const HISTORY = 10;

    public string $subject = '';

    public string $body = '';

    public function mount(): void
    {
        Gate::authorize('access-admin');
    }

    public function updated(string $property): void
    {
        $this->resetErrorBag($property);
    }

    public function sendTest(): void
    {
        $author = $this->check();
        $author->notify(new NewsletterPublished($this->subject, $this->body));

        $this->say("Teste enviado para {$author->email}.");
    }

    public function send(SendNewsletter $sendNewsletter): void
    {
        $author = $this->check();

        try {
            $sendNewsletter($this->subject, $this->body, $author);
        } catch (NewsletterNotDue $notDue) {
            $this->complain($notDue->getMessage());

            return;
        }

        $this->reset('subject', 'body');
        $this->dispatch('newsletter-sent');
        $this->say('Newsletter a caminho dos inscritos.');
    }

    /** Queues again whoever of the last issue is still without a copy; nobody gets two. */
    public function resume(): void
    {
        Gate::authorize('access-admin');

        $this->reset('notice', 'problem');
        $issue = NewsletterIssue::query()->latest('sent_at')->firstOrFail();
        DeliverNewsletter::dispatch($issue);

        $this->say("Envio de \"{$issue->subject}\" retomado.");
    }

    public function render(SendNewsletter $sendNewsletter): View
    {
        $issues = NewsletterIssue::query()->withCount('recipients')->latest('sent_at')->limit(self::HISTORY)->get();
        $last = $issues->first();

        return view('livewire.admin.newsletter.newsletter-composer', [
            'subscribers' => NewsletterSubscriber::query()->active()->count(),
            'issues' => $issues,
            'refusal' => $sendNewsletter->refusal(),
            'withoutCopy' => $last === null ? 0 : NewsletterSubscriber::query()->missing($last)->count(),
        ]);
    }

    private function check(): User
    {
        Gate::authorize('access-admin');

        $this->reset('notice', 'problem');
        $this->subject = trim($this->subject);
        $this->body = trim($this->body);
        $this->validate([
            'subject' => ['required', 'string', 'max:120'],
            'body' => ['required', 'string', 'min:20', 'max:10000'],
        ], attributes: ['subject' => 'assunto', 'body' => 'texto']);

        /** @var User */
        return auth()->user();
    }
}
