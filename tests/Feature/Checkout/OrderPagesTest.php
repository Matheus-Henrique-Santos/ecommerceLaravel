<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;

beforeEach(function () {
    $this->customer = User::factory()->create();
});

it('requires authentication', function () {
    $order = Order::factory()->create();

    $this->get(route('orders.index'))->assertRedirect(route('login'));
    $this->get(route('orders.show', $order))->assertRedirect(route('login'));
});

it('lists only the orders of the signed-in customer', function () {
    $mine = Order::factory()->for($this->customer)->status(OrderStatus::Paid)->create();
    $theirs = Order::factory()->create();

    $this->actingAs($this->customer)
        ->get(route('orders.index'))
        ->assertOk()
        ->assertSee($mine->number)
        ->assertSee('Pago')
        ->assertDontSee($theirs->number);
});

it('shows an empty state', function () {
    $this->actingAs($this->customer)
        ->get(route('orders.index'))
        ->assertOk()
        ->assertSee('Você ainda não fez nenhum pedido.');
});

it('shows the order details to its owner', function () {
    $order = Order::factory()->for($this->customer)->create([
        'total_cents' => 59_980,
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

    $this->actingAs($this->customer)
        ->get(route('orders.show', $order))
        ->assertOk()
        ->assertSee("Pedido {$order->number}")
        ->assertSee('Banqueta')
        ->assertSee('R$ 599,80')
        ->assertSee('Rua das Flores')
        ->assertSee('Curitiba/PR');
});

it('uses the order number in the URL', function () {
    $order = Order::factory()->for($this->customer)->create();

    expect(route('orders.show', $order))->toEndWith("/pedidos/{$order->number}");

    $this->actingAs($this->customer)->get("/pedidos/{$order->id}")->assertNotFound();
});

it('forbids customers from seeing other customers orders', function () {
    $order = Order::factory()->create();

    $this->actingAs($this->customer)
        ->get(route('orders.show', $order))
        ->assertForbidden();
});

it('lets admins see any order', function () {
    $order = Order::factory()->create();
    $admin = User::factory()->create();
    $admin->promoteToAdmin();

    $this->actingAs($admin)
        ->get(route('orders.show', $order))
        ->assertOk();
});
