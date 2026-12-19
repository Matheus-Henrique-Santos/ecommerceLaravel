<?php

use App\Cart\CartService;
use App\Livewire\Admin\Products\ProductEditor;
use App\Livewire\Checkout\CheckoutPage;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;

/**
 * The control with this attribute is marked as invalid and described by an element that
 * holds the message: what a screen reader announces when the field gets the focus.
 */
function expectFieldError(string $html, string $control, string $message): void
{
    $document = new DOMDocument;
    @$document->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $field = null;

    foreach (['input', 'select', 'textarea'] as $tag) {
        foreach ($document->getElementsByTagName($tag) as $element) {
            if (in_array($control, [$element->getAttribute('name'), $element->getAttribute('wire:model')], true)) {
                $field = $element;
            }
        }
    }

    expect($field)->not->toBeNull("no field {$control}")
        ->and($field->getAttribute('aria-invalid'))->toBe('true');

    $described = collect(preg_split('/\s+/', trim($field->getAttribute('aria-describedby'))))
        ->map(fn (string $id) => $document->getElementById($id)?->textContent)
        ->implode(' ');

    expect($described)->toContain($message);
}

beforeEach(fn () => app()->setLocale('pt_BR'));

it('ties each checkout error to its field, in Portuguese', function () {
    $this->actingAs(User::factory()->create());
    app(CartService::class)->add(Product::factory()->create(['stock' => 5]));

    $html = Livewire::test(CheckoutPage::class)->call('placeOrder')->html();

    expectFieldError($html, 'form.zipCode', 'O campo CEP é obrigatório.');
    expectFieldError($html, 'form.state', 'O campo estado é obrigatório.');
    expectFieldError($html, 'form.street', 'O campo endereço é obrigatório.');
    expectFieldError($html, 'form.number', 'O campo número é obrigatório.');
    expectFieldError($html, 'form.district', 'O campo bairro é obrigatório.');
    expectFieldError($html, 'form.city', 'O campo cidade é obrigatório.');
});

it('ties the coupon error to its field', function () {
    $this->actingAs(User::factory()->create());
    app(CartService::class)->add(Product::factory()->create(['stock' => 5]));

    $html = Livewire::test(CheckoutPage::class)->call('applyCoupon')->html();

    expectFieldError($html, 'couponCode', 'Informe o código do cupom.');
});

it('ties each product error to its field, in Portuguese', function () {
    $html = Livewire::actingAs(User::factory()->admin()->create())
        ->test(ProductEditor::class)
        ->set('form.stock', '-1')
        ->call('save')
        ->html();

    expectFieldError($html, 'form.name', 'O campo nome é obrigatório.');
    expectFieldError($html, 'form.categoryId', 'O campo categoria é obrigatório.');
    expectFieldError($html, 'form.sku', 'O campo SKU é obrigatório.');
    expectFieldError($html, 'form.price', 'O campo preço é obrigatório.');
    expectFieldError($html, 'form.stock', 'O campo estoque deve ser pelo menos 0.');
});

it('ties the sign in and sign up errors to their fields, in Portuguese', function () {
    $login = $this->from(route('login'))->followingRedirects()
        ->post(route('login.store'), ['login' => 'ninguem@example.com', 'password' => 'errada']);
    expectFieldError((string) $login->getContent(), 'login', 'Usuário, e-mail ou senha incorretos.');

    User::factory()->create(['email' => 'ana@example.com']);
    $register = $this->from(route('register'))->followingRedirects()
        ->post(route('register.store'), ['name' => '', 'email' => 'ana@example.com', 'password' => 'abc', 'password_confirmation' => 'abd']);
    $html = (string) $register->getContent();
    expectFieldError($html, 'name', 'O campo nome é obrigatório.');
    expectFieldError($html, 'email', 'Já existe um cadastro com este valor no campo e-mail.');
    expectFieldError($html, 'password', 'A confirmação do campo senha não confere.');
});

it('leaves valid fields unmarked', function () {
    $this->get(route('login'))->assertOk()->assertDontSee('aria-invalid', escape: false);
});
