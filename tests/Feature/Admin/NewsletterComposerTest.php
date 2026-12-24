<?php

use App\Jobs\DeliverNewsletter;
use App\Livewire\Admin\Newsletter\NewsletterComposer;
use App\Models\NewsletterIssue;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Notifications\Site\NewsletterPublished;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    app()->setLocale('pt_BR');
    Notification::fake();
    $this->admin = User::factory()->admin()->create();
});

function subscribe(string $email): NewsletterSubscriber
{
    return NewsletterSubscriber::query()->create(['email' => $email, 'subscribed_at' => now()->subDay()]);
}

/**
 * @return list<string>
 */
function newsletterRecipients(): array
{
    return Notification::sent(new AnonymousNotifiable, NewsletterPublished::class)
        ->map(fn (NewsletterPublished $sent) => $sent->subscriber->email)->sort()->values()->all();
}

it('keeps the page to admins', function () {
    $this->get(route('admin.newsletter.index'))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route('admin.newsletter.index'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.newsletter.index'))->assertOk()->assertSeeLivewire(NewsletterComposer::class);
});

it('sends a copy to who writes, without registering an issue', function () {
    subscribe('ana@example.com');

    Livewire::actingAs($this->admin)->test(NewsletterComposer::class)
        ->call('sendTest')
        ->assertHasErrors(['subject', 'body'])
        ->assertSee('O campo assunto é obrigatório.')
        ->set('subject', 'Ofertas da semana')
        ->set('body', 'Chegaram **sofás novos** com frete grátis.')
        ->call('sendTest')
        ->assertHasNoErrors()
        ->assertSet('subject', 'Ofertas da semana')
        ->assertSee("Teste enviado para {$this->admin->email}.");

    Notification::assertCount(1);
    Notification::assertSentTo($this->admin, NewsletterPublished::class, function (NewsletterPublished $sent): bool {
        $mail = $sent->toMail($this->admin);

        return $mail->subject === '[Teste] Ofertas da semana' && str_contains((string) $mail->render(), '>sofás novos</strong>');
    });
    expect(NewsletterIssue::count())->toBe(0);
});

it('sends to every active subscriber once, with the way out', function () {
    $ana = subscribe('ana@example.com');
    subscribe('rui@example.com');
    subscribe('saiu@example.com')->forceFill(['unsubscribed_at' => now()])->save();

    Livewire::actingAs($this->admin)->test(NewsletterComposer::class)
        ->set('subject', 'Ofertas da semana')
        ->set('body', 'Chegaram sofás novos com frete grátis.')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('subject', '')
        ->assertSee('Newsletter a caminho dos inscritos.')
        ->assertSee('Ofertas da semana');

    $issue = NewsletterIssue::sole();
    expect(newsletterRecipients())->toBe(['ana@example.com', 'rui@example.com'])
        ->and($issue->recipients()->count())->toBe(2);

    $html = (string) (new NewsletterPublished($issue->subject, $issue->body, $ana))->toMail(new AnonymousNotifiable)->render();
    expect($html)->toContain(route('newsletter.unsubscribe', $ana->token));

    // The job runs again (a worker that died, a retry): nobody gets a second copy.
    DeliverNewsletter::dispatchSync($issue);
    expect(newsletterRecipients())->toHaveCount(2);
});

it('continues an interrupted send only with who is missing', function () {
    $ana = subscribe('ana@example.com');
    subscribe('rui@example.com');
    $issue = NewsletterIssue::query()->create(['subject' => 'Ofertas', 'body' => 'Sofás novos na loja.', 'sent_at' => now()]);
    DB::table('newsletter_deliveries')->insert(['newsletter_issue_id' => $issue->id, 'newsletter_subscriber_id' => $ana->id, 'created_at' => now()]);
    $this->travel(1)->minutes();
    NewsletterSubscriber::query()->create(['email' => 'depois@example.com', 'subscribed_at' => now()]);

    DeliverNewsletter::dispatchSync($issue);

    expect(newsletterRecipients())->toBe(['rui@example.com']);
});

it('gives back the copy that could not be sent, for the panel to continue', function () {
    $ana = subscribe('ana@example.com');
    $page = Livewire::actingAs($this->admin)->test(NewsletterComposer::class)
        ->set('subject', 'Ofertas da semana')
        ->set('body', 'Chegaram sofás novos com frete grátis.')
        ->call('send')
        ->assertDontSee('Continuar envio');

    $issue = NewsletterIssue::sole();
    (new NewsletterPublished($issue->subject, $issue->body, $ana, $issue->id))->failed(null);

    $page->call('$refresh')->assertSee('Falta 1 pessoa na última newsletter')
        ->call('resume')
        ->assertSee('retomado.')
        ->assertDontSee('Continuar envio');
    expect(newsletterRecipients())->toBe(['ana@example.com', 'ana@example.com'])
        ->and($issue->recipients()->count())->toBe(1);
});

it('waits behind payments, orders and password links, in batches', function () {
    Queue::fake();
    $ana = subscribe('ana@example.com');
    $issue = NewsletterIssue::query()->create(['subject' => 'Ofertas', 'body' => 'Sofás novos na loja.', 'sent_at' => now()]);

    expect((new NewsletterPublished('Ofertas', 'Sofás novos.', $ana, $issue->id))->queue)->toBe('newsletter')
        ->and((new NewsletterPublished('Ofertas', 'Sofás novos.'))->queue)->toBeNull()
        ->and(file_get_contents(base_path('compose.yaml')))->toContain('--queue=default,newsletter');

    foreach (range(1, DeliverNewsletter::BATCH) as $i) {
        subscribe("cliente{$i}@example.com");
    }
    (new DeliverNewsletter($issue))->handle();

    Queue::assertPushedOn('newsletter', DeliverNewsletter::class);
    expect($issue->recipients()->count())->toBe(DeliverNewsletter::BATCH);
    (new DeliverNewsletter($issue))->handle();
    expect($issue->recipients()->count())->toBe(DeliverNewsletter::BATCH + 1);
    Queue::assertPushed(DeliverNewsletter::class, 1);
});

it('does not reach who unsubscribed while the e-mail waited in the queue', function () {
    $ana = subscribe('ana@example.com');
    $waiting = new NewsletterPublished('Ofertas', 'Sofás novos na loja.', $ana);
    expect($waiting->shouldSend(new AnonymousNotifiable, 'mail'))->toBeTrue();

    $this->delete(route('newsletter.unsubscribe.destroy', $ana->token));

    expect($waiting->shouldSend(new AnonymousNotifiable, 'mail'))->toBeFalse();
});

it('keeps the promise of one a week, and does not send to nobody', function () {
    $compose = fn () => Livewire::actingAs($this->admin)->test(NewsletterComposer::class)
        ->set('subject', 'Ofertas da semana')
        ->set('body', 'Chegaram sofás novos com frete grátis.')
        ->call('send');

    $this->travelTo('2026-12-20 15:00:00');
    $compose()->assertSee('Ninguém está inscrito na newsletter ainda.')->assertSet('subject', 'Ofertas da semana');

    subscribe('ana@example.com');
    $compose()->assertSee('Newsletter a caminho dos inscritos.');

    $this->travel(6)->days();
    $compose()->assertSee('A próxima pode sair a partir de 27/12/2026 às 12:00.')->assertSet('body', 'Chegaram sofás novos com frete grátis.');
    expect(NewsletterIssue::count())->toBe(1);

    $this->travel(1)->days();
    $compose()->assertSee('Newsletter a caminho dos inscritos.');
    expect(NewsletterIssue::count())->toBe(2);
});

it('says before the writing when the next one can go out, and offers only the test until then', function () {
    $page = fn () => Livewire::actingAs($this->admin)->test(NewsletterComposer::class);

    $page()->assertSee('Ninguém está inscrito na newsletter ainda.')->assertDontSee('Enviar aos inscritos')->assertSee('Enviar teste para mim');

    subscribe('ana@example.com');
    $page()->assertSee('Enviar aos inscritos')
        ->set('subject', 'Ofertas da semana')
        ->set('body', 'Chegaram sofás novos com frete grátis.')
        ->call('send')
        ->assertDispatched('newsletter-sent');

    $page()->assertSee('A próxima pode sair a partir de')->assertDontSee('Enviar aos inscritos');
});

it('signs the e-mails as the store, in Portuguese', function () {
    $html = (string) (new NewsletterPublished('Ofertas', 'Sofás novos.', subscribe('ana@example.com')))->toMail(new AnonymousNotifiable)->render();

    expect($html)->toContain('newsletter da '.config('app.name'))
        ->toContain('Todos os direitos reservados.')
        ->not->toContain('All rights reserved.');
});

it('sends only by the button: Enter in the subject does nothing', function () {
    Livewire::actingAs($this->admin)->test(NewsletterComposer::class)
        ->assertSeeHtml('wire:model="subject" maxlength="120" required x-on:keydown.enter.prevent')
        ->assertSeeHtml('wire:confirm="Enviar para');
});

it('has the notice in Portuguese for a session that expired while the page was open', function () {
    $this->actingAs($this->admin)->get(route('admin.newsletter.index'))
        ->assertOk()
        ->assertSee('<div id="session-expired" class="session-expired" role="alert" hidden>', false)
        ->assertSee('Esta página expirou.')
        ->assertSee('js/session-expired.js');
});
