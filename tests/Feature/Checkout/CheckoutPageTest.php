<?php

use App\Cart\CartService;
use App\Livewire\Cart\CartPage;
use App\Livewire\Checkout\CheckoutPage;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use Livewire\Livewire;

function fillAddress($component)
{
    return $component
        ->set('form.zipCode', '01310100')
        ->set('form.street', 'Avenida Paulista')
        ->set('form.number', '1000')
        ->set('form.district', 'Bela Vista')
        ->set('form.city', 'São Paulo')
        ->set('form.state', 'sp');
}

beforeEach(function () {
    $this->customer = User::factory()->create();
});

it('requires authentication', function () {
    $this->get(route('checkout'))->assertRedirect(route('login'));
});

it('sends customers with an empty cart back to the cart page', function () {
    Livewire::actingAs($this->customer)
        ->test(CheckoutPage::class)
        ->assertRedirect(route('site.cart'));
});

it('shows the order summary', function () {
    $this->actingAs($this->customer);
    $product = Product::factory()->create(['name' => 'Cadeira Eames', 'price_cents' => 45_000, 'stock' => 5]);
    app(CartService::class)->add($product, 2);

    $this->get(route('checkout'))
        ->assertOk()
        ->assertSeeLivewire(CheckoutPage::class)
        ->assertSee('2× Cadeira Eames')
        ->assertSee('R$ 900,00');
});

it('validates the delivery address', function (string $field, string $value) {
    $this->actingAs($this->customer);
    app(CartService::class)->add(Product::factory()->create(['stock' => 5]));

    fillAddress(Livewire::test(CheckoutPage::class))
        ->set("form.{$field}", $value)
        ->call('placeOrder')
        ->assertHasErrors("form.{$field}")
        ->assertNoRedirect();

    $this->assertDatabaseCount('orders', 0);
})->with([
    'missing zip code' => ['zipCode', ''],
    'malformed zip code' => ['zipCode', '1234-567'],
    'missing street' => ['street', ''],
    'missing number' => ['number', ''],
    'missing district' => ['district', ''],
    'missing city' => ['city', ''],
    'unknown state' => ['state', 'XX'],
]);

it('places the order and redirects to the order page', function () {
    $this->actingAs($this->customer);
    $product = Product::factory()->create(['price_cents' => 45_000, 'stock' => 5]);
    app(CartService::class)->add($product, 2);

    fillAddress(Livewire::test(CheckoutPage::class))
        ->call('placeOrder')
        ->assertHasNoErrors();

    $order = Order::query()->sole();

    expect($order->user_id)->toBe($this->customer->id)
        ->and($order->total_cents)->toBe(90_000)
        ->and($order->shipping_zip_code)->toBe('01310-100')
        ->and($order->shipping_state)->toBe('SP')
        ->and($product->fresh()->stock)->toBe(3);
});

it('redirects to the new order', function () {
    $this->actingAs($this->customer);
    app(CartService::class)->add(Product::factory()->create(['stock' => 5]));

    $component = fillAddress(Livewire::test(CheckoutPage::class))->call('placeOrder');

    $component->assertRedirect(route('orders.show', Order::query()->sole()));
});

it('shows checkout errors without creating the order', function () {
    $this->actingAs($this->customer);
    $product = Product::factory()->create(['name' => 'Poltrona', 'stock' => 5]);
    app(CartService::class)->add($product, 3);

    $component = Livewire::test(CheckoutPage::class);
    Product::query()->whereKey($product->id)->update(['stock' => 0]);

    fillAddress($component)
        ->call('placeOrder')
        ->assertHasErrors('checkout')
        ->assertSee('O produto "Poltrona" esgotou.')
        ->assertNoRedirect();

    $this->assertDatabaseCount('orders', 0);
});

it('asks for a new confirmation when prices change', function () {
    $this->actingAs($this->customer);
    $product = Product::factory()->create(['price_cents' => 10_000, 'stock' => 5]);
    app(CartService::class)->add($product);

    $component = fillAddress(Livewire::test(CheckoutPage::class));
    $product->update(['price_cents' => 15_000]);

    $component->call('placeOrder')
        ->assertHasErrors('checkout')
        ->assertSet('expectedTotalCents', 15_000);

    $component->call('placeOrder')->assertHasNoErrors();

    expect(Order::query()->sole()->total_cents)->toBe(15_000);
});

it('links the cart to the checkout', function () {
    $this->actingAs($this->customer);
    app(CartService::class)->add(Product::factory()->create(['stock' => 5]));

    $this->get(route('site.cart'))->assertSee(route('checkout'));
});

it('hides the checkout link while a line exceeds the stock', function () {
    $this->actingAs($this->customer);
    $product = Product::factory()->create(['stock' => 5]);
    app(CartService::class)->add($product, 4);
    $product->update(['stock' => 2]);

    Livewire::test(CartPage::class)
        ->assertDontSee(route('checkout'))
        ->assertSee('Ajuste as quantidades acima do estoque para finalizar a compra.');
});

it('places a single order when the same checkout is submitted twice', function () {
    $this->actingAs($this->customer);
    $product = Product::factory()->create(['price_cents' => 45_000, 'stock' => 5]);
    app(CartService::class)->add($product, 2);

    $component = fillAddress(Livewire::test(CheckoutPage::class));
    $component->call('placeOrder')->assertHasNoErrors();
    $order = Order::query()->sole();

    // Double click: the same page (same checkout token) submits again.
    $component->call('placeOrder')
        ->assertHasNoErrors()
        ->assertRedirect(route('orders.show', $order));

    expect(Order::query()->count())->toBe(1)
        ->and(Payment::query()->count())->toBe(1)
        ->and($product->fresh()->stock)->toBe(3);
});

it('sends a second tab to the order its cart already became', function () {
    $this->actingAs($this->customer);
    $product = Product::factory()->create(['stock' => 5]);
    app(CartService::class)->add($product, 2);

    $firstTab = fillAddress(Livewire::test(CheckoutPage::class));
    $secondTab = fillAddress(Livewire::test(CheckoutPage::class));

    $firstTab->call('placeOrder')->assertHasNoErrors();
    $order = Order::query()->sole();

    $secondTab->call('placeOrder')
        ->assertHasNoErrors()
        ->assertRedirect(route('orders.show', $order));

    expect(Order::query()->count())->toBe(1)
        ->and(Payment::query()->count())->toBe(1)
        ->and($product->fresh()->stock)->toBe(3)
        ->and(session('status'))->toBe("Seu carrinho já foi finalizado no pedido {$order->number}.");
});
