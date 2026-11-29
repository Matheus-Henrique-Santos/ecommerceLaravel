<?php

use App\Cart\CartService;
use App\Enums\PaymentStatus;
use App\Livewire\Checkout\CheckoutPage;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Payments\StartPayment;
use Livewire\Livewire;

it('opens a pending charge for the order total', function () {
    $order = Order::factory()->create(['total_cents' => 12_345]);

    $payment = app(StartPayment::class)->handle($order);

    expect($payment->order_id)->toBe($order->id)
        ->and($payment->gateway)->toBe('fake')
        ->and($payment->status)->toBe(PaymentStatus::Pending)
        ->and($payment->amount_cents)->toBe(12_345)
        ->and($payment->reference)->toStartWith('fake_');
});

it('never opens a second charge for the same order', function () {
    $order = Order::factory()->create();

    $first = app(StartPayment::class)->handle($order);
    $second = app(StartPayment::class)->handle($order);

    expect($second->is($first))->toBeTrue()
        ->and(Payment::count())->toBe(1);
});

it('starts the payment when the customer places an order', function () {
    $customer = User::factory()->create();
    $this->actingAs($customer);
    app(CartService::class)->add(Product::factory()->create(['price_cents' => 5_000, 'stock' => 3]), 2);

    Livewire::test(CheckoutPage::class)
        ->set('form.zipCode', '01310100')
        ->set('form.street', 'Avenida Paulista')
        ->set('form.number', '1000')
        ->set('form.district', 'Bela Vista')
        ->set('form.city', 'São Paulo')
        ->set('form.state', 'SP')
        ->call('placeOrder')
        ->assertHasNoErrors();

    $order = Order::sole();
    expect($order->payment->amount_cents)->toBe(10_000)
        ->and($order->payment->status)->toBe(PaymentStatus::Pending);

    $this->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee('Aguardando confirmação')
        ->assertSee($order->payment->reference);
});
