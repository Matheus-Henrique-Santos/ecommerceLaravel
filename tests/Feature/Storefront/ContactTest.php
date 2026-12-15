<?php

use App\Enums\ContactSubject;
use App\Models\User;
use App\Notifications\Site\ContactMessageReceived;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
});

/**
 * @param  array<string, string>  $overrides
 * @return array<string, string>
 */
function contactForm(array $overrides = []): array
{
    return [
        'name' => 'Cliente Contato',
        'email' => 'cliente@example.com',
        'subject' => 'order',
        'order_number' => '',
        'message' => 'Quero alterar o endereço de entrega do meu pedido.',
        ...$overrides,
    ];
}

it('shows the contact page with the service hours and the form', function () {
    $this->get(route('site.contato'))
        ->assertOk()
        ->assertSee('Fale com a gente')
        ->assertSee('Segunda a sexta, das 9h às 18h')
        ->assertSee('Trocas e devoluções')
        ->assertSee(route('contact.store'), escape: false);
});

it('fills name and e-mail for a signed-in customer', function () {
    $customer = User::factory()->create(['name' => 'Ana Cliente', 'email' => 'ana@example.com']);

    $this->actingAs($customer)->get(route('site.contato'))
        ->assertSee('value="Ana Cliente"', escape: false)
        ->assertSee('value="ana@example.com"', escape: false);
});

it('e-mails the message to every administrator with reply-to set to the visitor', function () {
    $admins = User::factory()->admin()->count(2)->create();
    $customer = User::factory()->create();

    $this->post(route('contact.store'), contactForm(['order_number' => ' PED-000123 ']))
        ->assertRedirect(route('site.contato'))
        ->assertSessionHas('contact_status');

    Notification::assertSentTo($admins, ContactMessageReceived::class, function (ContactMessageReceived $notification) {
        $mail = $notification->toMail(new AnonymousNotifiable);

        return $notification->orderNumber === 'PED-000123'
            && $mail->subject === '[Contato] Meu pedido — Cliente Contato'
            && $mail->replyTo === [['cliente@example.com', 'Cliente Contato']];
    });
    Notification::assertNotSentTo($customer, ContactMessageReceived::class);
    expect(new ContactMessageReceived('a', 'a@example.com', ContactSubject::Other, 'mensagem'))
        ->toBeInstanceOf(ShouldQueue::class);
});

it('shows the confirmation after sending', function () {
    $this->followingRedirects()
        ->post(route('contact.store'), contactForm())
        ->assertOk()
        ->assertSee('Mensagem enviada! Respondemos em até 1 dia útil no e-mail informado.');
});

it('validates the form with messages in Portuguese', function (array $overrides, string $field, string $message) {
    User::factory()->admin()->create();

    $this->from(route('site.contato'))
        ->post(route('contact.store'), contactForm($overrides))
        ->assertRedirect(route('site.contato'))
        ->assertSessionHasErrors([$field => $message]);

    Notification::assertNothingSent();
})->with([
    'no name' => [['name' => '   '], 'name', 'Informe seu nome.'],
    'bad e-mail' => [['email' => 'cliente'], 'email', 'Digite um e-mail válido, como nome@exemplo.com.'],
    'unknown subject' => [['subject' => 'spam'], 'subject', 'Escolha um dos assuntos da lista.'],
    'short message' => [['message' => 'Oi'], 'message', 'Conte um pouco mais: a mensagem precisa de pelo menos 10 caracteres.'],
    'long message' => [['message' => str_repeat('a', 2001)], 'message', 'A mensagem pode ter no máximo 2.000 caracteres.'],
    'long order number' => [['order_number' => str_repeat('9', 41)], 'order_number', 'O número do pedido pode ter no máximo 40 caracteres.'],
]);

it('escapes the visitor text in the e-mail sent to the store', function () {
    $mail = (new ContactMessageReceived(
        name: 'Visitante',
        email: 'v@example.com',
        subject: ContactSubject::Other,
        body: "<script>alert(1)</script>\nsegunda linha",
    ))->toMail(new AnonymousNotifiable);

    $html = (string) $mail->render();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->toContain('&lt;script&gt;')
        ->toContain('segunda linha');
});

it('limits messages per visitor', function () {
    foreach (range(1, 5) as $i) {
        $this->post(route('contact.store'), contactForm())->assertRedirect();
    }

    $this->post(route('contact.store'), contactForm())->assertTooManyRequests();
});

it('keeps its own limit, so other forms sent from the same IP do not block it', function () {
    // Regression: with a bare throttle:5,1 every throttled route of an IP shared one
    // counter, and the e2e visitor who had just signed up and subscribed got a 429 here.
    foreach (range(1, 5) as $i) {
        $this->post(route('newsletter.subscribe'), ['newsletter_email' => "cliente{$i}@example.com"])->assertRedirect();
    }
    $this->post(route('newsletter.subscribe'), ['newsletter_email' => 'cliente6@example.com'])->assertTooManyRequests();

    $this->post(route('contact.store'), contactForm())
        ->assertRedirect(route('site.contato'))
        ->assertSessionHas('contact_status');
});
