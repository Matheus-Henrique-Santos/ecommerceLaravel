<?php

use App\Cart\CartService;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Orders\CheckoutException;
use App\Orders\PlaceOrder;
use App\Orders\ShippingAddress;
use App\ValueObjects\Money;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->customer = User::factory()->create(['name' => 'Ana Souza', 'email' => 'ana@example.com']);
    $this->actingAs($this->customer);

    $this->address = new ShippingAddress(
        zipCode: '01310-100',
        street: 'Avenida Paulista',
        number: '1000',
        complement: null,
        district: 'Bela Vista',
        city: 'São Paulo',
        state: 'SP',
    );
});

function placeOrder(?Money $expectedTotal = null): Order
{
    return app(PlaceOrder::class)->handle(test()->customer, test()->address, $expectedTotal);
}

it('creates a pending order with a snapshot of each item', function () {
    $chair = Product::factory()->create(['name' => 'Cadeira', 'sku' => 'CAD-1', 'price_cents' => 19_990, 'stock' => 10]);
    $table = Product::factory()->create(['name' => 'Mesa', 'sku' => 'MES-1', 'price_cents' => 89_900, 'stock' => 3]);
    app(CartService::class)->add($chair, 4);
    app(CartService::class)->add($table);

    $order = placeOrder(Money::fromCents(169_860));

    expect($order->status)->toBe(OrderStatus::Pending)
        ->and($order->number)->toMatch('/^\d{8}-[0-9A-F]{6}$/')
        ->and($order->user_id)->toBe($this->customer->id)
        ->and($order->subtotal_cents)->toBe(169_860)
        ->and($order->total_cents)->toBe(169_860)
        ->and($order->customer_name)->toBe('Ana Souza')
        ->and($order->customer_email)->toBe('ana@example.com')
        ->and($order->shipping_zip_code)->toBe('01310-100')
        ->and($order->shipping_state)->toBe('SP')
        ->and($order->placed_at)->not->toBeNull();

    expect($order->items->sortBy('id')->values()->map->only(['product_id', 'product_name', 'sku', 'unit_price_cents', 'quantity', 'subtotal_cents'])->all())
        ->toEqual([
            ['product_id' => $chair->id, 'product_name' => 'Cadeira', 'sku' => 'CAD-1', 'unit_price_cents' => 19_990, 'quantity' => 4, 'subtotal_cents' => 79_960],
            ['product_id' => $table->id, 'product_name' => 'Mesa', 'sku' => 'MES-1', 'unit_price_cents' => 89_900, 'quantity' => 1, 'subtotal_cents' => 89_900],
        ]);
});

it('decrements stock and empties the cart', function () {
    $product = Product::factory()->create(['stock' => 5]);
    app(CartService::class)->add($product, 2);

    placeOrder();

    expect($product->fresh()->stock)->toBe(3)
        ->and(app(CartService::class)->count())->toBe(0);
});

it('keeps the order unchanged when the catalog changes later', function () {
    $product = Product::factory()->create(['name' => 'Sofá', 'price_cents' => 250_000, 'stock' => 2]);
    app(CartService::class)->add($product);

    $order = placeOrder();
    $product->update(['name' => 'Sofá retrátil', 'price_cents' => 300_000]);
    $product->delete();

    $item = $order->fresh()->items->sole();

    expect($item->product_name)->toBe('Sofá')
        ->and($item->unit_price_cents)->toBe(250_000)
        ->and($order->fresh()->total_cents)->toBe(250_000)
        ->and($item->product->is($product))->toBeTrue();
});

it('refuses an empty cart', function () {
    expect(fn () => placeOrder())->toThrow(CheckoutException::class, 'Seu carrinho está vazio.');

    $this->assertDatabaseCount('orders', 0);
});

it('rolls everything back when one item no longer has stock', function () {
    $available = Product::factory()->create(['name' => 'Abajur', 'stock' => 5]);
    $scarce = Product::factory()->create(['name' => 'Poltrona', 'stock' => 5]);
    app(CartService::class)->add($available, 2);
    app(CartService::class)->add($scarce, 3);

    // Another customer bought most of the units after this cart was filled.
    Product::query()->whereKey($scarce->id)->update(['stock' => 1]);

    expect(fn () => placeOrder())
        ->toThrow(CheckoutException::class, 'Só resta 1 unidade de "Poltrona". Ajuste a quantidade no carrinho.');

    $this->assertDatabaseCount('orders', 0);
    $this->assertDatabaseCount('order_items', 0);
    expect($available->fresh()->stock)->toBe(5)
        ->and($scarce->fresh()->stock)->toBe(1)
        ->and(app(CartService::class)->count())->toBe(5);
});

it('refuses the order when the confirmed total is outdated', function () {
    $product = Product::factory()->create(['price_cents' => 10_000, 'stock' => 5]);
    app(CartService::class)->add($product);

    $product->update(['price_cents' => 12_000]);

    expect(fn () => placeOrder(Money::fromCents(10_000)))
        ->toThrow(CheckoutException::class, 'O valor do pedido mudou');

    $this->assertDatabaseCount('orders', 0);
    expect($product->fresh()->stock)->toBe(5);
});

it('lets the last unit be sold exactly once', function () {
    $product = Product::factory()->create(['stock' => 1]);
    app(CartService::class)->add($product);
    placeOrder();

    $other = User::factory()->create();
    $this->actingAs($other);
    // Simulates a cart filled before the stock ran out.
    $other->cart()->create()->items()->create(['product_id' => $product->id, 'quantity' => 1]);

    expect(fn () => app(PlaceOrder::class)->handle($other, $this->address))
        ->toThrow(CheckoutException::class, 'esgotou');

    expect($product->fresh()->stock)->toBe(0);
    $this->assertDatabaseCount('orders', 1);
});

it('does not allow deleting a customer who has orders', function () {
    app(CartService::class)->add(Product::factory()->create(['stock' => 1]));
    placeOrder();

    expect(fn () => $this->customer->delete())->toThrow(QueryException::class);
});

it('returns the same order when the checkout token is submitted again', function () {
    $product = Product::factory()->create(['price_cents' => 10_000, 'stock' => 5]);
    app(CartService::class)->add($product, 2);
    $token = '0b9d6a52-6a43-4d61-9a1e-6f3c0d0e7f11';

    $first = app(PlaceOrder::class)->handle($this->customer, $this->address, null, null, $token);

    // The cart is empty now; without the token this would be "carrinho vazio".
    $again = app(PlaceOrder::class)->handle($this->customer, $this->address, null, null, $token);

    expect($again->id)->toBe($first->id)
        ->and($first->wasRecentlyCreated)->toBeTrue()
        ->and($again->wasRecentlyCreated)->toBeFalse()
        ->and(Order::query()->count())->toBe(1)
        ->and($product->fresh()->stock)->toBe(3);
});

it('does not reuse another customer order through its checkout token', function () {
    $product = Product::factory()->create(['stock' => 5]);
    app(CartService::class)->add($product);
    $token = '7a4b8f0e-2c1d-4e5f-8a9b-0c1d2e3f4a5b';
    app(PlaceOrder::class)->handle($this->customer, $this->address, null, null, $token);

    $other = User::factory()->create();
    $this->actingAs($other);
    app(CartService::class)->add($product);

    expect(fn () => app(PlaceOrder::class)->handle($other, $this->address, null, null, $token))
        ->toThrow(QueryException::class);

    expect(Order::query()->where('user_id', $other->id)->count())->toBe(0)
        ->and($product->fresh()->stock)->toBe(4);
});
