<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Product;
use App\Orders\ExpirePendingOrders;
use App\Payments\PaymentGateway;
use Illuminate\Console\Scheduling\Schedule;

function placedOrder(Product $product, int $quantity, int $minutesAgo, OrderStatus $status = OrderStatus::Pending): Order
{
    $order = Order::factory()->status($status)->create(['placed_at' => now()->subMinutes($minutesAgo)]);
    OrderItem::factory()->for($order)->for($product)->create(['quantity' => $quantity]);

    return $order;
}

it('cancels unpaid orders past 30 minutes and returns their stock', function () {
    $product = Product::factory()->create(['stock' => 0]);
    $old = placedOrder($product, 2, 31);
    $recent = placedOrder($product, 1, 10);

    $this->artisan('orders:expire-pending')
        ->expectsOutputToContain('1 unpaid order(s) expired.')
        ->expectsOutputToContain($old->number)
        ->assertSuccessful();

    expect($old->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($recent->fresh()->status)->toBe(OrderStatus::Pending)
        ->and($product->fresh()->stock)->toBe(2);
});

it('never touches orders that are no longer pending', function (OrderStatus $status) {
    $product = Product::factory()->create(['stock' => 0]);
    $order = placedOrder($product, 3, 120, $status);

    $this->artisan('orders:expire-pending')->assertSuccessful();

    expect($order->fresh()->status)->toBe($status)
        ->and($product->fresh()->stock)->toBe(0);
})->with([OrderStatus::Paid, OrderStatus::Shipped, OrderStatus::Cancelled]);

it('is idempotent: running twice restocks once', function () {
    $product = Product::factory()->create(['stock' => 0]);
    placedOrder($product, 2, 45);

    expect(app(ExpirePendingOrders::class)->handle(now()->subMinutes(30)))->toHaveCount(1)
        ->and(app(ExpirePendingOrders::class)->handle(now()->subMinutes(30)))->toBe([])
        ->and($product->fresh()->stock)->toBe(2);
});

it('gives the coupon use back', function () {
    $coupon = Coupon::factory()->create();
    $coupon->forceFill(['times_used' => 1])->save();
    $order = placedOrder(Product::factory()->create(), 1, 40);
    $order->coupon()->associate($coupon)->save();

    $this->artisan('orders:expire-pending')->assertSuccessful();

    expect($coupon->fresh()->times_used)->toBe(0);
});

it('honours a custom lifetime from the option and the config', function () {
    $product = Product::factory()->create(['stock' => 0]);
    $order = placedOrder($product, 1, 20);

    $this->artisan('orders:expire-pending')->assertSuccessful();
    expect($order->fresh()->status)->toBe(OrderStatus::Pending);

    config(['payments.pending_order_ttl_minutes' => 15]);
    $this->artisan('orders:expire-pending')->assertSuccessful();
    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled);

    $this->artisan('orders:expire-pending', ['--minutes' => 0])->assertFailed();
});

it('keeps the payment pending so a late approval is flagged for refund', function () {
    $payment = Payment::factory()->create();
    $payment->order->forceFill(['placed_at' => now()->subHour()])->save();

    $this->artisan('orders:expire-pending')->assertSuccessful();
    expect($payment->order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($payment->fresh()->status)->toBe(PaymentStatus::Pending);

    $webhook = app(PaymentGateway::class)->makeWebhook($payment->reference, PaymentStatus::Approved, $payment->amount_cents, 'evt_late');
    $this->call('POST', route('payments.webhook'), server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_SIGNATURE' => $webhook['headers']['X-Signature'],
    ], content: $webhook['body'])->assertStatus(202);

    expect($payment->fresh()->status)->toBe(PaymentStatus::PaidAfterCancellation)
        ->and(PaymentWebhookEvent::sole()->outcome)->toBe('paid after cancellation: refund required');
});

it('is scheduled every five minutes', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains((string) $e->command, 'orders:expire-pending'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('*/5 * * * *');
});
