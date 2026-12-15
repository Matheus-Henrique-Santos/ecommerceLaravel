<?php

use App\Models\NewsletterSubscriber;
use App\Notifications\Site\NewsletterWelcome;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Notification::fake();
});

function newsletterSignUp(string $email, string $from = '/sobre-nos'): TestResponse
{
    return test()->from($from)->post(route('newsletter.subscribe'), ['newsletter_email' => $email]);
}

it('shows the newsletter form in the footer of every storefront page', function () {
    $this->get(route('site.shop'))
        ->assertOk()
        ->assertSee('id="newsletter"', escape: false)
        ->assertSee('name="newsletter_email"', escape: false)
        ->assertSee(route('newsletter.subscribe'), escape: false);
});

it('subscribes a new address and queues the welcome e-mail with an unsubscribe link', function () {
    newsletterSignUp('  Cliente@Example.COM ')
        ->assertRedirect('/sobre-nos#newsletter')
        ->assertSessionHas('newsletter_status');

    $subscriber = NewsletterSubscriber::sole();
    expect($subscriber->email)->toBe('cliente@example.com')
        ->and($subscriber->isActive())->toBeTrue()
        ->and(strlen($subscriber->token))->toBe(48);

    Notification::assertSentOnDemand(NewsletterWelcome::class, function (NewsletterWelcome $notification, array $channels, AnonymousNotifiable $notifiable) use ($subscriber) {
        $mail = $notification->toMail($notifiable);

        return $notifiable->routes['mail'] === 'cliente@example.com'
            && $mail->viewData['unsubscribeUrl'] === route('newsletter.unsubscribe', $subscriber->token);
    });
    expect(new NewsletterWelcome($subscriber))->toBeInstanceOf(ShouldQueue::class);
});

it('answers the same for an address already on the list, without a second row or e-mail', function () {
    newsletterSignUp('cliente@example.com');
    newsletterSignUp('CLIENTE@example.com')
        ->assertRedirect('/sobre-nos#newsletter')
        ->assertSessionHas('newsletter_status', 'Inscrição feita! Enviamos uma confirmação para o seu e-mail.');

    expect(NewsletterSubscriber::count())->toBe(1);
    Notification::assertSentOnDemandTimes(NewsletterWelcome::class, 1);
});

it('rejects an invalid address in its own error bag, without touching the page fields', function (string $email, string $message) {
    newsletterSignUp($email, '/cadastro')
        ->assertRedirect('/cadastro#newsletter')
        ->assertSessionHasErrorsIn('newsletter', ['newsletter_email' => $message])
        ->assertSessionDoesntHaveErrors(['email']);

    expect(NewsletterSubscriber::count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'empty' => ['', 'Informe seu e-mail para receber a newsletter.'],
    'not an e-mail' => ['cliente-sem-arroba', 'Digite um e-mail válido, como nome@exemplo.com.'],
    'too long' => [str_repeat('a', 250).'@example.com', 'O e-mail pode ter no máximo 255 caracteres.'],
]);

it('shows the footer error and keeps the typed address after a failed sign-up', function () {
    newsletterSignUp('cliente-sem-arroba', '/shop');

    $this->get('/shop')
        ->assertSee('Digite um e-mail válido, como nome@exemplo.com.')
        ->assertSee('value="cliente-sem-arroba"', escape: false)
        ->assertSee('aria-describedby="newsletter-email-error"', escape: false);
});

it('unsubscribes through the link of the e-mail and does not mail the address again', function () {
    newsletterSignUp('cliente@example.com');
    $subscriber = NewsletterSubscriber::sole();

    $this->get(route('newsletter.unsubscribe', $subscriber->token))
        ->assertOk()
        ->assertSee('cliente@example.com')
        ->assertSee('Cancelar inscrição');

    $this->delete(route('newsletter.unsubscribe.destroy', $subscriber->token))
        ->assertRedirect(route('newsletter.unsubscribe', $subscriber->token))
        ->assertSessionHas('newsletter_unsubscribed');

    expect($subscriber->fresh()->isActive())->toBeFalse();

    $this->get(route('newsletter.unsubscribe', $subscriber->token))
        ->assertOk()
        ->assertDontSee('Cancelar inscrição')
        ->assertSee('não recebe mais a newsletter');
});

it('subscribes again after unsubscribing and sends a new welcome e-mail', function () {
    newsletterSignUp('cliente@example.com');
    $subscriber = NewsletterSubscriber::sole();
    $this->delete(route('newsletter.unsubscribe.destroy', $subscriber->token));

    newsletterSignUp('cliente@example.com');

    expect($subscriber->fresh()->isActive())->toBeTrue()
        ->and(NewsletterSubscriber::count())->toBe(1);
    Notification::assertSentOnDemandTimes(NewsletterWelcome::class, 2);
});

it('answers 404 for an unknown unsubscribe token', function () {
    $this->get(route('newsletter.unsubscribe', 'token-que-nao-existe'))->assertNotFound();
    $this->delete(route('newsletter.unsubscribe.destroy', 'token-que-nao-existe'))->assertNotFound();
});

it('never exposes the unsubscribe token when the model is serialized', function () {
    $subscriber = NewsletterSubscriber::create(['email' => 'cliente@example.com', 'subscribed_at' => now()]);

    expect($subscriber->toArray())->not->toHaveKey('token');
});

it('limits sign-ups per visitor', function () {
    foreach (range(1, 5) as $i) {
        newsletterSignUp("cliente{$i}@example.com")->assertRedirect();
    }

    newsletterSignUp('cliente6@example.com')
        ->assertTooManyRequests()
        ->assertSee('Muitas tentativas seguidas');
});

it('renders the welcome e-mail in Portuguese with the unsubscribe header', function () {
    $subscriber = NewsletterSubscriber::create(['email' => 'cliente@example.com', 'subscribed_at' => now()]);
    $mail = (new NewsletterWelcome($subscriber))->toMail(new AnonymousNotifiable);

    expect($mail->subject)->toBe('Inscrição na newsletter confirmada')
        ->and((string) $mail->render())->toContain('Cancelar a inscrição')
        ->toContain(route('newsletter.unsubscribe', $subscriber->token));
});
