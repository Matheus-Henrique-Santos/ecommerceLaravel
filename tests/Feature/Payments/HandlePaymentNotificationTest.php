<?php

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Jobs\ProcessPaymentWebhook;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PaymentWebhookEvent;
use App\Models\Product;
use App\Payments\HandlePaymentNotification;
use App\Payments\PaymentNotification;

function paymentFor(OrderStatus $orderStatus = OrderStatus::Pending, ?Product $product = null, int $quantity = 1): Payment
{
    $order = Order::factory()->status($orderStatus)->create(['total_cents' => 10_000]);

    if ($product !== null) {
        OrderItem::factory()->for($order)->for($product)->create(['quantity' => $quantity]);
    }

    return Payment::factory()->for($order)->create();
}

function notify(Payment $payment, PaymentStatus $status, ?int $amountCents = null, string $eventId = 'evt_1'): string
{
    $event = PaymentWebhookEvent::record('fake', new PaymentNotification(
        $eventId,
        $status,
        $payment->reference,
        $amountCents ?? $payment->amount_cents,
    ));

    return app(HandlePaymentNotification::class)->handle($event);
}

it('approves the payment and marks the order as paid', function () {
    $payment = paymentFor();

    expect(notify($payment, PaymentStatus::Approved))->toBe('approved');

    $payment->refresh();
    expect($payment->status)->toBe(PaymentStatus::Approved)
        ->and($payment->paid_at)->not->toBeNull()
        ->and($payment->order->status)->toBe(OrderStatus::Paid)
        ->and(PaymentWebhookEvent::sole()->isProcessed())->toBeTrue();
});

it('refuses the payment, cancels the order and returns the stock', function () {
    $product = Product::factory()->create(['stock' => 1]);
    $payment = paymentFor(product: $product, quantity: 2);

    expect(notify($payment, PaymentStatus::Refused))->toBe('refused');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Refused)
        ->and($payment->order->fresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($product->fresh()->stock)->toBe(3);
});

it('processes each event only once', function () {
    $product = Product::factory()->create(['stock' => 0]);
    $payment = paymentFor(product: $product, quantity: 2);
    $event = PaymentWebhookEvent::record('fake', new PaymentNotification('evt_1', PaymentStatus::Refused, $payment->reference, $payment->amount_cents));

    (new ProcessPaymentWebhook($event))->handle(app(HandlePaymentNotification::class));
    (new ProcessPaymentWebhook($event))->handle(app(HandlePaymentNotification::class));

    expect($product->fresh()->stock)->toBe(2)
        ->and($payment->order->fresh()->status)->toBe(OrderStatus::Cancelled);
});

it('ignores a late event for a payment that is already final', function () {
    $payment = paymentFor();
    notify($payment, PaymentStatus::Approved, eventId: 'evt_1');

    expect(notify($payment, PaymentStatus::Refused, eventId: 'evt_2'))->toBe('ignored: payment already approved');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Approved)
        ->and($payment->order->fresh()->status)->toBe(OrderStatus::Paid);
});

it('does not approve when the paid amount differs from the charge', function () {
    $payment = paymentFor();

    expect(notify($payment, PaymentStatus::Approved, amountCents: 1))->toBe('rejected: amount mismatch');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and($payment->order->fresh()->status)->toBe(OrderStatus::Pending)
        ->and(PaymentWebhookEvent::sole()->isProcessed())->toBeTrue();
});

it('records approvals for cancelled orders as needing a refund', function () {
    $payment = paymentFor(OrderStatus::Cancelled);

    expect(notify($payment, PaymentStatus::Approved))->toBe('approved: order cancelled, refund required');

    expect($payment->fresh()->status)->toBe(PaymentStatus::Approved)
        ->and($payment->order->fresh()->status)->toBe(OrderStatus::Cancelled);
});

it('ignores events for unknown payments', function () {
    $event = PaymentWebhookEvent::record('fake', new PaymentNotification('evt_1', PaymentStatus::Approved, 'fake_unknown', 100));

    expect(app(HandlePaymentNotification::class)->handle($event))->toBe('ignored: unknown payment reference')
        ->and($event->fresh()->isProcessed())->toBeTrue();
});
