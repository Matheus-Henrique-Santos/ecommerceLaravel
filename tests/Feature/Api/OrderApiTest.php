<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->customer = User::factory()->create();
});

it('requires a token', function () {
    $order = Order::factory()->for($this->customer)->create();

    $this->getJson(route('api.v1.orders.index'))->assertUnauthorized();
    $this->getJson(route('api.v1.orders.show', $order->number))->assertUnauthorized();
});

it('lists only the orders of the token owner, newest first', function () {
    $older = Order::factory()->for($this->customer)->create(['placed_at' => now()->subDay()]);
    $newer = Order::factory()->for($this->customer)->status(OrderStatus::Paid)->create(['placed_at' => now()]);
    OrderItem::factory()->for($newer)->count(2)->create();
    Order::factory()->create();

    Sanctum::actingAs($this->customer);

    $this->getJson(route('api.v1.orders.index'))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.number', $newer->number)
        ->assertJsonPath('data.0.status.value', 'paid')
        ->assertJsonPath('data.0.status.label', 'Pago')
        ->assertJsonPath('data.0.items_count', 2)
        ->assertJsonMissingPath('data.0.items')
        ->assertJsonMissingPath('data.0.id')
        ->assertJsonPath('data.1.number', $older->number)
        ->assertJsonPath('meta.total', 2);
});

it('shows when an order was returned', function () {
    $order = Order::factory()->for($this->customer)->status(OrderStatus::Returned)->create([
        'delivered_at' => now()->subDays(3),
        'returned_at' => now(),
    ]);

    Sanctum::actingAs($this->customer);

    $this->getJson(route('api.v1.orders.show', $order->number))
        ->assertOk()
        ->assertJsonPath('data.status.value', 'returned')
        ->assertJsonPath('data.status.label', 'Devolvido')
        ->assertJsonPath('data.returned_at', $order->returned_at->toIso8601String());
});

it('shows an order with items, totals, address and payment', function () {
    $order = Order::factory()->for($this->customer)->create([
        'coupon_code' => 'BEMVINDO10',
        'subtotal_cents' => 59_980,
        'discount_cents' => 5_998,
        'total_cents' => 53_982,
        'shipping_street' => 'Rua das Flores',
        'shipping_city' => 'Curitiba',
        'shipping_state' => 'PR',
    ]);
    OrderItem::factory()->for($order)->create([
        'product_name' => 'Banqueta',
        'unit_price_cents' => 29_990,
        'quantity' => 2,
        'subtotal_cents' => 59_980,
    ]);
    Payment::factory()->for($order)->status(PaymentStatus::Approved)->create();

    Sanctum::actingAs($this->customer);

    $this->getJson(route('api.v1.orders.show', $order->number))
        ->assertOk()
        ->assertJsonPath('data.number', $order->number)
        ->assertJsonPath('data.coupon_code', 'BEMVINDO10')
        ->assertJsonPath('data.subtotal.cents', 59_980)
        ->assertJsonPath('data.discount.cents', 5_998)
        ->assertJsonPath('data.total.formatted', 'R$ 539,82')
        ->assertJsonPath('data.shipping_address.street', 'Rua das Flores')
        ->assertJsonPath('data.shipping_address.state', 'PR')
        ->assertJsonPath('data.items.0.product_name', 'Banqueta')
        ->assertJsonPath('data.items.0.quantity', 2)
        ->assertJsonPath('data.items.0.unit_price.cents', 29_990)
        ->assertJsonPath('data.payment.status', 'approved');
});

it('returns a null payment for orders that were never charged', function () {
    $order = Order::factory()->for($this->customer)->create();

    Sanctum::actingAs($this->customer);

    $this->getJson(route('api.v1.orders.show', $order->number))
        ->assertOk()
        ->assertJsonPath('data.payment', null)
        ->assertJsonPath('data.items', []);
});

it("answers 404 for someone else's order, even for admins", function (bool $admin) {
    $order = Order::factory()->create();
    $user = $admin ? User::factory()->admin()->create() : $this->customer;

    Sanctum::actingAs($user);

    $this->getJson(route('api.v1.orders.show', $order->number))->assertNotFound();
})->with([
    'customer' => [false],
    'admin' => [true],
]);
