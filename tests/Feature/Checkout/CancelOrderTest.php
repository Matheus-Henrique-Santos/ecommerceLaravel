<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Orders\CancelOrder;
use App\Orders\InvalidOrderTransition;

function orderWith(Product $product, int $quantity, OrderStatus $status = OrderStatus::Pending): Order
{
    $order = Order::factory()->status($status)->create();
    OrderItem::factory()->for($order)->for($product)->create(['quantity' => $quantity]);

    return $order;
}

it('cancels the order and returns the units to stock', function (OrderStatus $status) {
    $product = Product::factory()->create(['stock' => 2]);
    $order = orderWith($product, 3, $status);

    $cancelled = app(CancelOrder::class)->handle($order);

    expect($cancelled->status)->toBe(OrderStatus::Cancelled)
        ->and($order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($product->fresh()->stock)->toBe(5);
})->with([OrderStatus::Pending, OrderStatus::Paid]);

it('restocks only once', function () {
    $product = Product::factory()->create(['stock' => 0]);
    $order = orderWith($product, 2);

    app(CancelOrder::class)->handle($order);

    expect(fn () => app(CancelOrder::class)->handle($order))->toThrow(InvalidOrderTransition::class);
    expect($product->fresh()->stock)->toBe(2);
});

it('does not cancel an order that already left the warehouse', function (OrderStatus $status) {
    $product = Product::factory()->create(['stock' => 0]);
    $order = orderWith($product, 1, $status);

    expect(fn () => app(CancelOrder::class)->handle($order))->toThrow(InvalidOrderTransition::class);

    expect($order->fresh()->status)->toBe($status)
        ->and($product->fresh()->stock)->toBe(0);
})->with([OrderStatus::Shipped, OrderStatus::Delivered]);

it('restocks products that were removed from the catalog', function () {
    $product = Product::factory()->create(['stock' => 0]);
    $order = orderWith($product, 1);
    $product->delete();

    app(CancelOrder::class)->handle($order);

    expect(Product::withTrashed()->find($product->id)->stock)->toBe(1);
});

it('rejects invalid transitions on the model', function () {
    $order = Order::factory()->status(OrderStatus::Delivered)->create();

    expect(fn () => $order->transitionTo(OrderStatus::Pending))
        ->toThrow(InvalidOrderTransition::class, 'Um pedido "Entregue" não pode passar para "Aguardando pagamento".');
});
