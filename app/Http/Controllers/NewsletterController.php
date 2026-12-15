<?php

namespace App\Http\Controllers;

use App\Http\Requests\Site\NewsletterRequest;
use App\Models\NewsletterSubscriber;
use App\Notifications\Site\NewsletterWelcome;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Notification;

class NewsletterController extends Controller
{
    /**
     * The answer is the same whether the address is new or already on the
     * list, so the form cannot be used to find out who subscribed; the
     * welcome e-mail goes out only when the address becomes active, so
     * repeating the form does not flood anyone's inbox.
     */
    public function store(NewsletterRequest $request): RedirectResponse
    {
        $subscriber = NewsletterSubscriber::query()->createOrFirst(
            ['email' => $request->validated('newsletter_email')],
            ['subscribed_at' => now()],
        );

        $activated = $subscriber->wasRecentlyCreated;

        if (! $subscriber->isActive()) {
            $subscriber->forceFill(['subscribed_at' => now(), 'unsubscribed_at' => null])->save();
            $activated = true;
        }

        if ($activated) {
            Notification::route('mail', $subscriber->email)->notify(new NewsletterWelcome($subscriber));
        }

        return back()
            ->withFragment('newsletter')
            ->with('newsletter_status', 'Inscrição feita! Enviamos uma confirmação para o seu e-mail.');
    }

    public function edit(string $token): View
    {
        return view('site.newsletter-unsubscribe', [
            'subscriber' => $this->findByToken($token),
        ]);
    }

    public function destroy(string $token): RedirectResponse
    {
        $subscriber = $this->findByToken($token);

        if ($subscriber->isActive()) {
            $subscriber->forceFill(['unsubscribed_at' => now()])->save();
        }

        return redirect()
            ->route('newsletter.unsubscribe', $token)
            ->with('newsletter_unsubscribed', 'Pronto: você não vai mais receber a newsletter.');
    }

    private function findByToken(string $token): NewsletterSubscriber
    {
        return NewsletterSubscriber::query()->where('token', $token)->firstOrFail();
    }
}
